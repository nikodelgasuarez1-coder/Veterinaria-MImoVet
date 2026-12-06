<?php
/**
 * ═══════════════════════════════════════════════════════════════
 *  knowledge.php — Motor de conocimiento y aprendizaje
 * ═══════════════════════════════════════════════════════════════
 *
 *  Cómo funciona:
 *   1. Carga la tabla `knowledge` (lo que el bot sabe).
 *   2. Compara la pregunta del usuario contra CADA habilidad
 *      usando similitud de texto (palabras clave + ejemplos +
 *      trigramas, que toleran errores de escritura).
 *   3. Si la mejor puntuación supera el umbral → responde.
 *   4. Si no → la apila en `learning_queue` para que un humano
 *      (o el admin.php) la enseñe. ESO es aprender.
 *
 *  No necesitas editar este archivo para usarlo. Solo config.php.
 */

// ── Palabras vacías: no aportan información al comparar ─────────
const STOPWORDS = [
    // Español: preposiciones, artículos, pronombres, adverbios
    'de','la','que','el','en','y','a','los','del','se','las','por','un','para',
    'con','no','una','su','al','lo','como','mas','pero','sus','le','ya','o',
    'este','si','porque','esta','cuando','muy','sin','sobre','tambien','me',
    'mi','tu','hasta','hay','donde','quien','cual','desde','todo','nos',
    'durante','todos','uno','les','ni','contra','otros','ese','eso','ante',
    'ellos','e','esto','aqui','alla','sino','cada','tan','asi','bien','mal',
    // Verbos auxiliares y palabras de cortesía: aparecen en casi
    // cualquier pregunta, así que no distinguen una intención de otra.
    // OJO: "hola", "gracias" y "ayuda" NO van aquí, porque son
    // palabras clave de verdad.
    'quiero','quieres','quiere','quieren','puede','pueden','puedo',
    'tengo','tienes','tiene','tienen','tenemos','hacer','hace','hacen',
    'saber','sabe','sepa','decir','dice','diga','dime','favor',
    'ayudame','ayudar','necesito','necesita','necesitas',
    'sirve','servir','estoy','eres','somos','sabes','podria',
    // Inglés
    'the','is','are','and','or','of','to','in','it','you','i','for','on',
    'that','this','with','be','have','my','your','can','would','please',
];

// ── Sustitución de acentos (evita depender de la extensión intl) ─
const ACENTOS = [
    'á'=>'a','à'=>'a','ä'=>'a','â'=>'a','ã'=>'a','å'=>'a',
    'é'=>'e','è'=>'e','ë'=>'e','ê'=>'e',
    'í'=>'i','ì'=>'i','ï'=>'i','î'=>'i',
    'ó'=>'o','ò'=>'o','ö'=>'o','ô'=>'o','õ'=>'o',
    'ú'=>'u','ù'=>'u','ü'=>'u','û'=>'u',
    'ñ'=>'n','ç'=>'c','ý'=>'y','ÿ'=>'y',
];

// ── Pesos de cada eje de puntuación ─────────────────────────────
const PESO_KEYWORDS = 0.40;
const PESO_EXAMPLES = 0.40;
const PESO_TRIGRAMS = 0.20;

/**
 * Umbrales de parecido para dar credito parcial por error de tipeo.
 * Con 0.70 o mas la palabra esta "casi escrita igual".
 */
const PARECIDO_CERCANO = 0.70;
const PARECIDO_PARCIAL = 0.50;

/** Credito por coincidencia exacta vs parcial. */
const CREDITO_EXACTO   = 1.0;
const CREDITO_PREFIJO  = 0.85;
const CREDITO_CERCANO  = 0.8;   // se parece mucho (1-2 letras de diferencia)
const CREDITO_PARCIAL  = 0.5;   // parecido lejano

/** Saturación: evita que una lista larga de keywords se castigue. */
const SATURACION = 2.0;

/**
 * Las palabras clave de varias palabras no dan credito completo con
 * que coincida solo una. Sin este factor, la keyword "correo de
 * contacto" se activaba cuando el usuario decia "quiero cambiar mi
 * correo", y el bot respondia con la informacion de contacto en vez
 * de admitir que no sabia.
 */
const FACTOR_FRACCION = 0.7;

/**
 * El solapamiento de trigramas no entra entero en el eje 3: dos
 * textos de tamaños muy distintos se parecerían mucho por el
 * coeficiente de solapamiento. Se descuenta un poco.
 */
const PESO_SOLAPAMIENTO = 0.8;


/**
 * Normaliza un texto: minúsculas, sin acentos, sin puntuación.
 */
function normalizar(string $texto): string
{
    $t = mb_strtolower(trim($texto), 'UTF-8');
    $t = strtr($t, ACENTOS);
    $t = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $t);
    $t = preg_replace('/\s+/u', ' ', $t);
    return trim((string) $t);
}

/**
 * Genera variantes de un texto para tolerar errores de escritura.
 *
 *   "hoolaaa" -> ["hoolaaa", "hola"]
 *   "vacuuunas" -> ["vacuuunas", "vacunas"]
 *
 * La idea: si el usuario arrastra una tecla, "hola" se vuelve
 * "hoolaaa". Al aplastar las letras repetidas vuelve a la forma
 * original, que si coincide con la palabra buscada.
 *
 * Se aplastan secuencias de 3 o mas letras iguales, asi las dobles
 * legitimas del espanol ("llamo", "perro") no se rompen. Para
 * palabras cortas, 2 letras repetidas ya cuentan como error de
 * tipeo, porque nadie escribe "ayudda" a proposito.
 */
function variantes(string $texto): array
{
    $base = normalizar($texto);
    if ($base === '') return [];

    $variantes = [$base];

    // Caso general: 3 o mas letras iguales.
    $colapsada = preg_replace('/(.)\1{2,}/u', '$1', $base);
    $colapsada = trim(preg_replace('/\s+/u', ' ', (string) $colapsada));
    if ($colapsada !== '' && $colapsada !== $base) $variantes[] = $colapsada;

    // Palabras cortas: 2 letras repetidas tambien son un error.
    // "ayudda" -> "ayuda", "holla" -> "hola".
    // Se repite hasta que el texto deje de cambiar, porque una sola
    // pasada solo aplasta el primer grupo de cada palabra:
    // "hoolaaa" -> "holaa", y dos pasadas -> "hola".
    $corta = $base;
    do {
        $siguiente = preg_replace('/(.)\1/u', '$1', $corta);
        $siguiente = trim(preg_replace('/\s+/u', ' ', (string) $siguiente));
        $corto     = $corta;
        $corta     = $siguiente;
    } while ($corta !== $corto && $corta !== '');

    if ($corta !== '' && !in_array($corta, $variantes, true)) $variantes[] = $corta;

    return $variantes;
}

/**
 * Divide un texto en palabras, quitando las vacías.
 *
 * Incluye las variantes anti-error-de-tipeo, asi que "correo" produce
 * ["correo", "coreo"]. Sirve para el parecido DIFUSO.
 *
 * Para contar coincidencias exactas usa tokensLiterales(): si no, la
 * palabra "correo" contaria como dos y la frase "correo de contacto"
 * creeria tener dos coincidencias cuando el usuario solo dijo
 * "quiero cambiar mi correo".
 */
function tokenizar(string $texto): array
{
    $tokens = [];
    foreach (variantes($texto) as $v) {
        foreach (explode(' ', $v) as $p) {
            if (mb_strlen($p) > 1 && !in_array($p, STOPWORDS, true)) {
                $tokens[$p] = true;
            }
        }
    }
    return array_keys($tokens);
}

/**
 * Palabras del texto TAL COMO se escribieron, sin variantes.
 * Es lo que se usa para contar cuantas palabras de una frase
 * coinciden de verdad.
 */
function tokensLiterales(string $texto): array
{
    $base = normalizar($texto);
    if ($base === '') return [];

    $tokens = [];
    foreach (explode(' ', $base) as $p) {
        if (mb_strlen($p) > 1 && !in_array($p, STOPWORDS, true)) {
            $tokens[$p] = true;
        }
    }
    return array_keys($tokens);
}

/**
 * Trigramas de caracteres: secuencias de 3 letras.
 * Permiten medir parecido aunque las palabras sean distintas.
 */
function trigramas(string $texto): array
{
    $n = normalizar($texto);
    if ($n === '') return [];

    $len = mb_strlen($n);
    if ($len < 3) return [$n];

    $tri = [];
    for ($i = 0; $i <= $len - 3; $i++) {
        $tri[mb_substr($n, $i, 3)] = true;
    }
    return array_keys($tri);
}

/**
 * Coeficiente de Dice entre dos conjuntos: 2·|A∩B| / (|A|+|B|).
 * 0 = nada en común, 1 = idénticos.
 */
function dice(array $a, array $b): float
{
    if (empty($a) || empty($b)) return 0.0;
    return (2.0 * count(array_intersect($a, $b))) / (count($a) + count($b));
}

/**
 * Similitud de Jaccard entre dos conjuntos: |A∩B| / |A∪B|.
 */
function jaccard(array $a, array $b): float
{
    if (empty($a) || empty($b)) return 0.0;
    $union = count(array_unique(array_merge($a, $b)));
    if ($union === 0) return 0.0;
    return count(array_intersect($a, $b)) / $union;
}

/**
 * Mayor similitud de trigramas entre dos textos, probando todas
 * sus variantes. Devuelve 0.0 a 1.0.
 */
function similitudTrigramas(string $a, string $b): float
{
    $mejor = 0.0;
    foreach (variantes($a) as $va) {
        foreach (variantes($b) as $vb) {
            $mejor = max($mejor, dice(trigramas($va), trigramas($vb)));
        }
    }
    return $mejor;
}

/**
 * Coeficiente de solapamiento entre dos conjuntos: |A∩B| / min(|A|,|B|).
 *
 * A diferencia de Dice, no penaliza los conjuntos de tamaños distintos.
 * Sirve para textos cortos dentro de otros largos: los trigramas de
 * "hola" estan casi todos dentro de "hoolaaa", aunque sobre el papel
 * sean solo 2 de 7.
 */
function solapamiento(array $a, array $b): float
{
    if (empty($a) || empty($b)) return 0.0;
    return count(array_intersect($a, $b)) / min(count($a), count($b));
}

/**
 * Parecido entre dos palabras segun cuantas letras hay que cambiar
 * para que una sea la otra. 1.0 = identicas, 0.0 = nada que ver.
 *
 *   "hoola"  vs "hola"        -> 0.800
 *   "vancunacion" vs "vacunacion" -> 0.900
 *
 * Solo se usa con palabras de 4 letras o mas: comparar "sol" con
 * "sal" por distancia de edicion no significa nada.
 */
function similitudEdicion(string $a, string $b): float
{
    $a = normalizar($a);
    $b = normalizar($b);
    if ($a === '' || $b === '') return 0.0;

    $la = mb_strlen($a);
    $lb = mb_strlen($b);
    if (min($la, $lb) < 4) return 0.0;

    $distancia = levenshtein($a, $b);
    $largo     = max($la, $lb);

    return max(0.0, 1.0 - ($distancia / $largo));
}

/**
 * Parecido entre dos PALABRAS sueltas, probando todas las variantes
 * de cada una (tecla pegada, doble letra).
 *
 * A diferencia de similitudTexto(), aqui no se usa el coeficiente
 * de solapamiento: con palabras cortas daria 1.0 en cuanto
 * coincidiera un solo trigrama. Se combines Dice (que penaliza los
 * tamanos distintos) con distancia de edicion.
 *
 *   "ayduda" vs "ayuda"     -> 0.833
 *   "hoola"  vs "hola"      -> 0.800
 *   "ayudda" vs "ayuda"     -> 0.800
 *   "fido"   vs "hola"      -> 0.000
 */
function similitudPalabra(string $a, string $b): float
{
    $mejor = 0.0;

    foreach (variantes($a) as $va) {
        foreach (variantes($b) as $vb) {
            $mejor = max($mejor, dice(trigramas($va), trigramas($vb)));
        }
    }
    $mejor = max($mejor, similitudEdicion($a, $b));

    return min($mejor, 1.0);
}

/**
 * ¿Un token es prefijo del otro? ("gato" / "gatos", "app" / "aplicacion")
 */
function esPrefijo(string $a, string $b): bool
{
    // Dos palabras IGUALES no son un prefijo: son la misma palabra.
    // Sin esta comprobacion, "contacto" dentro de "telefono de
    // contacto" contaba como acierto aunque el usuario no hubiera
    // dicho nada de telefonos.
    if ($a === $b) return false;

    $la = mb_strlen($a);
    $lb = mb_strlen($b);
    if ($la < 3 || $lb < 3) return false;
    // Evita falsos positivos con palabras muy cortas
    if ($la < 4 && $lb < 4) return false;

    return mb_strpos($a, $b) === 0 || mb_strpos($b, $a) === 0;
}

/**
 * ─────────────────────────────────────────────────────────────
 *  Puntúa una pregunta del usuario contra una habilidad.
 *  Devuelve un valor de 0.0 a 1.0.
 * ─────────────────────────────────────────────────────────────
 *
 *  Eje 1 - Palabras clave (40 %)
 *     Cuantas de las palabras clave de la habilidad aparecen en el
 *     mensaje: exactas, por prefijo ("gato" / "gatos") o por parecido
 *     de texto (el usuario la escribio con errores).
 *     El resultado se SATURA: 1 acierto vale casi lo mismo que 5.
 *     Sin saturacion, una habilidad con 10 palabras clave jamas
 *     alcanzaria el umbral aunque el usuario acierte una.
 *
 *  Eje 2 - Preguntas de ejemplo (40 %)
 *     Mayor parecido con alguno de los ejemplos declarados para esa
 *     intencion, medido por palabras y por letras.
 *
 *  Eje 3 - Parecido de texto (20 %)
 *     Mayor parecido con CUALQUIERA de los textos de la habilidad.
 *     Es la red que atrapa los errores de tipeo: "vancunacion",
 *     "hoolaaa", "aplyacion".
 */
function puntuar(string $pregunta, array $item): float
{
    $tokensUsuario   = tokenizar($pregunta);       // con variantes, para el parecido difuso
    $tokensLiterales = tokensLiterales($pregunta); // sin variantes, para contar coincidencias
    if (empty($tokensUsuario)) return 0.0;

    // Palabras clave, normalizadas
    $keywords = [];
    foreach (explode(',', (string) $item['keywords']) as $k) {
        $k = normalizar($k);
        if ($k !== '') $keywords[] = $k;
    }

    // Preguntas de ejemplo
    $ejemplos = [];
    foreach (explode('|', (string) ($item['examples'] ?? '')) as $e) {
        $e = trim($e);
        if ($e !== '') $ejemplos[] = $e;
    }

    if (empty($keywords) && empty($ejemplos)) return 0.0;

    // ── Eje 1: palabras clave ──────────────────────────────────
    $credito = 0.0;

    foreach ($keywords as $kw) {
        // Palabras LITERALES de la keyword: para contar coincidencias
        // no sirven las variantes, o "correo" contaria doble.
        $kwTokens = tokensLiterales($kw);
        if (empty($kwTokens)) continue;

        $coincididas = count(array_intersect($kwTokens, $tokensLiterales));
        $fraccion    = $coincididas / count($kwTokens);

        // Una keyword de UNA palabra basta con que aparezca.
        // Una keyword de VARIAS palabras representa una frase, asi
        // que hacen falta al menos DOS coincidencias. Si no, la
        // palabra suelta se llevaria el credito entero: la keyword
        // "correo de contacto" responderia a "quiero cambiar mi
        // correo", que es una consulta de otra categoria.
        $minimo = count($kwTokens) >= 2 ? 2 : 1;

        if ($coincididas >= $minimo) {
            $credito += CREDITO_EXACTO * $fraccion * FACTOR_FRACCION;
            continue;
        }

        // b) Prefijo palabra a palabra: "gato" dentro de "gatos".
        //    Tambien palabra a palabra, por el mismo motivo.
        $prefijo = false;
        foreach ($tokensLiterales as $t) {
            foreach ($kwTokens as $k) {
                if (esPrefijo($t, $k)) { $prefijo = true; break 2; }
            }
        }
        if ($prefijo) {
            $credito += CREDITO_PREFIJO / count($kwTokens);
            continue;
        }

        // c) Alguna palabra del usuario se parece a esta keyword.
        //    Se comparan PALABRA contra PALABRA, nunca la frase
        //    entera: si no, cualquier texto largo coincidiria con
        //    cualquier palabra corta y el bot responderia de mas.
        $mejorPalabra = 0.0;
        foreach ($tokensUsuario as $t) {
            foreach ($kwTokens as $k) {
                $mejorPalabra = max($mejorPalabra, similitudPalabra($t, $k));
            }
        }
        if ($mejorPalabra >= PARECIDO_CERCANO) {
            $credito += CREDITO_CERCANO / count($kwTokens);
        } elseif ($mejorPalabra >= PARECIDO_PARCIAL) {
            $credito += CREDITO_PARCIAL / count($kwTokens);
        }
    }

    $puntajeKeywords = $credito > 0
        ? $credito / ($credito + SATURACION)     // curva de saturacion
        : 0.0;

    // ── Eje 2: preguntas de ejemplo ───────────────────────────
    $puntajeEjemplos = 0.0;
    foreach ($ejemplos as $ejemplo) {
        $tokensEjemplo = tokenizar($ejemplo);
        $sim = max(
            jaccard($tokensUsuario, $tokensEjemplo),
            dice($tokensUsuario, $tokensEjemplo),
            similitudTokens($tokensUsuario, $tokensEjemplo)
        );
        $puntajeEjemplos = max($puntajeEjemplos, $sim);
    }

    // ── Eje 3: parecido de la frase completa ──────────────────
    //    Solo la frase ENTERA se compara con la frase entera, y
    //    ademas exige que las dos sean de tamano parecido.
    //    Aqui NO se usa distancia de edicion: entre dos frases
    //    largas siempre hay unas cuantas letras de diferencia, y
    //    eso daba puntajes altos a frases que solo comparten el
    //    arranque ("quiero ..."). La edicion ya se aplica, y bien,
    //    en similitudPalabra(), que es donde de verdad corrige
    //    los errores de tipeo.
    $puntajeTrigramas = 0.0;
    foreach (array_merge($keywords, $ejemplos) as $texto) {
        $largo = max(mb_strlen(normalizar($pregunta)), mb_strlen(normalizar($texto)));
        if ($largo < 4) continue;

        $candidato = max(
            dice(trigramas($pregunta), trigramas($texto)),
            solapamiento(trigramas($pregunta), trigramas($texto)) * PESO_SOLAPAMIENTO
        );

        // Solo cuenta si los textos son de tamano comparable.
        $corto = min(mb_strlen(normalizar($pregunta)), mb_strlen(normalizar($texto)));
        if ($corto / $largo < 0.45) $candidato *= 0.35;

        $puntajeTrigramas = max($puntajeTrigramas, $candidato);
    }

    $final = (PESO_KEYWORDS  * $puntajeKeywords)
           + (PESO_EXAMPLES  * $puntajeEjemplos)
           + (PESO_TRIGRAMS  * $puntajeTrigramas);

    return min($final, 1.0);
}

/**
 * Parecido entre dos CONJUNTOS de palabras donde cada palabra puede
 * estar mal escrita.
 *
 * El Dice normal es todo-o-nada: si el usuario escribe "funcina" y el
 * ejemplo dice "funciona", no comparten ni una palabra y el resultado
 * es 0. Aqui cada palabra busca su mejor gemela y se promedia, de modo
 * que los errores de tipeo se amortiguan en vez de anular la coincidencia.
 *
 * Se promedia en las dos direcciones para que sobrar palabras penalice
 * igual que faltar.
 *
 *   [funcina]            vs [funciona]  -> 0.89
 *   [ayduda, porfavor]   vs [ayuda]      -> 0.56
 *   [perro, vecino]      vs [hola]       -> 0.00
 */
function similitudTokens(array $a, array $b): float
{
    if (empty($a) || empty($b)) return 0.0;

    $haciaB = 0.0;
    foreach ($a as $x) {
        $mejor = 0.0;
        foreach ($b as $y) $mejor = max($mejor, similitudPalabra($x, $y));
        $haciaB += $mejor;
    }

    $haciaA = 0.0;
    foreach ($b as $y) {
        $mejor = 0.0;
        foreach ($a as $x) $mejor = max($mejor, similitudPalabra($x, $y));
        $haciaA += $mejor;
    }

    return ($haciaB + $haciaA) / (count($a) + count($b));
}

/**
 * Busca la habilidad que mejor coincide con la pregunta.
 *
 * @return array {
 *   'encontrado'  => bool,
 *   'respuesta'   => ?string,
 *   'knowledge_id'=> ?int,
 *   'confianza'   => float,
 *   'categoria'   => ?string,
 *   'alternativas'=> array
 * }
 */
function buscarRespuesta(PDO $db, string $pregunta, array $config): array
{
    $umbral  = (float) ($config['umbral'] ?? 0.35);
    $margen  = (float) ($config['margen_minimo'] ?? 0.06);

    $items = $db->query(
        "SELECT id, categoria, keywords, examples, answer, priority
         FROM " . tabla('knowledge') . "
         WHERE is_active = 1
         ORDER BY priority DESC, id ASC"
    )->fetchAll();

    if (empty($items)) return vacio();

    $resultados = [];
    foreach ($items as $item) {
        $score = puntuar($pregunta, $item);
        if ($score > 0.05) {
            $resultados[] = [
                'id'        => (int) $item['id'],
                'categoria' => $item['categoria'],
                'respuesta' => $item['answer'],
                'confianza' => $score,
                'prioridad' => (int) $item['priority'],
            ];
        }
    }

    if (empty($resultados)) return vacio();

    usort($resultados, function ($a, $b) {
        if (abs($a['confianza'] - $b['confianza']) > 0.001) {
            return $b['confianza'] <=> $a['confianza'];
        }
        return $b['prioridad'] <=> $a['prioridad'];
    });

    $mejor = $resultados[0];

    // Desambiguación: si la segunda opción está casi empatada Y el
    // puntaje es bajo, no sabemos cuál es. Mejor callar que fallar.
    if (isset($resultados[1])) {
        $diferencia = $mejor['confianza'] - $resultados[1]['confianza'];
        if ($diferencia < $margen && $mejor['confianza'] < $umbral + 0.15) {
            return vacio($mejor['confianza']);
        }
    }

    if ($mejor['confianza'] < $umbral) {
        return vacio($mejor['confianza']);
    }

    return [
        'encontrado'    => true,
        'respuesta'     => $mejor['respuesta'],
        'knowledge_id'  => $mejor['id'],
        'confianza'     => round($mejor['confianza'], 4),
        'categoria'     => $mejor['categoria'],
        'alternativas'  => array_slice($resultados, 1, 3),
    ];
}

/** Respuesta vacía (el bot no sabe). */
function vacio(float $confianza = 0.0): array
{
    return [
        'encontrado'    => false,
        'respuesta'     => null,
        'knowledge_id'  => null,
        'confianza'     => round($confianza, 4),
        'categoria'     => null,
        'alternativas'  => [],
    ];
}

/**
 * Registra una pregunta que el bot no pudo responder.
 * Si ya estaba pendiente, solo suma el contador.
 */
function registrarAprendizaje(PDO $db, string $pregunta, string $sessionId, ?string $userId, float $score): void
{
    $pregunta = mb_substr(trim($pregunta), 0, 500);
    if ($pregunta === '') return;

    // Palabras clave sugeridas al administrador.
    // Se usan las palabras TAL COMO las escribio el usuario, sin las
    // variantes internas del motor. Si no, "ayudda porfavor" sugeriria
    // "ayudda, porfavor, ayuda" y el admin tendria que adivinar cuales
    // son las buenas.
    $sugeridas = implode(',', array_slice(palabrasUtiles($pregunta), 0, 6));

    try {
        $db->prepare(
            "INSERT INTO " . tabla('learning_queue') . "
                (session_id, user_id, question, best_score, suggested_kw)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                occurrences = occurrences + 1,
                best_score  = GREATEST(best_score, VALUES(best_score)),
                updated_at  = CURRENT_TIMESTAMP"
        )->execute([
            mb_substr($sessionId, 0, 64),
            $userId ? mb_substr($userId, 0, 64) : null,
            $pregunta,
            $score,
            mb_substr($sugeridas, 0, 500),
        ]);
    } catch (PDOException $e) {
        error_log('learning_queue: ' . $e->getMessage());
    }
}

/**
 * Palabras con significado de una frase, en su forma original.
 *
 * Es tokenizar() pero SIN las variantes anti-error-de-tipeo: aqui no
 * queremos "hoolaaa, hoola, hola" sino solo "hoolaaa". Se ordenan de
 * la palabra mas larga a la mas corta, porque "contrasena" dice mucho
 * mas que "mi".
 */
function palabrasUtiles(string $texto): array
{
    $base = normalizar($texto);
    if ($base === '') return [];

    $tokens = [];
    foreach (explode(' ', $base) as $p) {
        if (mb_strlen($p) > 1 && !in_array($p, STOPWORDS, true)) {
            $tokens[$p] = true;   // $p es la clave: elimina repetidas
        }
    }

    $lista = array_keys($tokens);
    if (empty($lista)) return [];

    // De la palabra mas larga a la mas corta: "contrasena" aporta mas
    // que "la", y asi el admin recibe lo mas util primero.
    usort($lista, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));

    return $lista;
}

/**
 * Marca que una habilidad fue usada, para las estadísticas.
 */
function registrarUso(PDO $db, int $knowledgeId): void
{
    try {
        $db->prepare("UPDATE " . tabla('knowledge') . " SET hit_count = hit_count + 1 WHERE id = ?")
           ->execute([$knowledgeId]);
    } catch (PDOException $e) {
        error_log('knowledge hit: ' . $e->getMessage());
    }
}

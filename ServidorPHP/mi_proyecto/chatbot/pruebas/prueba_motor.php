<?php
/**
 * prueba_motor.php — Verifica que el motor de comprension funciona.
 * No necesita base de datos: simula la tabla knowledge en memoria.
 * Uso:  php prueba_motor.php
 */

require_once __DIR__ . '/../knowledge.php';

// ── Conocimiento de ejemplo (copia de schema.sql) ───────────────
$items = [
    ['id'=>1,'categoria'=>'saludo','priority'=>10,
     'keywords'=>'hola,buenas,holi,hey,saludos,buenos dias,buenas tardes,que tal',
     'examples'=>'hola|buenas|hey que tal|saludos',
     'answer'=>'Hola!'],
    ['id'=>2,'categoria'=>'agradecimiento','priority'=>10,
     'keywords'=>'gracias,muchas gracias,te agradezco,genial,perfecto,excelente',
     'examples'=>'gracias|muchas gracias|te agradezco','answer'=>'Con gusto'],
    ['id'=>3,'categoria'=>'despedida','priority'=>10,
     'keywords'=>'chao,adios,nos vemos,hasta luego,salir,bye,despedida',
     'examples'=>'chao|adios|hasta luego|nos vemos','answer'=>'Hasta pronto'],
    ['id'=>4,'categoria'=>'ayuda','priority'=>8,
     'keywords'=>'ayuda,help,que puedes hacer,que sabes,funciones,opciones,comandos',
     'examples'=>'que puedes hacer|ayuda|que sabes hacer|opciones','answer'=>'Puedo ayudarte'],
    ['id'=>5,'categoria'=>'problema','priority'=>8,
     'keywords'=>'error,problema,no funciona,falla,bug,no puedo,no me deja',
     'examples'=>'no funciona|tiene un error|no me deja|problema con','answer'=>'Dime mas'],
    ['id'=>6,'categoria'=>'contacto','priority'=>9,
     'keywords'=>'contacto,hablar con alguien,humano,agente,soporte,atencion al cliente,correo de contacto,telefono de contacto,quejarse,reclamo',
     'examples'=>'quiero hablar con una persona|contacto|soporte humano|me comunico con alguien|quiero quejarme',
     'answer'=>'soporte@acme.com'],
];

$config = [
    'umbral'        => 0.35,
    'margen_minimo' => 0.06,
];

// ── Preguntas de prueba ─────────────────────────────────────────
// [pregunta, categoria_esperada|null]
$pruebas = [
    ['hola',                                  'saludo'],
    ['Hola!',                                 'saludo'],
    ['buenas tardes',                         'saludo'],
    ['hey qe tal',                            'saludo'],   // con errores
    ['hoolaaa',                               'saludo'],   // arrastrado
    ['muchas gracias',                        'agradecimiento'],
    ['gracias!!',                             'agradecimiento'],
    ['chao',                                  'despedida'],
    ['adios',                                 'despedida'],
    ['hasta luego',                           'despedida'],
    ['que puedes hacer',                      'ayuda'],
    ['ayuda por favor',                       'ayuda'],
    ['la aplicacion no funciona',             'problema'],
    ['tengo un error',                        'problema'],
    ['no me deja entrar',                     'problema'],
    ['quiero hablar con un humano',           'contacto'],
    ['contacto',                              'contacto'],
    ['necesito el telefono de soporte',       'contacto'],
    // Errores tipograficos: el caso mas comun en la vida real
    ['ayudda',                                'ayuda'],
    ['qiero hablar con un humano',            'contacto'],
    ['no funcina',                            'problema'],
    ['ayduda porfavor',                       'ayuda'],
    // Regresion: una keyword de varias palabras NO debe activarse
    // porque coincida solo con una parte. "correo de contacto" es
    // de la habilidad "contacto", pero "quiero cambiar mi correo"
    // no es una consulta de contacto: el bot no debe saberla.
    ['quiero cambiar mi correo electronico',   null],
    ['mi telefono no hace llamadas',           null],
    ['el precio es muy alto',                  null],
    // Contacto si debe seguir funcionando
    ['quiero hablar con una persona',         'contacto'],
    ['cual es el correo de contacto',         'contacto'],
    ['quiero quejarme de un problema',        'contacto'],
    // Deben caer en fallback (el bot no lo sabe)
    ['cuanto cuesta el plan de 500gb',        null],
    ['el perro de mi vecino se llamo fido',   null],
    ['abcdefghijklmnop',                      null],
    ['qwertyuiop asdfghjkl',                  null],
];

$ok = 0; $fallos = 0;

echo str_repeat("=", 78), "\n";
echo "  PRUEBA DEL MOTOR DE COMPREHENSION\n";
echo str_repeat("=", 78), "\n\n";

printf("%-38s %-14s %-8s %s\n", 'PREGUNTA', 'ESPERADA', 'PUNTAJE', 'RESULTADO');
echo str_repeat("-", 78), "\n";

foreach ($pruebas as [$pregunta, $esperada]) {
    $resultados = [];
    foreach ($items as $it) {
        $s = puntuar($pregunta, $it);
        if ($s > 0.05) $resultados[] = ['cat'=>$it['categoria'], 'score'=>$s, 'prio'=>$it['priority']];
    }
    usort($resultados, fn($a,$b) => $b['score'] <=> $a['score']);

    $ganadora = $resultados[0] ?? null;
    $cat = $ganadora['cat'] ?? null;
    $score = $ganadora['score'] ?? 0.0;

    // Aplica la misma politica de desambiguacion que buscarRespuesta()
    $cumple = false;
    if ($esperada === null) {
        $cumple = ($score < $config['umbral']);
    } else {
        $cumple = ($cat === $esperada && $score >= $config['umbral']);
    }

    $marca = $cumple ? 'OK   ' : 'FALLA';
    $cumple ? $ok++ : $fallos++;

    printf("%-38s %-14s %-8s %s  -> %s\n",
        mb_strimwidth($pregunta, 0, 36, '…'),
        $esperada ?? '(fallback)',
        number_format($score, 3),
        $marca,
        $cat ?? '-'
    );
}

echo str_repeat("-", 78), "\n";
echo "  Aciertos: $ok    Fallos: $fallos    Total: " . count($pruebas) . "\n\n";

// ── Pruebas de las funciones de normalizacion ───────────────────
echo str_repeat("=", 78), "\n";
echo "  NORMALIZACION Y TOKENIZACION\n";
echo str_repeat("=", 78), "\n\n";

$norm = [
    ['¿Cómo recupero mi contraseña?', 'como recupero mi contrasena'],
    ['¡Buenos DÍAS!, señor.',          'buenos dias senor'],
    ['Acentuación y Ñandú',            'acentuacion y nandu'],
];

foreach ($norm as [$entra, $espera]) {
    $sale = normalizar($entra);
    $okk = ($sale === $espera);
    printf("  %-32s -> %-30s %s\n", mb_strimwidth($entra,0,30,'…'), $sale, $okk ? 'OK' : 'FALLO (esperaba: '.$espera.')');
    $okk ? $ok++ : $fallos++;
}

echo "\n  Tokens de 'quiero recuperar mi clave de la cuenta':\n";
$t = tokenizar('quiero recuperar mi clave de la cuenta');
echo '    ' . implode(' | ', $t) . "\n";
$quedoLimpio = !in_array('mi', $t) && !in_array('de', $t) && !in_array('la', $t);
echo '    Palabras vacias (mi/de/la) eliminadas: ' . ($quedoLimpio ? 'OK' : 'FALLO') . "\n";
$quedoLimpio ? $ok++ : $fallos++;
$conserva = in_array('recuperar', $t) && in_array('clave', $t) && in_array('cuenta', $t);
echo '    Palabras con significado conservadas: ' . ($conserva ? 'OK' : 'FALLO') . "\n";
$conserva ? $ok++ : $fallos++;

echo "\n  Variantes anti-tecla-pegada:\n";
// Estas son transcripciones al REPETIR una tecla, que es lo que
// variantes() debe deshacer. La transposicion de letras ("aplyacion")
// es otro caso distinto y lo resuelve similitudEdicion(), abajo.
foreach ([['hoolaaa','hola'],['vacuuunas','vacunas'],['holla','hola'],['ayudda','ayuda']] as [$mal,$bien]) {
    $v = variantes($mal);
    $okv = in_array($bien, $v, true);
    printf("    %-14s -> [%s]  %s\n", $mal, implode(', ', $v), $okv ? 'OK' : 'FALLO');
    $okv ? $ok++ : $fallos++;
}

echo "\n  Transposicion de letras (la resuelve similitudEdicion):\n";
foreach ([['aplyacion','aplicacion',0.70],['vancunacion','vacunacion',0.70]] as [$mal,$bien,$min]) {
    $d = similitudPalabra($mal, $bien);
    printf("    %-14s vs %-14s = %.3f (min %.2f) %s\n", $mal, $bien, $d, $min, $d >= $min ? 'OK' : 'FALLO');
    $d >= $min ? $ok++ : $fallos++;
}

echo "\n  Distancia de edicion (tolerancia a errores de tipeo):\n";
foreach ([['vancunacion','vacunacion',0.85],['hoola','hola',0.70],['recuperar','recuperar',1.0]] as [$a,$b,$min]) {
    $d = similitudEdicion($a, $b);
    printf("    %-14s vs %-14s = %.3f (min %.2f) %s\n", $a, $b, $d, $min, $d >= $min ? 'OK' : 'FALLO');
    $d >= $min ? $ok++ : $fallos++;
}

echo "\n  Solapamiento de trigramas:\n";
$so = solapamiento(trigramas('hola'), trigramas('hoolaaa'));
printf("    'hola' dentro de 'hoolaaa' = %.3f  %s\n", $so, $so >= 0.5 ? 'OK' : 'FALLO');
$so >= 0.5 ? $ok++ : $fallos++;

echo "\n" . str_repeat("=", 78) . "\n";
if ($fallos === 0) {
    echo "  RESULTADO: " . $ok . " pruebas superadas, 0 fallos.\n";
} else {
    echo "  RESULTADO: " . $ok . " superadas, " . $fallos . " FALLOS.\n";
}
echo str_repeat("=", 78) . "\n";

exit($fallos === 0 ? 0 : 1);

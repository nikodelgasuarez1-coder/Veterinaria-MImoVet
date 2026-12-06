<?php
/**
 * ═══════════════════════════════════════════════════════════════
 *  instalar.php — Crea las tablas del chatbot en TU base de datos
 * ═══════════════════════════════════════════════════════════════
 *
 *  Este script lee tu config.php, toma de ahí el nombre de la base y
 *  el prefijo de las tablas, y aplica el schema.sql. No tienes que
 *  editar el SQL a mano ni acordarte de cambiar nada en dos sitios.
 *
 *  ── Cómo usarlo ───────────────────────────────────────────────
 *
 *  Desde la línea de comandos (la forma recomendada):
 *
 *      php database/instalar.php
 *
 *  Si tu base de datos todavía NO existe, se crea sola. Si no tienes
 *  permiso para crearla (normal en hosting compartido), créala a mano
 *  desde phpMyAdmin y vuelve a ejecutar el script.
 *
 *  ── Opciones ──────────────────────────────────────────────────
 *
 *      --base=OTRA_BASE   Instalar en otra base sin tocar config.php
 *      --prefijo=X        Usar el prefijo X sin tocar config.php
 *      --sin-prefijo      Ignorar TABLE_PREFIX de config.php
 *      --solo-generar     No toca la base: escribe el SQL final en
 *                         database/schema_generado.sql para que lo
 *                         importes a mano desde phpMyAdmin
 *
 *  ── Ejemplo ───────────────────────────────────────────────────
 *
 *      php database/instalar.php --base=app
 *      php database/instalar.php --solo-generar --prefijo=chatbot_
 *
 *  ═══════════════════════════════════════════════════════════════
 */

// ── Configuración ───────────────────────────────────────────────
$rutaConfig = __DIR__ . '/../config.php';

if (!is_file($rutaConfig)) {
    salir('No encuentro config.php en: ' . $rutaConfig, 1);
}

// config.php devuelve un array y además define las constantes.
$rutaEsquema = __DIR__ . '/schema.sql';

if (!is_file($rutaEsquema)) {
    salir('No encuentro schema.sql en: ' . $rutaEsquema, 1);
}

// ── Argumentos ──────────────────────────────────────────────────
$opciones = ['base' => null, 'prefijo' => null, 'generar' => false];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--solo-generar') {
        $opciones['generar'] = true;
    } elseif ($arg === '--sin-prefijo') {
        $opciones['prefijo'] = '';
    } elseif (strpos($arg, '--prefijo=') === 0) {
        $opciones['prefijo'] = substr($arg, 10);
    } elseif (strpos($arg, '--base=') === 0) {
        $opciones['base'] = substr($arg, 7);
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php database/instalar.php [--base=MI_BASE] [--sin-prefijo] [--solo-generar]\n";
        exit(0);
    } else {
        salir('Opción desconocida: ' . $arg, 1);
    }
}

// ── Cargar config.php (define DB_* y TABLE_PREFIX) ──────────────
require_once $rutaConfig;

if (!defined('DB_NAME')) {
    salir('config.php no define DB_NAME. Revisa el archivo.', 1);
}

$base   = $opciones['base'] !== null ? $opciones['base'] : DB_NAME;
$prefijo = $opciones['prefijo'] !== null ? $opciones['prefijo'] : TABLE_PREFIX;

$tablas = ['knowledge', 'learning_queue', 'sessions', 'conversations'];

echo "\n";
echo "  Instalador del chatbot\n";
echo "  ─────────────────────────────────────────────\n";
echo "  Base de datos : " . $base . "\n";
echo "  Prefijo      : " . ($prefijo === '' ? '(ninguno)' : $prefijo) . "\n";
echo "  Tablas       : " . implode(', ', array_map(function ($t) use ($prefijo) {
    return $prefijo . $t;
}, $tablas)) . "\n";
echo "\n";

// ── Modo "--solo-generar": solo produce el SQL final ────────────
$sql = aplicarPrefijo(file_get_contents($rutaEsquema), $prefijo, $tablas);

if ($opciones['generar']) {
    $destino = __DIR__ . '/schema_generado.sql';

    $cabecera = "-- Generado por instalar.php el " . date('Y-m-d H:i') . "\n"
              . "-- Base: " . $base . "\n"
              . "-- Prefijo: " . ($prefijo === '' ? '(ninguno)' : $prefijo) . "\n"
              . "--\n"
              . "-- Para importarlo desde phpMyAdmin: selecciona la base '" . $base . "'\n"
              . "-- y luego Importar / Import SQL.\n"
              . "-- Desde la linea de comandos tambien funciona directo:\n"
              . "--     mysql -u root < schema_generado.sql\n\n"
              . "USE `" . str_replace('`', '', $base) . "`;\n\n";

    if (file_put_contents($destino, $cabecera . $sql) === false) {
        salir('No pude escribir ' . $destino, 1);
    }

    echo "  ✓ SQL escrito en: database/schema_generado.sql\n";
    echo "  No se ha tocado ninguna base de datos.\n\n";
    exit(0);
}

// ── Conexión (sin base de datos, por si hay que crearla) ────────
$dsn = 'mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET;

try {
    $db = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    salir('No pude conectarme al servidor MySQL: ' . $e->getMessage()
        . "\n  Revisa DB_HOST, DB_USER y DB_PASS en config.php.", 1);
}

// ── Crear la base si no existe ───────────────────────────────────
$existe = $db->query("SHOW DATABASES LIKE " . $db->quote($base))->fetchColumn();

if ($existe) {
    echo "  ✓ La base '" . $base . "' ya existe.\n";
} else {
    try {
        $db->exec("CREATE DATABASE `" . str_replace('`', '', $base) . "`"
                . " DEFAULT CHARACTER SET " . DB_CHARSET
                . " DEFAULT COLLATE " . DB_CHARSET . "_unicode_ci");
        echo "  ✓ Base '" . $base . "' creada.\n";
    } catch (PDOException $e) {
        salir("La base '" . $base . "' no existe y no puedo crearla.\n"
            . "  " . $e->getMessage()
            . "\n  Créala a mano desde phpMyAdmin y vuelve a ejecutar esto.", 1);
    }
}

// ── Cambiar a la base de trabajo ─────────────────────────────────
$db->exec("USE `" . str_replace('`', '', $base) . "`");
echo "  ✓ Usando la base '" . $base . "'.\n\n";

// ── Aviso de choque de nombres ───────────────────────────────────
$existentes = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

$golpes = array_intersect(array_map(function ($t) use ($prefijo) {
    return $prefijo . $t;
}, $tablas), $existentes);

if ($golpes && $prefijo === '') {
    echo "  ⚠ ALERTA: tu base YA tiene tablas con estos nombres:\n";
    foreach ($golpes as $g) {
        echo "      · " . $g . "\n";
    }
    echo "\n    CREATE TABLE IF NOT EXISTS las ha saltado sin avisar, así que el\n";
    echo "    chatbot usará esas tablas y fallará al no encontrar sus columnas.\n";
    echo "    Solución: pon un prefijo en config.php\n";
    echo "              define('TABLE_PREFIX', 'chatbot_');\n";
    echo "    y vuelve a ejecutar este script.\n\n";
}

// ── Aplicar el esquema ──────────────────────────────────────────
$sentencias = dividirSentencias($sql);
$hechas = 0;
$fallidas = 0;

foreach ($sentencias as $sentencia) {
    try {
        $db->exec($sentencia);
        $hechas++;
    } catch (PDOException $e) {
        $fallidas++;
        $corta = substr(preg_replace('/\s+/', ' ', $sentencia), 0, 90);
        echo "  ✗ Falló: " . $corta . "...\n";
        echo "    " . $e->getMessage() . "\n";
    }
}

echo "\n  ─────────────────────────────────────────────\n";
echo "  " . $hechas . " sentencias aplicadas";
if ($fallidas > 0) {
    echo ", " . $fallidas . " con errores";
}
echo "\n";

if ($fallidas > 0) {
    echo "\n  Revisa los errores de arriba antes de seguir.\n\n";
    exit(1);
}

// ── Resumen ─────────────────────────────────────────────────────
echo "\n  Tablas creadas:\n";

foreach ($tablas as $t) {
    $nombre = $prefijo . $t;
    $existe = $db->query("SHOW TABLES LIKE " . $db->quote($nombre))->fetchColumn();
    $cuenta = $existe
        ? $db->query("SELECT COUNT(*) FROM `" . $nombre . "`")->fetchColumn()
        : null;

    echo "    " . str_pad($nombre, 26)
       . ($existe ? "✓ " . $cuenta . " filas" : "✗ no se creó") . "\n";
}

$sabidas = $db->query("SELECT COUNT(*) FROM `" . $prefijo . "knowledge` WHERE is_active = 1")
                ->fetchColumn();

echo "\n  El bot ya sabe " . $sabidas . " cosas de entrada.\n";
echo "  Puedes enseñarle más desde admin.php.\n\n";

// ── Utilidades ──────────────────────────────────────────────────

/**
 * Pone el prefijo delante de las 4 tablas del esquema.
 *
 * Solo toca los sitios donde una tabla aparece de verdad (detrás de
 * CREATE TABLE, INSERT INTO...). No toca nombres de columnas ni el
 * texto de dentro de comillas.
 */
function aplicarPrefijo($sql, $prefijo, $tablas)
{
    if ($prefijo === '') {
        return $sql;
    }

    $alternativa = implode('|', array_map('preg_quote', $tablas));

    return preg_replace(
        '/\b(CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|INSERT\s+INTO|UPDATE|FROM|JOIN)\s+('
            . $alternativa . ')\b/i',
        '$1 ' . $prefijo . '$2',
        $sql
    );
}

/**
 * Parte el SQL en sentencias, respetando comillas y comentarios, para
 * poder contarlas y avisar de cuál falla.
 */
function dividirSentencias($sql)
{
    // Nos quedamos solo con el SQL: fuera comentarios.
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);

    $sentencias = [];
    $actual = '';
    $largo = strlen($sql);
    $comilla = null;

    for ($i = 0; $i < $largo; $i++) {
        $c = $sql[$i];

        if ($comilla !== null) {
            $actual .= $c;
            // "" dentro de una cadena significa una comilla literal.
            if ($c === '\\' && $i + 1 < $largo) {
                $actual .= $sql[++$i];
            } elseif ($c === $comilla) {
                $comilla = null;
            }
            continue;
        }

        if ($c === "'" || $c === '"' || $c === '`') {
            $comilla = $c;
            $actual .= $c;
            continue;
        }

        if ($c === ';') {
            if (trim($actual) !== '') {
                $sentencias[] = trim($actual);
            }
            $actual = '';
            continue;
        }

        $actual .= $c;
    }

    if (trim($actual) !== '') {
        $sentencias[] = trim($actual);
    }

    return $sentencias;
}

function salir($mensaje, $codigo = 0)
{
    echo "\n  ✗ " . $mensaje . "\n\n";
    exit($codigo);
}

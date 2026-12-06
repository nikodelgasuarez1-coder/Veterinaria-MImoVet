<?php
/**
 * auditar_sql.php — Comprueba que cada consulta de admin.php,
 * chatbot.php y knowledge.php existe de verdad en el esquema.
 *
 * Si luego cambias el schema.sql, vuelve a ejecutarlo: avisa de
 * cualquier consulta que se haya quedado sin la columna que
 * necesita.
 *
 * Ejecutalo desde dentro de la carpeta pruebas/:
 *     cd pruebas
 *     C:\xampp\php\php.exe auditar_sql.php
 */

$config = require __DIR__ . '/../config.php';

$db = new PDO(
    'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
    DB_USER,
    DB_PASS,
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$linea = str_repeat('=', 70);
$ok    = 0;
$mal   = 0;

function comprobar(string $etiqueta, bool $cumple, string $detalle = ''): void
{
    global $ok, $mal;

    if ($cumple) {
        $ok++;
        echo '  OK     ' . $etiqueta . "\n";
    } else {
        $mal++;
        echo '  FALLA  ' . $etiqueta;
        echo $detalle !== '' ? '  ->  ' . $detalle : "\n";
    }
}

// ── 1. Esquema real ────────────────────────────────────────────
echo "\nESQUEMA REAL\n" . $linea . "\n";

$columnas = [];
foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabla) {
    $columnas[$tabla] = $db->query("SHOW COLUMNS FROM `$tabla`")
                         ->fetchAll(PDO::FETCH_COLUMN);
    echo '  ' . str_pad($tabla, 16) . implode(', ', $columnas[$tabla]) . "\n";
}

// ── 2. Tablas que menciona cada archivo PHP ───────────────────
echo "\n" . $linea . "\n";
echo "  TABLAS QUE USA CADA ARCHIVO\n";
echo $linea . "\n";

$archivos = ['chatbot.php', 'knowledge.php', 'admin.php'];

foreach ($archivos as $archivo) {
    echo "\n$archivo:\n";

    $src = file_get_contents(__DIR__ . '/../' . $archivo);

    // El "UPDATE" de "ON DUPLICATE KEY UPDATE" va seguido del nombre
    // de una columna, no de una tabla, asi que se descarta antes de
    // buscar nombres de tabla.
    $src = preg_replace('/ON\s+DUPLICATE\s+KEY\s+UPDATE.*/is', '', $src);

    // El codigo escribe las tablas como  FROM " . tabla('knowledge') . "
    // Para esta comprobacion nos interesa el nombre logico, asi que
    // deshacemos la concatenacion y dejamos  FROM knowledge.
    // Sin esto, el patron de abajo no encontraria ninguna tabla y este
    // script pasaria sin comprobar nada.
    $src = preg_replace('/"\s*\.\s*tabla\(\s*\'(\w+)\'\s*\)\s*\.\s*"/', '$1', $src);
    $src = preg_replace("/tabla\('(\w+)'\)/", '$1', $src);

    preg_match_all('/(?:FROM|JOIN|INTO|UPDATE)\s+`?(\w+)`?/i', $src, $m);

    foreach (array_unique($m[1]) as $nombre) {
        comprobar(
            'tabla ' . $nombre,
            isset($columnas[tabla($nombre)]),
            'no existe en la base de datos'
        );
    }
}

// ── 3. Columnas concretas que el codigo necesita ──────────────
echo "\n" . $linea . "\n";
echo "  COLUMNAS QUE USA EL CODIGO\n";
echo $linea . "\n";

$necesarias = [
    'conversations'  => ['session_id', 'user_id', 'role', 'message', 'source',
                         'knowledge_id', 'confidence', 'latency_ms'],
    'learning_queue' => ['session_id', 'user_id', 'question', 'occurrences',
                         'best_score', 'suggested_kw', 'status', 'resolved_into'],
    'knowledge'      => ['id', 'categoria', 'keywords', 'examples', 'answer',
                         'aliases', 'priority', 'is_active', 'hit_count'],
    'sessions'       => ['session_id', 'user_id', 'platform', 'message_count',
                         'last_seen_at'],
];

foreach ($necesarias as $nombre => $cols) {
    foreach ($cols as $col) {
        comprobar(
            $nombre . '.' . $col,
            in_array($col, $columnas[tabla($nombre)] ?? [], true),
            'no existe'
        );
    }
}

// ── 4. Cada consulta, ejecutada de verdad ─────────────────────
echo "\n" . $linea . "\n";
echo "  CONSULTAS DE ADMIN Y CHATBOT\n";
echo $linea . "\n";

$consultas = [
    'total habilidades'  => "SELECT COUNT(*) FROM " . tabla('knowledge') . " WHERE is_active=1",
    'pendientes'        => "SELECT COUNT(*) FROM " . tabla('learning_queue') . " WHERE status='pendiente'",
    'mensajes'          => "SELECT COUNT(*) FROM " . tabla('conversations') . "",
    'usuarios'          => "SELECT COUNT(DISTINCT session_id) FROM " . tabla('sessions') . "",
    'por fuente'        => "SELECT source, COUNT(*) n FROM " . tabla('conversations') . " GROUP BY source",
    'top categorias'    => "SELECT k.categoria, COUNT(*) n, AVG(c.confidence) prom
                             FROM " . tabla('conversations') . " c
                             JOIN " . tabla('knowledge') . " k ON k.id = c.knowledge_id
                            WHERE c.knowledge_id IS NOT NULL
                            GROUP BY k.categoria ORDER BY n DESC LIMIT 8",
    'sin respuesta'     => "SELECT question, COUNT(*) n FROM " . tabla('learning_queue') . "
                            GROUP BY question ORDER BY n DESC LIMIT 10",
    'lista habilidades' => "SELECT * FROM " . tabla('knowledge') . " ORDER BY categoria, priority DESC, id",
    'cola pendientes'   => "SELECT * FROM " . tabla('learning_queue') . " WHERE status='pendiente'
                            ORDER BY occurrences DESC, id DESC",
    'categorias'        => "SELECT DISTINCT categoria FROM " . tabla('knowledge') . " ORDER BY categoria",
    'exportar'          => "SELECT * FROM " . tabla('knowledge') . " ORDER BY categoria, id",
    'buscar'            => "SELECT id, categoria, keywords, examples, answer, priority
                              FROM " . tabla('knowledge') . " WHERE is_active = 1
                             ORDER BY priority DESC, id ASC",
    'contexto llm'      => "SELECT role, message FROM " . tabla('conversations') . "
                             WHERE session_id = ? ORDER BY id DESC LIMIT 6",
    'contar uso'        => "UPDATE " . tabla('knowledge') . " SET hit_count = hit_count + 1 WHERE id = ?",
    'insertar log'      => "INSERT INTO " . tabla('conversations') . "
                              (session_id, user_id, role, message, source,
                               knowledge_id, confidence, latency_ms)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
    'tocar sesion'      => "INSERT INTO " . tabla('sessions') . " (session_id, user_id, platform, message_count)
                             VALUES (?, ?, ?, 1)
                             ON DUPLICATE KEY UPDATE
                                message_count = message_count + 1,
                                last_seen_at  = CURRENT_TIMESTAMP,
                                user_id       = COALESCE(VALUES(user_id), user_id)",
];

foreach ($consultas as $nombre => $sql) {
    try {
        // Las consultas con "?" necesitan prepare(); query() las
        // ejecuta sin parametros y falla por el signo de interrogacion.
        if (strpos($sql, '?') !== false) {
            $db->prepare($sql);
        } else {
            $db->query($sql);
        }
        comprobar($nombre, true);
    } catch (PDOException $e) {
        comprobar($nombre, false, $e->getMessage());
    }
}

// ── 5. Resultado ──────────────────────────────────────────────
echo "\n" . $linea . "\n";
if ($mal === 0) {
    echo "  RESULTADO: $ok comprobaciones OK, 0 fallos.\n";
} else {
    echo "  RESULTADO: $ok OK, $mal FALLOS.\n";
}
echo $linea . "\n";

exit($mal === 0 ? 0 : 1);

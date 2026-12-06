<?php
/**
 * ═══════════════════════════════════════════════════════════════
 *  chatbot.php — Endpoint principal
 * ═══════════════════════════════════════════════════════════════
 *
 *  USO:
 *      POST  /chatbot.php
 *      body:  mensaje      = "mi pregunta"
 *             session_id   = "abc123"        (opcional, se genera)
 *             user_id      = "usuario-42"    (opcional)
 *             platform     = "android"       (opcional)
 *
 *  RESPUESTA:
 *      {
 *        "ok": true,
 *        "reply": "…",
 *        "source": "knowledge" | "llm" | "fallback",
 *        "confidence": 0.82,
 *        "learning": true|false,
 *        "session_id": "abc123"
 *      }
 * ═══════════════════════════════════════════════════════════════
 */

// config.php devuelve el array de configuracion, por eso se asigna.
$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/knowledge.php';

// ── Cabeceras ───────────────────────────────────────────────────
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Permitir preflight de CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$inicio = microtime(true);

// ── Conexión ────────────────────────────────────────────────────
try {
    $db = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    responder([
        'ok'      => false,
        'reply'   => $config['error_servidor'],
        'source'  => 'error',
    ], 500);
}

// ── Entrada ─────────────────────────────────────────────────────
$raw      = file_get_contents('php://input');
$jsonBody = json_decode($raw, true);

$mensaje   = $jsonBody['mensaje']     ?? $_POST['mensaje']     ?? ($_GET['mensaje'] ?? '');
$sessionId = $jsonBody['session_id']  ?? $_POST['session_id']  ?? bin2hex(random_bytes(8));
$userId    = $jsonBody['user_id']     ?? $_POST['user_id']     ?? null;
$platform  = $jsonBody['platform']    ?? $_POST['platform']    ?? 'web';

$mensaje = trim((string) $mensaje);

if ($mensaje === '') {
    responder([
        'ok'      => false,
        'reply'   => 'Escribe un mensaje para continuar.',
        'source'  => 'validation',
    ], 400);
}

if (mb_strlen($mensaje) > 2000) {
    $mensaje = mb_substr($mensaje, 0, 2000);
}

// ── Guardar mensaje del usuario ─────────────────────────────────
if ($config['guardar_historial']) {
    guardarMensaje($db, $sessionId, $userId, 'user', $mensaje, null, null, null);
}
tocarSesion($db, $sessionId, $userId, $platform);

// ── 1. Buscar en la base de conocimiento ───────────────────────
$match = buscarRespuesta($db, $mensaje, $config);

$source      = 'fallback';
$respuesta   = $config['respuesta_fallback'];
$knowledgeId = null;
$confianza   = $match['confianza'];

// ── 2. Si hubo coincidencia, responder con ella ─────────────────
// OJO: esto va ANTES de registrar el aprendizaje. Si se invirtiera,
// el bot anotaria como "no lo se" hasta las preguntas que si
// resolvió, y la cola de aprendizaje se llenaria de basura.
if ($match['encontrado']) {
    $source      = 'knowledge';
    $respuesta   = $match['respuesta'];
    $knowledgeId = $match['knowledge_id'];
    registrarUso($db, $knowledgeId);
}

// ── 3. Si no, probar con el modelo de IA externo ───────────────
if ($source === 'fallback' && !empty($config['llm']['enabled'])) {
    $llm = consultarLLM($db, $config, $mensaje, $sessionId, $userId);

    if ($llm['ok']) {
        $source    = 'llm';
        $respuesta = $llm['reply'];
        $confianza = 0.75; // confianza media: lo genero un modelo, no la BD
    }
}

// ── 4. Si de verdad no sabe, anotarlo para aprenderlo ───────────
$aprendiendo = false;
if ($source === 'fallback' && $config['registrar_fallos']) {
    registrarAprendizaje($db, $mensaje, $sessionId, $userId, $confianza);
    $aprendiendo = true;
}

// ── 5. Guardar respuesta del bot ────────────────────────────────
$latencia = (int) round((microtime(true) - $inicio) * 1000);

if ($config['guardar_historial']) {
    guardarMensaje($db, $sessionId, $userId, 'bot', $respuesta, $source, $knowledgeId, $latencia, $confianza);
}

responder([
    'ok'          => true,
    'reply'       => $respuesta,
    'source'      => $source,
    'confidence'  => round($confianza, 4),
    'category'    => $match['categoria'],
    'learning'    => $aprendiendo,
    'session_id'  => $sessionId,
    'latency_ms'  => $latencia,
]);


// ═══════════════════════════════════════════════════════════════
//  FUNCIONES DE SOPORTE
// ═══════════════════════════════════════════════════════════════

/**
 * Consulta al modelo de lenguaje externo.
 */
function consultarLLM(PDO $db, array $config, string $mensaje, string $sessionId, ?string $userId): array
{
    $cfg = $config['llm'];

    // Construir historial breve para que tenga contexto
    $historial = [];
    if ($config['max_contexto_llm'] > 0) {
        try {
            $stmt = $db->prepare(
                "SELECT role, message FROM " . tabla('conversations') . "
                 WHERE session_id = ?
                 ORDER BY id DESC
                 LIMIT ?"
            );
            $stmt->execute([$sessionId, $config['max_contexto_llm']]);
            $filas = array_reverse($stmt->fetchAll());

            foreach ($filas as $f) {
                $historial[] = [
                    'role'    => $f['role'] === 'bot' ? 'assistant' : 'user',
                    'content' => $f['message'],
                ];
            }
        } catch (PDOException $e) {
            error_log('historial LLM: ' . $e->getMessage());
        }
    }

    array_unshift($historial, [
        'role'    => 'system',
        'content' => $cfg['system_prompt'],
    ]);

    $cuerpo = [
        'model'       => $cfg['model'],
        'messages'    => $historial,
        'max_tokens'  => $cfg['max_tokens'],
        'temperature'=> $cfg['temperature'],
    ];

    // Headers según proveedor
    switch ($cfg['provider']) {
        case 'anthropic':
            $url     = $cfg['endpoint'] ?: 'https://api.anthropic.com/v1/messages';
            $headers = [
                'x-api-key: ' . $cfg['api_key'],
                'anthropic-version: 2023-06-01',
                'content-type: application/json',
            ];
            // Anthropic usa un formato de system distinto
            $sistema = array_shift($historial);
            $cuerpo  = [
                'model'      => $cfg['model'],
                'system'     => $sistema['content'],
                'messages'   => array_values(array_filter($historial, fn($m) => $m['role'] !== 'system')),
                'max_tokens' => $cfg['max_tokens'],
            ];
            break;

        case 'ollama':
            $url     = $cfg['endpoint'] ?: 'http://localhost:11434/api/chat';
            $headers = ['content-type: application/json'];
            break;

        default: // openai
            $url     = $cfg['endpoint'] ?: 'https://api.openai.com/v1/chat/completions';
            $headers = [
                'Authorization: Bearer ' . $cfg['api_key'],
                'content-type: application/json',
            ];
    }

    // ── Petición HTTP ──────────────────────────────────────────
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($cuerpo),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => $cfg['timeout'],
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);

    $respuesta = curl_exec($ch);
    $error     = curl_error($ch);
    $codigo    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error || $respuesta === false) {
        error_log("LLM error: $error");
        return ['ok' => false];
    }

    $decodificado = json_decode($respuesta, true);

    // Extraer el texto según el proveedor
    $texto = null;
    if (isset($decodificado['choices'][0]['message']['content'])) {
        $texto = $decodificado['choices'][0]['message']['content'];
    } elseif (isset($decodificado['content'][0]['text'])) {           // Anthropic
        $texto = $decodificado['content'][0]['text'];
    } elseif (isset($decodificado['message']['content'])) {            // Ollama
        $texto = $decodificado['message']['content'];
    } elseif (isset($decodificado['error']['message'])) {
        error_log('LLM API error: ' . $decodificado['error']['message']);
        return ['ok' => false];
    }

    if (!$texto || trim($texto) === '') {
        return ['ok' => false];
    }

    return ['ok' => true, 'reply' => trim($texto)];
}

/**
 * Inserta un mensaje en el historial.
 */
function guardarMensaje(PDO $db, string $sessionId, ?string $userId, string $rol, string $mensaje,
                        ?string $source, ?int $knowledgeId, ?int $latencia, ?float $confianza = null): void
{
    try {
        $stmt = $db->prepare(
            "INSERT INTO " . tabla('conversations') . "
                (session_id, user_id, role, message, source, knowledge_id, confidence, latency_ms)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            mb_substr($sessionId, 0, 64),
            $userId ? mb_substr($userId, 0, 64) : null,
            $rol,
            mb_substr($mensaje, 0, 5000),
            ($source ?? ($rol === 'user' ? 'user' : 'unknown')),
            $knowledgeId,
            $confianza,
            $latencia,
        ]);
    } catch (PDOException $e) {
        error_log('conversations: ' . $e->getMessage());
    }
}

/**
 * Crea o actualiza la sesion del usuario.
 */
function tocarSesion(PDO $db, string $sessionId, ?string $userId, string $platform): void
{
    try {
        $stmt = $db->prepare(
            "INSERT INTO " . tabla('sessions') . " (session_id, user_id, platform, message_count)
             VALUES (?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE
                message_count = message_count + 1,
                last_seen_at  = CURRENT_TIMESTAMP,
                user_id       = COALESCE(VALUES(user_id), user_id)"
        );
        $stmt->execute([mb_substr($sessionId, 0, 64), $userId, mb_substr($platform, 0, 30)]);
    } catch (PDOException $e) {
        error_log('sessions: ' . $e->getMessage());
    }
}

/**
 * Envía la respuesta JSON y termina.
 */
function responder(array $data, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

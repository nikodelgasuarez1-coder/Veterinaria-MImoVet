<?php
/**
 * ═══════════════════════════════════════════════════════════════
 *  config.php — Configuración del chatbot
 * ═══════════════════════════════════════════════════════════════
 *
 *  Copia este archivo y ajusta los valores. Es el único archivo
 *  que necesitas tocar para adaptar el bot a tu aplicación.
 */

// API key de OpenRouter: variable de entorno o archivo fuera de htdocs.
$openRouterKey = getenv('OPENROUTER_API_KEY') ?: '';
$openRouterSecretFile = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'mimovet_openrouter.php';
if ($openRouterKey === '' && is_file($openRouterSecretFile)) {
    $openRouterSecret = require $openRouterSecretFile;
    $openRouterKey = is_array($openRouterSecret) ? (string)($openRouterSecret['api_key'] ?? '') : '';
}
// ── Base de datos ───────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'app');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// ── Prefijo de las tablas ───────────────────────────────────────
// IMPORTANTE si vas a instalarlo DENTRO de una base de datos que ya
// tienes (por ejemplo una que se llama "app" y ya tiene sus tablas).
//
// El chatbot usa 4 tablas: knowledge, learning_queue, sessions y
// conversations. Esos nombres son muy genericos y es facil que choquen
// con los tuyos. Poner un prefijo las convierte en:
//     chatbot_knowledge, chatbot_learning_queue,
//     chatbot_sessions, chatbot_conversations
//
// Si las dejas vacias, las tablas se llaman justo como estan arriba
// (que es lo correcto si el chatbot tiene su propia base de datos).
//
// Recuerda: lo que pongas aqui DEBE coincidir con el prefijo del
// schema.sql que importes.
define('TABLE_PREFIX', 'chatbot_');

/**
 * Devuelve el nombre real de una tabla, con el prefijo puesto.
 *
 *   tabla('knowledge')  ->  'chatbot_knowledge'   (con prefijo 'chatbot_')
 *   tabla('knowledge')  ->  'knowledge'           (sin prefijo)
 *
 * Todo el codigo llama a esta funcion en vez de escribir el nombre a
 * mano, por eso cambiar el prefijo aqui lo cambia todo de una vez.
 */
if (!function_exists('tabla')) {
    function tabla($nombre)
    {
        return TABLE_PREFIX . $nombre;
    }
}

// ── Panel de administracion (admin.php) ─────────────────────────
define('ADMIN_PASSWORD', 'admin123');   // ← cambia esto antes de publicar

// ── Motor de conocimiento ───────────────────────────────────────
return [
    // ── Umbral de confianza (0.0 a 1.0) ──────────────────────────
    // Por debajo de este valor el bot NO responde con la base de
    // conocimiento: usa el LLM o cae en la cola de aprendizaje.
    //   0.35 = permisivo (recomendado para empezar)
    //   0.55 = estricto (solo coincidencias claras)
    'umbral'          => 0.35,

    // ── Puntuación mínima entre dos Dye scores ───────────────────
    // Evita responder "algo" cuando la pregunta es ambigua.
    'margen_minimo'   => 0.06,

    // ──IA externa (opcional) ────────────────────────────────────
    // Deja enabled = false para funcionar 100% local y sin costo.
    // Al activarlo, el bot usa el LLM cuando la base de conocimiento
    // no alcanza el umbral, y le enseña lo nuevo que aprende.
        // IA externa: OpenRouter con modelos gratuitos
    'llm' => [
        'enabled'   => ($openRouterKey !== ''),
        'provider'  => 'openai',
        'api_key'   => $openRouterKey,
        'model'     => 'openrouter/free',
        'endpoint'  => 'https://openrouter.ai/api/v1/chat/completions',
        'timeout'   => 30,
        'max_tokens'=> 400,
        'temperature' => 0.3,

        'system_prompt' =>
    "Eres el asistente virtual de MimoVet. " .
    "Responde siempre a la pregunta concreta del usuario. " .
    "Si pregunta qué es algo, explícalo directamente con información útil. " .
    "Puedes responder preguntas generales, además de dudas sobre mascotas, " .
    "citas, servicios y el funcionamiento de la aplicación. " .
    "No repitas el saludo inicial en cada respuesta. " .
    "No respondas con un saludo genérico cuando te hagan una pregunta específica. " .
    "Responde en español, de forma clara y breve. " .
    "Atiende preguntas sobre perros, gatos, hámsteres y otras mascotas. " .
    "Si preguntan por una especie, responde sobre esa especie y no cambies el tema. " .
    "Para animales exóticos, no inventes datos de dieta o tratamiento; si no tienes certeza, dilo y recomienda un veterinario de exóticos. " .
    "No inventes horarios, precios ni datos de la veterinaria. " .
    "No sustituyas el diagnóstico de un veterinario. " .
    "Ante síntomas graves, recomienda atención veterinaria presencial."
    ],

    // ── Comportamiento ───────────────────────────────────────────
    'guardar_historial'    => true,   // registrar cada mensaje
    'registrar_fallos'     => true,   // apilar preguntas no respondidas
    'max_contexto_llm'     => 6,      // mensajes previos que ve el LLM

    // ── Mensajes del bot ─────────────────────────────────────────
    'saludo_inicial' =>
        "Hola, soy el asistente de MimoVet. ¿En qué puedo orientarte?",
    'respuesta_fallback' =>
        "Aún no tengo una respuesta confirmada para eso. Puedo orientar sobre la app y cuidados generales para perros y gatos, pero no doy diagnósticos ni dosis. La pregunta quedó anotada para revisión.",
    'error_servidor' =>
        "Ocurrió un problema técnico. Intenta de nuevo en un momento.",
    // ── Branding (el widget toma estos valores) ──────────────────
    'branding' => [
        'nombre'    => 'MimoVet',
        'bienvenida'=> 'Hola, ¿qué necesitas saber sobre tu mascota?',
        'color'     => '#176B62',
        'emoji'     => ''
    ],
];

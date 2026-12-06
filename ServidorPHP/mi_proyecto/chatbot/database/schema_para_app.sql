-- Generado por instalar.php el 2026-09-30 18:54
-- Base: app
-- Prefijo: chatbot_
--
-- Para importarlo desde phpMyAdmin: selecciona la base 'app'
-- y luego Importar / Import SQL.
-- Desde la linea de comandos tambien funciona directo:
--     mysql -u root < schema_generado.sql

USE `app`;

-- ═══════════════════════════════════════════════════════════════
--  CHATBOT DE SOPORTE CON IA — ESQUEMA DE BASE DE DATOS
--  Genérico. No depende de ningún dominio (no es de veterinaria).
--  Funciona en MySQL 5.7+ / MariaDB 10.2+
-- ═══════════════════════════════════════════════════════════════

-- Este archivo NO crea ni selecciona base de datos a proposito.
-- Se importa en la base que tu elijas: en phpMyAdmin, selecciona antes
-- tu base en la lista de la izquierda. En la linea de comandos:
--     mysql -u root -e "source schema.sql" MI_BASE
--
-- Las tablas se llaman: knowledge, learning_queue, sessions, conversations
--
-- Si tu base ya tiene tablas con esos nombres (son muy genericos) y
-- quieres evitar el choque, ponles un prefijo: renombra las 4 tablas
-- de este archivo y pon el MISMO prefijo en config.php:
--     define('TABLE_PREFIX', 'chatbot_');
-- O usa database/instalar.php, que hace todo esto solo.

-- ───────────────────────────────────────────────────────────────
--  Base de conocimiento: TODO lo que el bot sabe.
--  Cada fila es una "habilidad". Al añadir filas, el bot aprende.
-- ───────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS chatbot_knowledge (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    categoria       VARCHAR(60)  NOT NULL DEFAULT 'general',
    -- Palabras clave separadas por coma. Son el ancla del matching.
    keywords        VARCHAR(500) NOT NULL,
    -- Preguntas de ejemplo, separadas por "|". Alimentan la similitud.
    examples        TEXT         NULL,
    -- Respuesta que devuelve el bot (admite saltos de línea).
    answer          TEXT         NOT NULL,
    -- Variaciones / sinónimos alternativos para la misma intención.
    aliases         VARCHAR(500) NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    priority        INT          NOT NULL DEFAULT 0,
    hit_count       INT          NOT NULL DEFAULT 0,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_active_priority (is_active, priority DESC),
    INDEX idx_categoria (categoria)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- ───────────────────────────────────────────────────────────────
--  Historial de conversaciones (opcional pero recomendado).
-- ───────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS chatbot_conversations (
    id              BIGINT AUTO_INCREMENT PRIMARY KEY,
    session_id      VARCHAR(64)  NOT NULL,
    user_id         VARCHAR(64)  NULL,
    role            ENUM('user','bot') NOT NULL,
    message         TEXT         NOT NULL,
    -- 'knowledge' | 'llm' | 'fallback' | 'unanswered'
    source          VARCHAR(20)  NOT NULL DEFAULT 'knowledge',
    -- Id de knowledge que se usó (NULL si fue fallback o LLM)
    knowledge_id    INT          NULL,
    confidence      DECIMAL(5,4) NULL,
    -- Segundos que tardó en generarse
    latency_ms      INT          NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_session (session_id),
    INDEX idx_user (user_id),
    INDEX idx_source (source),
    INDEX idx_created (created_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- ───────────────────────────────────────────────────────────────
--  Preguntas que el bot NO supo responder.
--  Esta tabla es el motor del aprendizaje: aquí llega lo nuevo.
-- ───────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS chatbot_learning_queue (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    session_id      VARCHAR(64)  NULL,
    user_id         VARCHAR(64)  NULL,
    question        VARCHAR(500) NOT NULL,
    occurrences     INT          NOT NULL DEFAULT 1,
    best_score      DECIMAL(5,4) NULL,
    suggested_kw    VARCHAR(500) NULL,
    status          ENUM('pendiente','resuelto','descartado')
                    NOT NULL DEFAULT 'pendiente',
    resolved_into   INT          NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_status (status),
    -- Evita duplicar la misma pregunta sin resolver
    UNIQUE KEY uq_pendiente (question(190))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- ───────────────────────────────────────────────────────────────
--  Sesiones (para saber si el usuario es nuevo o recurrente).
-- ───────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS chatbot_sessions (
    id              BIGINT AUTO_INCREMENT PRIMARY KEY,
    session_id      VARCHAR(64) NOT NULL UNIQUE,
    user_id         VARCHAR(64) NULL,
    platform        VARCHAR(30) NOT NULL DEFAULT 'web',
    message_count   INT NOT NULL DEFAULT 0,
    metadata        TEXT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;


-- ═══════════════════════════════════════════════════════════════
--  CONOCIMIENTO INICIAL DE EJEMPLO
--  Sustituye o borra esto según tu dominio.
--  Esto es lo que hace que funcione apenas lo instales.
-- ═══════════════════════════════════════════════════════════════

INSERT INTO chatbot_knowledge (categoria, keywords, examples, answer, aliases, priority) VALUES
('saludo',
 'hola,buenas,holi,hey,saludos,buenos dias,buenas tardes,que tal',
 'hola|buenas|hey que tal|saludos',
 '¡Hola! 👋 Soy tu asistente. Estoy para ayudarte.\n\nPuedes preguntarme lo que necesites sobre el servicio. Escribe tu duda y haré lo posible por resolverla.',
 'iniciar sesion|buenos', 10),

('agradecimiento',
 'gracias,muchas gracias,te agradezco,genial,perfecto,excelente',
 'gracias|muchas gracias|te agradezco',
 '¡Con gusto! 😊 Para eso estoy. Si tienes otra duda, aquí sigo.',
 'agradecido|thanks', 10),

('despedida',
 'chao,adios,nos vemos,hasta luego,salir,bye,despedida',
 'chao|adios|hasta luego|nos vemos',
 '¡Hasta pronto! 👋 Que tengas un excelente día. Aquí estaré cuando regreses.',
 'bye|nos vemos', 10),

('ayuda',
 'ayuda,help,que puedes hacer,que sabes,funciones,opciones,comandos',
 'que puedes hacer|ayuda|que sabes hacer|opciones',
 'Puedo ayudarte con varias cosas:\n\n• Responder preguntas frecuentes\n• Explicarte cómo funciona el servicio\n• Darte instrucciones paso a paso\n\nFormula tu pregunta con tus propias palabras y haré lo mejor posible.',
 'help|funciones|comandos', 8),

('problema',
 'error,problema,no funciona,falla,bug,no puedo,no me deja',
 'no funciona|tiene un error|no me deja|problema con',
 'Lamento el inconveniente. 🙁 Para poder ayudarte necesito un poco más de detalle:\n\n1. ¿Qué estabas intentando hacer?\n2. ¿Qué mensaje de error te aparece?\n3. ¿Desde qué dispositivo lo haces?\n\nCon eso encuentro la causa más rápido.',
 'falla|bug|esta roto', 8),

('contacto',
 'contacto,hablar con alguien,humano,agente,soporte,atencion al cliente,correo de contacto,telefono de contacto,email de contacto,quejarse,reclamo',
 'quiero hablar con una persona|contacto|soporte humano|me comunico con alguien|quiero quejarme',
 'Claro que sí. Puedes comunicarte con el equipo así:\n\n📧 Email: soporte@tuapp.com\n📞 Teléfono: +57 300 000 0000\n🕐 Horario: Lunes a Viernes, 8:00 AM – 6:00 PM\n\n¿Te ayudo mientras tanto?',
 'humano|agente|persona real|reclamacion', 9);

-- ───────────────────────────────────────────────────────────────
--  EJEMPLO DE UNA HABILIDAD DE DOMINIO, para que veas la estructura.
-- ───────────────────────────────────────────────────────────────
-- INSERT INTO chatbot_knowledge (categoria, keywords, examples, answer) VALUES
-- ('precios',
--  'precio,costo,cuanto vale,plan,tarifa,cuanto cuesta',
--  'cuanto cuesta|cuales son los precios|precio del plan',
--  'El plan básico es $29.000/mes e incluye 1.000 mensajes.\n' .
--  'El plan Pro ($79.000/mes) incluye 10.000 mensajes y soporte prioritario.');

-- =====================================================================
--  AVISO IMPORTANTE SOBRE PALABRAS CLAVE
-- =====================================================================
--  No pongas palabras genericas sueltas como "correo", "telefono",
--  "precio" o "cuenta". El bot las tomara y respondera SIEMPRE con
--  esa habilidad, aunque la pregunta sea de otro tema.
--
--  Mal:   'correo'
--         -> "quiero cambiar mi correo electronico" recibia la
--            respuesta de "contacto" con 0.88 de confianza.
--
--  Bien:  'correo de contacto, cambiar correo, modificar email'
--
--  La regla: cada palabra clave debe ser DIFERENCIADA de su
--  categoria. Si una palabra podria aparecer en preguntas de dos
--  categorias distintas, no la uses sola: acompanala.

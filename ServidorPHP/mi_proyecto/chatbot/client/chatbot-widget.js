/* ═══════════════════════════════════════════════════════════════
   chatbot-widget.js — Widget de chat reutilizable
   ═══════════════════════════════════════════════════════════════

   Se pega en CUALQUIER aplicación con una línea:

       <link rel="stylesheet" href="chatbot-widget.css">
       <script src="chatbot-widget.js"></script>
       <script>
         AIChatBot.init({ apiUrl: 'https://tu-servidor.com/chatbot.php' });
       </script>

   Funciona con HTML plano, React, Vue, Angular, WordPress, etc.
   No depende de ninguna librería.
   ═══════════════════════════════════════════════════════════════ */

(function (global) {
  'use strict';

  // ── Configuración por defecto ─────────────────────────────────
  var DEFAULTS = {
    apiUrl:      '/chatbot.php',   // ← endpoint del chatbot
    nombre:      'Asistente',
    emoji:       '🤖',
    color:       '#4f46e5',
    colorSec:    '#06b6d4',
    bienvenida:  '¡Hola! 👋 ¿En qué puedo ayudarte?',
    sugerencias: ['¿Qué puedes hacer?', 'Necesito ayuda', 'Hablar con un humano'],
    placeholders:'Escribe tu mensaje…',
    abrirAlCargar: false,
    // Identidad del usuario (opcional, para historial)
    userId:      null,
    // Clave del localStorage donde se guarda el id de sesión
    storageKey:  'aichat_session',
    // Funciona cuando el backend responde {ok:true, reply:"..."}
    // o {success:true, data:{respuesta:"..."}}
    timeout:     20000
  };

  var cfg = Object.assign({}, DEFAULTS);
  var root = null, el = {}, sesion = null, enviando = false, arrancado = false;

  // ── Utilidades ────────────────────────────────────────────────
  function id(n) { return 'aichat-' + n; }

  function crear(tag, clase, html) {
    var n = document.createElement(tag);
    if (clase) n.className = clase;
    if (html != null) n.innerHTML = html;
    return n;
  }

  function guardar(k, v) {
    try { v === null ? localStorage.removeItem(k) : localStorage.setItem(k, v); }
    catch (e) { /* modo privado */ }
  }

  function leer(k) {
    try { return localStorage.getItem(k); } catch (e) { return null; }
  }

  function hora() {
    return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }

  // ── Construir el widget ───────────────────────────────────────
  function construir() {
    if (root) return;

    root = crear('div', 'aichat-root');
    root.setAttribute('data-aichat', '1');

    // ── Botón flotante ──
    el.fab = crear('button', 'aichat-fab');
    el.fab.type = 'button';
    el.fab.setAttribute('aria-label', 'Abrir el chat de asistencia');
    el.fab.setAttribute('aria-expanded', 'false');
    el.fab.innerHTML =
      '<svg class="ico-abrir" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
      'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
      '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 ' +
      '8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 ' +
      '8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>' +
      '<svg class="ico-cerrar" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
      'stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">' +
      '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

    // ── Panel ──
    el.panel = crear('div', 'aichat-panel');
    el.panel.setAttribute('role', 'dialog');
    el.panel.setAttribute('aria-label', cfg.nombre);

    // Encabezado
    el.head = crear('div', 'aichat-head');
    el.head.innerHTML =
      '<div class="aichat-avatar">' + escapar(cfg.emoji) + '</div>' +
      '<div class="aichat-head-info">' +
        '<strong>' + escapar(cfg.nombre) + '</strong>' +
        '<span class="aichat-status"><i></i> En línea</span>' +
      '</div>';
    el.btnLimpiar = crear('button', null, '↻');
    el.btnLimpiar.type = 'button';
    el.btnLimpiar.title = 'Borrar la conversación';
    el.btnLimpiar.setAttribute('aria-label', 'Borrar la conversación');
    el.btnCerrar = crear('button', null, '×');
    el.btnCerrar.type = 'button';
    el.btnCerrar.setAttribute('aria-label', 'Cerrar el chat');
    el.head.appendChild(el.btnLimpiar);
    el.head.appendChild(el.btnCerrar);

    // Mensajes
    el.msgs = crear('div', 'aichat-msgs');
    el.msgs.setAttribute('role', 'log');
    el.msgs.setAttribute('aria-live', 'polite');

    // Chips
    el.chips = crear('div', 'aichat-chips');
    if (cfg.sugerencias && cfg.sugerencias.length) {
      cfg.sugerencias.forEach(function (s) {
        var c = crear('button', 'aichat-chip', escapar(s));
        c.type = 'button';
        c.addEventListener('click', function () { enviar(s); });
        el.chips.appendChild(c);
      });
    } else {
      el.chips.style.display = 'none';
    }

    // Aviso de red
    el.red = crear('div', 'aichat-red',
      'Sin conexión con el servidor. Intenta de nuevo en un momento.');

    // Formulario
    el.form = crear('form', 'aichat-form');
    el.input = crear('textarea');
    el.input.rows = 1;
    el.input.placeholder = cfg.placeholders;
    el.input.setAttribute('aria-label', 'Tu mensaje');
    el.btnEnviar = crear('button', 'aichat-send');
    el.btnEnviar.type = 'submit';
    el.btnEnviar.setAttribute('aria-label', 'Enviar mensaje');
    el.btnEnviar.innerHTML =
      '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" ' +
      'stroke-linecap="round" stroke-linejoin="round">' +
      '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>';

    el.form.appendChild(el.input);
    el.form.appendChild(el.btnEnviar);

    el.panel.appendChild(el.head);
    el.panel.appendChild(el.msgs);
    el.panel.appendChild(el.chips);
    el.panel.appendChild(el.red);
    el.panel.appendChild(el.form);

    root.appendChild(el.panel);
    root.appendChild(el.fab);
    document.body.appendChild(root);

    // Variables de color
    root.style.setProperty('--cb-primary', cfg.color);
    root.style.setProperty('--cb-accent',  cfg.colorSec);

    // ── Eventos ──
    el.fab.addEventListener('click', function () {
      root.classList.contains('abierto') ? cerrar() : abrir();
    });
    el.btnCerrar.addEventListener('click', cerrar);
    el.btnLimpiar.addEventListener('click', function () {
      if (confirm('¿Borrar esta conversación?')) {
        el.msgs.innerHTML = '';
        agregarBot(cfg.bienvenida);
        ocultarRed();
      }
    });

    el.form.addEventListener('submit', function (e) {
      e.preventDefault();
      enviar(el.input.value);
    });

    // Enter envía, Shift+Enter hace salto de línea
    el.input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        enviar(el.input.value);
      }
    });

    // Auto-crecer el textarea
    el.input.addEventListener('input', function () {
      el.input.style.height = 'auto';
      el.input.style.height = Math.min(el.input.scrollHeight, 110) + 'px';
    });

    // Cerrar al hacer clic fuera
    document.addEventListener('click', function (e) {
      if (root.classList.contains('abierto') && !root.contains(e.target)) cerrar();
    });

    // Cerrar con Escape
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && root.classList.contains('abierto')) cerrar();
    });

    // Mensaje inicial
    agregarBot(cfg.bienvenida);
  }

  function escapar(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  // ── Abrir / cerrar ────────────────────────────────────────────
  function abrir() {
    root.classList.add('abierto');
    el.fab.setAttribute('aria-expanded', 'true');
    setTimeout(function () { el.input.focus(); }, 120);
  }

  function cerrar() {
    root.classList.remove('abierto');
    el.fab.setAttribute('aria-expanded', 'false');
  }

  // ── Mensajes en pantalla ──────────────────────────────────────
  function agregarBot(texto, conHora) {
    var m = crear('div', 'aichat-msg bot');
    m.textContent = texto;
    if (conHora !== false) {
      var h = crear('span', 'hora', hora());
      m.appendChild(h);
    }
    el.msgs.appendChild(m);
    scrollAbajo();
    return m;
  }

  function agregarUsuario(texto) {
    var m = crear('div', 'aichat-msg user');
    m.textContent = texto;
    var h = crear('span', 'hora', hora());
    m.appendChild(h);
    el.msgs.appendChild(m);
    scrollAbajo();
  }

  function mostrarEscribiendo() {
    var m = crear('div', 'aichat-msg bot escribiendo');
    m.innerHTML = '<i></i><i></i><i></i>';
    el.msgs.appendChild(m);
    scrollAbajo();
    return m;
  }

  function scrollAbajo() {
    el.msgs.scrollTop = el.msgs.scrollHeight;
  }

  function mostrarRed()  { root.classList.add('error-red'); }
  function ocultarRed()  { root.classList.remove('error-red'); }

  // ── Id de sesión ──────────────────────────────────────────────
  function obtenerSesion() {
    var s = leer(cfg.storageKey);
    if (s) return s;
    s = 'web-' + Math.random().toString(36).slice(2, 10) + Date.now().toString(36);
    guardar(cfg.storageKey, s);
    return s;
  }

  // ── Enviar ────────────────────────────────────────────────────
  function enviar(texto) {
    texto = (texto || '').trim();
    if (!texto || enviando) return;

    // Ocultar chips tras la primera interacción
    if (el.chips.style.display !== 'none') el.chips.style.display = 'none';

    agregarUsuario(texto);
    el.input.value = '';
    el.input.style.height = 'auto';
    ocultarRed();

    enviando = true;
    el.btnEnviar.disabled = true;
    var escribiendo = mostrarEscribiendo();

    var controlador = new AbortController();
    var temporizador = setTimeout(function () { controlador.abort(); }, cfg.timeout);

    fetch(cfg.apiUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        mensaje: texto,
        session_id: sesion,
        user_id: cfg.userId,
        platform: detectarPlataforma()
      }),
      signal: controlador.signal
    })
      .then(function (r) {
        clearTimeout(temporizador);
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (data) {
        escribiendo.remove();
        agregarBot(extraerRespuesta(data));
      })
      .catch(function () {
        escribiendo.remove();
        var m = crear('div', 'aichat-msg bot error',
          'No pude conectarme con el servidor. Verifica tu conexión e inténtalo de nuevo.');
        el.msgs.appendChild(m);
        scrollAbajo();
        mostrarRed();
      })
      .finally(function () {
        clearTimeout(temporizador);
        enviando = false;
        el.btnEnviar.disabled = false;
        el.input.focus();
      });
  }

  /**
   * Acepta los dos formatos de respuesta mas habituales:
   *   { ok:true,  reply:"…" }
   *   { success:true, data:{ respuesta:"…" } }
   */
  function extraerRespuesta(d) {
    if (!d) return 'Recibí una respuesta vacía.';
    if (typeof d === 'string') return d;
    if (d.reply)     return d.reply;
    if (d.message)   return d.message;
    if (d.answer)    return d.answer;
    if (d.data) {
      if (typeof d.data === 'string') return d.data;
      if (d.data.respuesta) return d.data.respuesta;
      if (d.data.reply)     return d.data.reply;
    }
    return 'No pude interpretar la respuesta del servidor.';
  }

  function detectarPlataforma() {
    if (/android/i.test(navigator.userAgent)) return 'android';
    if (/iphone|ipad|ipod/i.test(navigator.userAgent)) return 'ios';
    if (/windows/i.test(navigator.userAgent)) return 'windows';
    if (/mac/i.test(navigator.userAgent)) return 'mac';
    if (/linux/i.test(navigator.userAgent)) return 'linux';
    return 'web';
  }

  // ── API pública ───────────────────────────────────────────────
  var AIChatBot = {

    /** Configura e inyecta el widget. */
    init: function (opciones) {
      cfg = Object.assign({}, DEFAULTS, opciones || {});

      if (!cfg.apiUrl) {
        console.error('[AIChatBot] Falta apiUrl en init({ apiUrl: "…" })');
        return;
      }

      // Cargar estilos si el include se olvidó
      if (!document.querySelector('link[data-aichat-css]')) {
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.dataset.aichatCss = '1';
        link.href = opciones && opciones.cssUrl
          ? opciones.cssUrl
          : (document.currentScript && document.currentScript.getAttribute('data-css'))
            || 'chatbot-widget.css';
        document.head.appendChild(link);
      }

      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { montar(); });
      } else {
        montar();
      }

      function montar() {
        if (arrancado) return;
        arrancado = true;
        sesion = obtenerSesion();
        construir();
        if (cfg.abrirAlCargar) abrir();
      }
    },

    /** Abre el panel. */
    open:  function () { if (root) abrir(); },
    close: function () { if (root) cerrar(); },
    toggle: function () { if (root) root.classList.contains('abierto') ? cerrar() : abrir(); },

    /** Envía un mensaje desde tu propio código. */
    send: function (texto) { if (root) enviar(texto); },

    /** Asocia el widget a un usuario concreto (tras un login). */
    setUser: function (userId) {
      cfg.userId = userId;
    },

    /** Borra la conversación visible. */
    clear: function () {
      if (!root) return;
      el.msgs.innerHTML = '';
      agregarBot(cfg.bienvenida);
      el.chips.style.display = (cfg.sugerencias && cfg.sugerencias.length) ? 'flex' : 'none';
      ocultarRed();
    },

    /** Cambia el color principal en caliente. */
    setColor: function (color, colorSec) {
      if (!root) return;
      root.style.setProperty('--cb-primary', color);
      if (colorSec) root.style.setProperty('--cb-accent', colorSec);
    },

    /** Quita el widget del DOM. */
    destroy: function () {
      if (root) root.remove();
      root = null; arrancado = false;
    }
  };

  global.AIChatBot = AIChatBot;

})(typeof window !== 'undefined' ? window : this);

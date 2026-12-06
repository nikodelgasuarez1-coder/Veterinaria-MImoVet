<?php
/**
 * ═══════════════════════════════════════════════════════════════
 *  admin.php — Panel para ENSEÑAR al chatbot
 * ═══════════════════════════════════════════════════════════════
 *
 *  Aquí es donde ocurre el "aprendizaje" de forma práctica:
 *   1. COLA DE APRENDIZAJE: cada pregunta que el bot no supo
 *      responder aparece listada. Le escribes la respuesta correcta
 *      y el bot ya la sabe para siempre.
 *   2. BASE DE CONOCIMIENTO: alta / edición / baja de habilidades.
 *   3. PRUEBAS: escribes una pregunta y ves con qué puntaje la
 *      relaciona, para afinar palabras clave.
 *   4. ESTADÍSTICAS: qué se pregunta más, qué funciona, qué falla.
 *
 *  Acceso: /admin.php  (usuario: admin · clave: ADMIN_PASSWORD)
 * ═══════════════════════════════════════════════════════════════
 */

$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/knowledge.php';

session_start();

// ── Base de datos ────────────────────────────────────────────────
try {
    $db = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    exit('Error de conexión: ' . htmlspecialchars($e->getMessage()));
}

// ═══════════════ AUTENTICACIÓN ═══════════════
$error = '';

if (isset($_POST['accion']) && $_POST['accion'] === 'login') {
    if (hash_equals(ADMIN_PASSWORD, $_POST['clave'] ?? '')) {
        $_SESSION['admin'] = true;
        header('Location: admin.php');
        exit;
    }
    $error = 'Clave incorrecta.';
}

if (isset($_GET['salir'])) {
    unset($_SESSION['admin']);
    header('Location: admin.php');
    exit;
}

if (empty($_SESSION['admin'])) {
    renderLogin($error);
    exit;
}

$autenticado = true;

// ═══════════════ ACCIONES ═══════════════
if (isset($_POST['accion'])) {
    $accion = $_POST['accion'];

    // ── Crear habilidad ─────────────────────────────────────────
    if ($accion === 'crear') {
        $stmt = $db->prepare(
            "INSERT INTO " . tabla('knowledge') . " (categoria, keywords, examples, answer, aliases, priority, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $_POST['categoria'] ?: 'general',
            $_POST['keywords'],
            $_POST['examples'],
            $_POST['answer'],
            $_POST['aliases'],
            (int) $_POST['priority'],
            isset($_POST['is_active']) ? 1 : 0,
        ]);
        flash('Habilidad creada. El bot ya la conoce.');
        header('Location: admin.php#tab=conocimiento');
        exit;
    }

    // ── Actualizar habilidad ────────────────────────────────────
    if ($accion === 'actualizar') {
        $stmt = $db->prepare(
            "UPDATE " . tabla('knowledge') . "
             SET categoria=?, keywords=?, examples=?, answer=?, aliases=?,
                 priority=?, is_active=?
             WHERE id=?"
        );
        $stmt->execute([
            $_POST['categoria'] ?: 'general',
            $_POST['keywords'],
            $_POST['examples'],
            $_POST['answer'],
            $_POST['aliases'],
            (int) $_POST['priority'],
            isset($_POST['is_active']) ? 1 : 0,
            (int) $_POST['id'],
        ]);
        flash('Habilidad actualizada.');
        header('Location: admin.php#tab=conocimiento');
        exit;
    }

    // ── Eliminar habilidad ─────────────────────────────────────
    if ($accion === 'eliminar') {
        $stmt = $db->prepare("DELETE FROM " . tabla('knowledge') . " WHERE id = ?");
        $stmt->execute([(int) $_POST['id']]);
        flash('Habilidad eliminada.');
        header('Location: admin.php#tab=conocimiento');
        exit;
    }

    // ── ENSEÑAR: convertir una pregunta pendiente en habilidad ─
    if ($accion === 'ensenar') {
        $id = (int) $_POST['learning_id'];
        $stmt = $db->prepare(
            "INSERT INTO " . tabla('knowledge') . " (categoria, keywords, examples, answer, priority, is_active)
             VALUES (?, ?, ?, ?, 5, 1)"
        );
        $stmt->execute([
            $_POST['categoria'] ?: 'aprendido',
            $_POST['keywords'],
            $_POST['question'],
            $_POST['answer'],
        ]);
        $nuevoId = $db->lastInsertId();

        $db->prepare(
            "UPDATE " . tabla('learning_queue') . " SET status='resuelto', resolved_into=? WHERE id=?"
        )->execute([$nuevoId, $id]);

        flash('Aprendido. A partir de ahora el bot responde esto.');
        header('Location: admin.php#tab=aprendizaje');
        exit;
    }

    // ── Descartar pregunta pendiente ───────────────────────────
    if ($accion === 'descartar') {
        $db->prepare("UPDATE " . tabla('learning_queue') . " SET status='descartado' WHERE id=?")
           ->execute([(int) $_POST['id']]);
        flash('Pregunta descartada.');
        header('Location: admin.php#tab=aprendizaje');
        exit;
    }

    // ── Activar / desactivar ───────────────────────────────────
    if ($accion === 'toggle') {
        $db->prepare("UPDATE " . tabla('knowledge') . " SET is_active = 1 - is_active WHERE id = ?")
           ->execute([(int) $_POST['id']]);
        header('Location: admin.php#tab=conocimiento');
        exit;
    }

    // ── Limpiar historial ──────────────────────────────────────
    if ($accion === 'limpiar_historial') {
        $db->exec("TRUNCATE TABLE " . tabla('conversations') . "");
        flash('Historial de conversaciones vaciado.');
        header('Location: admin.php#tab=estadisticas');
        exit;
    }

    // ── Importar conocimiento (JSON) ───────────────────────────
    if ($accion === 'importar') {
        $json = json_decode($_POST['json'] ?? '', true);
        if (!is_array($json)) {
            flash('El JSON no es válido.', true);
        } else {
            $stmt = $db->prepare(
                "INSERT INTO " . tabla('knowledge') . " (categoria, keywords, examples, answer, aliases, priority, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $n = 0;
            foreach ($json as $k) {
                if (empty($k['keywords']) || empty($k['answer'])) continue;
                $stmt->execute([
                    $k['categoria'] ?? 'importado',
                    $k['keywords'],
                    $k['examples'] ?? '',
                    $k['answer'],
                    $k['aliases'] ?? '',
                    (int) ($k['priority'] ?? 0),
                    isset($k['is_active']) ? (int) $k['is_active'] : 1,
                ]);
                $n++;
            }
            flash("Se importaron $n habilidades.");
        }
        header('Location: admin.php#tab=conocimiento');
        exit;
    }
}

// ═══════════════ EXPORTAR (JSON) ═══════════════
if (isset($_GET['exportar'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="conocimiento_chatbot.json"');
    echo json_encode(
        $db->query("SELECT * FROM " . tabla('knowledge') . " ORDER BY categoria, id")->fetchAll(),
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
    );
    exit;
}

// ═══════════════ PRUEBA ═══════════════
$prueba = null;
if (isset($_POST['accion']) && $_POST['accion'] === 'probar') { /* ya ejecutado arriba */ }
if (isset($_POST['probar_texto'])) {
    $texto = trim($_POST['probar_texto']);
    if ($texto !== '') {
        $prueba = buscarRespuesta($db, $texto, $config);
    }
}

// ═══════════════ DATOS PARA LA VISTA ═══════════════
$habilidades   = $db->query("SELECT * FROM " . tabla('knowledge') . " ORDER BY categoria, priority DESC, id")->fetchAll();
$pendientes   = $db->query(
    "SELECT * FROM " . tabla('learning_queue') . " WHERE status='pendiente' ORDER BY occurrences DESC, id DESC"
)->fetchAll();
$editando     = null;
if (isset($_GET['editar'])) {
    $s = $db->prepare("SELECT * FROM " . tabla('knowledge') . " WHERE id = ?");
    $s->execute([(int) $_GET['editar']]);
    $editando = $s->fetch() ?: null;
}

$categorias = $db->query("SELECT DISTINCT categoria FROM " . tabla('knowledge') . " ORDER BY categoria")
                  ->fetchAll(PDO::FETCH_COLUMN);

$stats = [
    'total_knowledge' => (int) $db->query("SELECT COUNT(*) FROM " . tabla('knowledge') . " WHERE is_active=1")->fetchColumn(),
    'pendientes'      => (int) $db->query("SELECT COUNT(*) FROM " . tabla('learning_queue') . " WHERE status='pendiente'")->fetchColumn(),
    'mensajes'        => (int) $db->query("SELECT COUNT(*) FROM " . tabla('conversations') . "")->fetchColumn(),
    'usuarios'        => (int) $db->query("SELECT COUNT(DISTINCT session_id) FROM " . tabla('sessions') . "")->fetchColumn(),
    'por_fuente'      => $db->query("SELECT source, COUNT(*) n FROM " . tabla('conversations') . " GROUP BY source")->fetchAll(),
    // La categoria vive en `knowledge`, no en `conversations`.
    // conversations solo guarda que fila de knowledge se uso, asi
    // que hay que unir las dos tablas.
    'top_categorias'  => $db->query(
        "SELECT k.categoria, COUNT(*) n, AVG(c.confidence) prom
         FROM " . tabla('conversations') . " c
         JOIN " . tabla('knowledge') . " k ON k.id = c.knowledge_id
         WHERE c.knowledge_id IS NOT NULL
         GROUP BY k.categoria ORDER BY n DESC LIMIT 8"
    )->fetchAll(),
    'sin_respuesta'   => $db->query(
        "SELECT question, COUNT(*) n FROM " . tabla('learning_queue') . "
         GROUP BY question ORDER BY n DESC LIMIT 10"
    )->fetchAll(),
];

$flashMsg = null;
$flashErr = null;
function flash(string $msg, bool $error = false) {
    $_SESSION['flash']   = $msg;
    $_SESSION['flash_e'] = $error;
}
if (isset($_SESSION['flash'])) {
    $flashMsg = $_SESSION['flash'];
    $flashErr = $_SESSION['flash_e'];
    unset($_SESSION['flash'], $_SESSION['flash_e']);
}

$tab = $_GET['tab'] ?? ($pendientes ? 'aprendizaje' : 'conocimiento');

$BASE = htmlspecialchars(ADMIN_PASSWORD, ENT_QUOTES);
renderPanel($config, $habilidades, $pendientes, $editando, $categorias, $stats,
            $prueba, $tab, $flashMsg, $flashErr);


// ═══════════════════════════════════════════════════════════════
//  VISTAS
// ═══════════════════════════════════════════════════════════════

function renderLogin(string $error): void { ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Acceso · Panel del Chatbot</title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#0f172a;
       display:grid;place-items:center;min-height:100vh;padding:20px}
  .box{background:#fff;border-radius:20px;padding:40px;width:100%;max-width:400px;
       box-shadow:0 24px 60px rgba(0,0,0,.4)}
  h1{font-size:22px;color:#0f172a;margin-bottom:6px}
  p.sub{color:#64748b;font-size:14px;margin-bottom:26px}
  label{display:block;font-size:13px;font-weight:600;color:#334155;margin-bottom:7px}
  input{width:100%;padding:13px 15px;border:1.5px solid #e2e8f0;border-radius:10px;
        font-size:15px;margin-bottom:18px;font-family:inherit}
  input:focus{outline:none;border-color:#4f46e5;box-shadow:0 0 0 4px rgba(79,70,229,.12)}
  button{width:100%;padding:14px;background:#4f46e5;color:#fff;border:0;border-radius:10px;
         font-size:15px;font-weight:700;cursor:pointer;font-family:inherit}
  button:hover{background:#4338ca}
  .err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:11px 14px;
       border-radius:9px;font-size:13.5px;margin-bottom:18px}
  .hint{font-size:12.5px;color:#94a3b8;margin-top:18px;text-align:center}
</style>
</head>
<body>
  <form class="box" method="post">
    <h1>🤖 Panel del Chatbot</h1>
    <p class="sub">Enseña y administra el conocimiento del asistente</p>
    <?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <label>Clave de administrador</label>
    <input type="password" name="clave" autofocus required>
    <input type="hidden" name="accion" value="login">
    <button type="submit">Entrar</button>
    <p class="hint">Clave por defecto: <code>admin123</code> — cámbiala en config.php</p>
  </form>
</body>
</html>
<?php }

function renderPanel(array $config, array $habilidades, array $pendientes, ?array $editando,
                    array $categorias, array $stats, ?array $prueba, string $tab,
                    ?string $flashMsg, ?bool $flashErr): void { ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Panel del Chatbot</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f8fafc;color:#334155}
a{color:inherit;text-decoration:none}

header{background:#0f172a;color:#fff;padding:16px 0;position:sticky;top:0;z-index:50;
       box-shadow:0 2px 12px rgba(0,0,0,.15)}
.hwrap{max-width:1240px;margin:0 auto;padding:0 24px;display:flex;align-items:center;
       gap:16px;flex-wrap:wrap}
.logo{display:flex;align-items:center;gap:10px;font-weight:800;font-size:17px}
.logo .ico{width:36px;height:36px;background:linear-gradient(135deg,#4f46e5,#06b6d4);
           border-radius:10px;display:grid;place-items:center;font-size:19px}
.hright{margin-left:auto;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.hbtn{background:rgba(255,255,255,.1);color:#fff;padding:8px 15px;border-radius:9px;
      font-size:13.5px;font-weight:600;cursor:pointer;border:0;font-family:inherit}
.hbtn:hover{background:rgba(255,255,255,.2)}
.hbtn.salir{background:rgba(239,68,68,.2)}

.wrap{max-width:1240px;margin:0 auto;padding:28px 24px 60px}

.tabs{display:flex;gap:4px;background:#fff;border:1px solid #e2e8f0;border-radius:14px;
      padding:5px;margin-bottom:26px;overflow-x:auto}
.tab{padding:11px 18px;border-radius:10px;font-size:14px;font-weight:600;color:#64748b;
     white-space:nowrap;border:0;background:none;cursor:pointer;font-family:inherit}
.tab:hover{background:#f1f5f9}
.tab.on{background:linear-gradient(120deg,#4f46e5,#06b6d4);color:#fff}
.tab .badge{display:inline-block;background:#ef4444;color:#fff;border-radius:99px;
            padding:1px 7px;font-size:11px;margin-left:6px;vertical-align:middle}
.tab.on .badge{background:rgba(255,255,255,.28)}

.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:18px;margin-bottom:28px}
.kpi{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:22px}
.kpi b{display:block;font-size:30px;font-weight:800;color:#0f172a;line-height:1.1}
.kpi span{font-size:13px;color:#64748b;font-weight:500}

.panel{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:26px;
       box-shadow:0 1px 3px rgba(15,23,42,.06);margin-bottom:22px}
.panel h2{font-size:18px;color:#0f172a;margin-bottom:6px}
.panel .desc{font-size:14px;color:#64748b;margin-bottom:22px}

table{width:100%;border-collapse:collapse;font-size:14px}
th{text-align:left;padding:11px 10px;font-size:12px;text-transform:uppercase;
   letter-spacing:.06em;color:#64748b;border-bottom:2px solid #e2e8f0;font-weight:700}
td{padding:13px 10px;border-bottom:1px solid #f1f5f9;vertical-align:top}
tr:hover td{background:#f8fafc}
code{background:#eef2ff;color:#4338ca;padding:2px 7px;border-radius:5px;
     font-family:ui-monospace,Menlo,monospace;font-size:12.5px;word-break:break-word}

.btn{padding:9px 16px;border-radius:9px;border:0;font-size:13.5px;font-weight:700;
     cursor:pointer;font-family:inherit;background:#4f46e5;color:#fff}
.btn:hover{background:#4338ca}
.btn.sm{padding:6px 12px;font-size:12.5px}
.btn.sec{background:#f1f5f9;color:#334155}
.btn.sec:hover{background:#e2e8f0}
.btn.dgr{background:#fef2f2;color:#dc2626}
.btn.dgr:hover{background:#ef4444;color:#fff}
.btn.ok{background:#10b981}
.btn.ok:hover{background:#059669}

.acc{border:1px solid #e2e8f0;border-radius:14px;margin-bottom:14px;overflow:hidden;background:#fff}
.acc summary{padding:16px 20px;cursor:pointer;font-weight:600;color:#0f172a;list-style:none;
             display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.acc summary::-webkit-details-marker{display:none}
.acc summary::before{content:"▸";color:#4f46e5;font-size:15px;transition:transform .2s}
.acc[open] summary::before{transform:rotate(90deg)}
.acc summary:hover{background:#f8fafc}
.acc .cuerpo{padding:4px 20px 22px;border-top:1px solid #f1f5f9;background:#fcfcfd}
.acc .q{font-size:15.5px;color:#0f172a;font-weight:600;margin:16px 0 6px}

.tag{display:inline-block;background:#eef2ff;color:#4338ca;padding:3px 10px;
     border-radius:99px;font-size:11.5px;font-weight:700}
.tag.grn{background:#d1fae5;color:#047857}
.tag.off{background:#f1f5f9;color:#64748b}
.tag.warn{background:#fef3c7;color:#b45309}
.meta{font-size:12.5px;color:#94a3b8;margin-top:4px}

label{display:block;font-size:13px;font-weight:600;color:#334155;margin-bottom:7px}
.f{margin-bottom:17px}
.f input,.f textarea,.f select{width:100%;padding:12px 14px;border:1.5px solid #e2e8f0;
  border-radius:10px;font-size:14.5px;font-family:inherit;color:#0f172a}
.f textarea{min-height:90px;resize:vertical}
.f input:focus,.f textarea:focus,.f select:focus{outline:none;border-color:#4f46e5;
  box-shadow:0 0 0 4px rgba(79,70,229,.1)}
.hint2{font-size:12.5px;color:#94a3b8;margin-top:6px}
.f2{display:grid;grid-template-columns:1fr 1fr;gap:17px}
.f3{display:grid;grid-template-columns:2fr 1fr 1fr;gap:17px}
.chk{display:flex;align-items:center;gap:9px;margin-bottom:17px}
.chk input{width:18px;height:18px;accent-color:#4f46e5}
.chk label{margin:0}

.flash{padding:14px 20px;border-radius:12px;margin-bottom:22px;font-size:14.5px;font-weight:600}
.flash.ok{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0}
.flash.er{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}

.empty{text-align:center;padding:54px 20px;color:#94a3b8}
.empty .ic{font-size:44px;margin-bottom:14px}

.bar{height:9px;background:#e2e8f0;border-radius:99px;overflow:hidden;min-width:110px}
.bar i{display:block;height:100%;background:linear-gradient(90deg,#4f46e5,#06b6d4);border-radius:99px}

.bur{background:#f1f5f9;border:1px solid #e2e8f0;border-radius:11px;padding:13px 16px;margin-bottom:11px}
.bur.user{background:#eef2ff;border-color:#c7d2fe}
.bur .quien{font-size:12px;font-weight:700;color:#4f46e5;margin-bottom:4px;text-transform:uppercase;
            letter-spacing:.05em}
.bur .txt{font-size:14.5px;color:#0f172a;white-space:pre-line}

@media(max-width:820px){.f2,.f3{grid-template-columns:1fr}}
</style>
</head>
<body>

<header>
  <div class="hwrap">
    <div class="logo"><span class="ico">🤖</span> Panel del Chatbot</div>
    <div class="hright">
      <span class="hbtn" style="cursor:default">
        Umbral: <?= number_format($config['umbral'], 2) ?>
      </span>
      <span class="hbtn" style="cursor:default">
        <?= $config['llm']['enabled'] ? '🧠 IA externa ON' : '📚 Solo base de conocimiento' ?>
      </span>
      <a class="hbtn" href="?exportar=1">⬇ Exportar</a>
      <a class="hbtn salir" href="?salir=1">Salir</a>
    </div>
  </div>
</header>

<div class="wrap">

<?php if ($flashMsg): ?>
  <div class="flash <?= $flashErr ? 'er' : 'ok' ?>"><?= htmlspecialchars($flashMsg) ?></div>
<?php endif; ?>

<!-- KPIs -->
<div class="kpis">
  <div class="kpi"><b><?= $stats['total_knowledge'] ?></b><span>Habilidades activas</span></div>
  <div class="kpi"><b><?= $stats['pendientes'] ?></b><span>Preguntas por aprender</span></div>
  <div class="kpi"><b><?= number_format($stats['mensajes']) ?></b><span>Mensajes registrados</span></div>
  <div class="kpi"><b><?= $stats['usuarios'] ?></b><span>Usuarios</span></div>
</div>

<!-- Tabs -->
<div class="tabs">
  <a class="tab <?= $tab==='aprendizaje'?'on':'' ?>" href="?tab=aprendizaje">
    📘 Aprendizaje<?php if ($pendientes): ?><span class="badge"><?= count($pendientes) ?></span><?php endif; ?>
  </a>
  <a class="tab <?= $tab==='conocimiento'?'on':'' ?>" href="?tab=conocimiento">🧠 Conocimiento</a>
  <a class="tab <?= $tab==='nueva'?'on':'' ?>" href="?tab=nueva">➕ Nueva habilidad</a>
  <a class="tab <?= $tab==='probar'?'on':'' ?>" href="?tab=probar">🧪 Probar</a>
  <a class="tab <?= $tab==='estadisticas'?'on':'' ?>" href="?tab=estadisticas">📊 Estadísticas</a>
</div>

<?php /* ─────────────────── APRENDIZAJE ─────────────────── */ ?>
<?php if ($tab === 'aprendizaje'): ?>
<div class="panel">
  <h2>📘 Cola de aprendizaje</h2>
  <p class="desc">
    Cada pregunta que el bot <strong>no supo responder</strong> aparece aquí.
    Escríbele la respuesta correcta y el bot la aprende para siempre.
    <?php if ($pendientes): ?>Ordenadas por veces preguntadas: primero lo que más urge<?php endif; ?>
  </p>

  <?php if (!$pendientes): ?>
    <div class="empty">
      <div class="ic">🎉</div>
      <p>No hay preguntas pendientes.</p>
      <p style="font-size:13.5px;margin-top:6px">
        Todo lo que los usuarios preguntaron, el bot supo responderlo.
      </p>
    </div>
  <?php else: ?>
    <?php foreach ($pendientes as $p): ?>
    <details class="acc">
      <summary>
        <span class="tag warn">×<?= (int)$p['occurrences'] ?></span>
        <span style="flex:1"><?= htmlspecialchars($p['question']) ?></span>
        <span class="tag"><?= htmlspecialchars($p['categoria'] ?? 'n/d') ?></span>
      </summary>
      <div class="cuerpo">
        <p class="q">Enseñarle esta respuesta</p>
        <form method="post">
          <input type="hidden" name="accion" value="ensenar">
          <input type="hidden" name="learning_id" value="<?= (int)$p['id'] ?>">
          <input type="hidden" name="question" value="<?= htmlspecialchars($p['question']) ?>">

          <div class="f">
            <label>Palabras clave</label>
            <input name="keywords" required
                   value="<?= htmlspecialchars($p['suggested_kw'] ?? '') ?>"
                   placeholder="palabra1,palabra2,frase clave">
            <p class="hint2">
              Sepáralas por comas. Son lo que hace que el bot la encuentre.
              <b>Usa 4 a 8 palabras</b>: ni muy pocas ni el párrafo entero.
            </p>
          </div>

          <div class="f">
            <label>Respuesta del bot</label>
            <textarea name="answer" required rows="5"
                      placeholder="Escribe aquí la respuesta correcta…"></textarea>
          </div>

          <div class="f2">
            <div class="f">
              <label>Categoría</label>
              <input name="categoria" value="aprendido" placeholder="Ej: pagos, cuenta, envios">
            </div>
            <div class="f" style="display:flex;align-items:flex-end;gap:10px">
              <button class="btn ok" type="submit">✓ Aprender</button>
              <button class="btn dgr" type="submit" name="accion" value="descartar"
                      onclick="this.form.querySelector('[name=learning_id]').value=<?= (int)$p['id'] ?>">
                Descartar
              </button>
            </div>
          </div>
        </form>
        <p class="meta">
          Mayor puntaje alcanzado: <?= $p['best_score'] !== null ? number_format((float)$p['best_score'],3) : '—' ?>
          · Pregunta <?= (int)$p['occurrences'] ?> vez(es)
          <?php if ($p['session_id']): ?> · Sesión <?= htmlspecialchars(substr($p['session_id'],0,10)) ?>…<?php endif; ?>
        </p>
      </div>
    </details>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php endif; ?>


<?php /* ─────────────────── CONOCIMIENTO ─────────────────── */ ?>
<?php if ($tab === 'conocimiento'): ?>
<div class="panel">
  <h2>🧠 Base de conocimiento</h2>
  <p class="desc">Todo lo que el bot sabe. <?= count($habilidades) ?> habilidad(es) en total.</p>

  <details class="acc">
    <summary>📥 Importar habilidades desde JSON</summary>
    <div class="cuerpo">
      <form method="post">
        <input type="hidden" name="accion" value="importar">
        <div class="f">
          <label>Contenido JSON</label>
          <textarea name="json" rows="8" placeholder='[{"categoria":"...","keywords":"...","answer":"..."}]'></textarea>
          <p class="hint2">Ideal para mover el conocimiento entre proyectos.</p>
        </div>
        <button class="btn" type="submit">Importar</button>
      </form>
    </div>
  </details>

  <?php if (!$habilidades): ?>
    <div class="empty"><div class="ic">🧠</div><p>Aún no hay habilidades.</p></div>
  <?php else: ?>
  <table>
    <thead>
      <tr><th>Categoría</th><th>Palabras clave</th><th>Respuesta (extracto)</th>
          <th>Usos</th><th>Estado</th><th></th></tr>
    </thead>
    <tbody>
    <?php foreach ($habilidades as $h): ?>
      <tr>
        <td><span class="tag"><?= htmlspecialchars($h['categoria']) ?></span>
            <div class="meta">prioridad <?= (int)$h['priority'] ?></div></td>
        <td style="max-width:280px"><code><?= htmlspecialchars($h['keywords']) ?></code></td>
        <td style="max-width:340px;font-size:13.5px;color:#64748b">
          <?= htmlspecialchars(mb_strimwidth(strip_tags($h['answer']), 0, 130, '…')) ?>
        </td>
        <td><b><?= (int)$h['hit_count'] ?></b></td>
        <td>
          <form method="post" style="display:inline">
            <input type="hidden" name="accion" value="toggle">
            <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
            <button class="btn sm <?= $h['is_active'] ? 'sec' : 'ok' ?>" type="submit">
              <?= $h['is_active'] ? 'Activa' : 'Inactiva' ?>
            </button>
          </form>
        </td>
        <td style="white-space:nowrap">
          <a class="btn sm sec" href="?tab=editar&editar=<?= (int)$h['id'] ?>">Editar</a>
          <form method="post" style="display:inline"
                onsubmit="return confirm('¿Eliminar esta habilidad? El bot dejará de responder esto.')">
            <input type="hidden" name="accion" value="eliminar">
            <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
            <button class="btn sm dgr" type="submit">✕</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php endif; ?>


<?php /* ─────────────────── FORMULARIO ─────────────────── */ ?>
<?php if ($tab === 'nueva' || $tab === 'editar'): ?>
<?php
$esNueva = $tab === 'nueva';
$val = function (string $k, string $def = '') use ($editando) {
    return htmlspecialchars($editando[$k] ?? $def, ENT_QUOTES);
};
?>
<div class="panel">
  <h2><?= $esNueva ? '➕ Nueva habilidad' : '✏️ Editando: '.htmlspecialchars($editando['keywords'] ?? '') ?></h2>
  <p class="desc">
    Cada fila de esta tabla es una cosa que el bot sabe hacer.
    Mientras más <b>palabras clave</b> y <b>ejemplos</b> le des, mejor reconocerá
    la intención aunque el usuario escriba de otra forma.
  </p>

  <form method="post">
    <input type="hidden" name="accion" value="<?= $esNueva ? 'crear' : 'actualizar' ?>">
    <?php if (!$esNueva): ?>
      <input type="hidden" name="id" value="<?= (int)($editando['id'] ?? 0) ?>">
    <?php endif; ?>

    <div class="f">
      <label>Palabras clave <span style="color:#ef4444">*</span></label>
      <input name="keywords" required value="<?= $val('keywords') ?>"
             placeholder="recuperar contraseña, olvidé mi clave, no puedo entrar">
      <p class="hint2">
        Separa con comas. Incluye sinónimos y la forma en que la gente escribe mal.
        Ej.: <code>clave, contraseña, password, entrar, ingresar,loguear</code>
      </p>
    </div>

    <div class="f">
      <label>Preguntas de ejemplo</label>
      <textarea name="examples" rows="3" placeholder="cómo recupero mi contraseña|olvidé la clave|no me deja entrar"><?= $val('examples') ?></textarea>
      <p class="hint2">Sepáralas con <b>|</b>. Se usan para medir parecido, no hace falta que sean exactas.</p>
    </div>

    <div class="f">
      <label>Respuesta del bot <span style="color:#ef4444">*</span></label>
      <textarea name="answer" required rows="6" placeholder="Escribe lo que el bot debe responder…"><?= $val('answer') ?></textarea>
      <p class="hint2">Puede llevar saltos de línea. Emoji incluidos ✅</p>
    </div>

    <div class="f3">
      <div class="f">
        <label>Categoría</label>
        <input name="categoria" value="<?= $val('categoria', 'general') ?>" list="cats">
        <datalist id="cats">
          <?php foreach ($categorias as $c): ?>
            <option value="<?= htmlspecialchars($c) ?>">
          <?php endforeach; ?>
        </datalist>
      </div>
      <div class="f">
        <label>Prioridad</label>
        <input type="number" name="priority" value="<?= $val('priority', '5') ?>">
        <p class="hint2">Mayor = gana primero</p>
      </div>
      <div class="f">
        <label>Variantes</label>
        <input name="aliases" value="<?= $val('aliases') ?>" placeholder="sinónimos extra">
        <p class="hint2">Opcional</p>
      </div>
    </div>

    <div class="chk">
      <input type="checkbox" name="is_active" id="act" value="1"
             <?= $esNueva ? 'checked' : (($editando['is_active'] ?? 1) ? 'checked' : '') ?>>
      <label for="act">Activa (el bot puede usarla)</label>
    </div>

    <button class="btn" type="submit"><?= $esNueva ? 'Crear habilidad' : 'Guardar cambios' ?></button>
    <a class="btn sec" href="?tab=conocimiento" style="margin-left:8px">Cancelar</a>
  </form>
</div>
<?php endif; ?>


<?php /* ─────────────────── PROBAR ─────────────────── */ ?>
<?php if ($tab === 'probar'): ?>
<div class="panel">
  <h2>🧪 Probar el bot</h2>
  <p class="desc">
    Escribe algo como lo escribiría un usuario y mira con qué puntaje lo relaciona.
    Sirve para afinar palabras clave: si la respuesta correcta no aparece,
    la habilidad necesita más o mejores palabras clave.
  </p>

  <form method="post" class="f2" style="align-items:flex-end">
    <div class="f" style="margin:0">
      <label>Pregunta del usuario</label>
      <input name="probar_texto" placeholder="¿cómo cambio mi contraseña?" autofocus
             value="<?= htmlspecialchars($_POST['probar_texto'] ?? '') ?>">
    </div>
    <div class="f" style="margin:0">
      <button class="btn" type="submit">Analizar</button>
    </div>
  </form>

  <?php if ($prueba): ?>
    <div style="margin-top:26px">
      <?php if ($prueba['encontrado']): ?>
        <div class="flash ok">
          ✅ Respondería · puntaje <?= number_format($prueba['confianza'], 3) ?>
          · categoría <strong><?= htmlspecialchars($prueba['categoria'] ?? '') ?></strong>
        </div>
        <div class="bur user">
          <div class="txt"><?= nl2br(htmlspecialchars($prueba['respuesta'] ?? '')) ?></div>
        </div>
      <?php else: ?>
        <div class="flash er">
          ❌ No alcanza el umbral (<?= number_format($prueba['confianza'], 3) ?>
          &lt; <?= number_format($config['umbral'], 2) ?>)
          — se iría a la cola de aprendizaje
        </div>
      <?php endif; ?>

      <?php if (!empty($prueba['alternativas'])): ?>
        <p class="desc" style="margin-top:22px">Otras coincidencias (descartadas):</p>
        <table>
          <thead><tr><th>Categoría</th><th>Puntaje</th><th>Respuesta</th></tr></thead>
          <tbody>
          <?php foreach ($prueba['alternativas'] as $alt): ?>
            <tr>
              <td><span class="tag"><?= htmlspecialchars($alt['categoria']) ?></span></td>
              <td><b><?= number_format($alt['confianza'], 3) ?></b></td>
              <td style="font-size:13.5px;color:#64748b">
                <?= htmlspecialchars(mb_strimwidth($alt['respuesta'], 0, 120, '…')) ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>


<?php /* ─────────────────── ESTADÍSTICAS ─────────────────── */ ?>
<?php if ($tab === 'estadisticas'): ?>
<div class="panel">
  <h2>📊 Estadísticas</h2>
  <p class="desc">Qué sabe el bot, qué se le pregunta y dónde falla.</p>

  <h3 style="font-size:15px;color:#0f172a;margin:20px 0 12px">Origen de las respuestas</h3>
  <table>
    <thead><tr><th>Fuente</th><th>Cantidad</th><th>Significado</th></tr></thead>
    <tbody>
      <?php
      $desc = [
        'knowledge' => 'Respondido con la base de conocimiento ✅',
        'llm'       => 'Generado por el modelo de IA 🧠',
        'fallback'  => 'Sin respuesta → se registró para aprender 📘',
        'unanswered'=> 'Marcado como no respondido',
        'error'     => 'Error del sistema',
      ];
      $fuentes = ['knowledge','llm','fallback','unanswered','error'];
      $conteo = [];
      foreach ($stats['por_fuente'] as $f) $conteo[$f['source']] = (int)$f['n'];
      $maxF = max(1, ...array_values($conteo));
      foreach ($fuentes as $fuente):
          $n = $conteo[$fuente] ?? 0; ?>
        <tr>
          <td><code><?= $fuente ?></code></td>
          <td style="width:220px">
            <div style="display:flex;align-items:center;gap:11px">
              <div class="bar" style="flex:1"><i style="width:<?= round($n/$maxF*100) ?>%"></i></div>
              <b style="width:52px;text-align:right"><?= $n ?></b>
            </div>
          </td>
          <td style="font-size:13.5px;color:#64748b"><?= $desc[$fuente] ?? '' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel">
  <h3 style="font-size:16px;color:#0f172a;margin-bottom:6px">Categorías más usadas</h3>
  <?php if (!$stats['top_categorias']): ?>
    <p class="desc">Sin datos aún.</p>
  <?php else:
    $maxC = max(array_map(fn($r)=>(int)$r['n'], $stats['top_categorias'])); ?>
    <table>
      <thead><tr><th>Categoría</th><th>Usos</th><th>Confianza promedio</th></tr></thead>
      <tbody>
      <?php foreach ($stats['top_categorias'] as $c): ?>
        <tr>
          <td><span class="tag"><?= htmlspecialchars($c['categoria'] ?? 'n/d') ?></span></td>
          <td style="width:200px">
            <div style="display:flex;align-items:center;gap:11px">
              <div class="bar" style="flex:1"><i style="width:<?= round($c['n']/$maxC*100) ?>%"></i></div>
              <b style="width:42px;text-align:right"><?= (int)$c['n'] ?></b>
            </div>
          </td>
          <td><b><?= number_format((float)$c['prom'], 3) ?></b></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="panel">
  <h3 style="font-size:16px;color:#0f172a;margin-bottom:6px">Lo que más se pregunta y no sabe</h3>
  <?php if (!$stats['sin_respuesta']): ?>
    <p class="desc">🎉 No hay huecos: el bot cubre todo lo que le preguntan.</p>
  <?php else: ?>
    <table>
      <thead><tr><th>Pregunta</th><th>Veces</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($stats['sin_respuesta'] as $s): ?>
        <tr>
          <td><?= htmlspecialchars($s['question']) ?></td>
          <td><b><?= (int)$s['n'] ?></b></td>
          <td><a class="btn sm" href="?tab=aprendizaje">Enseñar →</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="panel">
  <h3 style="font-size:16px;color:#0f172a;margin-bottom:6px">Mantenimiento</h3>
  <p class="desc">Borra el historial de conversaciones. No afecta el conocimiento del bot.</p>
  <form method="post" onsubmit="return confirm('¿Vaciar todo el historial de conversaciones?')">
    <input type="hidden" name="accion" value="limpiar_historial">
    <button class="btn dgr" type="submit">Vaciar historial</button>
  </form>
</div>
<?php endif; ?>

</div>
</body>
</html>
<?php }

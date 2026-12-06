<?php
require_once __DIR__ . '/conexion.php';
header('Content-Type: application/json; charset=utf-8');

function responderRegistro($codigo, $datos) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    responderRegistro(405, ['exito' => false, 'mensaje' => 'Método no permitido.']);
}

$raw = file_get_contents('php://input');
$json = json_decode($raw, true);
$data = is_array($json) ? $json : $_POST;
$nombre = trim((string)($data['nombre'] ?? ''));
$usuario = trim((string)($data['usuario'] ?? ''));
$clave = (string)($data['clave'] ?? '');

if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 100) {
    responderRegistro(400, ['exito' => false, 'mensaje' => 'Escribe tu nombre completo (máximo 100 caracteres).']);
}
if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $usuario)) {
    responderRegistro(400, ['exito' => false, 'mensaje' => 'El usuario debe tener de 3 a 50 caracteres: letras, números, punto, guion o guion bajo.']);
}
if (strlen($clave) < 8 || strlen($clave) > 72) {
    responderRegistro(400, ['exito' => false, 'mensaje' => 'La contraseña debe tener entre 8 y 72 caracteres.']);
}

try {
    // El registro público nunca recibe ni decide el rol: siempre crea cliente.
    $resultadoRol = $conexion->query("SELECT id FROM roles WHERE nombre = 'usuario' LIMIT 1");
    $rol = $resultadoRol->fetch_assoc();
    if (!$rol) {
        error_log('registrar_usuario.php: falta el rol usuario');
        responderRegistro(500, ['exito' => false, 'mensaje' => 'El registro no está disponible. Contacta al administrador.']);
    }

    $hash = password_hash($clave, PASSWORD_DEFAULT);
    $rolId = (int)$rol['id'];
    $stmt = $conexion->prepare('INSERT INTO usuarios (nombre, usuario, clave_hash, rol_id, activo) VALUES (?, ?, ?, ?, 1)');
    $stmt->bind_param('sssi', $nombre, $usuario, $hash, $rolId);
    $stmt->execute();
    $id = $stmt->insert_id;
    $stmt->close();

    responderRegistro(201, ['exito' => true, 'mensaje' => 'Cuenta de cliente creada. Ya puedes iniciar sesión.', 'id' => (int)$id, 'rol' => 'usuario']);
} catch (mysqli_sql_exception $e) {
    if ((int)$e->getCode() === 1062) {
        responderRegistro(409, ['exito' => false, 'mensaje' => 'Ese nombre de usuario ya está ocupado. Prueba con otro.']);
    }
    error_log('registrar_usuario.php: ' . $e->getMessage());
    responderRegistro(500, ['exito' => false, 'mensaje' => 'No se pudo crear la cuenta. Inténtalo de nuevo.']);
} catch (Throwable $e) {
    error_log('registrar_usuario.php: ' . $e->getMessage());
    responderRegistro(500, ['exito' => false, 'mensaje' => 'No se pudo crear la cuenta. Inténtalo de nuevo.']);
}
?>
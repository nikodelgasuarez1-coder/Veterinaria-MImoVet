<?php
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/validar_sesion.php';

$sesion = validarSesion($conexion, 'usuarios.administrar');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function respuestaUsuarios($codigo, $datos) {
    responderAPI($codigo, $datos);
}
function datosEntrada() {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    return is_array($json) ? $json : $_POST;
}
function usuarioObjetivo($data, $sesion) {
    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) respuestaUsuarios(400, ['exito'=>false, 'mensaje'=>'El usuario seleccionado no es válido.']);
    if ((int)$id === (int)$sesion['id']) respuestaUsuarios(403, ['exito'=>false, 'mensaje'=>'Por seguridad, no puedes modificar ni eliminar tu propia cuenta desde este módulo.']);
    return (int)$id;
}

if ($metodo === 'GET') {
    $sql = "SELECT u.id, u.nombre, u.usuario, u.activo, r.nombre AS rol, u.fecha_creacion
            FROM usuarios u INNER JOIN roles r ON r.id = u.rol_id
            WHERE u.id <> ? ORDER BY u.fecha_creacion DESC, u.id DESC";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param('i', $sesion['id']);
    $stmt->execute();
    $res = $stmt->get_result();
    $usuarios = [];
    while ($row = $res->fetch_assoc()) {
        $row['id'] = (int)$row['id'];
        $row['activo'] = (int)$row['activo'];
        $usuarios[] = $row;
    }
    $stmt->close();
    respuestaUsuarios(200, ['exito'=>true, 'usuarios'=>$usuarios, 'total'=>count($usuarios)]);
}

if ($metodo !== 'POST') {
    header('Allow: GET, POST');
    respuestaUsuarios(405, ['exito'=>false, 'mensaje'=>'Método no permitido.']);
}

$data = datosEntrada();
$accion = trim((string)($data['action'] ?? ''));

try {
    if ($accion === 'create') {
        $nombre = trim((string)($data['nombre'] ?? ''));
        $usuario = trim((string)($data['usuario'] ?? ''));
        $clave = (string)($data['clave'] ?? '');
        if ($nombre === '' || mb_strlen($nombre) > 100) respuestaUsuarios(400, ['exito'=>false, 'mensaje'=>'Escribe un nombre válido de máximo 100 caracteres.']);
        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $usuario)) respuestaUsuarios(400, ['exito'=>false, 'mensaje'=>'El usuario debe tener entre 3 y 50 caracteres: letras, números, punto, guion o guion bajo.']);
        if (strlen($clave) < 8) respuestaUsuarios(400, ['exito'=>false, 'mensaje'=>'La contraseña debe tener al menos 8 caracteres.']);

        // La aplicación crea cuentas de clientes, no nuevas cuentas de administrador.
        $r = $conexion->query("SELECT id FROM roles WHERE nombre = 'usuario' LIMIT 1");
        $rol = $r->fetch_assoc();
        if (!$rol) respuestaUsuarios(500, ['exito'=>false, 'mensaje'=>'No se encontró el rol usuario. Ejecuta la migración SQL incluida.']);
        $rolId = (int)$rol['id'];
        $hash = password_hash($clave, PASSWORD_DEFAULT);
        $stmt = $conexion->prepare('INSERT INTO usuarios (nombre, usuario, clave_hash, rol_id, activo) VALUES (?, ?, ?, ?, 1)');
        $stmt->bind_param('sssi', $nombre, $usuario, $hash, $rolId);
        $stmt->execute();
        $id = $stmt->insert_id;
        $stmt->close();
        respuestaUsuarios(201, ['exito'=>true, 'mensaje'=>'La cuenta de usuario se creó correctamente.', 'id'=>$id]);
    }

    if ($accion === 'update') {
        $id = usuarioObjetivo($data, $sesion);
        $nombre = trim((string)($data['nombre'] ?? ''));
        $usuario = trim((string)($data['usuario'] ?? ''));
        $clave = (string)($data['clave'] ?? '');
        if ($nombre === '' || mb_strlen($nombre) > 100) respuestaUsuarios(400, ['exito'=>false, 'mensaje'=>'Escribe un nombre válido de máximo 100 caracteres.']);
        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $usuario)) respuestaUsuarios(400, ['exito'=>false, 'mensaje'=>'El nombre de usuario no cumple el formato permitido.']);
        if ($clave !== '' && strlen($clave) < 8) respuestaUsuarios(400, ['exito'=>false, 'mensaje'=>'Si cambias la contraseña, debe tener al menos 8 caracteres.']);

        $check = $conexion->prepare('SELECT u.id, r.nombre AS rol FROM usuarios u INNER JOIN roles r ON r.id=u.rol_id WHERE u.id=? LIMIT 1');
        $check->bind_param('i', $id); $check->execute(); $actual = $check->get_result()->fetch_assoc(); $check->close();
        if (!$actual) respuestaUsuarios(404, ['exito'=>false, 'mensaje'=>'La cuenta que intentas editar ya no existe.']);

        if ($clave !== '') {
            $hash = password_hash($clave, PASSWORD_DEFAULT);
            $stmt = $conexion->prepare('UPDATE usuarios SET nombre=?, usuario=?, clave_hash=? WHERE id=?');
            $stmt->bind_param('sssi', $nombre, $usuario, $hash, $id);
        } else {
            $stmt = $conexion->prepare('UPDATE usuarios SET nombre=?, usuario=? WHERE id=?');
            $stmt->bind_param('ssi', $nombre, $usuario, $id);
        }
        $stmt->execute(); $stmt->close();
        respuestaUsuarios(200, ['exito'=>true, 'mensaje'=>'Los datos del usuario se actualizaron correctamente.']);
    }

    if ($accion === 'toggle') {
        $id = usuarioObjetivo($data, $sesion);
        $activo = filter_var($data['activo'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($activo, [0,1], true)) respuestaUsuarios(400, ['exito'=>false, 'mensaje'=>'El estado indicado no es válido.']);
        $check = $conexion->prepare('SELECT r.nombre AS rol FROM usuarios u INNER JOIN roles r ON r.id=u.rol_id WHERE u.id=? LIMIT 1');
        $check->bind_param('i', $id); $check->execute(); $actual = $check->get_result()->fetch_assoc(); $check->close();
        if (!$actual) respuestaUsuarios(404, ['exito'=>false, 'mensaje'=>'La cuenta no existe.']);
        $stmt = $conexion->prepare('UPDATE usuarios SET activo=? WHERE id=?');
        $stmt->bind_param('ii', $activo, $id); $stmt->execute(); $stmt->close();
        if ($activo === 0) {
            $stmt = $conexion->prepare('DELETE FROM sesiones WHERE usuario_id=?');
            $stmt->bind_param('i', $id); $stmt->execute(); $stmt->close();
        }
        respuestaUsuarios(200, ['exito'=>true, 'mensaje'=>$activo ? 'La cuenta se activó correctamente.' : 'La cuenta se desactivó y sus sesiones fueron cerradas.']);
    }

    if ($accion === 'delete') {
        $id = usuarioObjetivo($data, $sesion);
        $check = $conexion->prepare('SELECT r.nombre AS rol FROM usuarios u INNER JOIN roles r ON r.id=u.rol_id WHERE u.id=? LIMIT 1');
        $check->bind_param('i', $id); $check->execute(); $actual = $check->get_result()->fetch_assoc(); $check->close();
        if (!$actual) respuestaUsuarios(404, ['exito'=>false, 'mensaje'=>'La cuenta ya no existe.']);
        $conexion->begin_transaction();
        $stmt = $conexion->prepare('DELETE FROM sesiones WHERE usuario_id=?');
        $stmt->bind_param('i', $id); $stmt->execute(); $stmt->close();
        $stmt = $conexion->prepare('DELETE FROM usuarios WHERE id=?');
        $stmt->bind_param('i', $id); $stmt->execute(); $stmt->close();
        $conexion->commit();
        respuestaUsuarios(200, ['exito'=>true, 'mensaje'=>'La cuenta se eliminó correctamente.']);
    }

    respuestaUsuarios(400, ['exito'=>false, 'mensaje'=>'La operación solicitada no es válida.']);
} catch (mysqli_sql_exception $e) {
    if ($conexion->errno) { try { $conexion->rollback(); } catch (Throwable $ignored) {} }
    if ((int)$e->getCode() === 1062) respuestaUsuarios(409, ['exito'=>false, 'mensaje'=>'Ese nombre de usuario ya está registrado. Elige otro.']);
    if ((int)$e->getCode() === 1451 || (int)$e->getCode() === 1452) respuestaUsuarios(409, ['exito'=>false, 'mensaje'=>'No se puede eliminar esta cuenta porque tiene información relacionada. Desactívala en su lugar.']);
    respuestaUsuarios(500, ['exito'=>false, 'mensaje'=>'Ocurrió un error al gestionar la cuenta.']);
} catch (Throwable $e) {
    try { $conexion->rollback(); } catch (Throwable $ignored) {}
    respuestaUsuarios(500, ['exito'=>false, 'mensaje'=>'Ocurrió un error al gestionar la cuenta.']);
}
?>

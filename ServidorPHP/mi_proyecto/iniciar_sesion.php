
<?php
require_once "conexion.php";

header("Content-Type: application/json; charset=utf-8");

function responder($codigo, $datos) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    responder(405, ["exito" => false, "mensaje" => "Método no permitido"]);
}

$usuario = trim($_POST["usuario"] ?? "");
$clave = $_POST["clave"] ?? "";

if ($usuario === "" || $clave === "") {
    responder(400, ["exito" => false, "mensaje" => "Ingresa usuario y contraseña"]);
}

$sql = "SELECT u.id, u.nombre, u.usuario, u.clave_hash, u.activo, r.nombre AS rol
        FROM usuarios u
        INNER JOIN roles r ON r.id = u.rol_id
        WHERE u.usuario = ?
        LIMIT 1";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("s", $usuario);
$stmt->execute();

$resultado = $stmt->get_result();
$fila = $resultado->fetch_assoc();
$stmt->close();

if (!$fila || (int)$fila["activo"] !== 1 ||
    !password_verify($clave, $fila["clave_hash"])) {
    responder(401, ["exito" => false, "mensaje" => "Usuario o contraseña incorrectos"]);
}

// Generar token de sesión.
$token = bin2hex(random_bytes(32));
$tokenHash = hash("sha256", $token);
$expiracion = date("Y-m-d H:i:s", time() + (8 * 60 * 60));

$stmt = $conexion->prepare(
    "INSERT INTO sesiones (usuario_id, token_hash, fecha_expiracion)
     VALUES (?, ?, ?)"
);
$stmt->bind_param("iss", $fila["id"], $tokenHash, $expiracion);
$stmt->execute();
$stmt->close();

// Consultar permisos del rol.
$sqlPermisos = "SELECT p.codigo
                FROM permisos p
                INNER JOIN rol_permisos rp ON rp.permiso_id = p.id
                INNER JOIN usuarios u ON u.rol_id = rp.rol_id
                WHERE u.id = ?";

$stmt = $conexion->prepare($sqlPermisos);
$stmt->bind_param("i", $fila["id"]);
$stmt->execute();

$resultadoPermisos = $stmt->get_result();
$permisos = [];

while ($permiso = $resultadoPermisos->fetch_assoc()) {
    $permisos[] = $permiso["codigo"];
}
$stmt->close();

responder(200, [
    "exito" => true,
    "mensaje" => "Inicio de sesión correcto",
    "token" => $token,
    "usuario" => [
        "id" => (int)$fila["id"],
        "nombre" => $fila["nombre"],
        "usuario" => $fila["usuario"],
        "rol" => $fila["rol"],
        "permisos" => $permisos
    ]
]);
?>

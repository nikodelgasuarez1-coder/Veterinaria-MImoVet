<?php
require_once "conexion.php";
header("Content-Type: application/json; charset=utf-8");

if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
    http_response_code(405);
    echo json_encode(["exito" => false, "mensaje" => "Método no permitido."], JSON_UNESCAPED_UNICODE);
    exit;
}

$cabeceras = function_exists("getallheaders") ? getallheaders() : [];
$autorizacion = $cabeceras["Authorization"]
    ?? $cabeceras["authorization"]
    ?? $_SERVER["HTTP_AUTHORIZATION"]
    ?? "";

if (!preg_match('/^Bearer\s+(.+)$/i', $autorizacion, $coincidencias)) {
    http_response_code(401);
    echo json_encode(["exito" => false, "mensaje" => "Falta el token de sesión."], JSON_UNESCAPED_UNICODE);
    exit;
}

$tokenHash = hash("sha256", trim($coincidencias[1]));
$stmt = $conexion->prepare("DELETE FROM sesiones WHERE token_hash = ?");
$stmt->bind_param("s", $tokenHash);
$stmt->execute();
$stmt->close();

echo json_encode(["exito" => true, "mensaje" => "Sesión cerrada correctamente."], JSON_UNESCAPED_UNICODE);
?>

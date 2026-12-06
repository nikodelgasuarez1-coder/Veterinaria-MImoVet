
<?php
require_once "conexion.php";
require_once "validar_sesion.php";

$sesion = validarSesion($conexion, "mascotas.consultar");

header("Content-Type: application/json; charset=utf-8");

try {
    if ($sesion["rol"] === "administrador") {
        $sql = "SELECT
                    m.id,
                    m.nombre,
                    m.raza,
                    m.edad,
                    m.foto_url,
                    m.usuario_id,
                    COALESCE(u.nombre, 'Sin propietario') AS propietario
                FROM mascotas m
                LEFT JOIN usuarios u ON u.id = m.usuario_id
                ORDER BY m.id DESC";

        $consulta = $conexion->prepare($sql);
    } else {
        $sql = "SELECT
                    m.id,
                    m.nombre,
                    m.raza,
                    m.edad,
                    m.foto_url,
                    m.usuario_id,
                    u.nombre AS propietario
                FROM mascotas m
                LEFT JOIN usuarios u ON u.id = m.usuario_id
                WHERE m.usuario_id = ?
                ORDER BY m.id DESC";

        $consulta = $conexion->prepare($sql);
        $consulta->bind_param("i", $sesion["id"]);
    }

    $consulta->execute();
    $resultado = $consulta->get_result();

    $mascotas = [];

    while ($fila = $resultado->fetch_assoc()) {
        $mascotas[] = $fila;
    }

    echo json_encode($mascotas, JSON_UNESCAPED_UNICODE);

    $consulta->close();

} catch (Throwable $e) {
    http_response_code(500);

    echo json_encode([
        "exito" => false,
        "mensaje" => "No se pudieron consultar las mascotas."
    ], JSON_UNESCAPED_UNICODE);
}
?>

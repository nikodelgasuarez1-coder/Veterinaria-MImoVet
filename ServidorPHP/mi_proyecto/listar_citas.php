
<?php
require_once "conexion.php";
require_once "validar_sesion.php";

$sesion = validarSesion($conexion, "citas.consultar");

header("Content-Type: application/json; charset=utf-8");

try {
    $sql = "SELECT
                c.id,
                c.mascota_id,
                m.nombre AS mascota,
                m.raza,
                c.fecha,
                c.hora,
                c.motivo,
                c.estado,
                COALESCE(u.nombre, 'Sin propietario') AS propietario
            FROM citas c
            INNER JOIN mascotas m ON m.id = c.mascota_id
            LEFT JOIN usuarios u ON u.id = m.usuario_id";

    if ($sesion["rol"] !== "administrador") {
        $sql .= " WHERE m.usuario_id = ?";
    }

    $sql .= " ORDER BY c.fecha DESC, c.hora DESC";

    $consulta = $conexion->prepare($sql);

    if ($sesion["rol"] !== "administrador") {
        $usuarioId = (int) $sesion["id"];
        $consulta->bind_param("i", $usuarioId);
    }

    $consulta->execute();
    $resultado = $consulta->get_result();

    $citas = [];

    while ($fila = $resultado->fetch_assoc()) {
        $citas[] = $fila;
    }

    echo json_encode($citas, JSON_UNESCAPED_UNICODE);
    $consulta->close();

} catch (Throwable $e) {
    http_response_code(500);

    echo json_encode([
        "exito" => false,
        "mensaje" => "No se pudieron consultar las citas."
    ], JSON_UNESCAPED_UNICODE);
}
?>

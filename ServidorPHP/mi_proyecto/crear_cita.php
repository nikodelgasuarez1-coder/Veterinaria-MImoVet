
<?php
require_once "conexion.php";
require_once "validar_sesion.php";

header("Content-Type: application/json; charset=utf-8");
date_default_timezone_set("America/Bogota");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    responderAPI(405, [
        "exito" => false,
        "mensaje" => "Método no permitido."
    ]);
}

$sesion = validarSesion($conexion, "citas.registrar");

$mascotaId = filter_var(
    $_POST["mascota_id"] ?? null,
    FILTER_VALIDATE_INT
);

$fecha = trim($_POST["fecha"] ?? "");
$hora = trim($_POST["hora"] ?? "");
$motivo = trim($_POST["motivo"] ?? "");

$fechaValida = DateTime::createFromFormat("!Y-m-d", $fecha);
$horaValida = DateTime::createFromFormat("!H:i", $hora);

if ($fechaValida && $fechaValida->format("Y-m-d") === $fecha && (($fecha < date("Y-m-d") || ($fecha === date("Y-m-d") && $hora <= date("H:i"))) || (int)$fechaValida->format("N") === 6 || !in_array($hora, ["08:00","09:00","10:00","11:00","12:00","13:00","14:00","15:00","16:00"], true))) {
    responderAPI(400, ["exito" => false, "mensaje" => "La fecha ya pasó o la veterinaria no atiende en ese horario."]);
}
if (!$mascotaId || $mascotaId <= 0 ||
    !$fechaValida || $fechaValida->format("Y-m-d") !== $fecha ||
    !$horaValida || $horaValida->format("H:i") !== $hora ||
    $motivo === "" || mb_strlen($motivo) > 255) {
    responderAPI(400, [
        "exito" => false,
        "mensaje" => "Verifica la mascota, fecha, hora y motivo."
    ]);
}

try {
    // Verificar que la mascota exista y que el usuario pueda usarla.
    if ($sesion["rol"] === "administrador") {
        $consulta = $conexion->prepare(
            "SELECT id FROM mascotas WHERE id = ?"
        );
        $consulta->bind_param("i", $mascotaId);
    } else {
        $usuarioId = (int) $sesion["id"];

        $consulta = $conexion->prepare(
            "SELECT id FROM mascotas
             WHERE id = ? AND usuario_id = ?"
        );
        $consulta->bind_param("ii", $mascotaId, $usuarioId);
    }

    $consulta->execute();
    $resultado = $consulta->get_result();
    $existeMascota = $resultado->num_rows > 0;
    $consulta->close();

    if (!$existeMascota) {
        responderAPI(403, [
            "exito" => false,
            "mensaje" => "La mascota no existe o no tienes permiso para seleccionarla."
        ]);
    }

    $conexion->begin_transaction();
    $ocupada = $conexion->prepare("SELECT id FROM citas WHERE fecha = ? AND hora = ? AND estado NOT IN ('Cancelada', 'Cancelado') LIMIT 1 FOR UPDATE");
    $ocupada->bind_param("ss", $fecha, $hora);
    $ocupada->execute();
    $hayCita = $ocupada->get_result()->num_rows > 0;
    $ocupada->close();
    if ($hayCita) { $conexion->rollback(); responderAPI(409, ["exito" => false, "mensaje" => "Ese horario ya está ocupado."]); }

    $estado = "Pendiente";

    $consulta = $conexion->prepare(
        "INSERT INTO citas (mascota_id, fecha, hora, motivo, estado)
         VALUES (?, ?, ?, ?, ?)"
    );

    $consulta->bind_param(
        "issss",
        $mascotaId,
        $fecha,
        $hora,
        $motivo,
        $estado
    );

    $consulta->execute();
    $consulta->close();
    $conexion->commit();

    responderAPI(200, [
        "exito" => true,
        "mensaje" => "Cita registrada correctamente."
    ]);

} catch (Throwable $e) {
    try { $conexion->rollback(); } catch (Throwable $ignored) {}
    responderAPI(500, [
        "exito" => false,
        "mensaje" => "No se pudo registrar la cita."
    ]);
}
?>

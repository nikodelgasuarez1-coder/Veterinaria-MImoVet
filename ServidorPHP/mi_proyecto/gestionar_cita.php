<?php
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/validar_sesion.php";
date_default_timezone_set("America/Bogota");

$sesion = validarSesion($conexion, "citas.consultar");
if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
    responderAPI(405, ["exito" => false, "mensaje" => "Método no permitido."]);
}
$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) $data = $_POST;
$accion = trim((string)($data["action"] ?? ""));
$id = filter_var($data["id"] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1 || !in_array($accion, ["cancelar", "reprogramar", "estado"], true)) {
    responderAPI(400, ["exito" => false, "mensaje" => "Solicitud de cita no válida."]);
}
try {
    $sql = "SELECT c.id,c.fecha,c.hora,c.estado,m.usuario_id FROM citas c
            INNER JOIN mascotas m ON m.id=c.mascota_id WHERE c.id=? LIMIT 1";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $id); $stmt->execute();
    $cita = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$cita) responderAPI(404, ["exito" => false, "mensaje" => "No se encontró la cita."]);
    $admin = ($sesion["rol"] === "administrador");
    if (!$admin && (int)$cita["usuario_id"] !== (int)$sesion["id"]) {
        responderAPI(403, ["exito" => false, "mensaje" => "No tienes permiso para modificar esta cita."]);
    }
    if ($accion === "estado") {
        if (!$admin) responderAPI(403, ["exito" => false, "mensaje" => "Solo administración puede cambiar el estado de una cita."]);
        $estado = trim((string)($data["estado"] ?? ""));
        if (!in_array($estado, ["Pendiente", "Confirmada", "Atendida", "Cancelada"], true))
            responderAPI(400, ["exito" => false, "mensaje" => "Estado no válido."]);
        $stmt = $conexion->prepare("UPDATE citas SET estado=? WHERE id=?");
        $stmt->bind_param("si", $estado, $id); $stmt->execute(); $stmt->close();
        responderAPI(200, ["exito" => true, "mensaje" => "Estado de la cita actualizado."]);
    }
    if (in_array($cita["estado"], ["Cancelada", "Cancelado", "Atendida"], true))
        responderAPI(409, ["exito" => false, "mensaje" => "Esta cita ya no se puede modificar."]);
    if ($accion === "cancelar") {
        $stmt = $conexion->prepare("UPDATE citas SET estado='Cancelada' WHERE id=?");
        $stmt->bind_param("i", $id); $stmt->execute(); $stmt->close();
        responderAPI(200, ["exito" => true, "mensaje" => "La cita fue cancelada."]);
    }
    $fecha = trim((string)($data["fecha"] ?? ""));
    $hora = trim((string)($data["hora"] ?? ""));
    $f = DateTime::createFromFormat("!Y-m-d", $fecha);
    $h = DateTime::createFromFormat("!H:i", $hora);
    if (!$f || $f->format("Y-m-d") !== $fecha || $fecha < date("Y-m-d") || ($fecha === date("Y-m-d") && $hora <= date("H:i")) ||
        (int)$f->format("N") === 6 || !$h || $h->format("H:i") !== $hora ||
        !in_array($hora, ["08:00","09:00","10:00","11:00","12:00","13:00","14:00","15:00","16:00"], true)) {
        responderAPI(400, ["exito" => false, "mensaje" => "Fecha u horario no disponible."]);
    }
    $conexion->begin_transaction();
    $stmt = $conexion->prepare("SELECT id FROM citas WHERE fecha=? AND hora=? AND id<>? AND estado NOT IN ('Cancelada','Cancelado') LIMIT 1 FOR UPDATE");
    $stmt->bind_param("ssi", $fecha, $hora, $id); $stmt->execute();
    $ocupada = $stmt->get_result()->num_rows > 0; $stmt->close();
    if ($ocupada) { $conexion->rollback(); responderAPI(409, ["exito" => false, "mensaje" => "Ese horario ya está ocupado."]); }
    $estado = "Pendiente";
    $stmt = $conexion->prepare("UPDATE citas SET fecha=?,hora=?,estado=? WHERE id=?");
    $stmt->bind_param("sssi", $fecha, $hora, $estado, $id); $stmt->execute(); $stmt->close(); $conexion->commit();
    responderAPI(200, ["exito" => true, "mensaje" => "La cita fue reprogramada.", "fecha" => $fecha, "hora" => $hora]);
} catch (Throwable $e) {
    try { $conexion->rollback(); } catch (Throwable $ignored) {}
    error_log("gestionar_cita.php: " . $e->getMessage());
    responderAPI(500, ["exito" => false, "mensaje" => "No se pudo actualizar la cita."]);
}
?>

<?php
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('America/Bogota');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/validar_sesion.php';
$sesion = validarSesion($conexion, 'citas.consultar');
function respuestaHorarios($codigo, $datos) { http_response_code($codigo); echo json_encode($datos, JSON_UNESCAPED_UNICODE); exit; }
$fecha = trim($_GET['fecha'] ?? '');
$dt = DateTime::createFromFormat('!Y-m-d', $fecha);
if (!$dt || $dt->format('Y-m-d') !== $fecha) respuestaHorarios(400, ['exito'=>false,'mensaje'=>'Fecha no válida.']);
if ($fecha < date('Y-m-d')) respuestaHorarios(400, ['exito'=>false,'mensaje'=>'No se permiten fechas anteriores a hoy.']);
if ((int)$dt->format('N') === 6) respuestaHorarios(400, ['exito'=>false,'mensaje'=>'La veterinaria no atiende los sábados.']);
$stmt = $conexion->prepare("SELECT hora FROM citas WHERE fecha = ? AND estado NOT IN ('Cancelada','Cancelado')");
if (!$stmt) respuestaHorarios(500, ['exito'=>false,'mensaje'=>'No se pudieron consultar horarios.']);
$stmt->bind_param('s', $fecha); $stmt->execute(); $result = $stmt->get_result();
$slots = []; for ($h=8; $h<=16; $h++) $slots[] = sprintf('%02d:00', $h);
$ocupadas = [];
while ($row = $result->fetch_assoc()) {
    $start = strtotime($row['hora']); $end = $start + 3600;
    foreach ($slots as $slot) {
        $slotStart = strtotime($slot . ':00'); $slotEnd = $slotStart + 3600;
        if ($slotStart < $end && $slotEnd > $start) $ocupadas[$slot] = true;
    }
}
$stmt->close();
respuestaHorarios(200, ['exito'=>true, 'fecha'=>$fecha, 'horas'=>array_values(array_keys($ocupadas))]);
?>

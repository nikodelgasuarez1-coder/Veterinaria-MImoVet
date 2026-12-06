<?php
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/validar_sesion.php";

$sesion = validarSesion($conexion, "mascotas.consultar");
function historialFechaValida($v) {
    if ($v === null || $v === "") return null;
    $d = DateTime::createFromFormat("!Y-m-d", $v);
    return $d && $d->format("Y-m-d") === $v ? $v : false;
}
if (($_SERVER["REQUEST_METHOD"] ?? "") === "GET") {
    $petId = filter_var($_GET["mascota_id"] ?? null, FILTER_VALIDATE_INT);
    if (!$petId || $petId < 1) responderAPI(400, ["exito"=>false,"mensaje"=>"Selecciona una mascota válida."]);
    if ($sesion["rol"] === "administrador") {
        $check = $conexion->prepare("SELECT id FROM mascotas WHERE id=?");
        $check->bind_param("i", $petId);
    } else {
        $uid = (int)$sesion["id"];
        $check = $conexion->prepare("SELECT id FROM mascotas WHERE id=? AND usuario_id=?");
        $check->bind_param("ii", $petId, $uid);
    }
    $check->execute(); $owned = $check->get_result()->num_rows > 0; $check->close();
    if (!$owned) responderAPI(404, ["exito"=>false,"mensaje"=>"No se encontró la mascota."]);
    $stmt = $conexion->prepare("SELECT id,tipo,descripcion,fecha_evento,proxima_fecha,fecha_creacion FROM historial_medico WHERE mascota_id=? ORDER BY fecha_evento DESC,id DESC");
    $stmt->bind_param("i", $petId); $stmt->execute(); $r=$stmt->get_result(); $rows=[];
    while($row=$r->fetch_assoc()) $rows[]=$row;
    $stmt->close(); responderAPI(200, ["exito"=>true,"historial"=>$rows]);
}
if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") responderAPI(405, ["exito"=>false,"mensaje"=>"Método no permitido."]);
$data=json_decode(file_get_contents("php://input"),true); if(!is_array($data)) $data=$_POST;
$petId=filter_var($data["mascota_id"]??null,FILTER_VALIDATE_INT);
$tipo=trim((string)($data["tipo"]??""));
$descripcion=trim((string)($data["descripcion"]??""));
$fecha=trim((string)($data["fecha_evento"]??""));
$proxima=isset($data["proxima_fecha"]) && trim((string)$data["proxima_fecha"])!=="" ? trim((string)$data["proxima_fecha"]) : null;
$f=historialFechaValida($fecha); $p=historialFechaValida($proxima);
if(!$petId||$petId<1||$tipo===""||mb_strlen($tipo)>50||$descripcion===""||mb_strlen($descripcion)>1000||$f===false||!$f||$f>date("Y-m-d")||$p===false||($p!==null&&$p<$f))
    responderAPI(400,["exito"=>false,"mensaje"=>"Revisa el tipo, descripción y fechas del registro."]);
if($sesion["rol"]==="administrador"){$check=$conexion->prepare("SELECT id FROM mascotas WHERE id=?");$check->bind_param("i",$petId);}
else{$uid=(int)$sesion["id"];$check=$conexion->prepare("SELECT id FROM mascotas WHERE id=? AND usuario_id=?");$check->bind_param("ii",$petId,$uid);}
$check->execute();$owned=$check->get_result()->num_rows>0;$check->close();
if(!$owned) responderAPI(404,["exito"=>false,"mensaje"=>"No se encontró la mascota."]);
try{$uid=(int)$sesion["id"];$stmt=$conexion->prepare("INSERT INTO historial_medico(mascota_id,usuario_id,tipo,descripcion,fecha_evento,proxima_fecha) VALUES(?,?,?,?,?,?)");$stmt->bind_param("iissss",$petId,$uid,$tipo,$descripcion,$f,$p);$stmt->execute();$id=$stmt->insert_id;$stmt->close();responderAPI(201,["exito"=>true,"mensaje"=>"Registro clínico guardado.","id"=>$id]);}
catch(Throwable $e){error_log("historial_medico.php: ".$e->getMessage());responderAPI(500,["exito"=>false,"mensaje"=>"No se pudo guardar el registro clínico."]);}
?>

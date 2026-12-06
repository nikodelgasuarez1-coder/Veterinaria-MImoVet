<?php
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/validar_sesion.php";
$sesion=validarSesion($conexion,"usuarios.administrar");
if(($_SERVER["REQUEST_METHOD"]??"")!=="POST") responderAPI(405,["exito"=>false,"mensaje"=>"Método no permitido."]);
$data=json_decode(file_get_contents("php://input"),true);if(!is_array($data))$data=$_POST;
$id=filter_var($data["pedido_id"]??null,FILTER_VALIDATE_INT);
$estado=trim((string)($data["estado"]??""));
$permitidos=["Pendiente","En preparación","En camino","Entregado","Cancelado"];
if(!$id||$id<1||!in_array($estado,$permitidos,true))responderAPI(400,["exito"=>false,"mensaje"=>"Pedido o estado no válido."]);
try{$stmt=$conexion->prepare("UPDATE pedidos SET estado=? WHERE id=?");$stmt->bind_param("si",$estado,$id);$stmt->execute();$n=$stmt->affected_rows;$stmt->close();if(!$n){$stmt=$conexion->prepare("SELECT id FROM pedidos WHERE id=?");$stmt->bind_param("i",$id);$stmt->execute();$exists=$stmt->get_result()->num_rows>0;$stmt->close();if(!$exists)responderAPI(404,["exito"=>false,"mensaje"=>"No se encontró el pedido."]);}responderAPI(200,["exito"=>true,"mensaje"=>"Estado del pedido actualizado."]);}
catch(Throwable $e){error_log("gestionar_pedido.php: ".$e->getMessage());responderAPI(500,["exito"=>false,"mensaje"=>"No se pudo actualizar el pedido."]);}
?>

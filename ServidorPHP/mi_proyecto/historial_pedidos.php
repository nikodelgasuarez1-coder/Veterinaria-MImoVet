<?php
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/validar_sesion.php";
$sesion=validarSesion($conexion,"carrito.usar");
try {
    $sql="SELECT p.id,p.fecha,p.total,p.estado,p.direccion_envio,p.metodo_pago,
                 u.nombre AS cliente,dp.producto_id,pr.nombre AS producto,
                 dp.cantidad,dp.precio_unitario
          FROM pedidos p INNER JOIN usuarios u ON u.id=p.usuario_id
          LEFT JOIN detalle_pedido dp ON dp.pedido_id=p.id
          LEFT JOIN productos pr ON pr.id=dp.producto_id";
    if($sesion["rol"]!=="administrador") $sql.=" WHERE p.usuario_id=?";
    $sql.=" ORDER BY p.fecha DESC,p.id DESC";
    $stmt=$conexion->prepare($sql);
    if($sesion["rol"]!=="administrador"){$uid=(int)$sesion["id"];$stmt->bind_param("i",$uid);}
    $stmt->execute();$r=$stmt->get_result();$orders=[];
    while($row=$r->fetch_assoc()){
        $id=(int)$row["id"];
        if(!isset($orders[$id])) $orders[$id]=[
            "id"=>$id,"fecha"=>$row["fecha"],"total"=>(float)$row["total"],
            "estado"=>$row["estado"],"direccion"=>$row["direccion_envio"],
            "metodo_pago"=>$row["metodo_pago"],"cliente"=>$row["cliente"],"items"=>[]
        ];
        if($row["producto_id"]!==null) $orders[$id]["items"][]=[
            "producto_id"=>(int)$row["producto_id"],"nombre"=>$row["producto"],
            "cantidad"=>(int)$row["cantidad"],"precio_unitario"=>(float)$row["precio_unitario"]
        ];
    }
    $stmt->close();responderAPI(200,["exito"=>true,"pedidos"=>array_values($orders)]);
}catch(Throwable $e){error_log("historial_pedidos.php: ".$e->getMessage());responderAPI(500,["exito"=>false,"mensaje"=>"No se pudo consultar el historial de pedidos."]);}
?>

<?php
header("Content-Type: application/json; charset=UTF-8");
require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/validar_sesion.php";

$sesion = validarSesion($conexion, "carrito.usar");
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    responderAPI(405, ["exito" => false, "mensaje" => "Método no permitido."]);
}

$entrada = json_decode(file_get_contents("php://input"), true);
if (!is_array($entrada)) {
    responderAPI(400, ["exito" => false, "mensaje" => "La solicitud no contiene datos válidos."]);
}
$items = $entrada["items"] ?? [];
$metodoPago = trim((string)($entrada["metodo_pago"] ?? ""));
$direccion = trim((string)($entrada["direccion"] ?? ""));
$metodosPermitidos = ["Efectivo (pendiente)", "Transferencia simulada (pendiente)"];

if (!is_array($items) || count($items) === 0) {
    responderAPI(400, ["exito" => false, "mensaje" => "El carrito está vacío."]);
}
if (!in_array($metodoPago, $metodosPermitidos, true)) {
    responderAPI(400, ["exito" => false, "mensaje" => "Selecciona un método de pago válido."]);
}
if ($direccion === "" || mb_strlen($direccion) > 255) {
    responderAPI(400, ["exito" => false, "mensaje" => "Ingresa una dirección de entrega válida (máximo 255 caracteres)."]);
}

$cantidades = [];
foreach ($items as $item) {
    $id = filter_var($item["id"] ?? null, FILTER_VALIDATE_INT);
    $cantidad = filter_var($item["cantidad"] ?? null, FILTER_VALIDATE_INT);
    if (!$id || !$cantidad || $cantidad < 1 || $cantidad > 99) {
        responderAPI(400, ["exito" => false, "mensaje" => "Hay un producto o una cantidad no válida."]);
    }
    $cantidades[$id] = ($cantidades[$id] ?? 0) + $cantidad;
    if ($cantidades[$id] > 99) {
        responderAPI(400, ["exito" => false, "mensaje" => "La cantidad máxima por producto es 99."]);
    }
}

try {
    $conexion->begin_transaction();
    $productosPedido = [];
    $total = 0.0;
    $stmtProducto = $conexion->prepare("SELECT id, nombre, precio FROM productos WHERE id = ? AND activo = 1 FOR UPDATE");
    foreach ($cantidades as $id => $cantidad) {
        $stmtProducto->bind_param("i", $id);
        $stmtProducto->execute();
        $producto = $stmtProducto->get_result()->fetch_assoc();
        if (!$producto) {
            throw new RuntimeException("Uno de los productos ya no está disponible. Actualiza la carta e inténtalo nuevamente.");
        }
        $precio = (float)$producto["precio"];
        $subtotal = $precio * $cantidad;
        $total += $subtotal;
        $productosPedido[] = [
            "id" => (int)$producto["id"],
            "nombre" => $producto["nombre"],
            "precio" => $precio,
            "cantidad" => $cantidad
        ];
    }
    $stmtProducto->close();

    $estado = "Pendiente";
    $usuarioId = (int)$sesion["id"];
    $stmtPedido = $conexion->prepare("INSERT INTO pedidos (usuario_id, total, estado, direccion_envio, metodo_pago) VALUES (?, ?, ?, ?, ?)");
    $stmtPedido->bind_param("idsss", $usuarioId, $total, $estado, $direccion, $metodoPago);
    $stmtPedido->execute();
    $pedidoId = (int)$conexion->insert_id;
    $stmtPedido->close();

    $stmtDetalle = $conexion->prepare("INSERT INTO detalle_pedido (pedido_id, producto_id, cantidad, precio_unitario) VALUES (?, ?, ?, ?)");
    foreach ($productosPedido as $producto) {
        $idProducto = $producto["id"];
        $cantidad = $producto["cantidad"];
        $precio = $producto["precio"];
        $stmtDetalle->bind_param("iiid", $pedidoId, $idProducto, $cantidad, $precio);
        $stmtDetalle->execute();
    }
    $stmtDetalle->close();
    $conexion->commit();

    responderAPI(201, [
        "exito" => true,
        "mensaje" => "Compra registrada. El pedido quedó pendiente de pago.",
        "pedido_id" => $pedidoId,
        "estado" => $estado,
        "metodo_pago" => $metodoPago,
        "total" => round($total, 2),
        "productos" => $productosPedido
    ]);
} catch (Throwable $e) {
    try { $conexion->rollback(); } catch (Throwable $ignorado) {}
    error_log("finalizar_compra.php: " . $e->getMessage());
    $mensaje = $e instanceof RuntimeException
        ? $e->getMessage()
        : "No se pudo registrar la compra. Verifica la base de datos e inténtalo nuevamente.";
    responderAPI(500, ["exito" => false, "mensaje" => $mensaje]);
}
?>


<?php

header("Content-Type: application/json; charset=UTF-8");

try {
    require_once __DIR__ . "/conexion.php";
    require_once __DIR__ . "/validar_sesion.php";
    validarSesion($conexion, "productos.consultar");

    $sql = "SELECT id, nombre, categoria, descripcion, imagen_url, precio
            FROM productos
            WHERE activo = 1
            ORDER BY id ASC";

    $resultado = $conexion->query($sql);

    $productos = [];

    while ($fila = $resultado->fetch_assoc()) {
        $productos[] = [
            "id" => (int) $fila["id"],
            "nombre" => $fila["nombre"],
            "categoria" => $fila["categoria"],
            "descripcion" => $fila["descripcion"],
            "imagen_url" => $fila["imagen_url"],
            "precio" => (float) $fila["precio"]
        ];
    }

    echo json_encode(
        $productos,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    $resultado->free();
    $conexion->close();

} catch (Throwable $e) {
    http_response_code(500);

    error_log($e->getMessage());

    echo json_encode([
        "error" => "No se pudieron consultar los productos"
    ]);
}
?>


<?php

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$servidor = "localhost";
$usuario = "root";
$password = "";
$base_datos = "app";

try {
    $conexion = new mysqli(
        $servidor,
        $usuario,
        $password,
        $base_datos
    );

    $conexion->set_charset("utf8mb4");

} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die("Error de conexión a la base de datos");
}
?>


<?php
require_once "conexion.php";
require_once "validar_sesion.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Error: Método no permitido.");
}

$sesion = validarSesion($conexion, "mascotas.registrar");

$nombre = trim($_POST["nombre"] ?? "");
$raza = trim($_POST["raza"] ?? "");
$edad = filter_var($_POST["edad"] ?? null, FILTER_VALIDATE_INT);

if ($nombre === "" || $raza === "" || $edad === false
    || $edad === null || $edad < 0 || $edad > 100) {
    http_response_code(400);
    exit("Error: Verifica los datos de la mascota.");
}

$usuarioId = (int) $sesion["id"];

try {
    $sql = "INSERT INTO mascotas
            (usuario_id, nombre, raza, edad)
            VALUES (?, ?, ?, ?)";

    $consulta = $conexion->prepare($sql);
    $consulta->bind_param(
        "issi",
        $usuarioId,
        $nombre,
        $raza,
        $edad
    );

    $consulta->execute();
    $consulta->close();

    echo "OK: Mascota guardada correctamente";

} catch (Throwable $e) {
    http_response_code(500);
    echo "Error: No se pudo guardar la mascota.";
}
?>

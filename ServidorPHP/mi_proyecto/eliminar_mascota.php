
<?php
require_once "conexion.php";
require_once "validar_sesion.php";

header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    responderAPI(405, [
        "exito" => false,
        "mensaje" => "Método no permitido."
    ]);
}

$sesion = validarSesion($conexion, "mascotas.eliminar");

$id = filter_var($_POST["id"] ?? null, FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    responderAPI(400, [
        "exito" => false,
        "mensaje" => "Identificador de mascota inválido."
    ]);
}

try {
    if ($sesion["rol"] === "administrador") {
        $sql = "DELETE FROM mascotas WHERE id = ?";
        $consulta = $conexion->prepare($sql);
        $consulta->bind_param("i", $id);
    } else {
        $usuarioId = (int) $sesion["id"];

        $sql = "DELETE FROM mascotas
                WHERE id = ? AND usuario_id = ?";

        $consulta = $conexion->prepare($sql);
        $consulta->bind_param("ii", $id, $usuarioId);
    }

    $consulta->execute();
    $afectadas = $consulta->affected_rows;
    $consulta->close();

    if ($afectadas > 0) {
        responderAPI(200, [
            "exito" => true,
            "mensaje" => "Mascota eliminada correctamente."
        ]);
    }

    responderAPI(404, [
        "exito" => false,
        "mensaje" => "No se encontró la mascota o no tienes permiso para eliminarla."
    ]);

} catch (Throwable $e) {
    responderAPI(500, [
        "exito" => false,
        "mensaje" => "No se pudo eliminar la mascota."
    ]);
}
?>

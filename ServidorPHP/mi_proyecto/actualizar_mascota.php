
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

$sesion = validarSesion($conexion, "mascotas.editar");

$id = filter_var($_POST["id"] ?? null, FILTER_VALIDATE_INT);
$nombre = trim($_POST["nombre"] ?? "");
$raza = trim($_POST["raza"] ?? "");
$edad = filter_var($_POST["edad"] ?? null, FILTER_VALIDATE_INT);

if (!$id || $nombre === "" || $raza === ""
    || $edad === false || $edad === null
    || $edad < 0 || $edad > 100) {
    responderAPI(400, [
        "exito" => false,
        "mensaje" => "Verifica los datos enviados."
    ]);
}

try {
    if ($sesion["rol"] === "administrador") {
        $sql = "UPDATE mascotas
                SET nombre = ?, raza = ?, edad = ?
                WHERE id = ?";

        $consulta = $conexion->prepare($sql);
        $consulta->bind_param(
            "ssii",
            $nombre,
            $raza,
            $edad,
            $id
        );
    } else {
        $usuarioId = (int) $sesion["id"];

        $sql = "UPDATE mascotas
                SET nombre = ?, raza = ?, edad = ?
                WHERE id = ? AND usuario_id = ?";

        $consulta = $conexion->prepare($sql);
        $consulta->bind_param(
            "ssiii",
            $nombre,
            $raza,
            $edad,
            $id,
            $usuarioId
        );
    }

    $consulta->execute();
    $afectadas = $consulta->affected_rows;
    $consulta->close();

    if ($afectadas > 0) {
        responderAPI(200, [
            "exito" => true,
            "mensaje" => "Mascota actualizada correctamente."
        ]);
    }

    // affected_rows puede ser 0 si la mascota existe pero los valores no cambiaron.
    if ($sesion["rol"] === "administrador") {
        $verificar = $conexion->prepare("SELECT id FROM mascotas WHERE id = ?");
        $verificar->bind_param("i", $id);
    } else {
        $usuarioId = (int) $sesion["id"];
        $verificar = $conexion->prepare(
            "SELECT id FROM mascotas WHERE id = ? AND usuario_id = ?"
        );
        $verificar->bind_param("ii", $id, $usuarioId);
    }
    $verificar->execute();
    $existe = $verificar->get_result()->num_rows > 0;
    $verificar->close();

    if ($existe) {
        responderAPI(200, [
            "exito" => true,
            "mensaje" => "Los datos de la mascota ya estaban actualizados."
        ]);
    }

    responderAPI(404, [
        "exito" => false,
        "mensaje" => "No se encontró la mascota o no tienes permiso para modificarla."
    ]);

} catch (Throwable $e) {
    responderAPI(500, [
        "exito" => false,
        "mensaje" => "No se pudo actualizar la mascota."
    ]);
}
?>


<?php

function responderAPI($codigo, $datos) {
    http_response_code($codigo);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function validarSesion($conexion, $permisoRequerido = null) {
    $cabeceras = function_exists("getallheaders")
        ? getallheaders()
        : [];

    $autorizacion = $cabeceras["Authorization"]
        ?? $cabeceras["authorization"]
        ?? $_SERVER["HTTP_AUTHORIZATION"]
        ?? "";

    if (!preg_match('/^Bearer\s+(.+)$/i', $autorizacion, $coincidencias)) {
        responderAPI(401, [
            "exito" => false,
            "mensaje" => "Falta el token de sesión."
        ]);
    }

    $tokenHash = hash("sha256", trim($coincidencias[1]));

    $sql = "SELECT u.id, u.nombre, u.usuario, r.nombre AS rol
            FROM sesiones s
            INNER JOIN usuarios u ON u.id = s.usuario_id
            INNER JOIN roles r ON r.id = u.rol_id
            WHERE s.token_hash = ?
              AND s.fecha_expiracion > NOW()
              AND u.activo = 1
            LIMIT 1";

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $usuario = $resultado->fetch_assoc();
    $stmt->close();

    if (!$usuario) {
        responderAPI(401, [
            "exito" => false,
            "mensaje" => "La sesión ha expirado o no es válida."
        ]);
    }

    $permisos = [];

    $sqlPermisos = "SELECT p.codigo
                    FROM permisos p
                    INNER JOIN rol_permisos rp ON rp.permiso_id = p.id
                    INNER JOIN usuarios u ON u.rol_id = rp.rol_id
                    WHERE u.id = ?";

    $stmt = $conexion->prepare($sqlPermisos);
    $stmt->bind_param("i", $usuario["id"]);
    $stmt->execute();
    $resultadoPermisos = $stmt->get_result();

    while ($fila = $resultadoPermisos->fetch_assoc()) {
        $permisos[] = $fila["codigo"];
    }

    $stmt->close();

    if ($permisoRequerido !== null &&
        !in_array($permisoRequerido, $permisos, true)) {
        responderAPI(403, [
            "exito" => false,
            "mensaje" => "No tienes permiso para realizar esta operación."
        ]);
    }

    $usuario["id"] = (int)$usuario["id"];
    $usuario["permisos"] = $permisos;

    return $usuario;
}
?>

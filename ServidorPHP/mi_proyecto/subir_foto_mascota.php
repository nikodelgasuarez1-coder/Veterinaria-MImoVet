<?php
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/validar_sesion.php";
$sesion=validarSesion($conexion,"mascotas.editar");
if(($_SERVER["REQUEST_METHOD"]??"")!=="POST")responderAPI(405,["exito"=>false,"mensaje"=>"Método no permitido."]);
$id=filter_var($_POST["mascota_id"]??null,FILTER_VALIDATE_INT);
if(!$id||$id<1||empty($_FILES["foto"])||!is_uploaded_file($_FILES["foto"]["tmp_name"]))responderAPI(400,["exito"=>false,"mensaje"=>"Selecciona una foto válida."]);
$f=$_FILES["foto"];
if(($f["error"]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||$f["size"]>5*1024*1024)responderAPI(400,["exito"=>false,"mensaje"=>"La imagen debe pesar máximo 5 MB."]);
$fi=new finfo(FILEINFO_MIME_TYPE);$mime=$fi->file($f["tmp_name"]);$exts=["image/jpeg"=>"jpg","image/png"=>"png","image/webp"=>"webp"];
if(!isset($exts[$mime]))responderAPI(415,["exito"=>false,"mensaje"=>"Usa una imagen JPG, PNG o WebP."]);
if($sesion["rol"]==="administrador"){$check=$conexion->prepare("SELECT foto_url FROM mascotas WHERE id=?");$check->bind_param("i",$id);}
else{$uid=(int)$sesion["id"];$check=$conexion->prepare("SELECT foto_url FROM mascotas WHERE id=? AND usuario_id=?");$check->bind_param("ii",$id,$uid);}
$check->execute();$row=$check->get_result()->fetch_assoc();$check->close();if(!$row)responderAPI(404,["exito"=>false,"mensaje"=>"No se encontró la mascota."]);
$dir=__DIR__."/uploads/mascotas";if(!is_dir($dir)&&!mkdir($dir,0755,true))responderAPI(500,["exito"=>false,"mensaje"=>"No se pudo preparar el almacenamiento de fotos."]);
$name=bin2hex(random_bytes(16)).".".$exts[$mime];$dest=$dir."/".$name;
if(!move_uploaded_file($f["tmp_name"],$dest))responderAPI(500,["exito"=>false,"mensaje"=>"No se pudo guardar la foto."]);
$url="uploads/mascotas/".$name;
try{$stmt=$conexion->prepare("UPDATE mascotas SET foto_url=? WHERE id=?");$stmt->bind_param("si",$url,$id);$stmt->execute();$stmt->close();responderAPI(200,["exito"=>true,"mensaje"=>"Foto de mascota actualizada.","foto_url"=>$url]);}
catch(Throwable $e){@unlink($dest);error_log("subir_foto_mascota.php: ".$e->getMessage());responderAPI(500,["exito"=>false,"mensaje"=>"No se pudo asociar la foto con la mascota."]);}
?>

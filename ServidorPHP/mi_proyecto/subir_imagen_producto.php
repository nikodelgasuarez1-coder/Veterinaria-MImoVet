<?php
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/validar_sesion.php";
$sesion=validarSesion($conexion,"usuarios.administrar");
if($sesion["rol"]!=="administrador")responderAPI(403,["exito"=>false,"mensaje"=>"Solo administración puede cambiar imágenes de productos."]);
if(($_SERVER["REQUEST_METHOD"]??"")!=="POST")responderAPI(405,["exito"=>false,"mensaje"=>"Método no permitido."]);
$id=filter_var($_POST["producto_id"]??null,FILTER_VALIDATE_INT);
if(!$id||$id<1||empty($_FILES["imagen"])||!is_uploaded_file($_FILES["imagen"]["tmp_name"]))responderAPI(400,["exito"=>false,"mensaje"=>"Selecciona una imagen válida."]);
$f=$_FILES["imagen"];if(($f["error"]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||$f["size"]>5*1024*1024)responderAPI(400,["exito"=>false,"mensaje"=>"La imagen debe pesar máximo 5 MB."]);
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f["tmp_name"]);$exts=["image/jpeg"=>"jpg","image/png"=>"png","image/webp"=>"webp"];
if(!isset($exts[$mime]))responderAPI(415,["exito"=>false,"mensaje"=>"Usa una imagen JPG, PNG o WebP."]);
$check=$conexion->prepare("SELECT id FROM productos WHERE id=? AND activo=1");$check->bind_param("i",$id);$check->execute();$ok=$check->get_result()->num_rows>0;$check->close();if(!$ok)responderAPI(404,["exito"=>false,"mensaje"=>"No se encontró el producto activo."]);
$dir=__DIR__."/uploads/productos";if(!is_dir($dir)&&!mkdir($dir,0755,true))responderAPI(500,["exito"=>false,"mensaje"=>"No se pudo preparar el almacenamiento de imágenes."]);
$name=bin2hex(random_bytes(16)).".".$exts[$mime];$dest=$dir."/".$name;if(!move_uploaded_file($f["tmp_name"],$dest))responderAPI(500,["exito"=>false,"mensaje"=>"No se pudo guardar la imagen."]);
$url="uploads/productos/".$name;
try{$stmt=$conexion->prepare("UPDATE productos SET imagen_url=? WHERE id=?");$stmt->bind_param("si",$url,$id);$stmt->execute();$stmt->close();responderAPI(200,["exito"=>true,"mensaje"=>"Imagen del producto actualizada.","imagen_url"=>$url]);}
catch(Throwable $e){@unlink($dest);error_log("subir_imagen_producto.php: ".$e->getMessage());responderAPI(500,["exito"=>false,"mensaje"=>"No se pudo asociar la imagen."]);}
?>

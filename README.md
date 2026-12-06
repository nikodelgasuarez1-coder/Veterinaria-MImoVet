# MimoVet

Aplicación Android de gestión veterinaria, conectada a un backend PHP/MySQL.

## Componentes
- `AndroidStudio/MiAplicacion2`: código fuente Android Studio.
- `ServidorPHP/mi_proyecto`: endpoints PHP, servicios de la aplicación y chatbot.

## Puesta en marcha local
1. Instalar Android Studio y XAMPP.
2. En XAMPP, iniciar Apache y MySQL; importar la base de datos `app` desde el respaldo SQL entregado por separado.
3. Copiar `ServidorPHP/mi_proyecto` a `C:\xampp\htdocs\mi_proyecto`.
4. Abrir `AndroidStudio/MiAplicacion2` en Android Studio y ejecutar en un emulador.
5. El cliente Android usa `10.0.2.2` para llegar al XAMPP del mismo computador desde el emulador. Para un teléfono físico, configurar la dirección de red del servidor.

## Chatbot
El chatbot puede responder desde su base local y opcionalmente usar OpenRouter. La clave de OpenRouter no se almacena en este repositorio; debe configurarse localmente fuera de `htdocs`.

## Archivos excluidos
No se incluyeron cachés, compilados, configuración local de Android Studio, fotos cargadas por usuarios, volcados de base de datos ni claves privadas.
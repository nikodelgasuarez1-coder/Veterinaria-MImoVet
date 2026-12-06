package com.example.miaplicacion2;

import android.content.pm.PackageManager;
import android.graphics.Color;
import android.graphics.Typeface;
import android.os.Build;
import android.os.Bundle;
import android.text.InputType;
import android.view.Gravity;
import android.view.ViewGroup;
import android.widget.Button;
import android.content.Intent;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;
import android.app.AlertDialog;

import androidx.appcompat.app.AppCompatActivity;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;

public class MascotasActivity extends AppCompatActivity {
    private int mascotaFotoSeleccionada = -1;

    private static final String URL_MASCOTAS =
            "http://10.0.2.2/mi_proyecto/listar_mascotas.php";

    private static final String URL_ACTUALIZAR =
            "http://10.0.2.2/mi_proyecto/actualizar_mascota.php";

    private static final String URL_ELIMINAR =
            "http://10.0.2.2/mi_proyecto/eliminar_mascota.php";

    private static final int CODIGO_PERMISO_RED = 3001;

    private LinearLayout contenedorMascotas;
    private TextView textoEstado;
    private ProgressBar progreso;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_mascotas);

        contenedorMascotas = findViewById(R.id.contenedorMascotas);
        textoEstado = findViewById(R.id.textoEstadoMascotas);
        progreso = findViewById(R.id.progresoMascotas);

        Button btnVolver = findViewById(R.id.btnVolverMenuMascotas);
        btnVolver.setOnClickListener(v -> finish());

        iniciarConsulta();
    }

    private int dp(int value) { return (int)(value * getResources().getDisplayMetrics().density + 0.5f); }
    private void cargarFoto(android.widget.ImageView vista, String ruta) {
        new Thread(() -> { try { java.net.HttpURLConnection c=(java.net.HttpURLConnection)new URL("http://10.0.2.2/mi_proyecto/"+ruta).openConnection(); c.setConnectTimeout(10000); c.setReadTimeout(10000); android.graphics.Bitmap b=android.graphics.BitmapFactory.decodeStream(c.getInputStream()); c.disconnect(); if(b!=null)runOnUiThread(()->vista.setImageBitmap(b)); } catch(Exception ignored){} }).start();
    }
    @Override protected void onActivityResult(int requestCode,int resultCode,android.content.Intent data) {
        super.onActivityResult(requestCode,resultCode,data);
        if(requestCode!=501||resultCode!=RESULT_OK||data==null||data.getData()==null||mascotaFotoSeleccionada<1)return;
        android.net.Uri uri=data.getData(); int id=mascotaFotoSeleccionada; mascotaFotoSeleccionada=-1;
        new Thread(()->{java.net.HttpURLConnection c=null;try{String boundary="----Vet"+java.util.UUID.randomUUID();c=(java.net.HttpURLConnection)new URL("http://10.0.2.2/mi_proyecto/subir_foto_mascota.php").openConnection();c.setRequestMethod("POST");c.setConnectTimeout(15000);c.setReadTimeout(20000);c.setDoOutput(true);c.setChunkedStreamingMode(8192);c.setRequestProperty("Authorization","Bearer "+getSharedPreferences("VeterinariaUTS",MODE_PRIVATE).getString("token",""));c.setRequestProperty("Content-Type","multipart/form-data; boundary="+boundary);try(java.io.OutputStream out=c.getOutputStream()){String start="--"+boundary+"\r\nContent-Disposition: form-data; name=\"mascota_id\"\r\n\r\n"+id+"\r\n--"+boundary+"\r\nContent-Disposition: form-data; name=\"foto\"; filename=\"foto.jpg\"\r\nContent-Type: application/octet-stream\r\n\r\n";out.write(start.getBytes(java.nio.charset.StandardCharsets.UTF_8));try(java.io.InputStream in=getContentResolver().openInputStream(uri)){if(in==null)throw new Exception("No se pudo leer la imagen.");byte[] buf=new byte[8192];int n;while((n=in.read(buf))!=-1)out.write(buf,0,n);}out.write(("\r\n--"+boundary+"--\r\n").getBytes(java.nio.charset.StandardCharsets.UTF_8));}int code=c.getResponseCode();java.io.InputStream in=code<400?c.getInputStream():c.getErrorStream();StringBuilder body=new StringBuilder();if(in!=null)try(java.io.BufferedReader reader=new java.io.BufferedReader(new java.io.InputStreamReader(in,java.nio.charset.StandardCharsets.UTF_8))){String line;while((line=reader.readLine())!=null)body.append(line);}org.json.JSONObject result=new org.json.JSONObject(body.toString());if(code<200||code>=300||!result.optBoolean("exito",false))throw new Exception(result.optString("mensaje","No se pudo guardar la foto."));runOnUiThread(()->{Toast.makeText(this,"Foto actualizada",Toast.LENGTH_SHORT).show();cargarMascotas();});}catch(Exception e){runOnUiThread(()->Toast.makeText(this,e.getMessage()==null?"No se pudo subir la foto.":e.getMessage(),Toast.LENGTH_LONG).show());}finally{if(c!=null)c.disconnect();}}).start();
    }
    private void iniciarConsulta() {
        if (Build.VERSION.SDK_INT >= 37) {
            String permiso = "android.permission.ACCESS_LOCAL_NETWORK";

            if (checkSelfPermission(permiso)
                    != PackageManager.PERMISSION_GRANTED) {
                requestPermissions(
                        new String[]{permiso},
                        CODIGO_PERMISO_RED
                );
                return;
            }
        }

        cargarMascotas();
    }

    @Override
    public void onRequestPermissionsResult(
            int requestCode,
            String[] permissions,
            int[] grantResults) {

        super.onRequestPermissionsResult(
                requestCode, permissions, grantResults);

        if (requestCode == CODIGO_PERMISO_RED) {
            if (grantResults.length > 0
                    && grantResults[0]
                    == PackageManager.PERMISSION_GRANTED) {
                cargarMascotas();
            } else {
                textoEstado.setText(
                        "Debes permitir el acceso a la red local.");
            }
        }
    }

    private void cargarMascotas() {
        progreso.setVisibility(ProgressBar.VISIBLE);
        textoEstado.setText("Consultando mascotas...");
        contenedorMascotas.removeAllViews();

        new Thread(() -> {
            HttpURLConnection conexion = null;

            try {
                URL url = new URL(URL_MASCOTAS);
                conexion = (HttpURLConnection) url.openConnection();
                conexion.setRequestMethod("GET");
                conexion.setConnectTimeout(15000);
                conexion.setReadTimeout(15000);

                String token = getSharedPreferences(
                        "VeterinariaUTS", MODE_PRIVATE
                ).getString("token", "");

                if (token.isEmpty()) {
                    throw new Exception(
                            "No hay una sesión iniciada. Vuelve a ingresar."
                    );
                }

                conexion.setRequestProperty(
                        "Authorization",
                        "Bearer " + token
                );

                int codigo = conexion.getResponseCode();
                InputStream flujo = codigo >= 200 && codigo < 300
                        ? conexion.getInputStream()
                        : conexion.getErrorStream();

                StringBuilder respuesta = new StringBuilder();

                if (flujo != null) {
                    try (BufferedReader lector =
                                 new BufferedReader(
                                         new InputStreamReader(
                                                 flujo,
                                                 StandardCharsets.UTF_8))) {
                        String linea;
                        while ((linea = lector.readLine()) != null) {
                            respuesta.append(linea);
                        }
                    }
                }

                if (codigo < 200 || codigo >= 300) {
                    throw new Exception("Error HTTP " + codigo);
                }

                JSONArray mascotas = new JSONArray(respuesta.toString());

                runOnUiThread(() -> mostrarMascotas(mascotas));

            } catch (Exception e) {
                runOnUiThread(() -> {
                    progreso.setVisibility(ProgressBar.GONE);
                    textoEstado.setText(
                            "No se pudieron consultar las mascotas. "
                                    + "Verifica XAMPP y la conexión.");
                });
            } finally {
                if (conexion != null) {
                    conexion.disconnect();
                }
            }
        }).start();
    }

    private void mostrarMascotas(JSONArray mascotas) {
        progreso.setVisibility(ProgressBar.GONE);
        contenedorMascotas.removeAllViews();

        if (mascotas.length() == 0) {
            textoEstado.setText("Todavía no hay mascotas registradas.");
            return;
        }

        textoEstado.setText("Mascotas registradas: " + mascotas.length());

        for (int i = 0; i < mascotas.length(); i++) {
            JSONObject mascota = mascotas.optJSONObject(i);

            if (mascota == null) {
                continue;
            }

            int id = mascota.optInt("id", -1);
            String nombre = mascota.optString("nombre", "");
            String raza = mascota.optString("raza", "");
            String edad = mascota.optString("edad", "");
            String propietario = mascota.optString("propietario", "");
            String fotoUrl = mascota.optString("foto_url", "");

            LinearLayout tarjeta = new LinearLayout(this);
            tarjeta.setOrientation(LinearLayout.VERTICAL);
            tarjeta.setPadding(24, 20, 24, 20);
            tarjeta.setBackgroundResource(R.drawable.bg_card_veterinaria);
            tarjeta.setElevation(6);

            LinearLayout.LayoutParams parametros =
                    new LinearLayout.LayoutParams(
                            ViewGroup.LayoutParams.MATCH_PARENT,
                            ViewGroup.LayoutParams.WRAP_CONTENT);
            parametros.setMargins(0, 8, 0, 16);
            tarjeta.setLayoutParams(parametros);

            TextView titulo = new TextView(this);
            titulo.setText("🐾 " + nombre);
            titulo.setTextSize(20);
            titulo.setTextColor(Color.rgb(23, 107, 98));
            titulo.setTypeface(null, Typeface.BOLD);

            TextView detalle = new TextView(this);
            String informacion = "Raza: " + raza
                    + "\nEdad: " + edad;

            if (!propietario.isEmpty()) {
                informacion += "\nPropietario: " + propietario;
            }

            detalle.setText(informacion);
            detalle.setTextSize(16);
            detalle.setTextColor(Color.rgb(32, 58, 54));
            detalle.setPadding(0, 8, 0, 12);

            LinearLayout filaBotones = new LinearLayout(this);
            filaBotones.setOrientation(LinearLayout.HORIZONTAL);
            filaBotones.setGravity(Gravity.CENTER);

            Button btnEditar = new Button(this);
            btnEditar.setText("Editar");
            btnEditar.setAllCaps(false);

            btnEditar.setBackgroundTintList(
                    android.content.res.ColorStateList.valueOf(
                            Color.rgb(23, 107, 98)));
            btnEditar.setTextColor(Color.WHITE);

            Button btnEliminar = new Button(this);
            btnEliminar.setText("Eliminar");
            btnEliminar.setAllCaps(false);

            btnEliminar.setBackgroundTintList(
                    android.content.res.ColorStateList.valueOf(
                            Color.rgb(183, 45, 45)));
            btnEliminar.setTextColor(Color.WHITE);

            LinearLayout.LayoutParams parametrosBoton =
                    new LinearLayout.LayoutParams(
                            0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f);
            parametrosBoton.setMargins(4, 0, 4, 0);

            filaBotones.addView(btnEditar, parametrosBoton);
            filaBotones.addView(btnEliminar, parametrosBoton);

            btnEditar.setOnClickListener(v ->
                    mostrarDialogoEdicion(id, nombre, raza, edad));

            btnEliminar.setOnClickListener(v ->
                    confirmarEliminacion(id, nombre));

            if (!fotoUrl.isEmpty() && !fotoUrl.equals("null")) {
                android.widget.ImageView foto = new android.widget.ImageView(this);
                foto.setScaleType(android.widget.ImageView.ScaleType.CENTER_CROP);
                LinearLayout.LayoutParams fp = new LinearLayout.LayoutParams(-1, dp(180)); fp.bottomMargin = dp(10); tarjeta.addView(foto, 0, fp);
                cargarFoto(foto, fotoUrl);
            }
            tarjeta.addView(titulo);
            tarjeta.addView(detalle);
            tarjeta.addView(filaBotones);
            Button btnFoto = new Button(this);
            btnFoto.setText(fotoUrl.isEmpty() ? "Agregar foto" : "Cambiar foto");
            btnFoto.setAllCaps(false);
            btnFoto.setOnClickListener(v -> { mascotaFotoSeleccionada = id; Intent selector = new Intent(Intent.ACTION_GET_CONTENT); selector.setType("image/*"); startActivityForResult(Intent.createChooser(selector, "Selecciona una foto"), 501); });
            tarjeta.addView(btnFoto);
            Button btnHistorial = new Button(this);
            btnHistorial.setText("Historial clínico");
            btnHistorial.setAllCaps(false);
            btnHistorial.setOnClickListener(v -> {
                android.content.Intent intent = new android.content.Intent(this, HistorialMedicoActivity.class);
                intent.putExtra("mascota_id", id);
                intent.putExtra("mascota_nombre", nombre);
                startActivity(intent);
            });
            tarjeta.addView(btnHistorial);

            contenedorMascotas.addView(tarjeta);
        }
    }

    private void mostrarDialogoEdicion(
            int id, String nombre, String raza, String edad) {

        if (id <= 0) {
            Toast.makeText(this,
                    "No se encontró el identificador de la mascota.",
                    Toast.LENGTH_LONG).show();
            return;
        }

        LinearLayout formulario = new LinearLayout(this);
        formulario.setOrientation(LinearLayout.VERTICAL);
        formulario.setPadding(40, 8, 40, 0);

        EditText campoNombre = new EditText(this);
        campoNombre.setHint("Nombre de la mascota");
        campoNombre.setSingleLine(true);
        campoNombre.setText(nombre);

        EditText campoRaza = new EditText(this);
        campoRaza.setHint("Raza");
        campoRaza.setSingleLine(true);
        campoRaza.setText(raza);

        EditText campoEdad = new EditText(this);
        campoEdad.setHint("Edad");
        campoEdad.setInputType(InputType.TYPE_CLASS_NUMBER);
        campoEdad.setText(edad);

        formulario.addView(campoNombre);
        formulario.addView(campoRaza);
        formulario.addView(campoEdad);

        AlertDialog dialogo = new AlertDialog.Builder(this)
                .setTitle("Editar mascota")
                .setView(formulario)
                .setNegativeButton("Cancelar", (d, w) -> d.dismiss())
                .setPositiveButton("Guardar cambios", null)
                .create();

        dialogo.setOnShowListener(d -> dialogo.getButton(
                AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {

            String nuevoNombre = campoNombre.getText().toString().trim();
            String nuevaRaza = campoRaza.getText().toString().trim();
            String nuevaEdad = campoEdad.getText().toString().trim();

            if (nuevoNombre.isEmpty() || nuevaRaza.isEmpty()
                    || nuevaEdad.isEmpty()) {
                Toast.makeText(this,
                        "Completa todos los campos.",
                        Toast.LENGTH_SHORT).show();
                return;
            }

            int edadNumero;
            try {
                edadNumero = Integer.parseInt(nuevaEdad);
            } catch (NumberFormatException e) {
                Toast.makeText(this,
                        "Ingresa una edad válida.",
                        Toast.LENGTH_SHORT).show();
                return;
            }

            if (edadNumero < 0 || edadNumero > 100) {
                Toast.makeText(this,
                        "La edad debe estar entre 0 y 100.",
                        Toast.LENGTH_SHORT).show();
                return;
            }

            dialogo.dismiss();
            actualizarMascota(id, nuevoNombre, nuevaRaza, nuevaEdad);
        }));

        dialogo.show();
    }

    private void confirmarEliminacion(int id, String nombre) {
        new AlertDialog.Builder(this)
                .setTitle("Eliminar mascota")
                .setMessage("¿Deseas eliminar a " + nombre + "? "
                        + "Esta acción no se puede deshacer.")
                .setNegativeButton("Cancelar", (d, w) -> d.dismiss())
                .setPositiveButton("Eliminar", (d, w) ->
                        eliminarMascota(id))
                .show();
    }

    private void actualizarMascota(
            int id, String nombre, String raza, String edad) {

        enviarDatos(URL_ACTUALIZAR,
                "id", String.valueOf(id),
                "nombre", nombre,
                "raza", raza,
                "edad", edad);
    }

    private void eliminarMascota(int id) {
        enviarDatos(URL_ELIMINAR, "id", String.valueOf(id));
    }

    private void enviarDatos(String direccion, String... datos) {
        progreso.setVisibility(ProgressBar.VISIBLE);

        new Thread(() -> {
            HttpURLConnection conexion = null;

            try {
                StringBuilder parametros = new StringBuilder();

                for (int i = 0; i < datos.length; i += 2) {
                    if (parametros.length() > 0) {
                        parametros.append("&");
                    }

                    parametros.append(URLEncoder.encode(
                            datos[i], "UTF-8"));
                    parametros.append("=");

                    parametros.append(URLEncoder.encode(
                            datos[i + 1], "UTF-8"));
                }

                byte[] cuerpo = parametros.toString()
                        .getBytes(StandardCharsets.UTF_8);

                conexion = (HttpURLConnection)
                        new URL(direccion).openConnection();

                conexion.setRequestMethod("POST");
                conexion.setConnectTimeout(15000);
                conexion.setReadTimeout(15000);
                conexion.setDoOutput(true);

                conexion.setRequestProperty(
                        "Content-Type",
                        "application/x-www-form-urlencoded; charset=UTF-8"
                );

                String token = getSharedPreferences(
                        "VeterinariaUTS", MODE_PRIVATE
                ).getString("token", "");

                if (token.isEmpty()) {
                    throw new Exception(
                            "No hay una sesión iniciada. Vuelve a ingresar."
                    );
                }

                conexion.setRequestProperty(
                        "Authorization",
                        "Bearer " + token
                );

                try (OutputStream salida = conexion.getOutputStream()) {
                    salida.write(cuerpo);
                }

                int codigo = conexion.getResponseCode();

                InputStream flujo = codigo >= 200 && codigo < 300
                        ? conexion.getInputStream()
                        : conexion.getErrorStream();

                StringBuilder respuesta = new StringBuilder();

                if (flujo != null) {
                    try (BufferedReader lector =
                                 new BufferedReader(
                                         new InputStreamReader(
                                                 flujo,
                                                 StandardCharsets.UTF_8))) {
                        String linea;
                        while ((linea = lector.readLine()) != null) {
                            respuesta.append(linea);
                        }
                    }
                }

                JSONObject resultado =
                        new JSONObject(respuesta.toString());

                boolean exito = codigo >= 200 && codigo < 300
                        && resultado.optBoolean("exito", false);

                String mensaje = resultado.optString(
                        "mensaje", "No se pudo completar la operación.");

                runOnUiThread(() -> {
                    progreso.setVisibility(ProgressBar.GONE);

                    Toast.makeText(this, mensaje,
                            Toast.LENGTH_LONG).show();

                    if (exito) {
                        cargarMascotas();
                    }
                });

            } catch (Exception e) {
                runOnUiThread(() -> {
                    progreso.setVisibility(ProgressBar.GONE);
                    Toast.makeText(this,
                            "Error de conexión. Verifica XAMPP y PHP.",
                            Toast.LENGTH_LONG).show();
                });
            } finally {
                if (conexion != null) {
                    conexion.disconnect();
                }
            }
        }).start();
    }
}

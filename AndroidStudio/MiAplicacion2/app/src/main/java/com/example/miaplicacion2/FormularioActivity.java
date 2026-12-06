
package com.example.miaplicacion2;

import android.text.InputFilter;
import android.Manifest;
import android.content.pm.PackageManager;
import android.os.Build;
import android.os.Bundle;
import android.util.Log;
import android.widget.Button;
import android.widget.EditText;
import android.widget.Toast;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;

public class FormularioActivity extends AppCompatActivity {

    private static final String URL_GUARDAR =
            "http://10.0.2.2/mi_proyecto/guardar_mascota.php";

    private static final int CODIGO_PERMISO_RED_LOCAL = 1001;

    private EditText campoNombre;
    private EditText campoRaza;
    private EditText campoEdad;
    private Button botonGuardar;
    private Button botonVolverMenu;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_formulario);

        campoNombre = findViewById(R.id.editTextNombre);
        campoRaza = findViewById(R.id.editTextRaza);
        campoEdad = findViewById(R.id.editTextEdad);
        botonGuardar = findViewById(R.id.buttonGuardar);
        botonVolverMenu = findViewById(R.id.btnVolverMenuFormulario);
        botonVolverMenu.setOnClickListener(v -> finish());

        campoNombre.setFilters(new InputFilter[]{
                new InputFilter.LengthFilter(100)
        });

        campoRaza.setFilters(new InputFilter[]{
                new InputFilter.LengthFilter(100)
        });

        campoEdad.setFilters(new InputFilter[]{
                new InputFilter.LengthFilter(3)
        });

        solicitarPermisoRedLocal();

        botonGuardar.setOnClickListener(v -> {
            String nombre = campoNombre.getText().toString().trim();
            String raza = campoRaza.getText().toString().trim();
            String edad = campoEdad.getText().toString().trim();

            if (nombre.isEmpty() || raza.isEmpty() || edad.isEmpty()) {
                Toast.makeText(
                        this,
                        "Complete todos los campos",
                        Toast.LENGTH_SHORT
                ).show();
                return;
            }

            try {
                int edadNumero = Integer.parseInt(edad);

                if (edadNumero < 0 || edadNumero > 100) {
                    Toast.makeText(
                            this,
                            "La edad tiene que estar entre 0 y 100 años ",
                            Toast.LENGTH_SHORT
                    ).show();
                    return;
                }
            } catch (NumberFormatException e) {
                Toast.makeText(
                        this,
                        "Ingrese una edad válida",
                        Toast.LENGTH_SHORT
                ).show();
                return;
            }

            botonGuardar.setEnabled(false);

            Toast.makeText(
                    this,
                    "Enviando datos...",
                    Toast.LENGTH_SHORT
            ).show();

            guardarMascota(nombre, raza, edad);
        });
    }

    private void solicitarPermisoRedLocal() {
        if (Build.VERSION.SDK_INT >= 37) {
            String permiso = "android.permission.ACCESS_LOCAL_NETWORK";

            if (checkSelfPermission(permiso)
                    != PackageManager.PERMISSION_GRANTED) {

                requestPermissions(
                        new String[]{permiso},
                        CODIGO_PERMISO_RED_LOCAL
                );
            }
        }
    }

    @Override
    public void onRequestPermissionsResult(
            int requestCode,
            String[] permissions,
            int[] grantResults
    ) {
        super.onRequestPermissionsResult(
                requestCode,
                permissions,
                grantResults
        );

        if (requestCode == CODIGO_PERMISO_RED_LOCAL) {
            if (grantResults.length > 0
                    && grantResults[0] == PackageManager.PERMISSION_GRANTED) {

                Toast.makeText(
                        this,
                        "Permiso de red local concedido",
                        Toast.LENGTH_SHORT
                ).show();

            } else {
                Toast.makeText(
                        this,
                        "Se necesita permiso de red local para conectar con PHP",
                        Toast.LENGTH_LONG
                ).show();
            }
        }
    }

    private void guardarMascota(
            String nombre,
            String raza,
            String edad
    ) {
        new Thread(() -> {
            HttpURLConnection conexion = null;

            try {
                URL url = new URL(URL_GUARDAR);
                conexion = (HttpURLConnection) url.openConnection();

                conexion.setRequestMethod("POST");
                conexion.setConnectTimeout(15000);
                conexion.setReadTimeout(15000);
                conexion.setDoOutput(true);


                String token = getSharedPreferences(
                        "VeterinariaUTS", MODE_PRIVATE
                ).getString("token", "");

                if (token.isEmpty()) {
                    throw new Exception("No hay una sesión iniciada. Vuelve a ingresar.");
                }

                conexion.setRequestProperty(
                        "Authorization",
                        "Bearer " + token
                );


                conexion.setRequestProperty(
                        "Content-Type",
                        "application/x-www-form-urlencoded; charset=UTF-8"
                );

                String datos =
                        "nombre=" + URLEncoder.encode(nombre, "UTF-8")
                                + "&raza=" + URLEncoder.encode(raza, "UTF-8")
                                + "&edad=" + URLEncoder.encode(edad, "UTF-8");

                byte[] cuerpo = datos.getBytes(StandardCharsets.UTF_8);

                try (OutputStream salida = conexion.getOutputStream()) {
                    salida.write(cuerpo);
                    salida.flush();
                }

                int codigo = conexion.getResponseCode();

                InputStream flujo;

                if (codigo >= 200 && codigo < 400) {
                    flujo = conexion.getInputStream();
                } else {
                    flujo = conexion.getErrorStream();
                }

                StringBuilder respuesta = new StringBuilder();

                if (flujo != null) {
                    try (BufferedReader lector = new BufferedReader(
                            new InputStreamReader(
                                    flujo,
                                    StandardCharsets.UTF_8
                            ))) {

                        String linea;

                        while ((linea = lector.readLine()) != null) {
                            respuesta.append(linea).append("\n");
                        }
                    }
                }

                String mensaje = respuesta.toString().trim();

                runOnUiThread(() -> {
                    if (codigo >= 200 && codigo < 300
                            && mensaje.startsWith("OK:")) {

                        Toast.makeText(
                                FormularioActivity.this,
                                "Mascota guardada correctamente",
                                Toast.LENGTH_LONG
                        ).show();

                        campoNombre.setText("");
                        campoRaza.setText("");
                        campoEdad.setText("");

                    } else {
                        mostrarError(
                                "Respuesta del servidor",
                                "Código HTTP: " + codigo
                                        + "\n\n" + mensaje
                        );
                    }

                    botonGuardar.setEnabled(true);
                });

            } catch (Exception e) {
                Log.e(
                        "ERROR_PHP",
                        "Error enviando los datos de la mascota",
                        e
                );

                runOnUiThread(() -> {
                    mostrarError(
                            "Error al enviar la mascota",
                            e.getClass().getName()
                                    + "\n\n"
                                    + e.getMessage()
                    );

                    botonGuardar.setEnabled(true);
                });

            } finally {
                if (conexion != null) {
                    conexion.disconnect();
                }
            }
        }).start();
    }

    private void mostrarError(String titulo, String mensaje) {
        new AlertDialog.Builder(this)
                .setTitle(titulo)
                .setMessage(mensaje)
                .setPositiveButton("Aceptar", null)
                .show();
    }
}

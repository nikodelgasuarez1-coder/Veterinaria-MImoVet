
package com.example.miaplicacion2;

import android.content.Intent;
import android.graphics.Color;
import android.text.InputType;
import android.view.Gravity;
import android.view.ViewGroup;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import androidx.appcompat.app.AlertDialog;
import android.content.SharedPreferences;
import android.os.Bundle;
import android.widget.Button;
import android.widget.EditText;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;

import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import android.util.Log;

public class MainActivity extends AppCompatActivity {

    private EditText campoUsuario, campoClave;
    private Button botonIngresar, botonSalir, botonRegistro;
    private final ExecutorService ejecutor =
            Executors.newSingleThreadExecutor();

    private static final String URL_LOGIN =
            "http://10.0.2.2/mi_proyecto/iniciar_sesion.php";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_main);

        campoUsuario = findViewById(R.id.editTextTextUsuario);
        campoClave = findViewById(R.id.editTextTextClave);
        botonIngresar = findViewById(R.id.BNT_INGRESAR);
        botonSalir = findViewById(R.id.BNT_SALIR);
        botonRegistro = findViewById(R.id.btnCrearCuenta);

        botonIngresar.setOnClickListener(v -> iniciarSesion());

        botonSalir.setOnClickListener(v -> finish());
        botonRegistro.setOnClickListener(v -> mostrarRegistro());
    }

    private void mostrarRegistro() {
        LinearLayout contenido = new LinearLayout(this);
        contenido.setOrientation(LinearLayout.VERTICAL);
        contenido.setPadding(dp(22), dp(10), dp(22), dp(4));

        EditText nombre = campoRegistro("Nombre completo", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        EditText usuario = campoRegistro("Usuario (3 a 50 caracteres)", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS);
        EditText clave = campoRegistro("Contraseña (mínimo 8 caracteres)", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        EditText confirmar = campoRegistro("Confirmar contraseña", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        contenido.addView(nombre);
        contenido.addView(usuario, margenCampo());
        contenido.addView(clave, margenCampo());
        contenido.addView(confirmar, margenCampo());

        ScrollView scroll = new ScrollView(this);
        scroll.addView(contenido);
        AlertDialog dialogo = new AlertDialog.Builder(this)
                .setTitle("Crear cuenta de cliente")
                .setMessage("Regístrate para guardar tus mascotas, citas y pedidos.")
                .setView(scroll)
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Crear cuenta", null)
                .create();
        dialogo.setOnShowListener(d -> dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String n = nombre.getText().toString().trim();
            String u = usuario.getText().toString().trim();
            String p = clave.getText().toString();
            String c = confirmar.getText().toString();
            if (n.isEmpty() || u.length() < 3 || p.length() < 8) {
                Toast.makeText(this, "Revisa el nombre, el usuario y la contraseña.", Toast.LENGTH_LONG).show();
                return;
            }
            if (!p.equals(c)) {
                confirmar.setError("Las contraseñas no coinciden.");
                return;
            }
            dialogo.dismiss();
            registrarUsuario(n, u, p);
        }));
        dialogo.show();
    }

    private EditText campoRegistro(String hint, int tipo) {
        EditText campo = new EditText(this);
        campo.setSingleLine(true);
        campo.setInputType(tipo);
        campo.setHint(hint);
        campo.setTextColor(getColor(R.color.texto_principal));
        campo.setHintTextColor(getColor(R.color.texto_secundario));
        campo.setPadding(dp(14), dp(10), dp(14), dp(10));
        campo.setBackgroundResource(R.drawable.bg_input_veterinaria);
        return campo;
    }

    private LinearLayout.LayoutParams margenCampo() {
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, dp(54));
        params.topMargin = dp(10);
        return params;
    }

    private int dp(int valor) {
        return Math.round(valor * getResources().getDisplayMetrics().density);
    }

    private void registrarUsuario(String nombre, String usuario, String clave) {
        botonRegistro.setEnabled(false);
        ejecutor.execute(() -> {
            HttpURLConnection conexion = null;
            try {
                conexion = (HttpURLConnection) new URL(
                        "http://10.0.2.2/mi_proyecto/registrar_usuario.php").openConnection();
                conexion.setRequestMethod("POST");
                conexion.setConnectTimeout(10000);
                conexion.setReadTimeout(10000);
                conexion.setDoOutput(true);
                conexion.setRequestProperty("Content-Type", "application/json; charset=UTF-8");
                JSONObject datos = new JSONObject();
                datos.put("nombre", nombre);
                datos.put("usuario", usuario);
                datos.put("clave", clave);
                try (OutputStream salida = conexion.getOutputStream()) {
                    salida.write(datos.toString().getBytes(StandardCharsets.UTF_8));
                }
                int codigo = conexion.getResponseCode();
                InputStream flujo = codigo >= 200 && codigo < 400
                        ? conexion.getInputStream() : conexion.getErrorStream();
                StringBuilder respuesta = new StringBuilder();
                if (flujo != null) try (BufferedReader lector = new BufferedReader(
                        new InputStreamReader(flujo, StandardCharsets.UTF_8))) {
                    String linea;
                    while ((linea = lector.readLine()) != null) respuesta.append(linea);
                }
                JSONObject resultado = new JSONObject(respuesta.toString());
                if (codigo != 201 || !resultado.optBoolean("exito", false)) {
                    throw new Exception(resultado.optString("mensaje", "No se pudo crear la cuenta."));
                }
                runOnUiThread(() -> {
                    campoUsuario.setText(usuario);
                    campoClave.setText(clave);
                    Toast.makeText(this, "Cuenta creada. Iniciando sesión…", Toast.LENGTH_SHORT).show();
                    iniciarSesion();
                });
            } catch (Exception e) {
                String mensaje = e.getMessage() == null ? "No se pudo crear la cuenta." : e.getMessage();
                runOnUiThread(() -> Toast.makeText(this, mensaje, Toast.LENGTH_LONG).show());
            } finally {
                if (conexion != null) conexion.disconnect();
                runOnUiThread(() -> botonRegistro.setEnabled(true));
            }
        });
    }
    private void iniciarSesion() {
        String usuario = campoUsuario.getText().toString().trim();
        String clave = campoClave.getText().toString();

        if (usuario.isEmpty() || clave.isEmpty()) {
            Toast.makeText(this,
                    "Ingresa el usuario y la contraseña",
                    Toast.LENGTH_SHORT).show();
            return;
        }

        botonIngresar.setEnabled(false);

        ejecutor.execute(() -> {
            HttpURLConnection conexion = null;

            try {
                URL url = new URL(URL_LOGIN);
                conexion = (HttpURLConnection) url.openConnection();

                conexion.setRequestMethod("POST");
                conexion.setConnectTimeout(10000);
                conexion.setReadTimeout(10000);
                conexion.setDoOutput(true);
                conexion.setRequestProperty(
                        "Content-Type",
                        "application/x-www-form-urlencoded; charset=UTF-8"
                );

                String datos =
                        "usuario=" + URLEncoder.encode(
                                usuario, "UTF-8") +
                                "&clave=" + URLEncoder.encode(
                                clave, "UTF-8");

                try (OutputStream salida = conexion.getOutputStream()) {
                    salida.write(datos.getBytes(StandardCharsets.UTF_8));
                }

                int codigo = conexion.getResponseCode();

                InputStream flujo = codigo >= 200 && codigo < 400
                        ? conexion.getInputStream()
                        : conexion.getErrorStream();

                if (flujo == null) {
                    throw new Exception("El servidor no devolvió una respuesta.");
                }

                StringBuilder respuesta = new StringBuilder();

                try (BufferedReader lector = new BufferedReader(
                        new InputStreamReader(flujo, StandardCharsets.UTF_8))) {
                    String linea;

                    while ((linea = lector.readLine()) != null) {
                        respuesta.append(linea);
                    }
                }

                JSONObject json = new JSONObject(respuesta.toString());

                if (codigo == 200 && json.optBoolean("exito", false)) {
                    String token = json.getString("token");
                    JSONObject datosUsuario = json.getJSONObject("usuario");

                    SharedPreferences preferencias =
                            getSharedPreferences(
                                    "VeterinariaUTS",
                                    MODE_PRIVATE
                            );

                    preferencias.edit()
                            .putString("token", token)
                            .putInt("usuario_id",
                                    datosUsuario.getInt("id"))
                            .putString("nombre_usuario",
                                    datosUsuario.getString("nombre"))
                            .putString("usuario",
                                    datosUsuario.getString("usuario"))
                            .putString("rol",
                                    datosUsuario.getString("rol"))
                            .putString("permisos",
                                    datosUsuario.optJSONArray("permisos")
                                            .toString())
                            .apply();

                    runOnUiThread(() -> {
                        Toast.makeText(
                                MainActivity.this,
                                "Bienvenido, " +
                                        datosUsuario.optString("nombre"),
                                Toast.LENGTH_SHORT
                        ).show();

                        Intent intent = new Intent(
                                MainActivity.this,
                                MenuActivity.class
                        );

                        startActivity(intent);
                        finish();
                    });

                } else {
                    String mensaje = json.optString(
                            "mensaje",
                            "No se pudo iniciar sesión."
                    );

                    runOnUiThread(() -> Toast.makeText(
                            MainActivity.this,
                            mensaje,
                            Toast.LENGTH_LONG
                    ).show());
                }

            } catch (Exception e) {
                Log.e("LOGIN_UTS", "Error al iniciar sesión", e);

                runOnUiThread(() -> Toast.makeText(
                        MainActivity.this,
                        "Error: " + e.getClass().getSimpleName()
                                + " - " + e.getMessage(),
                        Toast.LENGTH_LONG
                ).show());

            } finally {
                if (conexion != null) {
                    conexion.disconnect();
                }

                runOnUiThread(() ->
                        botonIngresar.setEnabled(true));
            }
        });
    }

    @Override
    protected void onDestroy() {
        ejecutor.shutdown();
        super.onDestroy();
    }
}

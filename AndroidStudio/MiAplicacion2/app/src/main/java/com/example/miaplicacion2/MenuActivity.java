
package com.example.miaplicacion2;

import android.content.Intent;
import android.content.SharedPreferences;
import android.os.Bundle;
import android.view.View;
import android.widget.Button;

import androidx.appcompat.app.AppCompatActivity;
import androidx.appcompat.app.AlertDialog;

import java.net.HttpURLConnection;
import java.net.URL;

public class MenuActivity extends AppCompatActivity {

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_menu);

        Button btnFormulario = findViewById(R.id.btnFormulario);
        Button btnCarta = findViewById(R.id.btnCarta);
        Button btnChat = findViewById(R.id.btnChat);
        Button btnCarrito = findViewById(R.id.btnCarrito);
        Button btnVerMascotas = findViewById(R.id.btnVerMascotas);
        Button btnCitas = findViewById(R.id.btnCitas);
        Button btnUbicacion = findViewById(R.id.btnUbicacion);
        Button btnUsuarios = findViewById(R.id.btnUsuarios);
        Button btnPedidos = findViewById(R.id.btnPedidos);
        Button btnAdminPedidos = findViewById(R.id.btnAdminPedidos);
        Button btnCerrarSesion = findViewById(R.id.btnCerrarSesion);

        // Registrar una mascota
        btnFormulario.setOnClickListener(v -> {
            Intent intent = new Intent(
                    MenuActivity.this,
                    FormularioActivity.class
            );
            startActivity(intent);
        });

        // Consultar mascotas
        btnVerMascotas.setOnClickListener(v -> {
            Intent intent = new Intent(
                    MenuActivity.this,
                    MascotasActivity.class
            );
            startActivity(intent);
        });

        btnChat.setOnClickListener(v -> startActivity(new Intent(MenuActivity.this, ChatActivity.class)));

        // Ver productos
        btnCarta.setOnClickListener(v -> {
            Intent intent = new Intent(
                    MenuActivity.this,
                    CartaActivity.class
            );
            startActivity(intent);
        });

        // Abrir carrito
        btnCarrito.setOnClickListener(v -> {
            Intent intent = new Intent(
                    MenuActivity.this,
                    CarritoActivity.class
            );
            startActivity(intent);
        });

        // Abrir citas veterinarias
        btnCitas.setOnClickListener(v -> {
            Intent intent = new Intent(
                    MenuActivity.this,
                    CitasActivity.class
            );
            startActivity(intent);
        });
        // Abrir ubicación de MimoVet
        btnUbicacion.setOnClickListener(v -> {
            Intent intent = new Intent(
                    MenuActivity.this,
                    UbicacionActivity.class
            );
            startActivity(intent);
        });

        // Cerrar sesión: revoca el token en el servidor y limpia los datos locales.
        btnCerrarSesion.setOnClickListener(v -> new AlertDialog.Builder(this)
                .setTitle("Cerrar sesión")
                .setMessage("¿Deseas salir de tu cuenta?")
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Cerrar sesión", (dialog, which) -> cerrarSesion())
                .show());

        btnPedidos.setOnClickListener(v -> startActivity(new Intent(MenuActivity.this, PedidosActivity.class)));

        // Administración exclusiva para administradores
        String rol = getSharedPreferences(
                "VeterinariaUTS",
                MODE_PRIVATE
        ).getString("rol", "");

        if ("administrador".equalsIgnoreCase(rol)) {
            btnUsuarios.setVisibility(View.VISIBLE);
            btnAdminPedidos.setVisibility(View.VISIBLE);
            btnAdminPedidos.setOnClickListener(v -> startActivity(new Intent(MenuActivity.this, PedidosActivity.class)));

            btnUsuarios.setOnClickListener(v -> {
                Intent intent = new Intent(
                        MenuActivity.this,
                        UsuariosActivity.class
                );
                startActivity(intent);
            });
        } else {
            btnUsuarios.setVisibility(View.GONE);
            btnAdminPedidos.setVisibility(View.GONE);
        }
    }
    private void cerrarSesion() {
        SharedPreferences preferencias = getSharedPreferences(
                "VeterinariaUTS", MODE_PRIVATE);
        String token = preferencias.getString("token", "");

        // Se intenta invalidar el token en PHP sin bloquear la interfaz.
        if (token != null && !token.isEmpty()) {
            new Thread(() -> {
                HttpURLConnection conexion = null;
                try {
                    conexion = (HttpURLConnection) new URL(
                            "http://10.0.2.2/mi_proyecto/cerrar_sesion.php"
                    ).openConnection();
                    conexion.setRequestMethod("POST");
                    conexion.setConnectTimeout(5000);
                    conexion.setReadTimeout(5000);
                    conexion.setRequestProperty("Authorization", "Bearer " + token);
                    conexion.getResponseCode();
                } catch (Exception e) {
                    android.util.Log.w("SESION", "No se pudo revocar la sesión en el servidor", e);
                } finally {
                    if (conexion != null) conexion.disconnect();
                }
            }).start();
        }

        preferencias.edit().clear().apply();
        Intent intent = new Intent(MenuActivity.this, MainActivity.class);
        intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
        startActivity(intent);
        finish();
    }
}

package com.example.miaplicacion2;

import android.content.SharedPreferences;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ProgressBar;
import android.widget.RadioGroup;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.text.NumberFormat;
import java.util.Locale;

public class FinalizarCompraActivity extends AppCompatActivity {
    private static final String URL_FINALIZAR = "http://10.0.2.2/mi_proyecto/finalizar_compra.php";
    private EditText campoDireccion;
    private RadioGroup grupoPago;
    private Button botonConfirmar;
    private ProgressBar progreso;
    private TextView textoResumen;
    private SharedPreferences preferencias;

    @Override protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_finalizar_compra);
        campoDireccion = findViewById(R.id.editDireccionEntrega);
        grupoPago = findViewById(R.id.grupoMetodoPago);
        botonConfirmar = findViewById(R.id.btnConfirmarCompra);
        progreso = findViewById(R.id.progresoCompra);
        textoResumen = findViewById(R.id.textoResumenCompra);
        preferencias = getSharedPreferences("VeterinariaUTS", MODE_PRIVATE);

        findViewById(R.id.btnCancelarCompra).setOnClickListener(v -> finish());
        botonConfirmar.setOnClickListener(v -> confirmarCompra());
        mostrarResumen();
    }

    private void mostrarResumen() {
        try {
            JSONArray carrito = new JSONArray(preferencias.getString("carrito", "[]"));
            double total = 0;
            int unidades = 0;
            for (int i = 0; i < carrito.length(); i++) {
                JSONObject item = carrito.optJSONObject(i);
                if (item == null) continue;
                int cantidad = Math.max(1, item.optInt("cantidad", 1));
                total += item.optDouble("precio", 0) * cantidad;
                unidades += cantidad;
            }
            textoResumen.setText(unidades + (unidades == 1 ? " producto" : " productos") + " · Total estimado: " + moneda(total));
            if (carrito.length() == 0) {
                botonConfirmar.setEnabled(false);
                textoResumen.setText("Tu carrito está vacío. Agrega productos antes de confirmar la compra.");
            }
        } catch (Exception e) {
            botonConfirmar.setEnabled(false);
            textoResumen.setText("No se pudo leer el carrito.");
        }
    }

    private void confirmarCompra() {
        String direccion = campoDireccion.getText().toString().trim();
        if (TextUtils.isEmpty(direccion)) {
            campoDireccion.setError("Ingresa la dirección de entrega");
            campoDireccion.requestFocus();
            return;
        }
        if (direccion.length() > 255) {
            campoDireccion.setError("Máximo 255 caracteres");
            return;
        }
        int seleccionado = grupoPago.getCheckedRadioButtonId();
        if (seleccionado == -1) {
            Toast.makeText(this, "Selecciona un método de pago", Toast.LENGTH_SHORT).show();
            return;
        }
        String metodo = seleccionado == R.id.radioEfectivo
                ? "Efectivo (pendiente)" : "Transferencia simulada (pendiente)";

        JSONArray carrito;
        try {
            carrito = new JSONArray(preferencias.getString("carrito", "[]"));
        } catch (Exception e) {
            Toast.makeText(this, "No se pudo leer el carrito", Toast.LENGTH_SHORT).show();
            return;
        }
        if (carrito.length() == 0) {
            Toast.makeText(this, "El carrito está vacío", Toast.LENGTH_SHORT).show();
            finish();
            return;
        }

        JSONArray items = new JSONArray();
        for (int i = 0; i < carrito.length(); i++) {
            JSONObject original = carrito.optJSONObject(i);
            if (original == null) continue;
            JSONObject item = new JSONObject();
            try {
                item.put("id", original.optInt("id"));
                item.put("cantidad", Math.max(1, original.optInt("cantidad", 1)));
                items.put(item);
            } catch (Exception ignored) { }
        }
        JSONObject cuerpo = new JSONObject();
        try {
            cuerpo.put("items", items);
            cuerpo.put("direccion", direccion);
            cuerpo.put("metodo_pago", metodo);
        } catch (Exception e) {
            Toast.makeText(this, "No se pudieron preparar los datos", Toast.LENGTH_SHORT).show();
            return;
        }

        botonConfirmar.setEnabled(false);
        progreso.setVisibility(View.VISIBLE);
        new Thread(() -> enviarCompra(cuerpo)).start();
    }

    private void enviarCompra(JSONObject cuerpo) {
        HttpURLConnection conexion = null;
        try {
            URL url = new URL(URL_FINALIZAR);
            conexion = (HttpURLConnection) url.openConnection();
            conexion.setRequestMethod("POST");
            conexion.setConnectTimeout(15000);
            conexion.setReadTimeout(15000);
            conexion.setDoOutput(true);
            conexion.setRequestProperty("Content-Type", "application/json; charset=UTF-8");
            String token = preferencias.getString("token", "");
            if (token.isEmpty()) throw new Exception("La sesión no está activa. Vuelve a iniciar sesión.");
            conexion.setRequestProperty("Authorization", "Bearer " + token);
            try (OutputStream salida = conexion.getOutputStream()) {
                salida.write(cuerpo.toString().getBytes(StandardCharsets.UTF_8));
            }
            int codigo = conexion.getResponseCode();
            InputStream flujo = codigo >= 200 && codigo < 300 ? conexion.getInputStream() : conexion.getErrorStream();
            StringBuilder respuesta = new StringBuilder();
            if (flujo != null) try (BufferedReader lector = new BufferedReader(new InputStreamReader(flujo, StandardCharsets.UTF_8))) {
                String linea;
                while ((linea = lector.readLine()) != null) respuesta.append(linea);
            }
            JSONObject json = new JSONObject(respuesta.toString());
            if (codigo >= 200 && codigo < 300 && json.optBoolean("exito", false)) {
                int pedidoId = json.optInt("pedido_id");
                double total = json.optDouble("total", 0);
                preferencias.edit().putString("carrito", "[]").apply();
                runOnUiThread(() -> new AlertDialog.Builder(this)
                        .setTitle("Compra registrada")
                        .setMessage("Pedido #" + pedidoId + "\nTotal: " + moneda(total) + "\nEstado: Pendiente de pago\n\nNo se realizó ningún cobro. El pedido quedó guardado para su gestión.")
                        .setCancelable(false)
                        .setPositiveButton("Aceptar", (d, w) -> finish())
                        .show());
            } else {
                String mensaje = json.optString("mensaje", "No se pudo registrar la compra.");
                runOnUiThread(() -> new AlertDialog.Builder(this).setTitle("No se pudo confirmar").setMessage(mensaje).setPositiveButton("Aceptar", null).show());
            }
        } catch (Exception e) {
            runOnUiThread(() -> new AlertDialog.Builder(this).setTitle("Error de conexión").setMessage("No se pudo registrar el pedido. Comprueba que Apache y MySQL estén activos y que hayas ejecutado el SQL de pedidos.\n\n" + e.getMessage()).setPositiveButton("Aceptar", null).show());
        } finally {
            if (conexion != null) conexion.disconnect();
            runOnUiThread(() -> { progreso.setVisibility(View.GONE); botonConfirmar.setEnabled(true); });
        }
    }

    private String moneda(double valor) {
        NumberFormat formato = NumberFormat.getCurrencyInstance(new Locale("es", "CO"));
        formato.setMaximumFractionDigits(0);
        return formato.format(valor);
    }
}

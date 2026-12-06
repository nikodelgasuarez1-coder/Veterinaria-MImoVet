package com.example.miaplicacion2;

import android.graphics.Color;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.view.Gravity;
import android.view.inputmethod.EditorInfo;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;

import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.UUID;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class ChatActivity extends AppCompatActivity {
    private static final String URL_CHAT = "http://10.0.2.2/mi_proyecto/chatbot/chatbot.php";
    private final ExecutorService executor = Executors.newSingleThreadExecutor();
    private LinearLayout mensajes;
    private ScrollView scroll;
    private EditText entrada;
    private Button enviar;
    private String sessionId;

    @Override protected void onCreate(Bundle state) {
        super.onCreate(state);
        setContentView(R.layout.activity_chat);
        mensajes = findViewById(R.id.mensajesChat);
        scroll = findViewById(R.id.scrollChat);
        entrada = findViewById(R.id.entradaChat);
        enviar = findViewById(R.id.btnEnviarChat);
        findViewById(R.id.btnVolverChat).setOnClickListener(v -> finish());
        sessionId = getSharedPreferences("VeterinariaUTS", MODE_PRIVATE)
                .getString("chatbot_session_id", "");
        if (sessionId.isEmpty()) {
            sessionId = UUID.randomUUID().toString().replace("-", "");
            getSharedPreferences("VeterinariaUTS", MODE_PRIVATE).edit()
                    .putString("chatbot_session_id", sessionId).apply();
        }

        agregarMensaje("Hola, soy el asistente de MimoVet. Puedo orientarte sobre citas, ubicación, cuidado preventivo, alimentación, productos y el uso de la app. ¿Qué necesitas saber?", false);
        enviar.setOnClickListener(v -> enviarMensaje(null));
        entrada.setOnEditorActionListener((view, actionId, event) -> {
            if (actionId == EditorInfo.IME_ACTION_SEND) { enviarMensaje(null); return true; }
            return false;
        });
        findViewById(R.id.chipUbicacion).setOnClickListener(v -> enviarMensaje("¿Dónde están ubicados?"));
        findViewById(R.id.chipCitas).setOnClickListener(v -> enviarMensaje("¿Cómo puedo agendar una cita?"));
        findViewById(R.id.chipVacunas).setOnClickListener(v -> enviarMensaje("¿Qué debo saber sobre las vacunas de mi mascota?"));
        findViewById(R.id.chipUrgencias).setOnClickListener(v -> enviarMensaje("¿Qué síntomas son una urgencia veterinaria?"));
    }

    private void enviarMensaje(String sugerido) {
        String texto = sugerido == null ? entrada.getText().toString().trim() : sugerido;
        if (texto.isEmpty() || !enviar.isEnabled()) return;
        entrada.setText("");
        agregarMensaje(texto, true);
        TextView escribiendo = agregarMensaje("MimoVet está preparando una respuesta…", false);
        enviar.setEnabled(false);
        executor.execute(() -> {
            HttpURLConnection conexion = null;
            try {
                conexion = (HttpURLConnection) new URL(URL_CHAT).openConnection();
                conexion.setRequestMethod("POST");
                conexion.setConnectTimeout(12000);
                conexion.setReadTimeout(20000);
                conexion.setDoOutput(true);
                conexion.setRequestProperty("Content-Type", "application/json; charset=UTF-8");
                conexion.setRequestProperty("Accept", "application/json");
                JSONObject body = new JSONObject();
                body.put("mensaje", texto);
                body.put("session_id", sessionId);
                body.put("platform", "android");
                try (OutputStream out = conexion.getOutputStream()) {
                    out.write(body.toString().getBytes(StandardCharsets.UTF_8));
                }
                int code = conexion.getResponseCode();
                InputStream stream = code >= 200 && code < 400
                        ? conexion.getInputStream() : conexion.getErrorStream();
                StringBuilder raw = new StringBuilder();
                if (stream != null) try (BufferedReader reader = new BufferedReader(
                        new InputStreamReader(stream, StandardCharsets.UTF_8))) {
                    String line;
                    while ((line = reader.readLine()) != null) raw.append(line);
                }
                JSONObject result = new JSONObject(raw.toString());
                if (code < 200 || code >= 300 || !result.optBoolean("ok", false)) {
                    throw new Exception(result.optString("reply", "El servicio no pudo responder ahora."));
                }
                String answer = result.optString("reply", "No recibí una respuesta. Inténtalo nuevamente.");
                boolean learning = result.optBoolean("learning", false);
                runOnUiThread(() -> {
                    quitarMensaje(escribiendo);
                    agregarMensaje(answer, false);
                    if (learning) agregarNota("La pregunta quedó registrada para que el equipo pueda ampliar la información del asistente.");
                    enviar.setEnabled(true);
                });
            } catch (Exception e) {
                String error = e.getMessage() == null ? "No se pudo conectar con el asistente." : e.getMessage();
                runOnUiThread(() -> {
                    quitarMensaje(escribiendo);
                    agregarMensaje(error + " Si el problema continúa, verifica que XAMPP esté activo.", false);
                    enviar.setEnabled(true);
                });
            } finally {
                if (conexion != null) conexion.disconnect();
            }
        });
    }

    private TextView agregarMensaje(String texto, boolean delUsuario) {
        LinearLayout fila = new LinearLayout(this);
        fila.setGravity(delUsuario ? Gravity.END : Gravity.START);
        LinearLayout.LayoutParams filaParams = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        filaParams.bottomMargin = dp(10);
        mensajes.addView(fila, filaParams);

        TextView burbuja = new TextView(this);
        burbuja.setText(texto);
        burbuja.setTextSize(15);
        burbuja.setTextColor(getColor(delUsuario ? R.color.white : R.color.texto_principal));
        burbuja.setPadding(dp(15), dp(12), dp(15), dp(12));
        burbuja.setMaxWidth(dp(310));
        GradientDrawable fondo = new GradientDrawable();
        fondo.setColor(getColor(delUsuario ? R.color.verde_principal : R.color.blanco_tarjeta));
        float grande = dp(20), pequeno = dp(7);
        if (delUsuario) fondo.setCornerRadii(new float[]{grande,grande,grande,grande,pequeno,pequeno,grande,grande});
        else fondo.setCornerRadii(new float[]{grande,grande,grande,grande,grande,grande,pequeno,pequeno});
        if (!delUsuario) fondo.setStroke(dp(1), getColor(R.color.borde_suave));
        burbuja.setBackground(fondo);
        fila.addView(burbuja, new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        desplazarAbajo();
        return burbuja;
    }

    private void agregarNota(String texto) {
        TextView nota = new TextView(this);
        nota.setText(texto);
        nota.setTextSize(12);
        nota.setTextColor(getColor(R.color.texto_secundario));
        nota.setPadding(dp(8), 0, dp(8), dp(10));
        mensajes.addView(nota);
        desplazarAbajo();
    }

    private void quitarMensaje(TextView texto) {
        if (texto.getParent() instanceof ViewGroup) mensajes.removeView((View) texto.getParent());
    }

    private void desplazarAbajo() { scroll.post(() -> scroll.fullScroll(View.FOCUS_DOWN)); }
    private int dp(int valor) { return Math.round(valor * getResources().getDisplayMetrics().density); }

    @Override protected void onDestroy() {
        executor.shutdownNow();
        super.onDestroy();
    }
}
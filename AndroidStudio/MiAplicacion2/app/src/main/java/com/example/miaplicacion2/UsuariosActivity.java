package com.example.miaplicacion2;

import android.os.Bundle;
import android.graphics.Typeface;
import android.text.Editable;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.View;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;
import androidx.appcompat.app.AppCompatActivity;
import androidx.appcompat.app.AlertDialog;
import com.google.android.material.button.MaterialButton;
import com.google.android.material.card.MaterialCardView;
import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.android.material.textfield.TextInputEditText;
import com.google.android.material.textfield.TextInputLayout;
import org.json.JSONArray;
import org.json.JSONObject;
import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class UsuariosActivity extends AppCompatActivity {
    private static final String API = "http://10.0.2.2/mi_proyecto/usuarios.php";
    private final ExecutorService executor = Executors.newSingleThreadExecutor();
    private final List<JSONObject> usuarios = new ArrayList<>();
    private String token = "";
    private int miId = -1;
    private LinearLayout lista;
    private TextView estado, total, activos, inactivos, vacio;
    private ProgressBar progreso;
    private TextInputEditText buscar;
    private MaterialButton nuevo;

    @Override protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_usuarios);
        token = getSharedPreferences("VeterinariaUTS", MODE_PRIVATE).getString("token", "");
        miId = getSharedPreferences("VeterinariaUTS", MODE_PRIVATE).getInt("usuario_id", -1);
        lista = findViewById(R.id.listaUsuarios);
        estado = findViewById(R.id.estadoUsuarios);
        total = findViewById(R.id.totalUsuarios);
        activos = findViewById(R.id.activosUsuarios);
        inactivos = findViewById(R.id.inactivosUsuarios);
        progreso = findViewById(R.id.progresoUsuarios);
        buscar = findViewById(R.id.buscarUsuarios);
        nuevo = findViewById(R.id.btnNuevoUsuario);
        vacio = findViewById(R.id.vacioUsuarios);
        findViewById(R.id.btnVolverMenuUsuarios).setOnClickListener(v -> finish());
        findViewById(R.id.btnActualizarUsuarios).setOnClickListener(v -> cargarUsuarios());
        nuevo.setOnClickListener(v -> formulario(null));
        buscar.addTextChangedListener(new TextWatcher() {
            @Override public void beforeTextChanged(CharSequence s, int st, int count, int after) { }
            @Override public void onTextChanged(CharSequence s, int st, int before, int count) { renderizar(); }
            @Override public void afterTextChanged(Editable s) { }
        });
        if (token.isEmpty()) {
            estado.setText("Tu sesión no está disponible. Inicia sesión nuevamente.");
            nuevo.setEnabled(false); progreso.setVisibility(View.GONE);
        } else cargarUsuarios();
    }

    private void cargarUsuarios() {
        progreso.setVisibility(View.VISIBLE); estado.setText("Actualizando directorio…");
        executor.execute(() -> {
            try {
                JSONObject r = request("GET", null);
                if (!r.optBoolean("exito")) throw new Exception(r.optString("mensaje", "No se pudieron cargar las cuentas."));
                JSONArray arr = r.optJSONArray("usuarios");
                usuarios.clear();
                if (arr != null) for (int i = 0; i < arr.length(); i++) {
                    JSONObject u = arr.optJSONObject(i);
                    if (u != null && u.optInt("id") != miId) usuarios.add(u);
                }
                runOnUiThread(() -> { stats(); renderizar(); estado.setText("Directorio actualizado"); });
            } catch (Exception e) {
                runOnUiThread(() -> { estado.setText(e.getMessage() == null ? "No se pudieron cargar los usuarios." : e.getMessage()); toast(estado.getText().toString()); });
            } finally { runOnUiThread(() -> progreso.setVisibility(View.GONE)); }
        });
    }

    private void stats() {
        int a = 0; for (JSONObject u : usuarios) if (u.optInt("activo") == 1) a++;
        total.setText(String.valueOf(usuarios.size())); activos.setText(String.valueOf(a)); inactivos.setText(String.valueOf(usuarios.size() - a));
    }

    private void renderizar() {
        lista.removeAllViews();
        String f = buscar.getText() == null ? "" : buscar.getText().toString().trim().toLowerCase(Locale.ROOT);
        int n = 0;
        for (JSONObject u : usuarios) {
            String nombre = u.optString("nombre", "Sin nombre"), login = u.optString("usuario", "");
            if (!f.isEmpty() && !(nombre + " " + login).toLowerCase(Locale.ROOT).contains(f)) continue;
            lista.addView(tarjeta(u)); n++;
        }
        vacio.setVisibility(n == 0 ? View.VISIBLE : View.GONE);
        if (usuarios.isEmpty()) vacio.setText("Todavía no hay cuentas de usuario. Pulsa “Nuevo usuario” para crear una.");
        else if (n == 0) vacio.setText("No hay coincidencias con esa búsqueda.");
    }

    private View tarjeta(JSONObject u) {
        int id = u.optInt("id"); String nombre = u.optString("nombre", "Sin nombre");
        String login = u.optString("usuario", ""); String rol = u.optString("rol", "usuario");
        boolean activo = u.optInt("activo") == 1;
        MaterialCardView card = new MaterialCardView(this);
        card.setRadius(dp(20)); card.setCardElevation(dp(1)); card.setStrokeWidth(dp(1));
        card.setStrokeColor(getColor(R.color.borde_suave)); card.setCardBackgroundColor(getColor(R.color.blanco_tarjeta));
        LinearLayout.LayoutParams cardParams = new LinearLayout.LayoutParams(-1, -2); cardParams.bottomMargin = dp(12); card.setLayoutParams(cardParams);
        LinearLayout box = new LinearLayout(this); box.setOrientation(LinearLayout.VERTICAL); box.setPadding(dp(16), dp(16), dp(16), dp(14)); card.addView(box);
        LinearLayout top = new LinearLayout(this); top.setOrientation(LinearLayout.HORIZONTAL); top.setGravity(Gravity.CENTER_VERTICAL);
        TextView avatar = new TextView(this); avatar.setText(iniciales(nombre)); avatar.setTextSize(15); avatar.setTypeface(null, Typeface.BOLD); avatar.setTextColor(getColor(R.color.verde_oscuro)); avatar.setGravity(Gravity.CENTER); avatar.setBackgroundResource(R.drawable.bg_avatar_usuario);
        LinearLayout.LayoutParams avp = new LinearLayout.LayoutParams(dp(46), dp(46)); avp.setMarginEnd(dp(12)); top.addView(avatar, avp);
        LinearLayout nameBox = new LinearLayout(this); nameBox.setOrientation(LinearLayout.VERTICAL); nameBox.setLayoutParams(new LinearLayout.LayoutParams(0, -2, 1));
        TextView tNombre = new TextView(this); tNombre.setText(nombre); tNombre.setTextSize(16); tNombre.setTypeface(null, Typeface.BOLD); tNombre.setTextColor(getColor(R.color.texto_principal));
        TextView tLogin = new TextView(this); tLogin.setText("@" + login); tLogin.setTextSize(13); tLogin.setTextColor(getColor(R.color.texto_secundario));
        nameBox.addView(tNombre); nameBox.addView(tLogin); top.addView(nameBox);
        TextView estadoChip = new TextView(this); estadoChip.setText(activo ? "ACTIVO" : "INACTIVO"); estadoChip.setTextSize(10); estadoChip.setTypeface(null, Typeface.BOLD); estadoChip.setGravity(Gravity.CENTER); estadoChip.setPadding(dp(9), dp(6), dp(9), dp(6)); estadoChip.setTextColor(getColor(activo ? R.color.estado_activo_texto : R.color.estado_inactivo_texto)); estadoChip.setBackgroundResource(activo ? R.drawable.bg_estado_activo : R.drawable.bg_estado_inactivo); top.addView(estadoChip);
        box.addView(top);
        TextView meta = new TextView(this); meta.setText("Cuenta de " + capitalizar(rol) + "   ·   " + u.optString("fecha_creacion", "Fecha no disponible")); meta.setTextSize(12); meta.setTextColor(getColor(R.color.texto_secundario)); meta.setPadding(0, dp(12), 0, dp(12)); box.addView(meta);
        View line = new View(this); line.setBackgroundColor(getColor(R.color.borde_suave)); box.addView(line, new LinearLayout.LayoutParams(-1, dp(1)));
        LinearLayout actions = new LinearLayout(this); actions.setOrientation(LinearLayout.HORIZONTAL); actions.setPadding(0, dp(10), 0, 0);
        MaterialButton editar = new MaterialButton(this, null, com.google.android.material.R.attr.materialButtonOutlinedStyle); editar.setText("Editar"); editar.setAllCaps(false); editar.setCornerRadius(dp(12)); editar.setStrokeColorResource(R.color.borde_suave);
        LinearLayout.LayoutParams ep = new LinearLayout.LayoutParams(0, dp(44), 1); ep.setMarginEnd(dp(5)); actions.addView(editar, ep); editar.setOnClickListener(v -> formulario(u));
        MaterialButton cambiar = new MaterialButton(this, null, com.google.android.material.R.attr.materialButtonOutlinedStyle); cambiar.setText(activo ? "Desactivar" : "Activar"); cambiar.setAllCaps(false); cambiar.setCornerRadius(dp(12)); cambiar.setStrokeColorResource(R.color.borde_suave); cambiar.setTextColor(getColor(activo ? R.color.rojo_error : R.color.verde_principal));
        LinearLayout.LayoutParams tp = new LinearLayout.LayoutParams(0, dp(44), 1); tp.setMarginStart(dp(5)); actions.addView(cambiar, tp); cambiar.setOnClickListener(v -> confirmarEstado(u, activo));
        box.addView(actions);
        MaterialButton eliminar = new MaterialButton(this); eliminar.setText("Eliminar cuenta"); eliminar.setAllCaps(false); eliminar.setCornerRadius(dp(12)); eliminar.setTextColor(getColor(R.color.rojo_error)); eliminar.setBackgroundTintList(android.content.res.ColorStateList.valueOf(getColor(R.color.rojo_suave)));
        LinearLayout.LayoutParams delp = new LinearLayout.LayoutParams(-1, dp(42)); delp.topMargin = dp(8); box.addView(eliminar, delp); eliminar.setOnClickListener(v -> confirmarEliminar(u));
        return card;
    }

    private void formulario(JSONObject original) {
        boolean edit = original != null;
        LinearLayout form = new LinearLayout(this); form.setOrientation(LinearLayout.VERTICAL); form.setPadding(dp(6), dp(4), dp(6), 0);
        TextInputLayout ln = inputLayout("Nombre completo"); TextInputEditText nombre = input("Nombre y apellidos", android.text.InputType.TYPE_CLASS_TEXT | android.text.InputType.TYPE_TEXT_FLAG_CAP_WORDS); ln.addView(nombre);
        TextInputLayout lu = inputLayout("Nombre de usuario"); TextInputEditText login = input("Ej. maria.gomez", android.text.InputType.TYPE_CLASS_TEXT | android.text.InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS); lu.addView(login);
        TextInputLayout lp = inputLayout(edit ? "Contraseña (opcional)" : "Contraseña"); lp.setEndIconMode(TextInputLayout.END_ICON_PASSWORD_TOGGLE); TextInputEditText clave = input(edit ? "Vacío = conservar actual" : "Mínimo 8 caracteres", android.text.InputType.TYPE_CLASS_TEXT | android.text.InputType.TYPE_TEXT_VARIATION_PASSWORD); lp.addView(clave);
        form.addView(ln); form.addView(lu); form.addView(lp);
        if (edit) { nombre.setText(original.optString("nombre", "")); login.setText(original.optString("usuario", "")); }
        AlertDialog dialog = new MaterialAlertDialogBuilder(this).setTitle(edit ? "Editar usuario" : "Nuevo usuario")
                .setMessage(edit ? "Actualiza los datos de acceso. Deja la contraseña vacía si no quieres cambiarla." : "Crea una cuenta para que el cliente pueda reservar citas y comprar productos.")
                .setView(form).setNegativeButton("Cancelar", null).setPositiveButton(edit ? "Guardar cambios" : "Crear cuenta", null).create();
        dialog.setOnShowListener(x -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String n = value(nombre), l = value(login), p = value(clave);
            ln.setError(null); lu.setError(null); lp.setError(null);
            if (n.isEmpty() || n.length() > 100) { ln.setError("El nombre es obligatorio (máximo 100 caracteres)."); return; }
            if (!l.matches("[A-Za-z0-9._-]{3,50}")) { lu.setError("Usa 3–50 caracteres: letras, números, punto, guion o guion bajo."); return; }
            if ((!edit && p.length() < 8) || (edit && !p.isEmpty() && p.length() < 8)) { lp.setError("La contraseña debe tener al menos 8 caracteres."); return; }
            JSONObject data = new JSONObject();
            try { data.put("action", edit ? "update" : "create"); if (edit) data.put("id", original.optInt("id")); data.put("nombre", n); data.put("usuario", l); data.put("clave", p); }
            catch (Exception ignored) { }
            dialog.dismiss(); ejecutar(data);
        }));
        dialog.show();
    }

    private TextInputLayout inputLayout(String hint) {
        TextInputLayout l = new TextInputLayout(this); l.setHint(hint); l.setBoxBackgroundMode(TextInputLayout.BOX_BACKGROUND_OUTLINE); l.setBoxCornerRadii(dp(12), dp(12), dp(12), dp(12));
        LinearLayout.LayoutParams p = new LinearLayout.LayoutParams(-1, -2); p.bottomMargin = dp(10); l.setLayoutParams(p); return l;
    }
    private TextInputEditText input(String hint, int type) { TextInputEditText e = new TextInputEditText(this); e.setHint(hint); e.setInputType(type); e.setSingleLine(true); e.setTextSize(15); return e; }

    private void confirmarEstado(JSONObject u, boolean activo) {
        new MaterialAlertDialogBuilder(this).setTitle(activo ? "Desactivar cuenta" : "Activar cuenta")
                .setMessage(activo ? "El usuario no podrá iniciar sesión y se cerrarán sus sesiones activas." : "El usuario podrá volver a iniciar sesión.")
                .setNegativeButton("Cancelar", null).setPositiveButton(activo ? "Desactivar" : "Activar", (d, w) -> {
                    JSONObject data = new JSONObject(); try { data.put("action", "toggle"); data.put("id", u.optInt("id")); data.put("activo", activo ? 0 : 1); } catch (Exception ignored) { } ejecutar(data);
                }).show();
    }
    private void confirmarEliminar(JSONObject u) {
        new MaterialAlertDialogBuilder(this).setTitle("Eliminar cuenta")
                .setMessage("¿Eliminar definitivamente la cuenta de " + u.optString("nombre") + "? Si tiene información relacionada, el sistema puede impedir el borrado.")
                .setNegativeButton("Cancelar", null).setPositiveButton("Eliminar", (d, w) -> {
                    JSONObject data = new JSONObject(); try { data.put("action", "delete"); data.put("id", u.optInt("id")); } catch (Exception ignored) { } ejecutar(data);
                }).show();
    }

    private void ejecutar(JSONObject data) {
        nuevo.setEnabled(false); progreso.setVisibility(View.VISIBLE);
        executor.execute(() -> {
            try {
                JSONObject r = request("POST", data);
                if (!r.optBoolean("exito")) throw new Exception(r.optString("mensaje", "No se pudo completar la operación."));
                runOnUiThread(() -> { toast(r.optString("mensaje", "Cambios guardados.")); cargarUsuarios(); });
            } catch (Exception e) { runOnUiThread(() -> toast(e.getMessage() == null ? "No se pudo completar la operación." : e.getMessage())); }
            finally { runOnUiThread(() -> { nuevo.setEnabled(true); progreso.setVisibility(View.GONE); }); }
        });
    }

    private JSONObject request(String method, JSONObject data) throws Exception {
        HttpURLConnection c = null;
        try {
            c = (HttpURLConnection) new URL(API).openConnection(); c.setRequestMethod(method); c.setConnectTimeout(12000); c.setReadTimeout(12000);
            c.setRequestProperty("Authorization", "Bearer " + token); c.setRequestProperty("Accept", "application/json");
            if ("POST".equals(method)) { c.setDoOutput(true); c.setRequestProperty("Content-Type", "application/json; charset=UTF-8"); try (OutputStream out = c.getOutputStream()) { out.write(data.toString().getBytes(StandardCharsets.UTF_8)); } }
            int code = c.getResponseCode(); InputStream in = code >= 200 && code < 400 ? c.getInputStream() : c.getErrorStream(); StringBuilder body = new StringBuilder();
            if (in != null) try (BufferedReader r = new BufferedReader(new InputStreamReader(in, StandardCharsets.UTF_8))) { String line; while ((line = r.readLine()) != null) body.append(line); }
            JSONObject result = new JSONObject(body.toString()); if (code < 200 || code >= 300) throw new Exception(result.optString("mensaje", "Error HTTP " + code)); return result;
        } finally { if (c != null) c.disconnect(); }
    }
    private String value(TextInputEditText e) { return e.getText() == null ? "" : e.getText().toString().trim(); }
    private String iniciales(String n) { String[] p = n.trim().split("\\s+"); if (p.length == 0 || p[0].isEmpty()) return "U"; return (p[0].substring(0,1) + (p.length > 1 ? p[p.length-1].substring(0,1) : "")).toUpperCase(Locale.ROOT); }
    private String capitalizar(String s) { return s == null || s.isEmpty() ? "Usuario" : s.substring(0,1).toUpperCase(Locale.ROOT) + s.substring(1); }
    private int dp(int n) { return (int)(n * getResources().getDisplayMetrics().density + 0.5f); }
    private void toast(String m) { Toast.makeText(this, m, Toast.LENGTH_LONG).show(); }
    @Override protected void onDestroy() { executor.shutdownNow(); super.onDestroy(); }
}

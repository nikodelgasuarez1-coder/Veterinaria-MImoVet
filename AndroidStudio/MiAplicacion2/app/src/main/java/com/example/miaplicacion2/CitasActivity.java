
package com.example.miaplicacion2;

import android.app.AlertDialog;
import android.app.AlarmManager;
import android.app.PendingIntent;
import android.content.Intent;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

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
import java.util.ArrayList;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class CitasActivity extends AppCompatActivity {

    private LinearLayout contenedor;
    private TextView textoEstado;
    private ProgressBar progreso;

    private final ExecutorService executor =
            Executors.newSingleThreadExecutor();

    private final String BASE_URL =
            "http://10.0.2.2/mi_proyecto/";

    private String token = "";
    private boolean esAdmin = false;

    private static class Mascota {
        int id;
        String nombre;
        String raza;

        Mascota(int id, String nombre, String raza) {
            this.id = id;
            this.nombre = nombre;
            this.raza = raza;
        }

        @Override
        public String toString() {
            return nombre + " — " + raza;
        }
    }

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_citas);

        contenedor = findViewById(R.id.contenedorCitas);
        textoEstado = findViewById(R.id.textoEstadoCitas);
        progreso = findViewById(R.id.progresoCitas);

        Button btnNueva = findViewById(R.id.btnNuevaCita);
        Button btnVolver = findViewById(R.id.btnVolverMenuCitas);

        token = getSharedPreferences(
                "VeterinariaUTS", MODE_PRIVATE
        ).getString("token", "");
        esAdmin = "administrador".equalsIgnoreCase(getSharedPreferences("VeterinariaUTS", MODE_PRIVATE).getString("rol", ""));

        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission("android.permission.POST_NOTIFICATIONS") != android.content.pm.PackageManager.PERMISSION_GRANTED) requestPermissions(new String[]{"android.permission.POST_NOTIFICATIONS"}, 4001);
        btnNueva.setOnClickListener(v -> cargarMascotasParaFormulario());
        btnVolver.setOnClickListener(v -> finish());

        if (token.isEmpty()) {
            textoEstado.setText("No hay una sesión iniciada. Vuelve a ingresar.");
            return;
        }

        cargarCitas();
    }

    private void cargarMascotasParaFormulario() {
        if (token.isEmpty()) {
            Toast.makeText(this,
                    "Inicia sesión para registrar una cita.",
                    Toast.LENGTH_LONG).show();
            return;
        }

        progreso.setVisibility(View.VISIBLE);
        textoEstado.setText("Cargando mascotas...");

        executor.execute(() -> {
            HttpURLConnection conexion = null;

            try {
                URL url = new URL(BASE_URL + "listar_mascotas.php");
                conexion = (HttpURLConnection) url.openConnection();
                conexion.setRequestMethod("GET");
                conexion.setConnectTimeout(15000);
                conexion.setReadTimeout(15000);
                conexion.setRequestProperty(
                        "Authorization", "Bearer " + token);

                int codigo = conexion.getResponseCode();
                String respuesta = leerRespuesta(conexion, codigo);

                if (codigo < 200 || codigo >= 300) {
                    throw new Exception("No se pudieron cargar las mascotas.");
                }

                JSONArray datos = new JSONArray(respuesta);
                ArrayList<Mascota> mascotas = new ArrayList<>();

                for (int i = 0; i < datos.length(); i++) {
                    JSONObject objeto = datos.optJSONObject(i);
                    if (objeto == null) continue;

                    int id = objeto.optInt("id", -1);
                    String nombre = objeto.optString("nombre", "");
                    String raza = objeto.optString("raza", "");

                    if (id > 0 && !nombre.isEmpty()) {
                        mascotas.add(new Mascota(id, nombre, raza));
                    }
                }

                runOnUiThread(() -> {
                    progreso.setVisibility(View.GONE);

                    if (mascotas.isEmpty()) {
                        textoEstado.setText("No hay mascotas disponibles para tu cuenta.");
                        Toast.makeText(this,
                                "Registra una mascota antes de crear una cita.",
                                Toast.LENGTH_LONG).show();
                        return;
                    }

                    textoEstado.setText("Mascotas disponibles: " + mascotas.size());
                    mostrarFormulario(mascotas);
                });

            } catch (Exception e) {
                runOnUiThread(() -> {
                    progreso.setVisibility(View.GONE);
                    textoEstado.setText("No se pudieron cargar las mascotas.");
                    Toast.makeText(this,
                            "Verifica la sesión y la conexión con XAMPP.",
                            Toast.LENGTH_LONG).show();
                });
            } finally {
                if (conexion != null) conexion.disconnect();
            }
        });
    }

    private void mostrarFormulario(ArrayList<Mascota> mascotas) {
        LinearLayout formulario = new LinearLayout(this);
        formulario.setOrientation(LinearLayout.VERTICAL);
        formulario.setPadding(32, 16, 32, 8);

        TextView etiquetaMascota = new TextView(this);
        etiquetaMascota.setText("Selecciona la mascota");

        Spinner selectorMascotas = new Spinner(this);
        ArrayAdapter<Mascota> adaptador = new ArrayAdapter<>(
                this,
                android.R.layout.simple_spinner_item,
                mascotas
        );
        adaptador.setDropDownViewResource(
                android.R.layout.simple_spinner_dropdown_item);
        selectorMascotas.setAdapter(adaptador);

        EditText fecha = campo("Selecciona una fecha");
        EditText hora = campo("Selecciona una hora");
        fecha.setFocusable(false);
        fecha.setOnClickListener(v -> {
            java.util.Calendar hoy = java.util.Calendar.getInstance();
            android.app.DatePickerDialog picker = new android.app.DatePickerDialog(this, (view, year, month, day) -> {
                fecha.setText(String.format(java.util.Locale.ROOT, "%04d-%02d-%02d", year, month + 1, day));
                hora.setText("");
            }, hoy.get(java.util.Calendar.YEAR), hoy.get(java.util.Calendar.MONTH), hoy.get(java.util.Calendar.DAY_OF_MONTH));
            picker.getDatePicker().setMinDate(System.currentTimeMillis() - 1000); picker.show();
        });
        hora.setFocusable(false);
        hora.setOnClickListener(v -> cargarHorariosNuevo(fecha, hora));

        EditText motivo = campo("Motivo de la consulta");
        motivo.setSingleLine(false);
        motivo.setMinLines(2);

        formulario.addView(etiquetaMascota);
        formulario.addView(selectorMascotas);
        formulario.addView(fecha);
        formulario.addView(hora);
        formulario.addView(motivo);

        AlertDialog dialogo = new AlertDialog.Builder(this)
                .setTitle("Registrar cita")
                .setView(formulario)
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Guardar", null)
                .create();

        dialogo.setOnShowListener(d -> dialogo.getButton(
                AlertDialog.BUTTON_POSITIVE
        ).setOnClickListener(v -> {
            Mascota seleccionada =
                    (Mascota) selectorMascotas.getSelectedItem();

            String f = fecha.getText().toString().trim();
            String h = hora.getText().toString().trim();
            String m = motivo.getText().toString().trim();

            if (seleccionada == null || f.isEmpty()
                    || h.isEmpty() || m.isEmpty()) {
                Toast.makeText(this,
                        "Completa todos los campos.",
                        Toast.LENGTH_SHORT).show();
                return;
            }

            if (!f.matches("\\d{4}-\\d{2}-\\d{2}")
                    || !h.matches("\\d{2}:\\d{2}")) {
                Toast.makeText(this,
                        "Usa el formato de fecha AAAA-MM-DD y hora HH:MM.",
                        Toast.LENGTH_LONG).show();
                return;
            }

            dialogo.dismiss();
            registrarCita(
                    String.valueOf(seleccionada.id), f, h, m);
        }));

        dialogo.show();
    }

    private void cargarHorariosNuevo(EditText fecha, EditText hora) {
        String date=fecha.getText().toString().trim(); if(date.isEmpty()){Toast.makeText(this,"Selecciona primero una fecha.",Toast.LENGTH_SHORT).show();return;}
        executor.execute(()->{HttpURLConnection c=null;try{URL url=new URL(BASE_URL+"horarios_ocupados.php?fecha="+URLEncoder.encode(date,"UTF-8"));c=(HttpURLConnection)url.openConnection();c.setRequestMethod("GET");c.setConnectTimeout(12000);c.setReadTimeout(12000);c.setRequestProperty("Authorization","Bearer "+token);int code=c.getResponseCode();JSONObject j=new JSONObject(leerRespuesta(c,code));if(code<200||code>=300||!j.optBoolean("exito",false))throw new Exception(j.optString("mensaje","No se pudo consultar la disponibilidad."));JSONArray busy=j.optJSONArray("horas");ArrayList<String> slots=new ArrayList<>();for(int h=8;h<=16;h++){String slot=String.format(java.util.Locale.ROOT,"%02d:00",h);boolean used=false;if(busy!=null)for(int i=0;i<busy.length();i++)if(slot.equals(busy.optString(i)))used=true;if(!used)slots.add(slot);}runOnUiThread(()->{if(slots.isEmpty()){Toast.makeText(this,"No hay horarios disponibles para esa fecha.",Toast.LENGTH_LONG).show();return;}new AlertDialog.Builder(this).setTitle("Selecciona una hora").setItems(slots.toArray(new String[0]),(d,w)->hora.setText(slots.get(w))).show();});}catch(Exception e){runOnUiThread(()->Toast.makeText(this,e.getMessage()==null?"No se pudo consultar la disponibilidad.":e.getMessage(),Toast.LENGTH_LONG).show());}finally{if(c!=null)c.disconnect();}});
    }
    private EditText campo(String pista) {
        EditText edit = new EditText(this);
        edit.setHint(pista);
        edit.setSingleLine(true);
        return edit;
    }

    private void registrarCita(
            String mascotaId, String fecha,
            String hora, String motivo) {

        progreso.setVisibility(View.VISIBLE);
        textoEstado.setText("Registrando cita...");

        executor.execute(() -> {
            HttpURLConnection conexion = null;

            try {
                URL url = new URL(BASE_URL + "crear_cita.php");
                conexion = (HttpURLConnection) url.openConnection();
                conexion.setRequestMethod("POST");
                conexion.setConnectTimeout(15000);
                conexion.setReadTimeout(15000);
                conexion.setDoOutput(true);
                conexion.setRequestProperty(
                        "Authorization", "Bearer " + token);
                conexion.setRequestProperty(
                        "Content-Type",
                        "application/x-www-form-urlencoded; charset=UTF-8");

                String datos =
                        "mascota_id=" + URLEncoder.encode(mascotaId, "UTF-8")
                                + "&fecha=" + URLEncoder.encode(fecha, "UTF-8")
                                + "&hora=" + URLEncoder.encode(hora, "UTF-8")
                                + "&motivo=" + URLEncoder.encode(motivo, "UTF-8");

                try (OutputStream salida = conexion.getOutputStream()) {
                    salida.write(datos.getBytes(StandardCharsets.UTF_8));
                }

                int codigo = conexion.getResponseCode();
                String respuesta = leerRespuesta(conexion, codigo);
                JSONObject json = new JSONObject(respuesta);

                boolean exito = codigo >= 200 && codigo < 300
                        && json.optBoolean("exito", false);

                String mensaje = json.optString(
                        "mensaje", "Respuesta del servidor");

                runOnUiThread(() -> {
                    progreso.setVisibility(View.GONE);

                    Toast.makeText(this, mensaje,
                            Toast.LENGTH_LONG).show();

                    if (exito) {
                        programarRecordatorio(fecha, hora, mascotaId);
                        cargarCitas();
                    } else {
                        textoEstado.setText("No se pudo registrar la cita.");
                    }
                });

            } catch (Exception e) {
                runOnUiThread(() -> {
                    progreso.setVisibility(View.GONE);
                    textoEstado.setText("Error de conexión al registrar.");
                    Toast.makeText(this,
                            "Revisa XAMPP, la sesión y los datos.",
                            Toast.LENGTH_LONG).show();
                });
            } finally {
                if (conexion != null) conexion.disconnect();
            }
        });
    }

    private void cargarCitas() {
        progreso.setVisibility(View.VISIBLE);
        textoEstado.setText("Consultando citas...");

        executor.execute(() -> {
            HttpURLConnection conexion = null;

            try {
                URL url = new URL(BASE_URL + "listar_citas.php");
                conexion = (HttpURLConnection) url.openConnection();
                conexion.setRequestMethod("GET");
                conexion.setConnectTimeout(15000);
                conexion.setReadTimeout(15000);
                conexion.setRequestProperty(
                        "Authorization", "Bearer " + token);

                int codigo = conexion.getResponseCode();
                String respuesta = leerRespuesta(conexion, codigo);

                if (codigo < 200 || codigo >= 300) {
                    JSONObject error = new JSONObject(respuesta);
                    throw new Exception(error.optString(
                            "mensaje", "No se pudieron cargar las citas."));
                }

                JSONArray citas;

                // Acepta tanto un arreglo JSON como un objeto con la propiedad "citas".
                if (respuesta.trim().startsWith("[")) {
                    citas = new JSONArray(respuesta);
                } else {
                    JSONObject json = new JSONObject(respuesta);

                    if (!json.optBoolean("exito", false)) {
                        throw new Exception(json.optString(
                                "mensaje", "No se pudieron cargar las citas."));
                    }

                    citas = json.getJSONArray("citas");
                }

                runOnUiThread(() -> mostrarCitas(citas));

            } catch (Exception e) {
                runOnUiThread(() -> {
                    contenedor.removeAllViews();
                    progreso.setVisibility(View.GONE);
                    textoEstado.setText("No se pudieron cargar las citas. Verifica la sesión y el servidor.");
                });
            } finally {
                if (conexion != null) conexion.disconnect();
            }
        });
    }

    private String leerRespuesta(
            HttpURLConnection conexion, int codigo) throws Exception {

        InputStream flujo = codigo >= 200 && codigo < 400
                ? conexion.getInputStream()
                : conexion.getErrorStream();

        if (flujo == null) {
            throw new Exception("Respuesta vacía del servidor.");
        }

        StringBuilder resultado = new StringBuilder();

        try (BufferedReader lector = new BufferedReader(
                new InputStreamReader(flujo, StandardCharsets.UTF_8))) {
            String linea;
            while ((linea = lector.readLine()) != null) {
                resultado.append(linea);
            }
        }

        return resultado.toString();
    }

    private void mostrarCitas(JSONArray citas) {
        contenedor.removeAllViews();
        progreso.setVisibility(View.GONE);

        if (citas.length() == 0) {
            textoEstado.setText("Todavía no hay citas registradas.");
            return;
        }

        textoEstado.setText("Citas registradas: " + citas.length());

        for (int i = 0; i < citas.length(); i++) {
            JSONObject cita = citas.optJSONObject(i);
            if (cita == null) continue;

            String propietario = cita.optString("propietario", "");

            String informacion =
                    "Cita #" + cita.optString("id") + "\n"
                            + "Mascota: " + cita.optString("mascota") + "\n";

            if (!propietario.isEmpty()
                    && !propietario.equals("null")) {
                informacion += "Propietario: " + propietario + "\n";
            }

            informacion +=
                    "Fecha: " + cita.optString("fecha") + "\n"
                            + "Hora: " + cita.optString("hora") + "\n"
                            + "Motivo: " + cita.optString("motivo") + "\n"
                            + "Estado: " + cita.optString("estado");

            TextView tarjeta = new TextView(this);
            tarjeta.setText(informacion);
            tarjeta.setTextSize(16);
            tarjeta.setTextColor(
                    getResources().getColor(R.color.texto_principal));
            tarjeta.setPadding(24, 24, 24, 24);

            LinearLayout.LayoutParams parametros =
                    new LinearLayout.LayoutParams(
                            ViewGroup.LayoutParams.MATCH_PARENT,
                            ViewGroup.LayoutParams.WRAP_CONTENT);

            parametros.setMargins(0, 8, 0, 8);
            tarjeta.setLayoutParams(parametros);
            tarjeta.setBackgroundResource(
                    R.drawable.bg_card_veterinaria);
            tarjeta.setOnClickListener(v -> mostrarOpcionesCita(cita));

            contenedor.addView(tarjeta);
        }
    }

    private void mostrarOpcionesCita(JSONObject cita) {
        ArrayList<String> acciones=new ArrayList<>(); acciones.add("Reprogramar"); acciones.add("Cancelar cita"); if(esAdmin)acciones.add("Cambiar estado");
        new AlertDialog.Builder(this).setTitle("Cita #"+cita.optString("id")).setItems(acciones.toArray(new String[0]),(d,w)->{
            String a=acciones.get(w); if(a.equals("Reprogramar"))seleccionarFecha(cita); else if(a.equals("Cancelar cita"))new AlertDialog.Builder(this).setTitle("Cancelar cita").setMessage("¿Deseas cancelar esta cita?").setNegativeButton("No",null).setPositiveButton("Sí, cancelar",(x,y)->enviarGestionCita(cita,"cancelar",null,null,null)).show(); else elegirEstadoCita(cita);
        }).show();
    }
    private void seleccionarFecha(JSONObject cita) {
        java.util.Calendar cal=java.util.Calendar.getInstance(); new android.app.DatePickerDialog(this,(view,y,m,d)->{String fecha=String.format(java.util.Locale.ROOT,"%04d-%02d-%02d",y,m+1,d); cargarHorariosDisponibles(cita,fecha);},cal.get(java.util.Calendar.YEAR),cal.get(java.util.Calendar.MONTH),cal.get(java.util.Calendar.DAY_OF_MONTH)).show();
    }
    private void cargarHorariosDisponibles(JSONObject cita,String fecha) {
        executor.execute(()->{HttpURLConnection c=null;try{URL url=new URL(BASE_URL+"horarios_ocupados.php?fecha="+URLEncoder.encode(fecha,"UTF-8"));c=(HttpURLConnection)url.openConnection();c.setRequestMethod("GET");c.setConnectTimeout(12000);c.setReadTimeout(12000);c.setRequestProperty("Authorization","Bearer "+token);int code=c.getResponseCode();JSONObject j=new JSONObject(leerRespuesta(c,code));if(code<200||code>=300||!j.optBoolean("exito",false))throw new Exception(j.optString("mensaje","No se pudo consultar la agenda."));JSONArray busy=j.optJSONArray("horas");ArrayList<String> slots=new ArrayList<>();for(int h=8;h<=16;h++){String slot=String.format(java.util.Locale.ROOT,"%02d:00",h);boolean used=false;if(busy!=null)for(int i=0;i<busy.length();i++)if(slot.equals(busy.optString(i)))used=true;if(!used)slots.add(slot);}runOnUiThread(()->{if(slots.isEmpty()){Toast.makeText(this,"No hay horarios disponibles.",Toast.LENGTH_LONG).show();return;}new AlertDialog.Builder(this).setTitle("Selecciona una hora").setItems(slots.toArray(new String[0]),(d,w)->enviarGestionCita(cita,"reprogramar",fecha,slots.get(w),null)).show();});}catch(Exception e){runOnUiThread(()->Toast.makeText(this,e.getMessage()==null?"No se pudo consultar la agenda.":e.getMessage(),Toast.LENGTH_LONG).show());}finally{if(c!=null)c.disconnect();}});
    }
    private void elegirEstadoCita(JSONObject cita){String[] states={"Pendiente","Confirmada","Atendida","Cancelada"};new AlertDialog.Builder(this).setTitle("Estado de la cita").setItems(states,(d,w)->enviarGestionCita(cita,"estado",null,null,states[w])).show();}
    private void enviarGestionCita(JSONObject cita,String accion,String fecha,String hora,String estadoNuevo){executor.execute(()->{HttpURLConnection c=null;try{JSONObject body=new JSONObject();body.put("action",accion);body.put("id",cita.optInt("id"));if(fecha!=null)body.put("fecha",fecha);if(hora!=null)body.put("hora",hora);if(estadoNuevo!=null)body.put("estado",estadoNuevo);c=(HttpURLConnection)new URL(BASE_URL+"gestionar_cita.php").openConnection();c.setRequestMethod("POST");c.setConnectTimeout(12000);c.setReadTimeout(12000);c.setDoOutput(true);c.setRequestProperty("Authorization","Bearer "+token);c.setRequestProperty("Content-Type","application/json; charset=UTF-8");try(OutputStream out=c.getOutputStream()){out.write(body.toString().getBytes(StandardCharsets.UTF_8));}int code=c.getResponseCode();JSONObject r=new JSONObject(leerRespuesta(c,code));if(code<200||code>=300||!r.optBoolean("exito",false))throw new Exception(r.optString("mensaje","No se pudo actualizar la cita."));if ("cancelar".equals(accion) || "reprogramar".equals(accion) || ("estado".equals(accion) && "Cancelada".equals(estadoNuevo))) cancelarRecordatorio(cita); if ("reprogramar".equals(accion)) programarRecordatorio(fecha,hora,cita.optString("mascota_id")); runOnUiThread(()->{Toast.makeText(this,r.optString("mensaje"),Toast.LENGTH_LONG).show();cargarCitas();});}catch(Exception e){runOnUiThread(()->Toast.makeText(this,e.getMessage()==null?"No se pudo actualizar la cita.":e.getMessage(),Toast.LENGTH_LONG).show());}finally{if(c!=null)c.disconnect();}});}
    private void cancelarRecordatorio(JSONObject cita){try{String fecha=cita.optString("fecha"),hora=cita.optString("hora"),pet=cita.optString("mascota_id");int id=(fecha+hora+pet).hashCode() & 0x7fffffff;Intent i=new Intent(this,RecordatorioCitaReceiver.class);PendingIntent pi=PendingIntent.getBroadcast(this,id,i,PendingIntent.FLAG_UPDATE_CURRENT|(Build.VERSION.SDK_INT>=23?PendingIntent.FLAG_IMMUTABLE:0));AlarmManager am=(AlarmManager)getSystemService(ALARM_SERVICE);if(am!=null)am.cancel(pi);pi.cancel();}catch(Exception ignored){}}
    private void programarRecordatorio(String fecha,String hora,String mascotaId){try{java.text.SimpleDateFormat f=new java.text.SimpleDateFormat("yyyy-MM-dd HH:mm",java.util.Locale.ROOT);f.setLenient(false);java.util.Date cita=f.parse(fecha+" "+hora);if(cita==null)return;long at=cita.getTime()-24L*60L*60L*1000L;if(at<=System.currentTimeMillis())at=cita.getTime()-60L*60L*1000L;if(at<=System.currentTimeMillis())return;int id=(fecha+hora+mascotaId).hashCode() & 0x7fffffff;Intent i=new Intent(this,RecordatorioCitaReceiver.class);i.putExtra("notification_id",id);i.putExtra("reminder_text","Cita veterinaria el "+fecha+" a las "+hora+".");PendingIntent pi=PendingIntent.getBroadcast(this,id,i,PendingIntent.FLAG_UPDATE_CURRENT|(Build.VERSION.SDK_INT>=23?PendingIntent.FLAG_IMMUTABLE:0));AlarmManager am=(AlarmManager)getSystemService(ALARM_SERVICE);if(am!=null)am.set(AlarmManager.RTC_WAKEUP,at,pi);}catch(Exception ignored){}}
    @Override
    protected void onDestroy() {
        super.onDestroy();
        executor.shutdownNow();
    }
}

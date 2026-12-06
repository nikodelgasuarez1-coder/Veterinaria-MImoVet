package com.example.miaplicacion2;

import android.os.Bundle;
import android.graphics.Typeface;
import android.app.AlarmManager;
import android.app.PendingIntent;
import android.content.Intent;
import android.os.Build;
import android.view.Gravity;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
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
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class HistorialMedicoActivity extends AppCompatActivity {
    private static final String BASE="http://10.0.2.2/mi_proyecto/";
    private final ExecutorService executor=Executors.newSingleThreadExecutor();
    private int mascotaId; private String mascotaNombre="",token="";
    private LinearLayout lista; private TextView estado;

    @Override protected void onCreate(Bundle b){
        super.onCreate(b);mascotaId=getIntent().getIntExtra("mascota_id",-1);mascotaNombre=getIntent().getStringExtra("mascota_nombre");if(mascotaNombre==null)mascotaNombre="Mascota";
        token=getSharedPreferences("VeterinariaUTS",MODE_PRIVATE).getString("token","");
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission("android.permission.POST_NOTIFICATIONS") != android.content.pm.PackageManager.PERMISSION_GRANTED) requestPermissions(new String[]{"android.permission.POST_NOTIFICATIONS"}, 4002);
        LinearLayout root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setPadding(dp(18),dp(16),dp(18),dp(12));root.setBackgroundColor(getColor(R.color.fondo_general));
        TextView title=new TextView(this);title.setText("Historial de "+mascotaNombre);title.setTextSize(24);title.setTypeface(null,Typeface.BOLD);title.setTextColor(getColor(R.color.verde_oscuro));title.setGravity(Gravity.CENTER);root.addView(title);
        LinearLayout actions=new LinearLayout(this);Button back=new Button(this);back.setText("Volver");back.setOnClickListener(v->finish());actions.addView(back,new LinearLayout.LayoutParams(0,-2,1));Button add=new Button(this);add.setText("Agregar registro");add.setOnClickListener(v->formulario());actions.addView(add,new LinearLayout.LayoutParams(0,-2,1));root.addView(actions);
        estado=new TextView(this);estado.setPadding(0,dp(8),0,dp(8));root.addView(estado);ScrollView scroll=new ScrollView(this);lista=new LinearLayout(this);lista.setOrientation(LinearLayout.VERTICAL);scroll.addView(lista);root.addView(scroll,new LinearLayout.LayoutParams(-1,0,1));setContentView(root);cargar();
    }
    private void cargar(){estado.setText("Cargando historial…");executor.execute(()->{try{JSONObject r=request("GET","historial_medico.php?mascota_id="+mascotaId,null);JSONArray a=r.optJSONArray("historial");runOnUiThread(()->{lista.removeAllViews();if(a==null||a.length()==0){estado.setText("Aún no hay registros clínicos.");return;}estado.setText("Registros: "+a.length());for(int i=0;i<a.length();i++){JSONObject o=a.optJSONObject(i);if(o==null)continue;if(!o.isNull("proxima_fecha"))programarControl(o.optString("proxima_fecha"),o.optString("tipo"));TextView c=new TextView(this);c.setText(o.optString("tipo")+" · "+o.optString("fecha_evento")+"\n"+o.optString("descripcion")+(o.isNull("proxima_fecha")?"":"\nPróxima revisión: "+o.optString("proxima_fecha")));c.setTextSize(16);c.setTextColor(getColor(R.color.texto_principal));c.setPadding(dp(16),dp(14),dp(16),dp(14));c.setBackgroundResource(R.drawable.bg_card_veterinaria);LinearLayout.LayoutParams p=new LinearLayout.LayoutParams(-1,-2);p.bottomMargin=dp(10);lista.addView(c,p);}});}catch(Exception e){runOnUiThread(()->estado.setText(e.getMessage()==null?"No se pudo cargar el historial.":e.getMessage()));}});}
    private void formulario(){
        LinearLayout form=new LinearLayout(this);form.setOrientation(LinearLayout.VERTICAL);form.setPadding(dp(12),dp(4),dp(12),0);
        EditText tipo=field("Tipo (vacuna, alergia, consulta…)");EditText desc=field("Descripción");desc.setMinLines(2);desc.setSingleLine(false);EditText fecha=field("Fecha del registro (AAAA-MM-DD)");EditText prox=field("Próxima fecha (opcional, AAAA-MM-DD)");
        form.addView(tipo);form.addView(desc);form.addView(fecha);form.addView(prox);
        AlertDialog dialog=new AlertDialog.Builder(this).setTitle("Nuevo registro clínico").setView(form).setNegativeButton("Cancelar",null).setPositiveButton("Guardar",null).create();
        dialog.setOnShowListener(x->dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v->{String t=tipo.getText().toString().trim(),d=desc.getText().toString().trim(),f=fecha.getText().toString().trim(),p=prox.getText().toString().trim();if(t.isEmpty()||d.isEmpty()||!f.matches("\\d{4}-\\d{2}-\\d{2}")||(!p.isEmpty()&&!p.matches("\\d{4}-\\d{2}-\\d{2}"))){Toast.makeText(this,"Completa el tipo, descripción y fechas válidas.",Toast.LENGTH_LONG).show();return;}JSONObject body=new JSONObject();try{body.put("mascota_id",mascotaId);body.put("tipo",t);body.put("descripcion",d);body.put("fecha_evento",f);body.put("proxima_fecha",p);}catch(Exception ignored){}dialog.dismiss();executor.execute(()->{try{JSONObject r=request("POST","historial_medico.php",body);runOnUiThread(()->{Toast.makeText(this,r.optString("mensaje"),Toast.LENGTH_LONG).show();cargar();});}catch(Exception e){runOnUiThread(()->Toast.makeText(this,e.getMessage(),Toast.LENGTH_LONG).show());}});}));
        dialog.show();
    }
    private void programarControl(String fecha,String tipo){try{java.text.SimpleDateFormat f=new java.text.SimpleDateFormat("yyyy-MM-dd HH:mm",java.util.Locale.ROOT);f.setLenient(false);java.util.Date date=f.parse(fecha+" 09:00");if(date==null)return;long at=date.getTime()-24L*60L*60L*1000L;if(at<=System.currentTimeMillis())at=date.getTime()-60L*60L*1000L;if(at<=System.currentTimeMillis())return;int id=(mascotaId+fecha+tipo).hashCode()&0x7fffffff;Intent i=new Intent(this,RecordatorioCitaReceiver.class);i.putExtra("notification_id",id);i.putExtra("notification_title","Próximo control veterinario");i.putExtra("reminder_text",mascotaNombre+": "+tipo+" programado para "+fecha+".");PendingIntent pi=PendingIntent.getBroadcast(this,id,i,PendingIntent.FLAG_UPDATE_CURRENT|(Build.VERSION.SDK_INT>=23?PendingIntent.FLAG_IMMUTABLE:0));AlarmManager am=(AlarmManager)getSystemService(ALARM_SERVICE);if(am!=null)am.set(AlarmManager.RTC_WAKEUP,at,pi);}catch(Exception ignored){}}    private EditText field(String hint){EditText e=new EditText(this);e.setHint(hint);return e;}
    private JSONObject request(String method,String path,JSONObject body)throws Exception{HttpURLConnection c=null;try{c=(HttpURLConnection)new URL(BASE+path).openConnection();c.setRequestMethod(method);c.setConnectTimeout(12000);c.setReadTimeout(12000);c.setRequestProperty("Authorization","Bearer "+token);if(body!=null){c.setDoOutput(true);c.setRequestProperty("Content-Type","application/json; charset=UTF-8");try(OutputStream out=c.getOutputStream()){out.write(body.toString().getBytes(StandardCharsets.UTF_8));}}int code=c.getResponseCode();InputStream in=code>=200&&code<400?c.getInputStream():c.getErrorStream();StringBuilder s=new StringBuilder();if(in!=null)try(BufferedReader r=new BufferedReader(new InputStreamReader(in,StandardCharsets.UTF_8))){String line;while((line=r.readLine())!=null)s.append(line);}JSONObject json=new JSONObject(s.toString());if(code<200||code>=300||!json.optBoolean("exito",false))throw new Exception(json.optString("mensaje","Error HTTP "+code));return json;}finally{if(c!=null)c.disconnect();}}
    private int dp(int n){return(int)(n*getResources().getDisplayMetrics().density+0.5f);}
    @Override protected void onDestroy(){executor.shutdownNow();super.onDestroy();}
}

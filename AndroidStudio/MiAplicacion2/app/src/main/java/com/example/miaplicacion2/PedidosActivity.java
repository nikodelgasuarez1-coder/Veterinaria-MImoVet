package com.example.miaplicacion2;

import android.os.Bundle;
import android.graphics.Typeface;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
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
import java.text.NumberFormat;
import java.util.Locale;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class PedidosActivity extends AppCompatActivity {
    private static final String BASE="http://10.0.2.2/mi_proyecto/";
    private final ExecutorService executor=Executors.newSingleThreadExecutor();
    private LinearLayout lista;
    private TextView estado;
    private String token="";
    private boolean admin;

    @Override protected void onCreate(Bundle state){
        super.onCreate(state);
        token=getSharedPreferences("VeterinariaUTS",MODE_PRIVATE).getString("token","");
        admin="administrador".equalsIgnoreCase(getSharedPreferences("VeterinariaUTS",MODE_PRIVATE).getString("rol",""));
        LinearLayout root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setPadding(dp(18),dp(16),dp(18),dp(12));root.setBackgroundColor(getColor(R.color.fondo_general));
        TextView title=new TextView(this);title.setText(admin?"Pedidos y entregas":"Mis pedidos");title.setTextSize(25);title.setTypeface(null,Typeface.BOLD);title.setTextColor(getColor(R.color.verde_oscuro));title.setGravity(Gravity.CENTER);root.addView(title);
        LinearLayout actions=new LinearLayout(this);actions.setOrientation(LinearLayout.HORIZONTAL);
        Button back=new Button(this);back.setText("Volver");back.setOnClickListener(v->finish());actions.addView(back,new LinearLayout.LayoutParams(0,-2,1));
        Button refresh=new Button(this);refresh.setText("Actualizar");refresh.setOnClickListener(v->cargar());actions.addView(refresh,new LinearLayout.LayoutParams(0,-2,1));root.addView(actions);
        estado=new TextView(this);estado.setPadding(0,dp(8),0,dp(8));root.addView(estado);
        ScrollView scroll=new ScrollView(this);lista=new LinearLayout(this);lista.setOrientation(LinearLayout.VERTICAL);scroll.addView(lista);root.addView(scroll,new LinearLayout.LayoutParams(-1,0,1));
        setContentView(root);cargar();
    }
    private void cargar(){
        estado.setText("Consultando pedidos…");lista.removeAllViews();
        executor.execute(()->{try{
            JSONObject data=request("GET","historial_pedidos.php",null);JSONArray rows=data.optJSONArray("pedidos");
            runOnUiThread(()->{
                if(rows==null||rows.length()==0){estado.setText("Aún no hay pedidos registrados.");return;}
                estado.setText("Pedidos: "+rows.length());
                for(int i=0;i<rows.length();i++){JSONObject o=rows.optJSONObject(i);if(o!=null)lista.addView(card(o));}
            });
        }catch(Exception e){runOnUiThread(()->estado.setText(e.getMessage()==null?"No se pudieron consultar los pedidos.":e.getMessage()));}});
    }
    private View card(JSONObject o){
        LinearLayout card=new LinearLayout(this);card.setOrientation(LinearLayout.VERTICAL);card.setPadding(dp(16),dp(14),dp(16),dp(14));card.setBackgroundResource(R.drawable.bg_card_veterinaria);
        LinearLayout.LayoutParams cp=new LinearLayout.LayoutParams(-1,-2);cp.bottomMargin=dp(12);card.setLayoutParams(cp);
        int id=o.optInt("id");String status=o.optString("estado","Pendiente");
        TextView title=new TextView(this);title.setText("Pedido #"+id+" · "+status);title.setTextSize(18);title.setTypeface(null,Typeface.BOLD);title.setTextColor(getColor(R.color.verde_oscuro));card.addView(title);
        if(admin){TextView client=new TextView(this);client.setText("Cliente: "+o.optString("cliente"));card.addView(client);}
        TextView meta=new TextView(this);meta.setText("Fecha: "+o.optString("fecha")+"\nEntrega: "+o.optString("direccion")+"\nPago: "+o.optString("metodo_pago"));meta.setPadding(0,dp(6),0,dp(6));card.addView(meta);
        JSONArray items=o.optJSONArray("items");StringBuilder detail=new StringBuilder();
        if(items!=null)for(int i=0;i<items.length();i++){JSONObject item=items.optJSONObject(i);if(item!=null)detail.append("• ").append(item.optString("nombre")).append(" × ").append(item.optInt("cantidad")).append("\n");}
        TextView products=new TextView(this);products.setText(detail.toString());card.addView(products);
        TextView total=new TextView(this);total.setText("Total: "+money(o.optDouble("total")));total.setTextSize(17);total.setTypeface(null,Typeface.BOLD);total.setPadding(0,dp(6),0,0);card.addView(total);
        if(admin){Button change=new Button(this);change.setText("Actualizar estado");change.setOnClickListener(v->elegirEstado(id));card.addView(change);}
        return card;
    }
    private void elegirEstado(int id){
        String[] options={"Pendiente","En preparación","En camino","Entregado","Cancelado"};
        new AlertDialog.Builder(this).setTitle("Estado del pedido").setItems(options,(d,w)->{
            JSONObject body=new JSONObject();try{body.put("pedido_id",id);body.put("estado",options[w]);}catch(Exception ignored){}
            executor.execute(()->{try{JSONObject r=request("POST","gestionar_pedido.php",body);runOnUiThread(()->{Toast.makeText(this,r.optString("mensaje","Estado actualizado"),Toast.LENGTH_LONG).show();cargar();});}catch(Exception e){runOnUiThread(()->Toast.makeText(this,e.getMessage(),Toast.LENGTH_LONG).show());}});
        }).show();
    }
    private JSONObject request(String method,String path,JSONObject body)throws Exception{
        HttpURLConnection c=null;try{c=(HttpURLConnection)new URL(BASE+path).openConnection();c.setRequestMethod(method);c.setConnectTimeout(12000);c.setReadTimeout(12000);c.setRequestProperty("Authorization","Bearer "+token);c.setRequestProperty("Accept","application/json");
            if(body!=null){c.setDoOutput(true);c.setRequestProperty("Content-Type","application/json; charset=UTF-8");try(OutputStream out=c.getOutputStream()){out.write(body.toString().getBytes(StandardCharsets.UTF_8));}}
            int code=c.getResponseCode();InputStream in=code>=200&&code<400?c.getInputStream():c.getErrorStream();StringBuilder text=new StringBuilder();if(in!=null)try(BufferedReader r=new BufferedReader(new InputStreamReader(in,StandardCharsets.UTF_8))){String line;while((line=r.readLine())!=null)text.append(line);}
            JSONObject json=new JSONObject(text.toString());if(code<200||code>=300||!json.optBoolean("exito",false))throw new Exception(json.optString("mensaje","Error HTTP "+code));return json;
        }finally{if(c!=null)c.disconnect();}
    }
    private String money(double n){NumberFormat f=NumberFormat.getCurrencyInstance(new Locale("es","CO"));f.setMaximumFractionDigits(0);return f.format(n);}
    private int dp(int n){return(int)(n*getResources().getDisplayMetrics().density+0.5f);}
    @Override protected void onDestroy(){executor.shutdownNow();super.onDestroy();}
}

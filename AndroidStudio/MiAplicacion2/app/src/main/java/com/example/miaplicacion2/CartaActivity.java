
package com.example.miaplicacion2;

import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.graphics.Typeface;
import android.os.Build;
import android.os.Bundle;
import android.view.Gravity;
import android.widget.Button;
import android.widget.EditText;
import android.widget.Spinner;
import android.widget.ArrayAdapter;
import android.text.Editable;
import android.text.TextWatcher;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.text.NumberFormat;
import java.util.Locale;

public class CartaActivity extends AppCompatActivity {

    private static final String URL_PRODUCTOS =
            "http://10.0.2.2/mi_proyecto/listar_productos.php";

    private static final int CODIGO_PERMISO_RED_LOCAL = 2001;


    private LinearLayout contenedorProductos;
    private ProgressBar progresoProductos;
    private TextView textoEstado;
    private Button btnVolverMenu;
    private Button btnIrCarrito;
    private EditText buscarProductos;
    private Spinner filtroCategoria;
    private JSONArray todosProductos = new JSONArray();
    private boolean esAdmin = false;
    private int productoFotoSeleccionado = -1;



    private void iniciarCargaConPermiso() {
        if (Build.VERSION.SDK_INT >= 37) {
            String permiso =
                    "android.permission.ACCESS_LOCAL_NETWORK";

            if (checkSelfPermission(permiso)
                    != PackageManager.PERMISSION_GRANTED) {

                requestPermissions(
                        new String[]{permiso},
                        CODIGO_PERMISO_RED_LOCAL
                );
                return;
            }
        }

        cargarProductos();
    }

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_carta);
        esAdmin = "administrador".equalsIgnoreCase(getSharedPreferences("VeterinariaUTS", MODE_PRIVATE).getString("rol", ""));

        contenedorProductos = findViewById(R.id.contenedorProductos);
        progresoProductos = findViewById(R.id.progresoProductos);
        textoEstado = findViewById(R.id.textoEstado);
        buscarProductos = findViewById(R.id.buscarProductos);
        filtroCategoria = findViewById(R.id.filtroCategoria);
        String[] categorias = {"Todas", "Alimento", "Higiene", "Juguetes", "Accesorios", "Medicamentos"};
        filtroCategoria.setAdapter(new ArrayAdapter<>(this, android.R.layout.simple_spinner_dropdown_item, categorias));
        buscarProductos.addTextChangedListener(new TextWatcher() { public void beforeTextChanged(CharSequence s,int st,int c,int a){} public void onTextChanged(CharSequence s,int st,int before,int count){renderizarProductos();} public void afterTextChanged(Editable e){} });
        filtroCategoria.setOnItemSelectedListener(new android.widget.AdapterView.OnItemSelectedListener(){ public void onNothingSelected(android.widget.AdapterView<?> p){} public void onItemSelected(android.widget.AdapterView<?> p, android.view.View v,int pos,long id){renderizarProductos();} });

        btnVolverMenu = findViewById(R.id.btnVolverMenu);
        btnIrCarrito = findViewById(R.id.btnIrCarrito);

        btnVolverMenu.setOnClickListener(v -> finish());

        btnIrCarrito.setOnClickListener(v -> {
            Intent intent = new Intent(
                    CartaActivity.this,
                    CarritoActivity.class
            );
            startActivity(intent);
        });

        // Esta línea inicia la carga de los productos.
        iniciarCargaConPermiso();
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
                    && grantResults[0]
                    == PackageManager.PERMISSION_GRANTED) {

                cargarProductos();

            } else {
                textoEstado.setText(
                        "Debes permitir el acceso a la red local "
                                + "para consultar los productos."
                );
            }
        }
    }

    private void cargarProductos() {
        progresoProductos.setVisibility(ProgressBar.VISIBLE);
        textoEstado.setText("");
        contenedorProductos.removeAllViews();

        new Thread(() -> {
            HttpURLConnection conexion = null;

            try {
                URL url = new URL(URL_PRODUCTOS);

                conexion = (HttpURLConnection)
                        url.openConnection();

                conexion.setRequestMethod("GET");
                conexion.setConnectTimeout(15000);
                conexion.setReadTimeout(15000);

                String token = getSharedPreferences(
                        "VeterinariaUTS", MODE_PRIVATE
                ).getString("token", "");
                if (token.isEmpty()) {
                    throw new Exception("La sesión no está activa. Vuelve a iniciar sesión.");
                }
                conexion.setRequestProperty("Authorization", "Bearer " + token);

                int codigo = conexion.getResponseCode();

                InputStream flujo;

                if (codigo >= 200 && codigo < 300) {
                    flujo = conexion.getInputStream();
                } else {
                    flujo = conexion.getErrorStream();
                }

                StringBuilder respuesta = new StringBuilder();

                if (flujo != null) {
                    try (BufferedReader lector =
                                 new BufferedReader(
                                         new InputStreamReader(
                                                 flujo,
                                                 StandardCharsets.UTF_8
                                         ))) {

                        String linea;

                        while ((linea = lector.readLine()) != null) {
                            respuesta.append(linea);
                        }
                    }
                }

                String contenido = respuesta.toString().trim();

                if (codigo < 200 || codigo >= 300) {
                    throw new Exception(
                            "Error HTTP " + codigo + ": " + contenido
                    );
                }

                JSONArray productos = new JSONArray(contenido);
                todosProductos = productos;
                runOnUiThread(() -> {
                    progresoProductos.setVisibility(
                            ProgressBar.GONE
                    );

                    if (productos.length() == 0) {
                        textoEstado.setText(
                                "No hay productos disponibles."
                        );
                        return;
                    }

                    try {
                        for (int i = 0;
                             i < productos.length();
                             i++) {

                            JSONObject producto =
                                    productos.getJSONObject(i);

                            if (coincideFiltro(producto)) mostrarProducto(producto);
                        }

                        if (contenedorProductos.getChildCount() == 0) textoEstado.setText("No hay coincidencias para esa búsqueda.");
                    } catch (JSONException e) {
                        textoEstado.setText(
                                "Error al leer los datos de productos."
                        );
                    }
                });

            } catch (Exception e) {
                runOnUiThread(() -> {
                    progresoProductos.setVisibility(
                            ProgressBar.GONE
                    );

                    textoEstado.setText(
                            "No se pudieron cargar los productos."
                    );

                    new AlertDialog.Builder(CartaActivity.this)
                            .setTitle("Error al cargar la carta")
                            .setMessage(
                                    e.getClass().getSimpleName()
                                            + "\n\n"
                                            + e.getMessage()
                            )
                            .setPositiveButton("Aceptar", null)
                            .setNegativeButton(
                                    "Reintentar",
                                    (dialog, which) ->
                                            cargarProductos()
                            )
                            .show();
                });

            } finally {
                if (conexion != null) {
                    conexion.disconnect();
                }
            }
        }).start();
    }

    private boolean coincideFiltro(JSONObject item) {
        String query=buscarProductos.getText().toString().trim().toLowerCase(Locale.ROOT);
        String cat=filtroCategoria.getSelectedItem()==null?"Todas":filtroCategoria.getSelectedItem().toString();
        String nombre=item.optString("nombre",""); String categoria=item.optString("categoria",""); String desc=item.optString("descripcion","");
        return (cat.equals("Todas")||cat.equalsIgnoreCase(categoria)) && (query.isEmpty()||(nombre+" "+categoria+" "+desc).toLowerCase(Locale.ROOT).contains(query));
    }
    private void renderizarProductos() {
        if (contenedorProductos == null || buscarProductos == null || filtroCategoria == null) return;
        contenedorProductos.removeAllViews();
        String query = buscarProductos.getText().toString().trim().toLowerCase(Locale.ROOT);
        String categoria = filtroCategoria.getSelectedItem() == null ? "Todas" : filtroCategoria.getSelectedItem().toString();
        for (int i=0;i<todosProductos.length();i++) {
            JSONObject item=todosProductos.optJSONObject(i); if(item==null)continue;
            String nombre=item.optString("nombre",""); String cat=item.optString("categoria",""); String desc=item.optString("descripcion","");
            if(!categoria.equals("Todas")&&!categoria.equalsIgnoreCase(cat))continue;
            if(!query.isEmpty()&&!(nombre+" "+cat+" "+desc).toLowerCase(Locale.ROOT).contains(query))continue;
            try { mostrarProducto(item); } catch (JSONException ignored) { }
        }
    }
    private void mostrarProducto(JSONObject producto)
            throws JSONException {

        int id = producto.getInt("id");
        String nombre = producto.getString("nombre");
        String categoria = producto.getString("categoria");
        String descripcion = producto.getString("descripcion");
        String imagenUrl = producto.optString("imagen_url", "");
        double precio = producto.getDouble("precio");

        LinearLayout tarjeta = new LinearLayout(this);

        tarjeta.setOrientation(LinearLayout.VERTICAL);
        tarjeta.setPadding(
                dp(16), dp(14), dp(16), dp(14)
        );
        tarjeta.setBackgroundResource(R.drawable.bg_card_veterinaria);
        tarjeta.setElevation(dp(3));

        LinearLayout.LayoutParams parametros =
                new LinearLayout.LayoutParams(
                        LinearLayout.LayoutParams.MATCH_PARENT,
                        LinearLayout.LayoutParams.WRAP_CONTENT
                );

        parametros.setMargins(0, dp(6), 0, dp(12));
        tarjeta.setLayoutParams(parametros);

        TextView icono = new TextView(this);
        icono.setText(obtenerIcono(categoria));
        icono.setTextSize(34);
        icono.setGravity(Gravity.CENTER);
        tarjeta.addView(icono);
        if (!imagenUrl.isEmpty() && !imagenUrl.equals("null")) {
            android.widget.ImageView imagen = new android.widget.ImageView(this); imagen.setScaleType(android.widget.ImageView.ScaleType.CENTER_CROP); LinearLayout.LayoutParams ip = new LinearLayout.LayoutParams(-1, dp(190)); ip.bottomMargin = dp(8); tarjeta.addView(imagen, 0, ip); cargarImagenProducto(imagen, imagenUrl);
        }

        TextView textoNombre = new TextView(this);
        textoNombre.setText(nombre);
        textoNombre.setTextSize(19);
        textoNombre.setTextColor(
                Color.rgb(23, 107, 98)
        );
        textoNombre.setTypeface(null, Typeface.BOLD);
        tarjeta.addView(textoNombre);

        TextView textoCategoria = new TextView(this);
        textoCategoria.setText("Categoría: " + categoria);
        textoCategoria.setTextSize(13);
        textoCategoria.setTextColor(Color.DKGRAY);
        tarjeta.addView(textoCategoria);

        TextView textoDescripcion = new TextView(this);
        textoDescripcion.setText(descripcion);
        textoDescripcion.setTextSize(15);
        textoDescripcion.setPadding(
                0, dp(6), 0, dp(6)
        );
        tarjeta.addView(textoDescripcion);

        NumberFormat formatoPrecio =
                NumberFormat.getCurrencyInstance(
                        new Locale("es", "CO")
                );

        formatoPrecio.setMaximumFractionDigits(0);

        TextView textoPrecio = new TextView(this);
        textoPrecio.setText(formatoPrecio.format(precio));
        textoPrecio.setTextSize(18);
        textoPrecio.setTextColor(
                Color.rgb(23, 107, 98)
        );
        textoPrecio.setTypeface(null, Typeface.BOLD);
        textoPrecio.setPadding(
                0, dp(4), 0, dp(8)
        );
        tarjeta.addView(textoPrecio);

        Button btnAgregar = new Button(this);
        btnAgregar.setText("Agregar al carrito");
        btnAgregar.setAllCaps(false);
        btnAgregar.setTextColor(Color.WHITE);
        btnAgregar.setBackgroundTintList(android.content.res.ColorStateList.valueOf(getColor(R.color.verde_principal)));
        tarjeta.addView(btnAgregar);

        btnAgregar.setOnClickListener(v ->
                agregarAlCarrito(id, nombre, precio)
        );

        contenedorProductos.addView(tarjeta);
    }

    private void cargarImagenProducto(android.widget.ImageView vista,String ruta){new Thread(()->{try{HttpURLConnection c=(HttpURLConnection)new URL("http://10.0.2.2/mi_proyecto/"+ruta).openConnection();c.setConnectTimeout(10000);c.setReadTimeout(10000);android.graphics.Bitmap b=android.graphics.BitmapFactory.decodeStream(c.getInputStream());c.disconnect();if(b!=null)runOnUiThread(()->vista.setImageBitmap(b));}catch(Exception ignored){}}).start();}
    @Override protected void onActivityResult(int requestCode,int resultCode,Intent data){super.onActivityResult(requestCode,resultCode,data);if(requestCode!=702||resultCode!=RESULT_OK||data==null||data.getData()==null||productoFotoSeleccionado<1)return;android.net.Uri uri=data.getData();int id=productoFotoSeleccionado;productoFotoSeleccionado=-1;new Thread(()->{HttpURLConnection c=null;try{String boundary="----Vet"+java.util.UUID.randomUUID();c=(HttpURLConnection)new URL("http://10.0.2.2/mi_proyecto/subir_imagen_producto.php").openConnection();c.setRequestMethod("POST");c.setConnectTimeout(15000);c.setReadTimeout(20000);c.setDoOutput(true);c.setChunkedStreamingMode(8192);c.setRequestProperty("Authorization","Bearer "+getSharedPreferences("VeterinariaUTS",MODE_PRIVATE).getString("token",""));c.setRequestProperty("Content-Type","multipart/form-data; boundary="+boundary);try(java.io.OutputStream out=c.getOutputStream()){String start="--"+boundary+"\r\nContent-Disposition: form-data; name=\"producto_id\"\r\n\r\n"+id+"\r\n--"+boundary+"\r\nContent-Disposition: form-data; name=\"imagen\"; filename=\"producto.jpg\"\r\nContent-Type: application/octet-stream\r\n\r\n";out.write(start.getBytes(StandardCharsets.UTF_8));try(java.io.InputStream in=getContentResolver().openInputStream(uri)){if(in==null)throw new Exception("No se pudo leer la imagen.");byte[] buf=new byte[8192];int n;while((n=in.read(buf))!=-1)out.write(buf,0,n);}out.write(("\r\n--"+boundary+"--\r\n").getBytes(StandardCharsets.UTF_8));}int code=c.getResponseCode();InputStream in=code<400?c.getInputStream():c.getErrorStream();StringBuilder body=new StringBuilder();if(in!=null)try(BufferedReader r=new BufferedReader(new InputStreamReader(in,StandardCharsets.UTF_8))){String line;while((line=r.readLine())!=null)body.append(line);}JSONObject json=new JSONObject(body.toString());if(code<200||code>=300||!json.optBoolean("exito",false))throw new Exception(json.optString("mensaje","No se pudo guardar la imagen."));runOnUiThread(()->{Toast.makeText(this,"Imagen del producto actualizada",Toast.LENGTH_SHORT).show();cargarProductos();});}catch(Exception e){runOnUiThread(()->Toast.makeText(this,e.getMessage()==null?"No se pudo subir la imagen.":e.getMessage(),Toast.LENGTH_LONG).show());}finally{if(c!=null)c.disconnect();}}).start();}
    private String obtenerIcono(String categoria) {
        String valor = categoria.toLowerCase(Locale.ROOT);

        if (valor.contains("alimento")) {
            return "🐶";
        } else if (valor.contains("higiene")) {
            return "🧴";
        } else if (valor.contains("juguete")) {
            return "🧸";
        } else if (valor.contains("accesorio")) {
            return "🐾";
        } else if (valor.contains("medicamento")) {
            return "🩺";
        }

        return "🐾";
    }

    private void agregarAlCarrito(
            int id,
            String nombre,
            double precio
    ) {
        SharedPreferences preferencias =
                getSharedPreferences(
                        "VeterinariaUTS",
                        MODE_PRIVATE
                );

        JSONArray carrito;

        try {
            carrito = new JSONArray(
                    preferencias.getString("carrito", "[]")
            );
        } catch (JSONException e) {
            carrito = new JSONArray();
        }

        boolean encontrado = false;

        for (int i = 0; i < carrito.length(); i++) {
            JSONObject elemento = carrito.optJSONObject(i);

            if (elemento != null
                    && elemento.optInt("id") == id) {

                try {
                    elemento.put(
                            "cantidad",
                            elemento.optInt("cantidad", 1) + 1
                    );

                    encontrado = true;

                } catch (JSONException e) {
                    Toast.makeText(
                            this,
                            "No se pudo actualizar la cantidad",
                            Toast.LENGTH_SHORT
                    ).show();
                    return;
                }

                break;
            }
        }

        if (!encontrado) {
            JSONObject elemento = new JSONObject();

            try {
                elemento.put("id", id);
                elemento.put("nombre", nombre);
                elemento.put("precio", precio);
                elemento.put("cantidad", 1);

                carrito.put(elemento);

            } catch (JSONException e) {
                Toast.makeText(
                        this,
                        "No se pudo agregar el producto",
                        Toast.LENGTH_SHORT
                ).show();
                return;
            }
        }

        preferencias.edit()
                .putString("carrito", carrito.toString())
                .apply();

        Toast.makeText(
                this,
                nombre + " agregado al carrito",
                Toast.LENGTH_SHORT
        ).show();
    }

    private int dp(int valor) {
        return (int) (
                valor * getResources()
                        .getDisplayMetrics().density + 0.5f
        );
    }
}

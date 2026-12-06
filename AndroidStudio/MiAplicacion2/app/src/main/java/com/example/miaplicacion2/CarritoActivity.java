
package com.example.miaplicacion2;

import android.content.SharedPreferences;
import android.graphics.Color;
import android.graphics.Typeface;
import android.os.Bundle;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.text.NumberFormat;
import java.util.Locale;

public class CarritoActivity extends AppCompatActivity {

    private LinearLayout contenedorCarrito;
    private TextView textoCarritoVacio;
    private TextView textoTotal;
    private Button btnVaciarCarrito;
    private Button btnVolverCarta;
    private Button btnFinalizarCompra;

    private SharedPreferences preferencias;
    private JSONArray carrito;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_carrito);

        contenedorCarrito = findViewById(R.id.contenedorCarrito);
        textoCarritoVacio = findViewById(R.id.textoCarritoVacio);
        textoTotal = findViewById(R.id.textoTotal);
        btnVaciarCarrito = findViewById(R.id.btnVaciarCarrito);
        btnVolverCarta = findViewById(R.id.btnVolverCarta);
        btnFinalizarCompra = findViewById(R.id.btnFinalizarCompra);

        preferencias = getSharedPreferences(
                "VeterinariaUTS",
                MODE_PRIVATE
        );

        btnVolverCarta.setOnClickListener(v -> finish());
        btnFinalizarCompra.setOnClickListener(v -> {
            startActivity(new android.content.Intent(CarritoActivity.this, FinalizarCompraActivity.class));
        });

        btnVaciarCarrito.setOnClickListener(v ->
                new AlertDialog.Builder(this)
                        .setTitle("Vaciar carrito")
                        .setMessage(
                                "¿Deseas eliminar todos los productos?"
                        )
                        .setNegativeButton("Cancelar", null)
                        .setPositiveButton("Vaciar", (dialog, which) -> {
                            preferencias.edit()
                                    .putString("carrito", "[]")
                                    .apply();
                            mostrarCarrito();
                            Toast.makeText(
                                    this,
                                    "Carrito vaciado",
                                    Toast.LENGTH_SHORT
                            ).show();
                        })
                        .show()
        );

        mostrarCarrito();
    }

    @Override
    protected void onResume() {
        super.onResume();
        mostrarCarrito();
    }

    private void mostrarCarrito() {
        contenedorCarrito.removeAllViews();

        try {
            carrito = new JSONArray(
                    preferencias.getString("carrito", "[]")
            );
        } catch (JSONException e) {
            carrito = new JSONArray();
        }

        if (carrito.length() == 0) {
            textoCarritoVacio.setVisibility(TextView.VISIBLE);
            textoTotal.setText("Total: $0");
            btnFinalizarCompra.setEnabled(false);
            btnFinalizarCompra.setAlpha(0.5f);
            return;
        }

        textoCarritoVacio.setVisibility(TextView.GONE);
        btnFinalizarCompra.setEnabled(true);
        btnFinalizarCompra.setAlpha(1f);

        double total = 0;

        for (int i = 0; i < carrito.length(); i++) {
            JSONObject producto = carrito.optJSONObject(i);

            if (producto == null) {
                continue;
            }

            String nombre = producto.optString(
                    "nombre", "Producto"
            );
            double precio = producto.optDouble("precio", 0);
            int cantidad = Math.max(
                    1, producto.optInt("cantidad", 1)
            );

            total += precio * cantidad;

            agregarTarjeta(i, nombre, precio, cantidad);
        }

        textoTotal.setText(
                "Total: " + formatoMoneda(total)
        );
    }

    private void agregarTarjeta(
            int indice,
            String nombre,
            double precio,
            int cantidad
    ) {
        LinearLayout tarjeta = new LinearLayout(this);
        tarjeta.setOrientation(LinearLayout.VERTICAL);
        tarjeta.setPadding(dp(14), dp(12), dp(14), dp(12));
        tarjeta.setBackgroundResource(R.drawable.bg_card_veterinaria);
        tarjeta.setElevation(dp(2));

        LinearLayout.LayoutParams parametros =
                new LinearLayout.LayoutParams(
                        LinearLayout.LayoutParams.MATCH_PARENT,
                        LinearLayout.LayoutParams.WRAP_CONTENT
                );

        parametros.setMargins(0, dp(5), 0, dp(10));
        tarjeta.setLayoutParams(parametros);

        TextView nombreView = new TextView(this);
        nombreView.setText(nombre);
        nombreView.setTextSize(18);
        nombreView.setTextColor(Color.rgb(23, 107, 98));
        nombreView.setTypeface(null, Typeface.BOLD);
        tarjeta.addView(nombreView);

        TextView detalle = new TextView(this);
        detalle.setText(
                "Precio: " + formatoMoneda(precio)
                        + "\nCantidad: " + cantidad
                        + "\nSubtotal: "
                        + formatoMoneda(precio * cantidad)
        );
        detalle.setTextSize(15);
        detalle.setPadding(0, dp(6), 0, dp(6));
        tarjeta.addView(detalle);

        LinearLayout filaBotones = new LinearLayout(this);
        filaBotones.setOrientation(LinearLayout.HORIZONTAL);

        Button btnMenos = new Button(this);
        btnMenos.setText("−");
        btnMenos.setTextColor(Color.WHITE);
        btnMenos.setBackgroundTintList(android.content.res.ColorStateList.valueOf(getColor(R.color.verde_oscuro)));
        filaBotones.addView(btnMenos);

        Button btnMas = new Button(this);
        btnMas.setText("+");
        btnMas.setTextColor(Color.WHITE);
        btnMas.setBackgroundTintList(android.content.res.ColorStateList.valueOf(getColor(R.color.verde_principal)));
        filaBotones.addView(btnMas);

        Button btnEliminar = new Button(this);
        btnEliminar.setText("Eliminar");
        btnEliminar.setTextColor(getColor(R.color.rojo_error));
        filaBotones.addView(btnEliminar);

        tarjeta.addView(filaBotones);
        contenedorCarrito.addView(tarjeta);

        btnMenos.setOnClickListener(v -> {
            if (cantidad > 1) {
                actualizarCantidad(indice, cantidad - 1);
            } else {
                eliminarProducto(indice);
            }
        });

        btnMas.setOnClickListener(v ->
                actualizarCantidad(indice, cantidad + 1)
        );

        btnEliminar.setOnClickListener(v ->
                eliminarProducto(indice)
        );
    }

    private void actualizarCantidad(
            int indice,
            int nuevaCantidad
    ) {
        JSONObject producto = carrito.optJSONObject(indice);

        if (producto == null) {
            return;
        }

        try {
            producto.put("cantidad", nuevaCantidad);
            guardarCarrito();
            mostrarCarrito();
        } catch (JSONException e) {
            Toast.makeText(
                    this,
                    "No se pudo actualizar la cantidad",
                    Toast.LENGTH_SHORT
            ).show();
        }
    }

    private void eliminarProducto(int indice) {
        JSONArray nuevoCarrito = new JSONArray();

        for (int i = 0; i < carrito.length(); i++) {
            if (i != indice) {
                nuevoCarrito.put(carrito.opt(i));
            }
        }

        carrito = nuevoCarrito;
        guardarCarrito();
        mostrarCarrito();

        Toast.makeText(
                this,
                "Producto eliminado",
                Toast.LENGTH_SHORT
        ).show();
    }

    private void guardarCarrito() {
        preferencias.edit()
                .putString("carrito", carrito.toString())
                .apply();
    }

    private String formatoMoneda(double valor) {
        NumberFormat formato =
                NumberFormat.getCurrencyInstance(
                        new Locale("es", "CO")
                );

        formato.setMaximumFractionDigits(0);
        return formato.format(valor);
    }

    private int dp(int valor) {
        return (int) (
                valor * getResources()
                        .getDisplayMetrics().density + 0.5f
        );
    }
}

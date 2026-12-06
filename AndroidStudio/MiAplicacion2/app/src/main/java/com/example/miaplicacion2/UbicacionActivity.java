package com.example.miaplicacion2;

import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.widget.Button;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;

public class UbicacionActivity extends AppCompatActivity {

    // Coordenadas ficticias para el proyecto académico.
    private static final double LATITUD = 7.1193;
    private static final double LONGITUD = -73.1227;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_ubicacion);

        Button btnVerMapa = findViewById(R.id.btnVerMapa);
        Button btnComoLlegar = findViewById(R.id.btnComoLlegar);

        btnVerMapa.setOnClickListener(v -> abrirMapa());

        btnComoLlegar.setOnClickListener(v -> abrirRuta());
    }

    private void abrirMapa() {
        Uri ubicacion = Uri.parse(
                "geo:" + LATITUD + "," + LONGITUD
                        + "?q=" + LATITUD + "," + LONGITUD
                        + "(MimoVet - Ubicacion ficticia)"
        );

        abrirAplicacionMapas(ubicacion);
    }

    private void abrirRuta() {
        Uri ruta = Uri.parse(
                "google.navigation:q=" + LATITUD + "," + LONGITUD
                        + "&mode=d"
        );

        Intent intent = new Intent(Intent.ACTION_VIEW, ruta);
        intent.setPackage("com.google.android.apps.maps");

        try {
            startActivity(intent);
        } catch (ActivityNotFoundException e) {
            // Si Google Maps no está instalado, abre la ubicación
            // mediante otra aplicación de mapas disponible.
            abrirMapa();
        }
    }

    private void abrirAplicacionMapas(Uri ubicacion) {
        Intent intent = new Intent(Intent.ACTION_VIEW, ubicacion);

        try {
            startActivity(intent);
        } catch (ActivityNotFoundException e) {
            Toast.makeText(
                    this,
                    "No se encontró una aplicación de mapas.",
                    Toast.LENGTH_LONG
            ).show();
        }
    }
}

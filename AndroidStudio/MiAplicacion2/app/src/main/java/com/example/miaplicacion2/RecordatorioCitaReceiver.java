package com.example.miaplicacion2;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.os.Build;

public class RecordatorioCitaReceiver extends BroadcastReceiver {
    private static final String CHANNEL="recordatorios_citas";
    @Override public void onReceive(Context context, Intent intent) {
        NotificationManager manager=(NotificationManager)context.getSystemService(Context.NOTIFICATION_SERVICE);
        if(manager==null)return;
        if(Build.VERSION.SDK_INT>=26)manager.createNotificationChannel(new NotificationChannel(CHANNEL,"Recordatorios de citas",NotificationManager.IMPORTANCE_DEFAULT));
        Notification.Builder builder=Build.VERSION.SDK_INT>=26?new Notification.Builder(context,CHANNEL):new Notification.Builder(context);
        builder.setSmallIcon(R.mipmap.ic_launcher).setContentTitle(intent.getStringExtra("notification_title") == null ? "Recordatorio veterinario" : intent.getStringExtra("notification_title"))
                .setContentText(intent.getStringExtra("reminder_text") == null ? "Recuerda tu próximo control." : intent.getStringExtra("reminder_text"))
                .setAutoCancel(true);
        manager.notify(intent.getIntExtra("notification_id",1),builder.build());
    }
}

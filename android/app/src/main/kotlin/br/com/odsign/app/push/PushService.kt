package br.com.odsign.app.push

import android.app.PendingIntent
import android.content.Intent
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import br.com.odsign.app.AndroidPlatform
import br.com.odsign.app.MainActivity
import br.com.odsign.app.ODSignApplication
import br.com.odsign.app.R
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage

/**
 * Push pelo Firebase Cloud Messaging: o token novo vai ao servidor; o aviso que chega com o app aberto aparece como
 * notificação (como o banner do iPhone) e os contadores mudam na hora. O toque abre o envelope (ou Notificações).
 */
class PushService : FirebaseMessagingService() {
    private val model get() = (application as ODSignApplication).model

    override fun onNewToken(token: String) {
        model.registerPushToken(token)
    }

    override fun onMessageReceived(message: RemoteMessage) {
        if (!model.hasSession) return
        model.notificationArrived()
        val title = message.notification?.title ?: message.data["title"] ?: return
        val body = message.notification?.body ?: message.data["body"]
        val intent = Intent(this, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
            message.data.forEach { (key, value) -> putExtra(key, value) }
        }
        val id = message.data["notification_id"]?.toIntOrNull() ?: message.messageId.hashCode()
        val pending = PendingIntent.getActivity(this, id, intent, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        val notification = NotificationCompat.Builder(this, AndroidPlatform.CHANNEL_ENVELOPES)
            .setSmallIcon(R.drawable.ic_notification)
            .setColor(getColor(R.color.ultramar))
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(body))
            .setAutoCancel(true)
            .setContentIntent(pending)
            .setGroup(message.data["envelope_id"]?.let { "envelope-$it" })
            .build()
        val manager = NotificationManagerCompat.from(this)
        if (manager.areNotificationsEnabled()) {
            runCatching { manager.notify(id, notification) }
        }
    }
}

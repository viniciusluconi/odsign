package br.com.odsign.app

import android.Manifest
import android.app.Activity
import android.app.NotificationChannel
import android.app.NotificationManager
import android.content.Context
import android.content.SharedPreferences
import android.content.pm.PackageManager
import android.os.Build
import android.provider.Settings
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import androidx.biometric.BiometricManager
import androidx.core.content.ContextCompat
import androidx.core.content.edit
import androidx.credentials.CredentialManager
import androidx.credentials.CustomCredential
import androidx.credentials.GetCredentialRequest
import androidx.credentials.exceptions.GetCredentialCancellationException
import androidx.credentials.exceptions.GetCredentialException
import androidx.credentials.exceptions.NoCredentialException
import br.com.odsign.app.design.TemporaryFiles
import br.com.odsign.core.api.EndedSession
import br.com.odsign.core.api.EndedSessionStore
import br.com.odsign.core.api.FirebaseSession
import br.com.odsign.core.api.FirebaseSessionStore
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.JsonCoding
import com.google.android.gms.tasks.Task
import com.google.android.libraries.identity.googleid.GetSignInWithGoogleOption
import com.google.android.libraries.identity.googleid.GoogleIdTokenCredential
import com.google.android.libraries.identity.googleid.GoogleIdTokenParsingException
import com.google.firebase.FirebaseApp
import com.google.firebase.FirebaseOptions
import com.google.firebase.messaging.FirebaseMessaging
import kotlinx.serialization.builtins.ListSerializer
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/** Configuração do app: endereço do servidor, versão e dados do aparelho. */
object AppConfig {
    val baseUrl: String get() = BuildConfig.BASE_URL
    val version: String get() = BuildConfig.VERSION_NAME
    val build: String get() = BuildConfig.VERSION_CODE.toString()
    val userAgent: String get() = "ODSign-Android/$version ($build; Android ${Build.VERSION.RELEASE})"

    /** Push só com a configuração do Firebase no build (android/firebase.properties); sem ela, desligado. */
    val pushConfigured: Boolean
        get() = BuildConfig.FIREBASE_PROJECT_ID.isNotBlank() && BuildConfig.FIREBASE_APP_ID.isNotBlank() &&
            BuildConfig.FIREBASE_API_KEY.isNotBlank() && BuildConfig.FIREBASE_SENDER_ID.isNotBlank()
}

class SharedPreferencesStore(context: Context) : Preferences {
    private val prefs: SharedPreferences = context.getSharedPreferences("odsign", Context.MODE_PRIVATE)
    override fun bool(key: String) = prefs.getBoolean(key, false)
    override fun int(key: String) = prefs.getInt(key, 0)
    override fun string(key: String): String? = prefs.getString(key, null)
    override fun set(key: String, value: Any?) = prefs.edit {
        when (value) {
            null -> remove(key)
            is Boolean -> putBoolean(key, value)
            is Int -> putInt(key, value)
            is String -> putString(key, value)
            else -> error("Tipo não suportado: $value")
        }
    }
}

/**
 * Token do aparelho, a sessão do Firebase (Fase 3, docs/integracoes/firebase-auth.md) e as sessões que já saíram e faltam
 * encerrar no servidor, cifrados com AES-GCM por uma chave do Android Keystore que não sai do aparelho: um backup ou outro
 * celular não consegue abrir (o backup do app também está desligado). Apagar o token apaga também a sessão do Firebase.
 */
class KeystoreTokenStore(context: Context) : TokenStore, FirebaseSessionStore, EndedSessionStore {
    private val prefs = context.getSharedPreferences("odsign.session", Context.MODE_PRIVATE)

    /** O cliente da API lê o token a cada chamada: decifra uma vez e guarda em memória. */
    @Volatile private var cached: String? = null

    private fun key(): SecretKey {
        val store = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (store.getEntry(ALIAS, null) as? KeyStore.SecretKeyEntry)?.let { return it.secretKey }
        val generator = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
        generator.init(
            KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setKeySize(256)
                .build(),
        )
        return generator.generateKey()
    }

    /** A sessão do Firebase, decifrada uma vez (o cliente da API lê a cada chamada). */
    @Volatile private var firebaseCached: FirebaseSession? = null

    private fun decrypt(data: String): String {
        val bytes = Base64.decode(data, Base64.NO_WRAP)
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.DECRYPT_MODE, key(), GCMParameterSpec(128, bytes, 0, 12))
        return String(cipher.doFinal(bytes, 12, bytes.size - 12), Charsets.UTF_8)
    }

    private fun encrypt(text: String): String {
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.ENCRYPT_MODE, key())
        return Base64.encodeToString(cipher.iv + cipher.doFinal(text.toByteArray(Charsets.UTF_8)), Base64.NO_WRAP)
    }

    override fun read(): String? {
        cached?.let { return it }
        val data = prefs.getString(TOKEN, null) ?: return null
        return runCatching { decrypt(data).also { cached = it } }.getOrElse {
            delete()
            null
        }
    }

    override fun save(token: String) {
        prefs.edit(commit = true) { putString(TOKEN, encrypt(token)) }
        cached = token
    }

    override fun delete() {
        cached = null
        firebaseCached = null
        prefs.edit(commit = true) {
            remove(TOKEN)
            remove(FIREBASE)
        }
    }

    override fun loadFirebase(): FirebaseSession? {
        firebaseCached?.let { return it }
        val data = prefs.getString(FIREBASE, null) ?: return null
        return runCatching { JsonCoding.json.decodeFromString(FirebaseSession.serializer(), decrypt(data)).also { firebaseCached = it } }.getOrElse {
            saveFirebase(null)
            null
        }
    }

    override fun saveFirebase(session: FirebaseSession?) {
        firebaseCached = session
        prefs.edit(commit = true) {
            if (session == null) remove(FIREBASE) else putString(FIREBASE, encrypt(JsonCoding.json.encodeToString(FirebaseSession.serializer(), session)))
        }
    }

    override fun loadEnded(): List<EndedSession> {
        val data = prefs.getString(ENDED, null) ?: return emptyList()
        return runCatching { JsonCoding.json.decodeFromString(ListSerializer(EndedSession.serializer()), decrypt(data)) }.getOrDefault(emptyList())
    }

    override fun saveEnded(sessions: List<EndedSession>) = prefs.edit(commit = true) {
        if (sessions.isEmpty()) remove(ENDED) else putString(ENDED, encrypt(JsonCoding.json.encodeToString(ListSerializer(EndedSession.serializer()), sessions)))
    }

    private companion object {
        const val ALIAS = "odsign-device-token"
        const val TOKEN = "token"
        const val FIREBASE = "firebase"
        const val ENDED = "ended"
        const val TRANSFORMATION = "AES/GCM/NoPadding"
    }
}

/**
 * Continuar com o Google pelo Credential Manager do Android: a janela do Google (com a conta do aparelho) devolve o ID
 * token emitido para o cliente Web do ODSign (`serverClientId`, de `GET /api/app/auth/options`), que o servidor confere.
 * No Google Cloud, o cliente Android (pacote e SHA-1 do certificado) libera o app; sem ele, o Google recusa.
 */
class CredentialManagerGoogleSignIn(private val activity: Activity) : GoogleSignIn {
    override suspend fun idToken(serverClientId: String): GoogleSignInResult {
        val request = GetCredentialRequest.Builder()
            .addCredentialOption(GetSignInWithGoogleOption.Builder(serverClientId).build())
            .build()
        return try {
            val credential = CredentialManager.create(activity).getCredential(activity, request).credential
            if (credential is CustomCredential && credential.type == GoogleIdTokenCredential.TYPE_GOOGLE_ID_TOKEN_CREDENTIAL) {
                GoogleSignInResult.Token(GoogleIdTokenCredential.createFrom(credential.data).idToken)
            } else {
                GoogleSignInResult.Failed(FAILED)
            }
        } catch (_: GetCredentialCancellationException) {
            GoogleSignInResult.Cancelled
        } catch (_: NoCredentialException) {
            GoogleSignInResult.Failed("Nenhuma conta Google neste aparelho. Adicione uma conta nas configurações do Android ou entre com o e-mail e a senha.")
        } catch (_: GetCredentialException) {
            GoogleSignInResult.Failed(FAILED)
        } catch (_: GoogleIdTokenParsingException) {
            GoogleSignInResult.Failed(FAILED)
        }
    }

    private companion object {
        const val FAILED = "Não foi possível entrar com o Google. Tente de novo ou entre com o e-mail e a senha."
    }
}

class AndroidPlatform(private val context: Context) : Platform {
    override val deviceName: String
        get() = Settings.Global.getString(context.contentResolver, Settings.Global.DEVICE_NAME)?.takeIf { it.isNotBlank() }
            ?: "${Build.MANUFACTURER.replaceFirstChar { it.uppercase() }} ${Build.MODEL}"

    override val deviceUpdate: DeviceUpdate
        get() = DeviceUpdate(
            platform = AppModel.PLATFORM,
            name = deviceName.take(100),
            model = "${Build.MANUFACTURER} ${Build.MODEL}".take(50),
            osVersion = Build.VERSION.RELEASE.take(20),
            appVersion = "${AppConfig.version} (${AppConfig.build})".take(20),
        )

    override val pushConfigured: Boolean get() = AppConfig.pushConfigured && firebase() != null

    override fun pushPermissionGranted(): Boolean =
        Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU ||
            ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED

    private var stopping: Task<Void>? = null

    override fun requestPushToken(onToken: (String) -> Unit) {
        val messaging = firebase()?.get(FirebaseMessaging::class.java) ?: return
        messaging.isAutoInitEnabled = true
        fun request() {
            messaging.token.addOnSuccessListener { token -> if (!token.isNullOrBlank()) onToken(token) }
        }
        // Quem sai e entra em seguida: o token de antes ainda pode estar saindo, e o novo só vale depois dele.
        stopping?.addOnCompleteListener { request() } ?: request()
    }

    override fun stopPush() {
        if (stopping?.isComplete == false) return
        val messaging = firebase()?.get(FirebaseMessaging::class.java) ?: return
        messaging.isAutoInitEnabled = false
        stopping = messaging.deleteToken()
    }

    override fun clearNotifications() {
        context.getSystemService(NotificationManager::class.java)?.cancelAll()
    }

    override fun clearFiles() = TemporaryFiles.clear(context)

    override fun canUseDeviceLock(): Boolean =
        BiometricManager.from(context).canAuthenticate(Authenticators.ALLOWED) == BiometricManager.BIOMETRIC_SUCCESS

    override val biometryName: String
        get() = if (BiometricManager.from(context).canAuthenticate(BiometricManager.Authenticators.BIOMETRIC_WEAK) == BiometricManager.BIOMETRIC_SUCCESS) {
            "a biometria"
        } else {
            "o bloqueio de tela"
        }

    /** O Firebase só existe com a configuração no build: nada é iniciado nem enviado ao Google sem ela. */
    private fun firebase(): FirebaseApp? {
        if (!AppConfig.pushConfigured) return null
        return FirebaseApp.getApps(context).firstOrNull() ?: runCatching {
            FirebaseApp.initializeApp(
                context,
                FirebaseOptions.Builder()
                    .setProjectId(BuildConfig.FIREBASE_PROJECT_ID)
                    .setApplicationId(BuildConfig.FIREBASE_APP_ID)
                    .setApiKey(BuildConfig.FIREBASE_API_KEY)
                    .setGcmSenderId(BuildConfig.FIREBASE_SENDER_ID)
                    .build(),
            )
        }.getOrNull()
    }

    object Authenticators {
        /** Biometria ou, sem ela, o PIN, padrão ou senha da tela (o "código do iPhone"). */
        val ALLOWED: Int
            get() = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                BiometricManager.Authenticators.BIOMETRIC_WEAK or BiometricManager.Authenticators.DEVICE_CREDENTIAL
            } else {
                BiometricManager.Authenticators.BIOMETRIC_WEAK
            }
    }

    companion object {
        const val CHANNEL_ENVELOPES = "envelopes"

        fun createChannels(context: Context) {
            val manager = context.getSystemService(NotificationManager::class.java) ?: return
            val channel = NotificationChannel(CHANNEL_ENVELOPES, context.getString(R.string.notification_channel_envelopes), NotificationManager.IMPORTANCE_HIGH)
            channel.description = context.getString(R.string.notification_channel_envelopes_description)
            manager.createNotificationChannel(channel)
        }
    }
}

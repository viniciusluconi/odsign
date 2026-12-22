package br.com.odsign.app

import android.Manifest
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.view.WindowManager
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.biometric.BiometricPrompt
import androidx.compose.runtime.LaunchedEffect
import androidx.core.content.ContextCompat
import androidx.core.content.IntentCompat
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import androidx.fragment.app.FragmentActivity
import androidx.lifecycle.lifecycleScope
import br.com.odsign.app.design.IncomingFiles
import br.com.odsign.app.ui.theme.OdsTheme
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.ui.root.RootScreen
import br.com.odsign.core.auth.DeepLink
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

/**
 * A única Activity: tela do app (o login é nativo, com o Google pelo Credential Manager), App Links do app.odsign.com.br,
 * arquivos do "Compartilhar"/"Abrir com" e o toque nas notificações. FragmentActivity por causa do pedido de biometria.
 */
class MainActivity : FragmentActivity() {
    private val application get() = getApplication() as ODSignApplication
    private val model get() = application.model
    private val google by lazy { CredentialManagerGoogleSignIn(this) }

    private val notificationPermission = registerForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        model.pushPermissionResult(granted)
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        installSplashScreen().setKeepOnScreenCondition { model.state == SessionState.Launching }
        enableEdgeToEdge()
        super.onCreate(savedInstanceState)
        if (BuildConfig.DEBUG && intent?.getBooleanExtra("ODSignMock", false) == true) {
            application.useMock()
        }
        setContent {
            val app = model
            OdsTheme {
                RootScreen(app, google = google, onUnlock = ::unlock)
            }
            LaunchedEffect(app) { app.start() }
            LaunchedEffect(app.pushPermissionRequest) {
                if (app.pushPermissionRequest > 0) askNotificationPermission()
            }
        }
        if (savedInstanceState == null) handle(intent)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        handle(intent)
    }

    private fun handle(intent: Intent?) {
        intent ?: return
        val data = intent.data
        when {
            intent.action == Intent.ACTION_VIEW && data?.scheme == "https" -> {
                val link = DeepLink.fromUrl(data.toString())
                // Endereço do app.odsign.com.br que o app não abre (downloads, documentos): segue no navegador.
                if (link != null) model.open(link) else WebPages.open(this, data.toString())
            }
            intent.action == Intent.ACTION_SEND -> IntentCompat.getParcelableExtra(intent, Intent.EXTRA_STREAM, Uri::class.java)?.let(::receive)
            intent.action == Intent.ACTION_VIEW && data?.scheme == "content" -> receive(data)
            intent.hasExtra("envelope_id") || intent.hasExtra("notification_id") -> {
                val extras = intent.extras ?: return
                model.open(DeepLink.fromPush(extras.keySet().associateWith { extras.getString(it) }))
            }
        }
    }

    private fun receive(uri: Uri) {
        lifecycleScope.launch {
            val file = withContext(Dispatchers.IO) { IncomingFiles.read(this@MainActivity, uri) }
            model.receivedFile(file)
        }
    }

    private fun askNotificationPermission() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU ||
            ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) == android.content.pm.PackageManager.PERMISSION_GRANTED
        ) {
            model.pushPermissionResult(true)
        } else {
            notificationPermission.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    override fun onPause() {
        hideFromRecents(leaving = true)
        super.onPause()
    }

    override fun onResume() {
        super.onResume()
        hideFromRecents(leaving = false)
    }

    /** Com o bloqueio ligado, a miniatura dos apps recentes não mostra a tela. */
    private fun hideFromRecents(leaving: Boolean) {
        val hide = model.lockEnabled && model.state == SessionState.SignedIn
        when {
            Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU -> setRecentsScreenshotEnabled(!hide)
            // Antes do Android 13, só a tela segura, e só enquanto o app sai: com ela, a pessoa não captura a tela.
            hide && leaving -> window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
            else -> window.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
        }
    }

    /** Biometria ou o bloqueio de tela do aparelho; sem nenhum dos dois, o bloqueio não vale. */
    private fun unlock() {
        if (!model.isLocked) return
        val prompt = BiometricPrompt(this, ContextCompat.getMainExecutor(this), object : BiometricPrompt.AuthenticationCallback() {
            override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) = model.unlocked()
        })
        val info = BiometricPrompt.PromptInfo.Builder()
            .setTitle("Desbloquear o ODSign")
            .setSubtitle("Desbloqueie para ver os seus envelopes.")
            .apply {
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                    setAllowedAuthenticators(AndroidPlatform.Authenticators.ALLOWED)
                } else {
                    @Suppress("DEPRECATION")
                    setDeviceCredentialAllowed(true)
                }
            }
            .build()
        runCatching { prompt.authenticate(info) }.onFailure { model.unlocked() }
    }
}

package br.com.odsign.app

import android.Manifest
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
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
import br.com.odsign.app.design.OdsTheme
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.features.root.RootScreen
import br.com.odsign.core.auth.AppLogin
import br.com.odsign.core.auth.DeepLink
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

/**
 * A única Activity: tela do app, volta do login (odsign://entrar), App Links do app.odsign.com.br, arquivos do
 * "Compartilhar"/"Abrir com" e o toque nas notificações. FragmentActivity por causa do pedido de biometria.
 */
class MainActivity : FragmentActivity() {
    private val application get() = getApplication() as ODSignApplication
    private val model get() = application.model
    private var awaitingLogin = false
    private val main = Handler(Looper.getMainLooper())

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
                RootScreen(app, onSignIn = ::signIn, onUnlock = ::unlock)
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

    override fun onResume() {
        super.onResume()
        // Voltou do navegador sem o odsign:// (a pessoa fechou a guia do login): libera o botão Entrar.
        if (awaitingLogin) {
            main.postDelayed({
                if (awaitingLogin) {
                    awaitingLogin = false
                    model.signInInterrupted()
                }
            }, 1_200)
        }
    }

    private fun signIn() {
        val url = model.beginSignIn() ?: return
        awaitingLogin = true
        WebPages.open(this, url)
    }

    private fun handle(intent: Intent?) {
        intent ?: return
        val data = intent.data
        when {
            data?.scheme == AppLogin.CALLBACK_SCHEME -> {
                awaitingLogin = false
                lifecycleScope.launch { model.completeSignIn(data.toString()) }
            }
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

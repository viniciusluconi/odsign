package br.com.odsign.app.ui.root

import androidx.activity.compose.BackHandler
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.Crossfade
import androidx.compose.animation.EnterTransition
import androidx.compose.animation.fadeOut
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.GoogleSignIn
import br.com.odsign.app.R
import br.com.odsign.app.SessionState
import br.com.odsign.app.design.StorePage
import br.com.odsign.app.ui.auth.AuthFlow
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.IconCircle
import br.com.odsign.app.ui.components.LocalAppLocked
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsSnackbarHost
import br.com.odsign.app.ui.components.consumeTouches
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.shell.Workspace
import br.com.odsign.app.ui.theme.Ods
import kotlinx.coroutines.launch

/** Escolhe a tela pela sessão: abertura, entrada (com cadastro e senha nova), conta parada ou o app (com o bloqueio por cima). */
@Composable
fun RootScreen(app: AppModel, google: GoogleSignIn, onUnlock: () -> Unit) {
    val locked = app.isLocked && app.state == SessionState.SignedIn
    Box(Modifier.fillMaxSize().background(Ods.colors.canvas)) {
        // Bloqueado, o que está atrás não aparece nem para o leitor de tela.
        Box(if (locked) Modifier.clearAndSetSemantics { } else Modifier) {
            CompositionLocalProvider(LocalAppLocked provides locked) {
                Crossfade(app.state, label = "sessao") { state ->
                    when (state) {
                        SessionState.Launching -> LaunchScreen()
                        SessionState.SignedOut -> AuthFlow(app.auth, google)
                        is SessionState.Inactive -> InactiveScreen(app, state.message)
                        is SessionState.UpdateRequired -> UpdateScreen(app, state.message)
                        SessionState.SignedIn -> Workspace(app)
                    }
                }
            }
        }
        // Entra de uma vez: um bloqueio que aparecesse aos poucos mostraria a tela por trás.
        AnimatedVisibility(locked, enter = EnterTransition.None, exit = fadeOut()) {
            LockScreen(app, onUnlock)
        }
        // Acima da barra de ações de Preparar (72) quando ela está na tela.
        val aboveBar = app.state == SessionState.SignedIn && app.newEnvelope != null
        if (!locked) OdsSnackbarHost(
            app.toast, onDismiss = { app.toast = null },
            Modifier.align(Alignment.BottomCenter).navigationBarsPadding().imePadding().padding(bottom = if (aboveBar) 72.dp else 0.dp),
        )
    }
}

@Composable
fun LaunchScreen() {
    Box(Modifier.fillMaxSize().background(Ods.colors.card), contentAlignment = Alignment.Center) {
        Image(painterResource(R.drawable.brand_symbol), contentDescription = "ODSign", modifier = Modifier.size(72.dp))
    }
}

/** Página de um cartão só (o AuthLayout do web): o logotipo, o ícone, o título, a frase e as ações no pé. */
@Composable
private fun StatusPage(icon: String, title: String, message: String, modifier: Modifier = Modifier, actions: @Composable () -> Unit) {
    val c = Ods.colors
    Box(modifier.fillMaxSize().background(c.card).statusBarsPadding().navigationBarsPadding(), contentAlignment = Alignment.TopCenter) {
        Column(
            Modifier.contentWidth().fillMaxSize().padding(24.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            Image(
                painterResource(if (c.dark) R.drawable.brand_logo_negativo else R.drawable.brand_logo_horizontal),
                contentDescription = "ODSign", modifier = Modifier.padding(top = 16.dp).height(28.dp),
            )
            Spacer(Modifier.weight(1f))
            IconCircle(icon, size = 56.dp, iconSize = 28.dp, background = c.primaryContainer, tint = c.onPrimaryContainer)
            Text(title, style = MaterialTheme.typography.headlineSmall, color = c.onSurface, textAlign = TextAlign.Center, modifier = Modifier.semantics { heading() })
            Text(message, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant, textAlign = TextAlign.Center)
            Spacer(Modifier.weight(1f))
            Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(12.dp)) { actions() }
        }
    }
}

/** Conta ou usuário parado: sem caminho de contratação (o app não vende), só o aviso para falar com o administrador. */
@Composable
fun InactiveScreen(app: AppModel, message: String) {
    StatusPage("Lock", "Acesso suspenso", message) {
        RetryButton(app, ButtonKind.PRIMARY)
        OdsButton("Sair desta conta", app::signOut, Modifier.fillMaxWidth(), kind = ButtonKind.SECONDARY)
    }
}

/** App abaixo da versão mínima: a loja resolve. Sem o Sair, que só faria a pessoa entrar de novo depois de atualizar. */
@Composable
fun UpdateScreen(app: AppModel, message: String) {
    val context = LocalContext.current
    StatusPage("Download", "Atualize o ODSign", message) {
        OdsButton("Atualizar", { StorePage.open(context) }, Modifier.fillMaxWidth(), testTag = "update-app")
        RetryButton(app, ButtonKind.SECONDARY)
    }
}

@Composable
private fun RetryButton(app: AppModel, kind: ButtonKind) {
    var retrying by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    OdsButton("Tentar de novo", {
        retrying = true
        scope.launch {
            app.retryInactive()
            retrying = false
        }
    }, Modifier.fillMaxWidth(), kind = kind, loading = retrying)
}

/** Bloqueio pela biometria (opcional, em Configurações › Segurança): aparece ao voltar ao app depois de um tempo fora. */
@Composable
fun LockScreen(app: AppModel, onUnlock: () -> Unit) {
    val focus = LocalFocusManager.current
    LaunchedEffect(Unit) {
        focus.clearFocus(force = true)
        onUnlock()
    }
    BackHandler { }
    StatusPage("Lock", "ODSign bloqueado", "Use ${app.biometryName} para ver os seus envelopes.", Modifier.consumeTouches()) {
        OdsButton("Desbloquear", onUnlock, Modifier.fillMaxWidth(), icon = "Lock", testTag = "unlock")
    }
}

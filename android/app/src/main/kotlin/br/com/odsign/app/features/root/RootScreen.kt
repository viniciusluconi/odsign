package br.com.odsign.app.features.root

import androidx.activity.compose.BackHandler
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.Crossfade
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.AppTab
import br.com.odsign.app.GoogleSignIn
import br.com.odsign.app.R
import br.com.odsign.app.Route
import br.com.odsign.app.SessionState
import br.com.odsign.app.design.ButtonKind
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.OdsButton
import br.com.odsign.app.design.OdsSnackbarHost
import br.com.odsign.app.design.TabBar
import br.com.odsign.app.design.TabItem
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.features.account.AccountScreen
import br.com.odsign.app.features.account.DeleteAccountScreen
import br.com.odsign.app.features.auth.AuthFlow
import br.com.odsign.app.features.envelopes.AuditScreen
import br.com.odsign.app.features.envelopes.EnvelopeDetailScreen
import br.com.odsign.app.features.envelopes.EnvelopeListModel
import br.com.odsign.app.features.envelopes.EnvelopesScreen
import br.com.odsign.app.features.home.HomeModel
import br.com.odsign.app.features.home.HomeScreen
import br.com.odsign.app.features.notifications.NotificationsModel
import br.com.odsign.app.features.notifications.NotificationsScreen
import br.com.odsign.app.features.send.NewEnvelopeScreen
import kotlinx.coroutines.launch

/** Escolhe a tela pela sessão: abertura, login (com cadastro e senha nova), conta parada ou o app (com o bloqueio por biometria por cima). */
@Composable
fun RootScreen(app: AppModel, google: GoogleSignIn, onUnlock: () -> Unit) {
    Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        Crossfade(app.state, label = "sessao") { state ->
            when (state) {
                SessionState.Launching -> LaunchScreen()
                SessionState.SignedOut -> AuthFlow(app.auth, google)
                is SessionState.Inactive -> InactiveScreen(app, state.message)
                SessionState.SignedIn -> MainTabs(app)
            }
        }
        AnimatedVisibility(app.isLocked && app.state == SessionState.SignedIn, enter = fadeIn(), exit = fadeOut()) {
            LockScreen(app, onUnlock)
        }
        // Snackbar do M3 acima da barra de navegação inferior (80 dp) quando ela está na tela.
        val aboveTabs = app.state == SessionState.SignedIn && app.newEnvelope == null && !app.isLocked
        OdsSnackbarHost(
            app.toast, onDismiss = { app.toast = null },
            Modifier.align(Alignment.BottomCenter).navigationBarsPadding().imePadding().padding(bottom = if (aboveTabs) 80.dp else 0.dp),
        )
    }
}

@Composable
fun LaunchScreen() {
    Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.surfaceContainerLowest), contentAlignment = Alignment.Center) {
        Image(painterResource(R.drawable.brand_symbol), contentDescription = "ODSign", modifier = Modifier.size(72.dp))
    }
}

/** Conta ou usuário parado: sem caminho de contratação (o app não vende), só o aviso para falar com o administrador. */
@Composable
fun InactiveScreen(app: AppModel, message: String) {
    var retrying by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    Column(
        Modifier.fillMaxSize().background(MaterialTheme.colorScheme.surface).statusBarsPadding().navigationBarsPadding().padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        Spacer(Modifier.weight(1f))
        Icon("Lock", size = 48.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        Text("Acesso suspenso", style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.onSurface)
        Text(message, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
        Spacer(Modifier.weight(1f))
        OdsButton("Tentar de novo", {
            retrying = true
            scope.launch {
                app.retryInactive()
                retrying = false
            }
        }, Modifier.fillMaxWidth(), loading = retrying)
        OdsButton("Sair desta conta", { scope.launch { app.signOut() } }, Modifier.fillMaxWidth(), kind = ButtonKind.OUTLINED)
    }
}

/** Bloqueio por biometria (opcional, em Conta): aparece ao abrir o app depois de um tempo fora. */
@Composable
fun LockScreen(app: AppModel, onUnlock: () -> Unit) {
    LaunchedEffect(Unit) { onUnlock() }
    BackHandler { }
    Column(
        Modifier.fillMaxSize().background(MaterialTheme.colorScheme.surface).consumeTouches().statusBarsPadding().navigationBarsPadding().padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        Spacer(Modifier.weight(1f))
        Image(painterResource(R.drawable.brand_symbol), contentDescription = null, modifier = Modifier.size(64.dp))
        Text("ODSign bloqueado", style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.onSurface)
        Text(
            "Use ${app.biometryName} para ver os seus envelopes.", style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center,
        )
        Spacer(Modifier.weight(1f))
        OdsButton("Desbloquear", onUnlock, Modifier.fillMaxWidth(), icon = "Lock", testTag = "unlock")
    }
}

/** Abas do app na barra de navegação inferior do M3. "Enviar" não é uma tela: abre o envio de documento por cima e fica na aba anterior. */
@Composable
fun MainTabs(app: AppModel) {
    val home = remember { HomeModel() }
    val envelopes = remember { EnvelopeListModel() }
    val notifications = remember { NotificationsModel() }

    BackHandler(enabled = app.newEnvelope == null && (app.preview != null || app.stacks.getValue(app.selectedTab).isNotEmpty() || app.selectedTab != AppTab.HOME)) {
        app.back()
    }

    Box(Modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize()) {
            Box(Modifier.weight(1f).fillMaxWidth()) {
                val stack = app.stacks.getValue(app.selectedTab)
                val route = stack.lastOrNull()
                if (route == null) {
                    when (app.selectedTab) {
                        AppTab.HOME, AppTab.SEND -> HomeScreen(app, home)
                        AppTab.ENVELOPES -> EnvelopesScreen(app, envelopes)
                        AppTab.NOTIFICATIONS -> NotificationsScreen(app, notifications)
                        AppTab.ACCOUNT -> AccountScreen(app)
                    }
                } else {
                    val back = { app.back(); Unit }
                    when (route) {
                        is Route.Envelope -> EnvelopeDetailScreen(app, route.id, back)
                        is Route.Audit -> AuditScreen(app, route.id, back)
                        Route.DeleteAccount -> DeleteAccountScreen(app, back)
                    }
                }
            }
            TabBar(
                listOf(
                    TabItem(AppTab.HOME, "Início", "House"),
                    TabItem(AppTab.ENVELOPES, "Envelopes", "FileText", tag = "tab-envelopes"),
                    TabItem(AppTab.SEND, "Enviar", "Plus", tag = "tab-send"),
                    TabItem(AppTab.NOTIFICATIONS, "Notificações", "Bell", badge = app.summary.unseen, tag = "tab-notifications"),
                    TabItem(AppTab.ACCOUNT, "Conta", "CircleUser", tag = "tab-account"),
                ),
                app.selectedTab,
                app::select,
            )
        }

        AnimatedVisibility(app.preview != null, enter = fadeIn(), exit = fadeOut()) {
            app.preview?.let { document -> PdfViewer(document, onClose = { app.preview = null }) }
        }

        AnimatedVisibility(app.newEnvelope != null, enter = slideInVertically { it } + fadeIn(), exit = slideOutVertically { it } + fadeOut()) {
            app.newEnvelope?.let { request ->
                Box(Modifier.semantics { contentDescription = "Enviar documento" }) {
                    androidx.compose.runtime.key(request.id) {
                        NewEnvelopeScreen(app, request.file, onClose = { app.newEnvelope = null })
                    }
                }
            }
        }
    }
}

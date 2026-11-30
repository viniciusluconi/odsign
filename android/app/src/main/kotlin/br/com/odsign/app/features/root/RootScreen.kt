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
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.AppTab
import br.com.odsign.app.R
import br.com.odsign.app.Route
import br.com.odsign.app.SessionState
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.PrimaryButton
import br.com.odsign.app.design.SecondaryButton
import br.com.odsign.app.design.TabBar
import br.com.odsign.app.design.TabItem
import br.com.odsign.app.design.TextButton
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.ToastHost
import br.com.odsign.app.design.ToneCircle
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.design.medium
import br.com.odsign.app.features.account.AccountScreen
import br.com.odsign.app.features.account.DeleteAccountScreen
import br.com.odsign.app.features.envelopes.AuditScreen
import br.com.odsign.app.features.envelopes.EnvelopeDetailScreen
import br.com.odsign.app.features.envelopes.EnvelopeListModel
import br.com.odsign.app.features.envelopes.EnvelopesScreen
import br.com.odsign.app.features.home.HomeModel
import br.com.odsign.app.features.home.HomeScreen
import br.com.odsign.app.features.notifications.NotificationsModel
import br.com.odsign.app.features.notifications.NotificationsScreen
import br.com.odsign.app.features.send.NewEnvelopeScreen
import br.com.odsign.core.domain.Tone
import kotlinx.coroutines.launch

/** Escolhe a tela pela sessão: abertura, login, conta parada ou o app (com o bloqueio por biometria por cima). */
@Composable
fun RootScreen(app: AppModel, onSignIn: () -> Unit, onUnlock: () -> Unit) {
    Box(Modifier.fillMaxSize().background(Color.White)) {
        Crossfade(app.state, label = "sessao") { state ->
            when (state) {
                SessionState.Launching -> LaunchScreen()
                SessionState.SignedOut -> LoginScreen(app, onSignIn)
                is SessionState.Inactive -> InactiveScreen(app, state.message)
                SessionState.SignedIn -> MainTabs(app)
            }
        }
        AnimatedVisibility(app.isLocked && app.state == SessionState.SignedIn, enter = fadeIn(), exit = fadeOut()) {
            LockScreen(app, onUnlock)
        }
        ToastHost(app.toast, onDismiss = { app.toast = null })
    }
}

@Composable
fun LaunchScreen() {
    Box(Modifier.fillMaxSize().background(Color.White), contentAlignment = Alignment.Center) {
        Image(painterResource(R.drawable.brand_symbol), contentDescription = "ODSign", modifier = Modifier.size(72.dp))
    }
}

/**
 * Login: abre a página segura do ODSign na guia do navegador (mesmo e-mail e senha da conta, ou código por SMS) e volta
 * ao app. Sem cadastro nem compra no app (regras das lojas; ver docs/estrategia-app-ios.md).
 */
@Composable
fun LoginScreen(app: AppModel, onSignIn: () -> Unit) {
    val context = LocalContext.current
    Box(Modifier.fillMaxSize().background(Color.White), contentAlignment = Alignment.TopCenter) {
        Column(
            Modifier.widthIn(max = 520.dp).fillMaxSize().statusBarsPadding().navigationBarsPadding().verticalScroll(rememberScrollState()).padding(horizontal = 24.dp).padding(bottom = 16.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Spacer(Modifier.height(48.dp))
            Image(painterResource(R.drawable.brand_logo_horizontal), contentDescription = "ODSign", modifier = Modifier.height(40.dp))
            Spacer(Modifier.height(40.dp))
            Column(Modifier.padding(horizontal = 8.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Text("Seus documentos assinados, onde você estiver", style = Type.largeTitle, color = Theme.ink900, textAlign = TextAlign.Center)
                Text("Envie para assinatura, acompanhe cada destinatário e compartilhe o documento assinado com a trilha completa.", style = Type.body, color = Theme.ink700, textAlign = TextAlign.Center)
            }
            Column(Modifier.fillMaxWidth().padding(top = 32.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                Feature("Send", "Envie PDFs e fotos de documentos por e-mail, WhatsApp ou SMS")
                Feature("Bell", "Saiba na hora quando alguém assinar")
                Feature("BadgeCheck", "Baixe o documento assinado com a trilha de assinaturas")
            }
            Spacer(Modifier.weight(1f).height(24.dp))
            app.loginError?.let {
                NoticeBanner(it, modifier = Modifier.padding(bottom = 16.dp))
            }
            PrimaryButton("Entrar", onSignIn, loading = app.signingIn, testTag = "login-button")
            Text(
                "Você entra pela página segura do ODSign, com o mesmo e-mail e senha da sua conta.",
                style = Type.footnote.medium(), color = Theme.ink500, textAlign = TextAlign.Center,
                modifier = Modifier.padding(top = 12.dp),
            )
            TextButton("Precisa de ajuda para entrar?", { WebPages.open(context, "https://docs.odsign.com.br") }, modifier = Modifier.padding(top = 8.dp))
        }
    }
}

@Composable
private fun Feature(icon: String, text: String) {
    Row(verticalAlignment = Alignment.Top) {
        ToneCircle(icon, Tone.ACCENT, size = 36.dp)
        Spacer(Modifier.width(12.dp))
        Text(text, style = Type.subheadline, color = Theme.ink900, modifier = Modifier.weight(1f).padding(top = 7.dp))
    }
}

/** Conta ou usuário parado: sem caminho de contratação (o app não vende), só o aviso para falar com o administrador. */
@Composable
fun InactiveScreen(app: AppModel, message: String) {
    var retrying by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    Column(
        Modifier.fillMaxSize().background(Color.White).statusBarsPadding().navigationBarsPadding().padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(20.dp),
    ) {
        Spacer(Modifier.weight(1f))
        Icon("Lock", size = 48.dp, tint = Theme.ink500)
        Text("Acesso suspenso", style = Type.title, color = Theme.ink900)
        Text(message, style = Type.body, color = Theme.ink700, textAlign = TextAlign.Center)
        Spacer(Modifier.weight(1f))
        PrimaryButton("Tentar de novo", {
            retrying = true
            scope.launch {
                app.retryInactive()
                retrying = false
            }
        }, loading = retrying)
        SecondaryButton("Sair desta conta", { scope.launch { app.signOut() } })
    }
}

/** Bloqueio por biometria (opcional, em Conta): aparece ao abrir o app depois de um tempo fora. */
@Composable
fun LockScreen(app: AppModel, onUnlock: () -> Unit) {
    LaunchedEffect(Unit) { onUnlock() }
    BackHandler { }
    Column(
        Modifier.fillMaxSize().background(Color.White).consumeTouches().statusBarsPadding().navigationBarsPadding().padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(20.dp),
    ) {
        Spacer(Modifier.weight(1f))
        Image(painterResource(R.drawable.brand_symbol), contentDescription = null, modifier = Modifier.size(64.dp))
        Text("ODSign bloqueado", style = Type.title2, color = Theme.ink900)
        Text("Use ${app.biometryName} para ver os seus envelopes.", style = Type.body, color = Theme.ink700, textAlign = TextAlign.Center)
        Spacer(Modifier.weight(1f))
        PrimaryButton("Desbloquear", onUnlock, testTag = "unlock")
    }
}

/** Abas do app. "Enviar" não é uma tela: abre o envio de documento por cima e fica na aba anterior. */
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

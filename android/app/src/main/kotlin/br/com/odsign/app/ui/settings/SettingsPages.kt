package br.com.odsign.app.ui.settings

import android.content.Intent
import android.provider.Settings
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.core.app.NotificationManagerCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import br.com.odsign.app.AppConfig
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.SettingsSection
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.ui.components.Avatar
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.Chip
import br.com.odsign.app.ui.components.ConfirmDialog
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.ListRow
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsTextField
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.SwitchRow
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.app.ui.theme.tabular
import br.com.odsign.core.domain.Tone
import kotlinx.coroutines.launch

/** Página com rolagem, na largura do conteúdo e com o respiro do web. */
@Composable
private fun SettingsScroll(tag: String, content: @Composable () -> Unit) {
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
        Column(
            Modifier.contentWidth().fillMaxSize().verticalScroll(rememberScrollState()).imePadding().testTagged(tag)
                .padding(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 24.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            content()
            Box(Modifier.navigationBarsPadding())
        }
    }
}

/**
 * Configurações (o submenu de Configurações do web, só com as seções que a API do app tem): Meu perfil, Segurança,
 * Notificações e Ajuda e informações; Sair e Excluir minha conta embaixo. Nada de plano, preço ou Plano e cobrança.
 */
@Composable
fun SettingsPage(app: AppModel) {
    val c = Ods.colors
    val scope = rememberCoroutineScope()
    var confirmSignOut by remember { mutableStateOf(false) }
    SettingsScroll("settings") {
        PageHeader("Configurações")
        app.me?.let { me ->
            ContentCard(onClick = { app.push(Route.Settings(SettingsSection.PROFILE)) }) {
                Row(Modifier.fillMaxWidth().padding(16.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                    Avatar(me.user.name, me.user.id, 48.dp)
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Text(me.user.name, style = MaterialTheme.typography.titleMedium, color = c.onSurface)
                        Text(me.user.email, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant)
                    }
                    Icon("ChevronRight", size = 20.dp, tint = c.onSurfaceVariant)
                }
            }
        }
        ContentCard {
            SettingsSection.entries.forEachIndexed { index, section ->
                if (index > 0) ListDivider(inset = 56.dp)
                ListRow(
                    section.title, icon = section.icon, onClick = { app.push(Route.Settings(section)) },
                    trailing = { Icon("ChevronRight", size = 20.dp, tint = c.onSurfaceVariant) },
                    testTag = "settings-${section.name.lowercase()}",
                )
            }
        }
        ContentCard {
            ListRow("Sair", icon = "LogOut", iconTint = c.danger, titleColor = c.danger, onClick = { confirmSignOut = true }, testTag = "sign-out")
            ListDivider(inset = 56.dp)
            ListRow(
                "Excluir minha conta", icon = "Trash", iconTint = c.danger, titleColor = c.danger, onClick = { app.push(Route.DeleteAccount) },
                trailing = { Icon("ChevronRight", size = 20.dp, tint = c.onSurfaceVariant) }, testTag = "delete-account",
            )
        }
        Text(
            "ODSign ${AppConfig.version} (${AppConfig.build})", style = MaterialTheme.typography.bodySmall.tabular(), color = c.onSurfaceVariant,
            textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth(),
        )
    }
    if (confirmSignOut) {
        ConfirmDialog(
            title = "Sair do ODSign neste aparelho?",
            message = "O aparelho é desconectado e deixa de receber as notificações.",
            confirm = "Sair",
            destructive = true,
            onConfirm = { scope.launch { app.signOut() } },
            onDismiss = { confirmSignOut = false },
        )
    }
}

/** Uma seção de Configurações, com o título dela como na página do web. */
@Composable
fun SettingsSectionPage(app: AppModel, section: SettingsSection) {
    SettingsScroll("settings-${section.name.lowercase()}") {
        PageHeader(section.title)
        when (section) {
            SettingsSection.PROFILE -> Profile(app)
            SettingsSection.SECURITY -> Security(app)
            SettingsSection.NOTIFICATIONS -> Notifications(app)
            SettingsSection.HELP -> Help(app)
        }
    }
}

/** Meu perfil: os dados da pessoa, só leitura; editar fica no site (o app não muda nome, e-mail nem celular). */
@Composable
private fun Profile(app: AppModel) {
    val me = app.me ?: return
    val context = LocalContext.current
    val c = Ods.colors
    ContentCard {
        Row(Modifier.fillMaxWidth().padding(16.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(16.dp)) {
            Avatar(me.user.name, me.user.id, 56.dp)
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(me.user.name, style = MaterialTheme.typography.titleLarge, color = c.onSurface)
                Chip(me.user.roleLabel, Tone.ACCENT)
            }
        }
        ListDivider()
        Field("E-mail", me.user.email)
        me.account.name?.takeIf { it.isNotBlank() }?.let {
            ListDivider(inset = 16.dp)
            Field("Empresa", it)
        }
    }
    Text(
        "Para mudar o nome, o e-mail, o celular ou a foto, use o ODSign no navegador, em Configurações › Meu perfil.",
        style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant,
    )
    OdsButton("Editar no site", { WebPages.open(context, app.me?.links?.web.orEmpty().trimEnd('/') + "/configuracoes/perfil") }, kind = ButtonKind.SECONDARY, icon = "ExternalLink", testTag = "profile-edit")
}

@Composable
private fun Field(label: String, value: String) {
    val c = Ods.colors
    Column(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
        Text(label, style = MaterialTheme.typography.labelMedium, color = c.onSurfaceVariant)
        Text(value, style = MaterialTheme.typography.bodyLarge, color = c.onSurface)
    }
}

/** Segurança: o bloqueio pela biometria deste aparelho; a senha e a verificação em duas etapas ficam no site. */
@Composable
private fun Security(app: AppModel) {
    val context = LocalContext.current
    val c = Ods.colors
    ContentCard(title = "Este aparelho", description = "Pede ${app.biometryName} ao voltar para o app depois de 30 segundos fora.") {
        SwitchRow("Bloquear com ${app.biometryName}", app.lockEnabled, { app.updateLockEnabled(it) }, icon = "Lock", testTag = "lock-switch")
    }
    ContentCard(title = "Senha e verificação em duas etapas", description = "Troque a senha, ative o app autenticador ou o código pelo WhatsApp no ODSign pelo navegador.") {
        ListRow(
            "Abrir Segurança no site", icon = "ShieldLock",
            trailing = { Icon("ExternalLink", size = 20.dp, tint = c.onSurfaceVariant) },
            onClick = { WebPages.open(context, app.me?.links?.web.orEmpty().trimEnd('/') + "/configuracoes/seguranca") },
        )
    }
}

/** Notificações: as do aparelho (pedir a permissão ou abrir as do Android); as preferências por aviso ficam no site. */
@Composable
private fun Notifications(app: AppModel) {
    val context = LocalContext.current
    val c = Ods.colors
    var refresh by remember { mutableIntStateOf(0) }
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) { refresh += 1 }
    val pushOn = remember(refresh, app.pushPermissionRequest) { NotificationManagerCompat.from(context).areNotificationsEnabled() }
    val asked = remember(refresh, app.pushPermissionRequest) { app.pushPermissionRequest > 0 }
    ContentCard(title = "Notificações no Android", description = "Os avisos de assinaturas, recusas e prazos chegam neste aparelho.") {
        Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(16.dp)) {
            Icon("Bell", size = 24.dp, tint = c.onSurfaceVariant)
            Text("Situação", style = MaterialTheme.typography.bodyLarge, color = c.onSurface, modifier = Modifier.weight(1f))
            Chip(if (pushOn) "Ativadas" else if (asked) "Desativadas" else "Não ativadas", if (pushOn) Tone.SUCCESS else Tone.NEUTRAL)
        }
        if (!pushOn) {
            ListDivider(inset = 56.dp)
            if (asked) {
                ListRow("Ativar nas configurações do Android", icon = "Settings", titleColor = c.accent, onClick = {
                    context.startActivity(Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, context.packageName))
                })
            } else {
                ListRow("Ativar notificações", icon = "Notifications", titleColor = c.accent, onClick = { app.requestPushPermission() }, testTag = "push-enable")
            }
        }
    }
    Text(
        "Quais avisos você recebe por e-mail e no app segue as suas preferências em Configurações › Notificações do ODSign no navegador.",
        style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant,
    )
}

/** Ajuda e informações: a central de ajuda, os textos legais e a versão. */
@Composable
private fun Help(app: AppModel) {
    val context = LocalContext.current
    val c = Ods.colors
    val links = app.me?.links
    ContentCard {
        val rows = listOfNotNull(
            links?.help?.let { Triple("Central de ajuda", "CircleHelp", it) },
            links?.terms?.let { Triple("Termos de uso", "FileBadge", it) },
            links?.privacy?.let { Triple("Política de privacidade", "ShieldLock", it) },
        )
        rows.forEachIndexed { index, (title, icon, url) ->
            if (index > 0) ListDivider(inset = 56.dp)
            ListRow(title, icon = icon, onClick = { WebPages.open(context, url) }, trailing = { Icon("ExternalLink", size = 20.dp, tint = c.onSurfaceVariant) })
        }
    }
    Text("ODSign ${AppConfig.version} (${AppConfig.build})", style = MaterialTheme.typography.bodySmall.tabular(), color = c.onSurfaceVariant)
}

/** Excluir minha conta (exigência das lojas): o pedido sai daqui; a equipe confirma por e-mail e exclui em até 15 dias. */
@Composable
fun DeleteAccountPage(app: AppModel) {
    var reason by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf(false) }
    var sending by remember { mutableStateOf(false) }
    var done by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    val c = Ods.colors

    fun send() = scope.launch {
        sending = true
        try {
            done = app.api.requestAccountDeletion(reason.trim().ifEmpty { null })
        } catch (failure: Exception) {
            app.show(failure)
        } finally {
            sending = false
        }
    }

    SettingsScroll("delete-account-page") {
        PageHeader("Excluir minha conta")
        ContentCard {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                val body = MaterialTheme.typography.bodyMedium
                Text("Ao pedir a exclusão, a equipe do ODSign exclui a sua conta e os seus dados pessoais e confirma pelo seu e-mail em até 15 dias.", style = body, color = c.onSurface)
                Text("Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei, como explica a Política de privacidade.", style = body, color = c.onSurface)
                if (app.me?.user?.isAdmin == true) {
                    Text("Se você administra a conta da empresa, diga no motivo se ela também deve ser excluída.", style = body, color = c.onSurface)
                }
            }
        }
        OdsTextField(reason, { reason = it.take(500) }, "Motivo (opcional)", help = "Conte por que quer excluir.", singleLine = false, minLines = 2, maxLines = 5)
        val message = done
        if (message != null) {
            Callout(message, tone = Tone.INFO)
        } else {
            OdsButton("Pedir a exclusão da conta", { confirm = true }, Modifier.fillMaxWidth(), danger = true, loading = sending, testTag = "request-deletion")
        }
    }

    if (confirm) {
        ConfirmDialog(
            title = "Pedir a exclusão da conta?",
            message = "A equipe do ODSign confirma pelo seu e-mail antes de excluir. Depois de excluída, a conta não volta.",
            confirm = "Pedir exclusão",
            destructive = true,
            onConfirm = { send() },
            onDismiss = { confirm = false },
        )
    }
}

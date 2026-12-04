package br.com.odsign.app.features.account

import android.content.Intent
import android.provider.Settings
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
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
import br.com.odsign.app.design.ActionRow
import br.com.odsign.app.design.Avatar
import br.com.odsign.app.design.ButtonKind
import br.com.odsign.app.design.ConfirmDialog
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.ListDivider
import br.com.odsign.app.design.ListSection
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.OdsButton
import br.com.odsign.app.design.OdsCard
import br.com.odsign.app.design.OdsListItem
import br.com.odsign.app.design.OdsScreen
import br.com.odsign.app.design.OdsTextField
import br.com.odsign.app.design.SwitchRow
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.ValueRow
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.design.tabular
import br.com.odsign.app.design.testTagged
import br.com.odsign.core.domain.Tone
import kotlinx.coroutines.launch

/**
 * Conta: quem está no app, bloqueio com a biometria, notificações, ajuda e documentos legais, sair e excluir a conta.
 * Sem plano, preço ou contratação (o app é igual para todos; ver docs/estrategia-app-ios.md).
 */
@Composable
fun AccountScreen(app: AppModel) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var confirmSignOut by remember { mutableStateOf(false) }
    var refresh by remember { mutableIntStateOf(0) }
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) { refresh += 1 }
    val pushOn = remember(refresh, app.pushPermissionRequest) { NotificationManagerCompat.from(context).areNotificationsEnabled() }
    val asked = remember(refresh, app.pushPermissionRequest) { app.pushPermissionRequest > 0 }
    val scheme = MaterialTheme.colorScheme

    OdsScreen("Conta") { padding ->
        Column(
            Modifier.fillMaxSize().padding(padding).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(24.dp),
        ) {
            app.me?.let { me ->
                OdsCard {
                    Row(Modifier.fillMaxWidth().padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                        Avatar(me.user.name, me.user.id, 56.dp)
                        Spacer(Modifier.width(16.dp))
                        Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                            Text(me.user.name, style = MaterialTheme.typography.titleLarge, color = scheme.onSurface)
                            Text(me.user.email, style = MaterialTheme.typography.bodyMedium, color = scheme.onSurfaceVariant)
                            Text(listOfNotNull(me.user.roleLabel, me.account.name).joinToString(" · "), style = MaterialTheme.typography.labelMedium, color = scheme.onSurfaceVariant)
                        }
                    }
                }
            }

            ListSection("Segurança", footer = "Pede ${app.biometryName} ao voltar para o app depois de 30 segundos fora.") {
                SwitchRow("Bloquear com ${app.biometryName}", app.lockEnabled, { app.updateLockEnabled(it) }, icon = "Lock")
            }

            ListSection("Notificações", footer = "Os avisos seguem as suas preferências em Configurações › Notificações do ODSign.") {
                ValueRow("Bell", "Notificações no Android", if (pushOn) "Ativadas" else if (asked) "Desativadas" else "Não ativadas", if (pushOn) Theme.selo else scheme.onSurfaceVariant)
                if (!pushOn) {
                    ListDivider(inset = 56.dp)
                    if (asked) {
                        ActionRow("Ativar nas Configurações do Android", {
                            context.startActivity(Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, context.packageName))
                        }, icon = "Settings")
                    } else {
                        ActionRow("Ativar notificações", { app.requestPushPermission() }, icon = "Notifications")
                    }
                }
            }

            ListSection("Ajuda e informações") {
                LinkRow("Central de ajuda", "CircleHelp") { app.me?.links?.help?.let { WebPages.open(context, it) } }
                ListDivider(inset = 56.dp)
                LinkRow("Termos de uso", "FileBadge") { app.me?.links?.terms?.let { WebPages.open(context, it) } }
                ListDivider(inset = 56.dp)
                LinkRow("Política de privacidade", "ShieldLock") { app.me?.links?.privacy?.let { WebPages.open(context, it) } }
            }

            ListSection {
                ActionRow("Sair", { confirmSignOut = true }, color = scheme.error, icon = "LogOut", tag = "sign-out")
                ListDivider(inset = 56.dp)
                ActionRow(
                    "Excluir minha conta", { app.push(Route.DeleteAccount) }, color = scheme.error, icon = "Trash",
                    tag = "delete-account", trailingIcon = "ChevronRight",
                )
            }

            Text(
                "ODSign ${AppConfig.version} (${AppConfig.build})",
                style = MaterialTheme.typography.labelMedium.tabular(),
                color = scheme.onSurfaceVariant,
                textAlign = TextAlign.Center,
                modifier = Modifier.fillMaxWidth().padding(bottom = 8.dp),
            )
        }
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

@Composable
private fun LinkRow(title: String, icon: String, onClick: () -> Unit) {
    OdsListItem(
        title, icon = icon, onClick = onClick,
        trailing = { Icon("ExternalLink", size = 20.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant) },
    )
}

/** Excluir a conta (exigência das lojas): o pedido sai daqui; a equipe confirma por e-mail e exclui em até 15 dias. */
@Composable
fun DeleteAccountScreen(app: AppModel, onBack: () -> Unit) {
    var reason by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf(false) }
    var sending by remember { mutableStateOf(false) }
    var done by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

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

    OdsScreen("Excluir minha conta", onBack = onBack) { padding ->
        Column(
            Modifier.fillMaxSize().padding(padding).verticalScroll(rememberScrollState()).imePadding().navigationBarsPadding().padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(24.dp),
        ) {
            OdsCard {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    val body = MaterialTheme.typography.bodyMedium
                    val color = MaterialTheme.colorScheme.onSurface
                    Text("Ao pedir a exclusão, a equipe do ODSign exclui a sua conta e os seus dados pessoais e confirma pelo seu e-mail em até 15 dias.", style = body, color = color)
                    Text("Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei, como explica a Política de privacidade.", style = body, color = color)
                    if (app.me?.user?.isAdmin == true) {
                        Text("Se você administra a conta da empresa, diga no motivo se ela também deve ser excluída.", style = body, color = color)
                    }
                }
            }
            OdsTextField(reason, { reason = it.take(500) }, "Motivo (opcional)", help = "Conte por que quer excluir.", singleLine = false, minLines = 2, maxLines = 5)
            val message = done
            if (message != null) {
                NoticeBanner(message, tone = Tone.INFO)
            } else {
                OdsButton(
                    "Pedir a exclusão da conta", { confirm = true }, Modifier.fillMaxWidth(), kind = ButtonKind.FILLED, danger = true,
                    loading = sending, testTag = "request-deletion",
                )
            }
        }
    }

    if (confirm) {
        ConfirmDialog(
            title = "Pedir a exclusão da conta?",
            message = "A equipe do ODSign confirma pelo seu e-mail antes de excluir.",
            confirm = "Pedir exclusão",
            destructive = true,
            onConfirm = { send() },
            onDismiss = { confirm = false },
        )
    }
}

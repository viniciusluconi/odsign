package br.com.odsign.app.features.account

import android.content.Intent
import android.provider.Settings
import androidx.compose.foundation.background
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
import br.com.odsign.app.design.ConfirmDialog
import br.com.odsign.app.design.FormRow
import br.com.odsign.app.design.FormSection
import br.com.odsign.app.design.FormTextField
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.InlineTopBar
import br.com.odsign.app.design.LargeTitle
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.RowDivider
import br.com.odsign.app.design.StatusBarSpacer
import br.com.odsign.app.design.SwitchRow
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.ValueRow
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.design.medium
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

    Column(Modifier.fillMaxSize().background(Theme.background)) {
        StatusBarSpacer()
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).navigationBarsPadding()) {
            LargeTitle("Conta")
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(24.dp)) {
                app.me?.let { me ->
                    FormSection {
                        Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 14.dp), verticalAlignment = Alignment.CenterVertically) {
                            Avatar(me.user.name, me.user.id, 56.dp)
                            Spacer(Modifier.width(14.dp))
                            Column(verticalArrangement = Arrangement.spacedBy(3.dp)) {
                                Text(me.user.name, style = Type.title3, color = Theme.ink900)
                                Text(me.user.email, style = Type.subheadline, color = Theme.ink700)
                                Text(listOfNotNull(me.user.roleLabel, me.account.name).joinToString(" · "), style = Type.footnote.medium(), color = Theme.ink500)
                            }
                        }
                    }
                }

                FormSection("Segurança", footer = "Pede ${app.biometryName} ao voltar para o app depois de 30 segundos fora.") {
                    SwitchRow("Bloquear com ${app.biometryName}", app.lockEnabled, { app.updateLockEnabled(it) }, icon = "Lock")
                }

                FormSection("Notificações", footer = "Os avisos seguem as suas preferências em Configurações › Notificações do ODSign.") {
                    ValueRow("Bell", "Notificações no Android", if (pushOn) "Ativadas" else if (asked) "Desativadas" else "Não ativadas", if (pushOn) Theme.selo else Theme.ink500)
                    if (!pushOn) {
                        RowDivider()
                        if (asked) {
                            ActionRow("Ativar nas Configurações do Android", {
                                context.startActivity(Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, context.packageName))
                            })
                        } else {
                            ActionRow("Ativar notificações", { app.requestPushPermission() })
                        }
                    }
                }

                FormSection("Ajuda e informações") {
                    LinkRow("Central de ajuda", "CircleHelp") { app.me?.links?.help?.let { WebPages.open(context, it) } }
                    RowDivider(start = 50.dp)
                    LinkRow("Termos de uso", "FileBadge") { app.me?.links?.terms?.let { WebPages.open(context, it) } }
                    RowDivider(start = 50.dp)
                    LinkRow("Política de privacidade", "ShieldLock") { app.me?.links?.privacy?.let { WebPages.open(context, it) } }
                }

                FormSection {
                    ActionRow("Sair", { confirmSignOut = true }, color = Theme.danger600, icon = "LogOut", tag = "sign-out")
                }

                Column {
                    FormSection {
                        FormRow(onClick = { app.push(Route.DeleteAccount) }, modifier = Modifier.testTagged("delete-account")) {
                            Text("Excluir minha conta", style = Type.body, color = Theme.danger600, modifier = Modifier.weight(1f))
                            Icon("ChevronRight", size = 18.dp, tint = Theme.ink500)
                        }
                    }
                    Text(
                        "ODSign ${AppConfig.version} (${AppConfig.build})",
                        style = Type.caption.medium().tabular(),
                        color = Theme.ink700,
                        textAlign = TextAlign.Center,
                        modifier = Modifier.fillMaxWidth().padding(top = 18.dp),
                    )
                }
            }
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
    FormRow(onClick = onClick) {
        Icon(icon, size = 20.dp, tint = Theme.accent)
        Spacer(Modifier.width(14.dp))
        Text(title, style = Type.body, color = Theme.ink900, modifier = Modifier.weight(1f))
        Icon("ExternalLink", size = 16.dp, tint = Theme.ink500)
    }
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

    Column(Modifier.fillMaxSize().background(Theme.background)) {
        InlineTopBar("Excluir minha conta", onBack)
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding().navigationBarsPadding().padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(24.dp),
        ) {
            FormSection {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text("Ao pedir a exclusão, a equipe do ODSign exclui a sua conta e os seus dados pessoais e confirma pelo seu e-mail em até 15 dias.", style = Type.subheadline, color = Theme.ink900)
                    Text("Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei, como explica a Política de privacidade.", style = Type.subheadline, color = Theme.ink900)
                    if (app.me?.user?.isAdmin == true) {
                        Text("Se você administra a conta da empresa, diga no motivo se ela também deve ser excluída.", style = Type.subheadline, color = Theme.ink900)
                    }
                }
            }
            FormSection("Motivo") {
                FormTextField(reason, { reason = it.take(500) }, "Conte por que quer excluir (opcional)", singleLine = false, minLines = 2, maxLines = 5)
            }
            val message = done
            if (message != null) {
                NoticeBanner(message, tone = Tone.INFO)
            } else {
                FormSection {
                    ActionRow("Pedir a exclusão da conta", { confirm = true }, color = Theme.danger600, loading = sending, tag = "request-deletion")
                }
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

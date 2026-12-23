package br.com.odsign.app.ui.settings

import android.content.Intent
import android.net.Uri
import android.provider.Settings
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import br.com.odsign.app.ui.components.CodeBoxes
import br.com.odsign.app.ui.components.LoadingView
import br.com.odsign.app.ui.components.ResendCodeButton
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.domain.PlainText
import br.com.odsign.core.models.MessageData
import br.com.odsign.core.models.Profile
import br.com.odsign.core.models.TwoFactorSetup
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
import br.com.odsign.app.design.SecretClipboard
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
import br.com.odsign.app.ui.components.Refreshable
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
            onConfirm = app::signOut,
            onDismiss = { confirmSignOut = false },
        )
    }
}

/** Uma seção de Configurações, com o título dela como na página do web. */
@Composable
fun SettingsSectionPage(app: AppModel, section: SettingsSection) {
    val tag = "settings-${section.name.lowercase()}"
    when (section) {
        SettingsSection.PROFILE -> ProfilePage(app, section.title, tag) { model -> Profile(app, model) }
        SettingsSection.SECURITY -> ProfilePage(app, section.title, tag) { model -> Security(app, model) }
        SettingsSection.NOTIFICATIONS, SettingsSection.HELP -> SettingsScroll(tag) {
            PageHeader(section.title)
            if (section == SettingsSection.HELP) Help(app) else Notifications(app)
        }
    }
}

/** O perfil da API (`GET /profile`), que cada resposta de Meu perfil e de Segurança atualiza. */
private class ProfileModel {
    var profile by mutableStateOf<Profile?>(null)
    var error by mutableStateOf<String?>(null)
        private set
    var refreshing by mutableStateOf(false)
        private set

    suspend fun load(app: AppModel) {
        try {
            profile = app.api.profile()
            error = null
        } catch (failure: Exception) {
            error = app.message(failure)
        }
    }

    suspend fun refresh(app: AppModel) {
        refreshing = true
        try {
            load(app)
        } finally {
            refreshing = false
        }
    }
}

/** Meu perfil e Segurança: a página com o puxar para atualizar e, na falha, o erro com o Tentar de novo. */
@Composable
private fun ProfilePage(app: AppModel, title: String, tag: String, content: @Composable (ProfileModel) -> Unit) {
    val model = remember { ProfileModel() }
    val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) { model.load(app) }
    Refreshable(model.refreshing, onRefresh = { scope.launch { model.refresh(app) } }) {
        SettingsScroll(tag) {
            PageHeader(title)
            model.error?.let { Callout(it, actionTitle = "Tentar de novo", action = { scope.launch { model.refresh(app) } }) }
            content(model)
        }
    }
}

/** Erro de um campo na resposta 422 (ou nulo). */
private fun ApiError.Validation.field(name: String): String? = errors[name]?.firstOrNull()

/**
 * Meu perfil (Settings/Profile.vue): o nome; o e-mail de login com Alterar e-mail (o e-mail novo e a senha atual, depois o
 * código enviado a ele); o celular só leitura (a confirmação do celular segue no site).
 */
@Composable
private fun Profile(app: AppModel, model: ProfileModel) {
    val c = Ods.colors
    val scope = rememberCoroutineScope()
    var profile by model::profile
    val current = profile ?: return if (model.error == null) LoadingView(Modifier.padding(top = 48.dp)) else Unit
    var name by remember(current.name) { mutableStateOf(current.name) }
    var saving by remember { mutableStateOf(false) }
    var changing by remember { mutableStateOf(false) }
    var email by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var code by remember { mutableStateOf("") }
    var errors by remember { mutableStateOf<Map<String, String>>(emptyMap()) }
    var busy by remember { mutableStateOf<String?>(null) }

    fun run(label: String, action: suspend () -> Unit) = scope.launch {
        busy = label
        errors = emptyMap()
        try {
            action()
        } catch (failure: ApiError.Validation) {
            errors = failure.errors.mapValues { it.value.firstOrNull().orEmpty() }
        } catch (failure: Exception) {
            app.show(failure)
        } finally {
            busy = null
        }
    }

    ContentCard(title = "Dados pessoais") {
        Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            OdsTextField(name, { name = it }, "Nome", error = errors["name"], capitalization = KeyboardCapitalization.Words, testTag = "profile-name")
            OdsButton(
                "Salvar", {
                    saving = true
                    run("name") {
                        val result = app.api.updateProfile(name.trim())
                        profile = result.data
                        app.loadMe()
                        app.show(result.message ?: "Perfil atualizado.")
                    }.invokeOnCompletion { saving = false }
                },
                enabled = name.isNotBlank() && name.trim() != current.name, loading = saving, testTag = "profile-save",
            )
        }
    }
    ContentCard(title = "E-mail de login") {
        Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(current.email, style = MaterialTheme.typography.bodyLarge, color = c.onSurface)
            val pending = current.emailChange
            when {
                pending != null -> {
                    Callout("Enviamos um código de 6 dígitos para $pending. Digite-o para trocar o e-mail de login.", tone = Tone.INFO)
                    CodeBoxes(code, { code = it }, error = errors["code"], testTag = "email-code")
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), itemVerticalAlignment = Alignment.CenterVertically) {
                        OdsButton("Confirmar", {
                            run("confirm") {
                                val result = app.api.confirmEmailChange(code)
                                profile = result.data
                                code = ""
                                app.loadMe()
                                app.show(result.message ?: "E-mail trocado.")
                            }
                        }, enabled = code.length == 6, loading = busy == "confirm", testTag = "email-confirm")
                        OdsButton("Cancelar a troca", {
                            run("cancel") { profile = app.api.cancelEmailChange().data }
                        }, kind = ButtonKind.GHOST, loading = busy == "cancel")
                    }
                }
                changing -> {
                    OdsTextField(
                        email, { email = it.trim() }, "E-mail novo", error = errors["email"], keyboardType = KeyboardType.Email,
                        capitalization = KeyboardCapitalization.None, autoCorrect = false, imeAction = ImeAction.Next, testTag = "email-new",
                    )
                    OdsTextField(password, { password = it }, "Senha atual", error = errors["current_password"], password = true, testTag = "email-password")
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), itemVerticalAlignment = Alignment.CenterVertically) {
                        OdsButton("Enviar código", {
                            run("request") {
                                val result = app.api.requestEmailChange(email, password)
                                profile = result.data
                                password = ""
                                changing = false
                                app.show(result.message ?: "Código enviado.")
                            }
                        }, enabled = email.isNotBlank() && password.isNotEmpty(), loading = busy == "request", testTag = "email-request")
                        OdsButton("Cancelar", { changing = false }, kind = ButtonKind.GHOST)
                    }
                }
                else -> OdsButton("Alterar e-mail", { changing = true }, kind = ButtonKind.SECONDARY, icon = "Mail", testTag = "email-change")
            }
        }
    }
    ContentCard(title = "Celular") {
        Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Text(current.phone ?: "Nenhum celular", style = MaterialTheme.typography.bodyLarge, color = c.onSurface, modifier = Modifier.weight(1f))
            if (current.phone != null) Chip(if (current.phoneVerified) "Confirmado" else "Não confirmado", if (current.phoneVerified) Tone.SUCCESS else Tone.NEUTRAL)
        }
    }
    Text("O celular e a foto mudam no ODSign pelo navegador, em Configurações › Meu perfil.", style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant)
}

/**
 * Segurança (Settings/Security.vue): Alterar senha (com o link para quem não sabe a atual), a verificação em duas etapas
 * completa (ativar pelo app autenticador ou pelo WhatsApp, trocar a forma, gerar códigos e desativar, sempre com o código
 * atual) e o bloqueio pela biometria deste aparelho.
 */
@Composable
private fun Security(app: AppModel, model: ProfileModel) {
    val c = Ods.colors
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var profile by model::profile
    var currentPassword by remember { mutableStateOf("") }
    var newPassword by remember { mutableStateOf("") }
    var confirmation by remember { mutableStateOf("") }
    var code by remember { mutableStateOf("") }
    var setup by remember { mutableStateOf<TwoFactorSetup?>(null) }
    var recovery by remember { mutableStateOf<List<String>>(emptyList()) }
    var errors by remember { mutableStateOf<Map<String, String>>(emptyMap()) }
    var busy by remember { mutableStateOf<String?>(null) }
    var confirmDisable by remember { mutableStateOf(false) }

    fun run(label: String, action: suspend () -> Unit) = scope.launch {
        busy = label
        errors = emptyMap()
        try {
            action()
        } catch (failure: ApiError.Validation) {
            errors = failure.errors.mapValues { it.value.firstOrNull().orEmpty() }
            if (errors.isEmpty()) app.show(failure)
        } catch (failure: Exception) {
            app.show(failure)
        } finally {
            busy = null
        }
    }
    fun applied(result: MessageData<Profile>) {
        profile = result.data.copy(setup = null, recoveryCodes = emptyList())
        result.data.setup?.let { setup = it }
        if (result.data.recoveryCodes.isNotEmpty()) recovery = result.data.recoveryCodes
        result.message?.let { app.show(it) }
        code = ""
    }

    ContentCard(title = "Alterar senha") {
        Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            OdsTextField(currentPassword, { currentPassword = it }, "Senha atual", error = errors["current_password"], password = true, imeAction = ImeAction.Next, testTag = "password-current")
            OdsTextField(newPassword, { newPassword = it }, "Senha nova", error = errors["password"], help = "Mínimo de 6 caracteres.", password = true, imeAction = ImeAction.Next, testTag = "password-new")
            OdsTextField(confirmation, { confirmation = it }, "Confirme a senha nova", password = true, testTag = "password-confirm")
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), itemVerticalAlignment = Alignment.CenterVertically) {
                OdsButton("Alterar senha", {
                    run("password") {
                        app.show(app.api.changePassword(currentPassword, newPassword, confirmation))
                        currentPassword = ""
                        newPassword = ""
                        confirmation = ""
                    }
                }, enabled = currentPassword.isNotEmpty() && newPassword.isNotEmpty() && confirmation.isNotEmpty(), loading = busy == "password", testTag = "password-save")
                OdsButton("Não sabe a senha atual?", { run("link") { app.show(app.api.passwordLink()) } }, kind = ButtonKind.GHOST, loading = busy == "link")
            }
        }
    }

    val twoFactor = profile?.twoFactor
    if (twoFactor != null || model.error == null) ContentCard(
        title = "Verificação em duas etapas",
        description = "Depois da senha, um código de 6 dígitos do app autenticador ou do WhatsApp confirma que é você.",
        actions = twoFactor?.let { state ->
            {
                Box(Modifier.padding(end = 8.dp)) {
                    Chip(
                        if (state.enabled) (if (state.usesWhatsApp) "WhatsApp" else "App autenticador") else "Desativada",
                        if (state.enabled) Tone.SUCCESS else Tone.NEUTRAL,
                    )
                }
            }
        },
    ) {
        Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            val pending = setup
            when {
                twoFactor == null -> LoadingView(Modifier.height(80.dp))
                recovery.isNotEmpty() -> RecoveryCodes(app, recovery, onDone = { recovery = emptyList() })
                pending != null -> {
                    if (pending.method == "totp") {
                        Text("1. No app autenticador (Google Authenticator, Microsoft Authenticator…), adicione o ODSign com a chave:", style = MaterialTheme.typography.bodyMedium, color = c.onSurface)
                        SelectionContainer {
                            Text(pending.secret.orEmpty(), style = MaterialTheme.typography.titleMedium.copy(fontFamily = FontFamily.Monospace), color = c.onSurface, modifier = Modifier.testTagged("totp-secret"))
                        }
                        FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), itemVerticalAlignment = Alignment.CenterVertically) {
                            pending.uri?.let { uri ->
                                OdsButton("Abrir no app autenticador", {
                                    runCatching { context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(uri))) }
                                        .onFailure { app.show("Nenhum app autenticador encontrado. Copie a chave e adicione no app.", isError = true) }
                                }, kind = ButtonKind.TONAL, icon = "ExternalLink")
                            }
                            OdsButton("Copiar", {
                                SecretClipboard.copy(context, "Chave do ODSign", pending.secret.orEmpty().replace(" ", ""))
                                app.show("Chave copiada.")
                            }, kind = ButtonKind.GHOST, icon = "Copy")
                        }
                        Text("2. Digite o código de 6 dígitos que o app mostra:", style = MaterialTheme.typography.bodyMedium, color = c.onSurface)
                    } else {
                        Text("Enviamos um código pelo WhatsApp para ${pending.phone.orEmpty()}. Digite-o para ativar.", style = MaterialTheme.typography.bodyMedium, color = c.onSurface)
                    }
                    CodeBoxes(code, { code = it }, error = errors["code"], testTag = "two-factor-setup-code")
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), itemVerticalAlignment = Alignment.CenterVertically) {
                        OdsButton("Ativar", {
                            run("confirm") {
                                applied(app.api.twoFactorConfirm(code))
                                setup = null
                            }
                        }, enabled = code.length == 6, loading = busy == "confirm", testTag = "two-factor-confirm")
                        OdsButton("Cancelar", {
                            run("cancel") {
                                profile = app.api.twoFactorCancel()
                                setup = null
                                code = ""
                            }
                        }, kind = ButtonKind.GHOST)
                        if (pending.method == "whatsapp") {
                            ResendCodeButton(pending.resendIn ?: 60, pending, busy = busy == "resend", onResend = {
                                run("resend") { applied(app.api.twoFactorSetupWhatsApp()) }
                            })
                        }
                    }
                }
                !twoFactor.enabled -> {
                    OdsButton("Ativar pelo app autenticador", { run("totp") { applied(app.api.twoFactorAuthenticator()) } }, Modifier.fillMaxWidth(), icon = "ShieldLock", loading = busy == "totp", testTag = "two-factor-totp")
                    if (twoFactor.whatsappAvailable) {
                        OdsButton(
                            "Ativar pelo WhatsApp", { run("whatsapp") { applied(app.api.twoFactorSetupWhatsApp()) } }, Modifier.fillMaxWidth(),
                            kind = ButtonKind.SECONDARY, icon = "brand-whatsapp", loading = busy == "whatsapp", testTag = "two-factor-whatsapp",
                        )
                    }
                }
                else -> {
                    Text(
                        "${if (twoFactor.usesWhatsApp) "Os códigos chegam pelo WhatsApp em ${twoFactor.phone.orEmpty()}" else "Os códigos vêm do app autenticador"}. " +
                            "Restam ${twoFactor.codesLeft} códigos de recuperação.",
                        style = MaterialTheme.typography.bodyMedium, color = c.onSurface,
                    )
                    Text("Para trocar a forma, gerar códigos novos ou desativar, digite o código atual (ou um código de recuperação).", style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant)
                    OdsTextField(code, { code = it.trim() }, "Código atual", error = errors["code"], keyboardType = KeyboardType.Ascii, capitalization = KeyboardCapitalization.None, autoCorrect = false, testTag = "two-factor-current")
                    if (twoFactor.usesWhatsApp) {
                        OdsButton("Enviar código pelo WhatsApp", { run("send") { app.show(app.api.twoFactorSendCode()) } }, kind = ButtonKind.GHOST, icon = "brand-whatsapp", loading = busy == "send")
                    }
                    val other = if (twoFactor.usesWhatsApp) "totp" else "whatsapp"
                    if (other == "totp" || twoFactor.whatsappAvailable) {
                        OdsButton(
                            if (other == "totp") "Trocar para o app autenticador" else "Trocar para o WhatsApp", {
                                run("switch") { applied(if (other == "totp") app.api.twoFactorAuthenticator(code) else app.api.twoFactorSetupWhatsApp(code)) }
                            }, Modifier.fillMaxWidth(), kind = ButtonKind.SECONDARY, enabled = code.isNotBlank(), loading = busy == "switch",
                        )
                    }
                    OdsButton("Gerar novos códigos de recuperação", { run("codes") { applied(app.api.twoFactorRecoveryCodes(code)) } }, Modifier.fillMaxWidth(), kind = ButtonKind.SECONDARY, enabled = code.isNotBlank(), loading = busy == "codes", testTag = "two-factor-codes")
                    if (!twoFactor.required) {
                        OdsButton("Desativar", { confirmDisable = true }, Modifier.fillMaxWidth(), kind = ButtonKind.SECONDARY, danger = true, enabled = code.isNotBlank(), loading = busy == "disable", testTag = "two-factor-disable")
                    }
                }
            }
        }
    }

    ContentCard(title = "Este aparelho", description = "Pede ${app.biometryName} ao voltar para o app depois de 30 segundos fora.") {
        SwitchRow("Bloquear com ${app.biometryName}", app.lockEnabled, { app.updateLockEnabled(it) }, icon = "Lock", testTag = "lock-switch")
    }

    if (confirmDisable) {
        ConfirmDialog(
            title = "Desativar a verificação em duas etapas?",
            message = "Depois disso, a senha basta para entrar na sua conta.",
            confirm = "Desativar",
            destructive = true,
            onConfirm = { run("disable") { applied(app.api.twoFactorDisable(code)) } },
            onDismiss = { confirmDisable = false },
        )
    }
}

/** Os códigos de recuperação, mostrados uma vez só: copiar, compartilhar e Já guardei. */
@Composable
private fun RecoveryCodes(app: AppModel, codes: List<String>, onDone: () -> Unit) {
    val c = Ods.colors
    val context = LocalContext.current
    val text = codes.joinToString("\n")
    Callout("Guarde estes códigos num lugar seguro. Cada um vale uma vez, para entrar se você perder o acesso ao app ou ao celular. Eles não aparecem de novo.", tone = Tone.WARNING, title = "Códigos de recuperação")
    SelectionContainer {
        Column(Modifier.fillMaxWidth().testTagged("recovery-codes"), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            codes.chunked(2).forEach { pair ->
                Row(Modifier.fillMaxWidth()) {
                    pair.forEach { Text(it, style = MaterialTheme.typography.titleMedium.copy(fontFamily = FontFamily.Monospace), color = c.onSurface, modifier = Modifier.weight(1f)) }
                }
            }
        }
    }
    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), itemVerticalAlignment = Alignment.CenterVertically) {
        OdsButton("Copiar", {
            SecretClipboard.copy(context, "Códigos de recuperação do ODSign", text)
            app.show("Códigos copiados.")
        }, kind = ButtonKind.SECONDARY, icon = "Copy")
        OdsButton("Compartilhar", {
            context.startActivity(Intent.createChooser(Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, text), "Códigos de recuperação"))
        }, kind = ButtonKind.SECONDARY, icon = "Share")
        OdsButton("Já guardei", onDone, kind = ButtonKind.GHOST, testTag = "recovery-done")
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
        OdsTextField(reason, { reason = PlainText.limited(it, 500) }, "Motivo (opcional)", help = "Conte por que quer excluir.", singleLine = false, minLines = 2, maxLines = 5)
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

package br.com.odsign.app.features.send

import android.app.Activity
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.provider.ContactsContract
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import br.com.odsign.app.design.ActionRow
import br.com.odsign.app.design.FormRow
import br.com.odsign.app.design.FormSection
import br.com.odsign.app.design.FormTextField
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.MenuItem
import br.com.odsign.app.design.ModalTopBar
import br.com.odsign.app.design.OdsMenu
import br.com.odsign.app.design.RowDivider
import br.com.odsign.app.design.SegmentedControl
import br.com.odsign.app.design.SwitchRow
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.design.medium
import br.com.odsign.app.design.semibold
import br.com.odsign.app.design.testTagged
import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.RecipientKind
import br.com.odsign.core.models.Capabilities
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.RecentRecipient

/**
 * Um destinatário do envio: nome e contato (da agenda ou dos recentes), papel, forma de envio e, para quem assina,
 * a forma de autenticação e o pedido de CPF ou CNPJ. As opções indisponíveis para a conta aparecem desligadas.
 */
@Composable
fun RecipientEditorScreen(
    recipient: DraftRecipient,
    isNew: Boolean,
    capabilities: Capabilities?,
    recent: List<RecentRecipient>,
    onSave: (DraftRecipient) -> Unit,
    onDelete: () -> Unit,
    onClose: () -> Unit,
) {
    var value by remember { mutableStateOf(recipient) }
    var attempted by remember { mutableStateOf(false) }
    var kindMenu by remember { mutableStateOf(false) }
    val context = LocalContext.current
    val channels = Channel.entries.filter { capabilities?.isAvailable(it) ?: (it == Channel.EMAIL) }
    val problems = if (attempted) value.problems(capabilities) else emptyList()

    // O código por e-mail só vale com o envio por e-mail.
    LaunchedEffect(value.channel) {
        if (value.channel != Channel.EMAIL && value.authMethod == AuthMethod.EMAIL) {
            value = value.copy(authMethod = AuthMethod.LINK)
        }
    }

    val contacts = rememberLauncherForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
        val uri = result.data?.data
        if (result.resultCode == Activity.RESULT_OK && uri != null) {
            readContact(context, uri)?.let { picked ->
                var next = value.copy(name = picked.name.ifBlank { value.name })
                picked.email?.let { next = next.copy(email = it) }
                picked.phone?.let { phone ->
                    PhoneNumber.normalize(phone)?.let { normalized ->
                        next = next.copy(phone = if (normalized.startsWith("55")) PhoneNumber.typing(normalized.drop(2)) else "+$normalized")
                    }
                }
                value = next
            }
        }
    }

    BackHandler { onClose() }

    Column(Modifier.fillMaxSize().background(Theme.background).consumeTouches()) {
        ModalTopBar(
            if (isNew) "Novo destinatário" else "Destinatário", onClose,
            confirm = "Salvar",
            onConfirm = {
                attempted = true
                if (value.problems(capabilities).isEmpty()) {
                    onSave(value)
                    onClose()
                }
            },
            confirmTag = "save-recipient",
        )
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding().navigationBarsPadding().padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(24.dp),
        ) {
            if (isNew) {
                FormSection(if (recent.isEmpty()) "Preencher" else "Preencher com um contato ou recente") {
                    ActionRow("Escolher dos contatos", {
                        val type = if (value.channel == Channel.EMAIL) ContactsContract.CommonDataKinds.Email.CONTENT_TYPE else ContactsContract.CommonDataKinds.Phone.CONTENT_TYPE
                        runCatching { contacts.launch(Intent(Intent.ACTION_PICK).setType(type)) }
                    }, icon = "Contact")
                    recent.take(5).forEach { item ->
                        RowDivider()
                        FormRow(onClick = {
                            val filled = DraftRecipient.fromRecent(item)
                            value = value.copy(name = filled.name, email = filled.email, phone = filled.phone, channel = filled.channel, authMethod = filled.authMethod)
                        }) {
                            Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                                Text(item.name, style = Type.subheadline.medium(), color = Theme.ink900)
                                Text(item.subtitle, style = Type.footnote, color = Theme.ink700)
                            }
                        }
                    }
                }
            }

            FormSection("Destinatário") {
                FormTextField(value.name, { value = value.copy(name = it) }, "Nome completo", capitalization = KeyboardCapitalization.Words, testTag = "recipient-name")
                RowDivider()
                FormTextField(
                    value.email, { value = value.copy(email = it.trim()) }, if (value.channel == Channel.EMAIL) "E-mail" else "E-mail (opcional)",
                    keyboardType = KeyboardType.Email, capitalization = KeyboardCapitalization.None, autoCorrect = false, testTag = "recipient-email",
                )
                RowDivider()
                FormTextField(
                    value.phone, { value = value.copy(phone = PhoneNumber.typing(it)) }, if (value.channel == Channel.EMAIL) "Celular com DDD (opcional)" else "Celular com DDD",
                    keyboardType = KeyboardType.Phone, testTag = "recipient-phone",
                )
            }

            FormSection {
                Box {
                    FormRow(onClick = { kindMenu = true }) {
                        Text("Papel", style = Type.body, color = Theme.ink900, modifier = Modifier.weight(1f))
                        Text(value.kind.label, style = Type.body, color = Theme.ink700)
                        Spacer(Modifier.width(6.dp))
                        Icon("ChevronDown", size = 16.dp, tint = Theme.ink500)
                    }
                    OdsMenu(kindMenu, { kindMenu = false }, RecipientKind.entries.map { kind ->
                        MenuItem(kind.label, if (kind == value.kind) "Check" else if (kind.signs) "PenLine" else if (kind == RecipientKind.VIEWER) "Eye" else "Mail", { value = value.copy(kind = kind) })
                    })
                }
            }

            val missing = Channel.entries.filter { it !in channels }
            val base = if (value.channel == Channel.EMAIL) "O convite vai para o e-mail." else "O convite vai pelo ${value.channel.label} para o celular informado."
            FormSection("Forma de envio", footer = if (missing.isEmpty()) base else "$base ${missing.joinToString(" e ") { it.label }}: indisponível para esta conta.") {
                Box(Modifier.padding(12.dp)) {
                    SegmentedControl(channels.map { it.label }, channels.indexOf(value.channel).coerceAtLeast(0), { value = value.copy(channel = channels[it]) })
                }
            }

            if (value.kind.signs) {
                FormSection("Forma de autenticação") {
                    AuthMethod.entries.forEachIndexed { index, method ->
                        val reason = unavailableReason(method, value.channel, capabilities)
                        val active = value.authMethod == method
                        FormRow(
                            onClick = { value = value.copy(authMethod = method) },
                            enabled = reason == null,
                            modifier = Modifier.semantics { selected = active }.testTagged("auth-${method.raw}"),
                        ) {
                            Icon(method.icon, size = 20.dp, tint = if (reason == null) Theme.accent else Theme.ink300, modifier = Modifier.align(Alignment.Top).padding(top = 2.dp))
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                                Text(method.label, style = Type.subheadline.medium(), color = if (reason == null) Theme.ink900 else Theme.ink500)
                                Text(reason ?: method.detail, style = Type.footnote, color = Theme.ink700)
                            }
                            if (active) {
                                Spacer(Modifier.width(8.dp))
                                Icon("CircleCheck", size = 20.dp, tint = Theme.accent)
                            }
                        }
                        if (index < AuthMethod.entries.lastIndex) RowDivider(start = 48.dp)
                    }
                }
                FormSection(footer = "O número digitado vai para a trilha de assinaturas.") {
                    SwitchRow("Pedir CPF ou CNPJ antes de assinar", value.requireTaxId, { value = value.copy(requireTaxId = it) })
                }
            }

            if (problems.isNotEmpty()) {
                FormSection {
                    problems.forEach { problem ->
                        Text(problem, style = Type.subheadline, color = Theme.danger600, modifier = Modifier.padding(horizontal = 16.dp, vertical = 10.dp))
                    }
                }
            }

            if (!isNew) {
                FormSection {
                    ActionRow("Remover destinatário", {
                        onDelete()
                        onClose()
                    }, color = Theme.danger600)
                }
            }
        }
    }
}

private fun unavailableReason(method: AuthMethod, channel: Channel, capabilities: Capabilities?): String? {
    if (capabilities != null && !capabilities.isAvailable(method)) {
        return capabilities.option(method)?.reason ?: "Indisponível para esta conta."
    }
    if (method == AuthMethod.EMAIL && channel != Channel.EMAIL) {
        return "Só com o envio por e-mail."
    }
    return null
}

private data class PickedContact(val name: String, val email: String?, val phone: String?)

/** Lê o e-mail ou o celular escolhido no seletor de contatos (o Android libera só o item escolhido, sem permissão). */
private fun readContact(context: Context, uri: Uri): PickedContact? = runCatching {
    // O e-mail (Email.ADDRESS) e o número (Phone.NUMBER) ficam na mesma coluna DATA1 da linha escolhida.
    val columns = arrayOf(ContactsContract.Data.DISPLAY_NAME, ContactsContract.Data.MIMETYPE, ContactsContract.Data.DATA1)
    context.contentResolver.query(uri, columns, null, null, null)?.use { cursor ->
        if (!cursor.moveToFirst()) return null
        val name = cursor.getString(0).orEmpty()
        val type = cursor.getString(1)
        val data = cursor.getString(2)
        when (type) {
            ContactsContract.CommonDataKinds.Email.CONTENT_ITEM_TYPE -> PickedContact(name, data, null)
            ContactsContract.CommonDataKinds.Phone.CONTENT_ITEM_TYPE -> PickedContact(name, null, data)
            else -> PickedContact(name, null, null)
        }
    }
}.getOrNull()

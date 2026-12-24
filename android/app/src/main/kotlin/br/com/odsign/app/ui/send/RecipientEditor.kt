package br.com.odsign.app.ui.send

import android.app.Activity
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.provider.ContactsContract
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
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
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.ListRow
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsTextField
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PhoneField
import br.com.odsign.app.ui.components.ProblemList
import br.com.odsign.app.ui.components.RadioRow
import br.com.odsign.app.ui.components.SegmentedControl
import br.com.odsign.app.ui.components.SelectField
import br.com.odsign.app.ui.components.SwitchRow
import br.com.odsign.app.ui.components.consumeTouches
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.shell.FocusBar
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.ContactSuggestions
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.RecipientKind
import br.com.odsign.core.models.Capabilities
import br.com.odsign.core.models.Contact
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.RecentRecipient
import br.com.odsign.core.models.SignRole
import kotlinx.coroutines.delay

/** Papel do destinatário com os nomes do web (Preparar: "Só recebe uma cópia" e "Só visualiza"). */
private fun RecipientKind.roleLabel(): String = when (this) {
    RecipientKind.SIGNER -> "Assina"
    RecipientKind.VIEWER -> "Só visualiza"
    RecipientKind.CC -> "Só recebe uma cópia"
}

/**
 * Destinatário (o cartão do destinatário de Preparar, em tela cheia por cima no Android): Nome; Forma de envio em
 * botões segmentados com o e-mail ou o celular; Papel; para quem assina, a Forma de autenticação em lista (as
 * indisponíveis não aparecem) e Pedir CPF/CNPJ; ao digitar o nome, os contatos da conta ([suggest]); os contatos do aparelho e os recentes para preencher; Remover.
 */
@Composable
fun RecipientEditor(
    recipient: DraftRecipient,
    isNew: Boolean,
    capabilities: Capabilities?,
    recent: List<RecentRecipient>,
    whatsapp: Boolean = false,
    roles: List<SignRole> = emptyList(),
    suggest: suspend (String) -> List<Contact> = { emptyList() },
    onSave: (DraftRecipient) -> Unit,
    onDelete: () -> Unit,
    onClose: () -> Unit,
) {
    var value by remember { mutableStateOf(recipient) }
    var attempted by remember { mutableStateOf(false) }
    val context = LocalContext.current
    val c = Ods.colors
    val channels = Channel.entries.filter { capabilities?.isAvailable(it) ?: (it == Channel.EMAIL) }
    val problems = if (attempted) (if (whatsapp) value.whatsappProblems() else value.problems(capabilities)) else emptyList()

    // As sugestões do Nome: até a pessoa escolher um contato ou seguir para o e-mail ou o celular. O nome em [settled] (o que já
    // estava, o do contato escolhido, o de quem seguiu adiante) não pede sugestão.
    var settled by remember { mutableStateOf<String?>(recipient.name) }
    var suggestions by remember { mutableStateOf(emptyList<Contact>()) }
    fun settle(next: DraftRecipient) {
        value = next
        settled = next.name
    }
    fun rename(name: String) {
        value = value.copy(name = name)
        settled = null
    }
    LaunchedEffect(value.name, settled) {
        if (value.name == settled || value.name.isBlank()) {
            suggestions = emptyList()
            return@LaunchedEffect
        }
        // As que já estão na tela e ainda servem ficam enquanto as novas não chegam.
        suggestions = ContactSuggestions.best(suggestions, value.name)
        delay(250)
        suggestions = suggest(value.name)
    }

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
                picked.phone?.let { PhoneNumber.normalize(it) }?.let { next = next.copy(phone = PhoneNumber.editable(it)) }
                settle(next)
            }
        }
    }

    fun save() {
        attempted = true
        if ((if (whatsapp) value.whatsappProblems() else value.problems(capabilities)).isEmpty()) {
            onSave(value)
            onClose()
        }
    }

    BackHandler { onClose() }

    Column(Modifier.fillMaxSize().background(c.canvas).consumeTouches()) {
        FocusBar(if (isNew) "Novo destinatário" else "Destinatário", onClose, closeLabel = "Cancelar") {
            OdsButton("Salvar", ::save, Modifier.padding(end = 12.dp), testTag = "save-recipient")
        }
        Box(Modifier.weight(1f).fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
            Column(
                Modifier.contentWidth().fillMaxSize().verticalScroll(rememberScrollState()).imePadding().navigationBarsPadding()
                    .padding(horizontal = PageGutter, vertical = 16.dp),
                verticalArrangement = Arrangement.spacedBy(16.dp),
            ) {
                if (problems.isNotEmpty()) ProblemList(problems)
                value.ai?.let { AiNoteCard(it) }

                if (whatsapp) ContentCard(title = "Destinatário") {
                    // Aceite via WhatsApp: o nome, o celular e o que a pessoa confirma na conversa.
                    Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        OdsTextField(
                            value.name, ::rename, "Nome", capitalization = KeyboardCapitalization.Words,
                            imeAction = ImeAction.Next, testTag = "recipient-name",
                        )
                        if (value.toCheck("name")) CheckNotice()
                        Suggestions(if (whatsapp) suggestions.filter { it.phone != null } else suggestions) { settle(value.filledWith(it, capabilities)) }
                        PhoneField(value.phone, { settle(value.copy(phone = it, channel = Channel.WHATSAPP)) }, "Celular com DDD (WhatsApp)", testTag = "recipient-phone")
                        if (value.toCheck("phone")) CheckNotice()
                        SignRoles(value, roles, attempted) { value = it }
                    }
                }
                if (whatsapp) ContentCard(title = "O que a pessoa confirma") {
                    fun choose(document: Boolean) { value = value.copy(whatsappDocument = document, channel = Channel.WHATSAPP) }
                    RadioRow(
                        "Só o CPF", "A pessoa toca em Assinar e confirma com o CPF, na conversa.", !value.whatsappDocument, { choose(false) },
                        icon = "IdCard", testTag = "whatsapp-cpf",
                    )
                    // Só quando a conta tem o documento pessoal, como no iPhone; a escolha já feita continua à vista.
                    if (value.whatsappDocument || capabilities?.isAvailable(AuthMethod.DOCUMENT) == true) {
                        ListDivider(inset = 56.dp)
                        RadioRow(
                            "CPF e foto do documento", "Além do CPF, a pessoa fotografa o documento pessoal pela câmera do WhatsApp.", value.whatsappDocument, { choose(true) },
                            icon = "Camera", testTag = "whatsapp-document",
                        )
                    }
                }
                if (!whatsapp) ContentCard(title = "Destinatário") {
                    Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        OdsTextField(
                            value.name, ::rename, "Nome", capitalization = KeyboardCapitalization.Words,
                            imeAction = ImeAction.Next, testTag = "recipient-name",
                        )
                        if (value.toCheck("name")) CheckNotice()
                        Suggestions(if (whatsapp) suggestions.filter { it.phone != null } else suggestions) { settle(value.filledWith(it, capabilities)) }
                        Text("Forma de envio", style = MaterialTheme.typography.labelLarge, color = c.onSurface, modifier = Modifier.padding(top = 8.dp))
                        SegmentedControl(
                            channels.map { it.label }, channels.indexOf(value.channel).coerceAtLeast(0), { value = value.copy(channel = channels[it]) },
                            icons = channels.map { it.icon },
                        )
                        val missing = Channel.entries.filter { it !in channels }
                        if (missing.isNotEmpty()) {
                            Text("${missing.joinToString(" e ") { it.label }}: indisponível para esta conta.", style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant)
                        }
                        OdsTextField(
                            value.email, { settle(value.copy(email = it.trim())) }, if (value.channel == Channel.EMAIL) "E-mail" else "E-mail (opcional)",
                            keyboardType = KeyboardType.Email, capitalization = KeyboardCapitalization.None, autoCorrect = false,
                            imeAction = ImeAction.Next, testTag = "recipient-email", modifier = Modifier.padding(top = 8.dp),
                        )
                        if (value.toCheck("email")) CheckNotice()
                        PhoneField(
                            value.phone, { settle(value.copy(phone = it)) }, if (value.channel == Channel.EMAIL) "Celular com DDD (opcional)" else "Celular com DDD",
                            testTag = "recipient-phone",
                        )
                        if (value.toCheck("phone")) CheckNotice()
                        SelectField("Papel", value.kind, RecipientKind.entries, { it.roleLabel() }, { value = value.copy(kind = it) }, testTag = "recipient-kind")
                        if (value.kind.signs) SignRoles(value, roles, attempted) { value = it }
                    }
                }

                if (value.kind.signs && !whatsapp) {
                    // As indisponíveis não aparecem; a já escolhida que deixou de valer fica, com o motivo.
                    val methods = capabilities?.visibleMethods(value.channel, value.authMethod)
                        ?: AuthMethod.entries.filter { it != AuthMethod.EMAIL || value.channel == Channel.EMAIL }
                    ContentCard(title = "Forma de autenticação") {
                        methods.forEachIndexed { index, method ->
                            if (index > 0) ListDivider(inset = 56.dp)
                            val reason = unavailableReason(method, value.channel, capabilities)
                            RadioRow(
                                method.label, reason ?: method.detail, value.authMethod == method, { value = value.copy(authMethod = method) },
                                icon = method.icon, enabled = reason == null, testTag = "auth-${method.raw}",
                            )
                        }
                        ListDivider()
                        SwitchRow(
                            "Pedir CPF/CNPJ", value.requireTaxId, { value = value.copy(requireTaxId = it) }, icon = "IdCard",
                            supporting = "O número digitado vai para a trilha de assinaturas.",
                        )
                    }
                }

                if (isNew) {
                    ContentCard(title = if (recent.isEmpty()) "Preencher" else "Preencher com um contato ou recente") {
                        ListRow("Escolher dos contatos", icon = "Contact", iconTint = c.accent, titleColor = c.accent, onClick = {
                            val type = if (value.channel == Channel.EMAIL) ContactsContract.CommonDataKinds.Email.CONTENT_TYPE else ContactsContract.CommonDataKinds.Phone.CONTENT_TYPE
                            runCatching { contacts.launch(Intent(Intent.ACTION_PICK).setType(type)) }
                        })
                        recent.take(5).forEach { item ->
                            ListDivider(inset = 56.dp)
                            ListRow(item.name, supporting = item.subtitle, icon = "CircleUser", onClick = {
                                val filled = DraftRecipient.fromRecent(item)
                                settle(value.copy(name = filled.name, email = filled.email, phone = filled.phone, channel = filled.channel, authMethod = filled.authMethod))
                            }, testTag = "recent-${item.id}")
                        }
                    }
                }

                if (!isNew) {
                    OdsButton(
                        "Remover destinatário", {
                            onDelete()
                            onClose()
                        },
                        Modifier.fillMaxWidth().testTagged("remove-recipient"), kind = ButtonKind.SECONDARY, danger = true, icon = "Trash",
                    )
                }
            }
        }
    }
}

/** Os contatos com o nome digitado: o nome e, embaixo, o e-mail, o celular e a empresa, que distinguem homônimos. */
@Composable
private fun Suggestions(contacts: List<Contact>, onPick: (Contact) -> Unit) {
    if (contacts.isEmpty()) return
    val shape = MaterialTheme.shapes.medium
    Column(Modifier.clip(shape).border(1.dp, Ods.colors.outlineVariant, shape)) {
        contacts.forEachIndexed { index, contact ->
            if (index > 0) ListDivider(inset = 56.dp)
            ListRow(
                contact.name, supporting = listOfNotNull(contact.email, contact.phone?.let { PhoneNumber.format(it) }, contact.company).joinToString(" · ").ifEmpty { null },
                icon = "CircleUser", onClick = { onPick(contact) }, testTag = "suggestion-${contact.id}",
            )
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

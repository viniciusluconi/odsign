package br.com.odsign.app.ui.contacts

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import br.com.odsign.app.AppModel
import br.com.odsign.app.ui.components.Avatar
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.ConfirmDialog
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.EmptyState
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.ListRow
import br.com.odsign.app.ui.components.LoadMoreAtTheEnd
import br.com.odsign.app.ui.components.LoadingView
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsTextField
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.PagedModel
import br.com.odsign.app.ui.components.Refreshable
import br.com.odsign.app.ui.components.SearchPill
import br.com.odsign.app.ui.components.cardSegment
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.pagedFooter
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.shell.FocusBar
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.models.Contact
import br.com.odsign.core.models.ContactInput
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

/** Contatos (Contacts/Index.vue): a agenda da conta com a busca, Adicionar contato, editar e excluir (de vez). */
@Composable
fun ContactsPage(app: AppModel) {
    var search by remember { mutableStateOf("") }
    val pages = remember { PagedModel<Contact, String>({ it.id }) { app, text, cursor -> app.api.contacts(text, cursor?.toInt() ?: 1).slice } }
    var editing by remember { mutableStateOf<Contact?>(null) }
    var adding by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) {
        snapshotFlow { search }.distinctUntilChanged().collectLatest { text ->
            if (text.isNotEmpty()) delay(300)
            pages.reload(app, text)
        }
    }
    LoadMoreAtTheEnd(app, pages)
    val c = Ods.colors
    Refreshable(pages.refreshing, onRefresh = { scope.launch { pages.refresh(app) } }) {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
            LazyColumn(
                Modifier.contentWidth().fillMaxSize().testTagged("contacts"),
                state = pages.scroll,
                contentPadding = PaddingValues(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 24.dp),
            ) {
                item {
                    PageHeader("Contatos", actions = {
                        OdsButton("Adicionar contato", { adding = true }, icon = "UserPlus", testTag = "contact-add")
                    })
                }
                item { SearchPill(search, { search = it }, "Pesquisar por nome, e-mail ou empresa", Modifier.padding(vertical = 16.dp), onClear = { search = "" }) }
                pages.error?.let { error ->
                    item { Callout(error, Modifier.padding(bottom = 16.dp), actionTitle = "Tentar de novo", action = { scope.launch { pages.refresh(app) } }) }
                }
                val list = pages.items
                when {
                    pages.loading && list.isEmpty() -> item { LoadingView(Modifier.padding(top = 48.dp)) }
                    pages.isEmpty -> item {
                        ContentCard {
                            EmptyState(
                                "UserRound", if (search.isEmpty()) "Nenhum contato ainda" else "Nada encontrado para “$search”.",
                                if (search.isEmpty()) "Guarde quem recebe os seus envelopes para preencher os destinatários mais rápido." else null,
                            )
                        }
                    }
                    else -> itemsIndexed(list, key = { _, contact -> contact.id }) { index, contact ->
                        Column(Modifier.fillMaxWidth().cardSegment(index == 0, index == list.lastIndex, c.card, c.outlineVariant)) {
                            ListRow(
                                contact.name,
                                supporting = listOfNotNull(contact.email, contact.phone?.let { PhoneNumber.format(it) }, contact.company).joinToString("\n").ifEmpty { null },
                                leading = { Avatar(contact.name, contact.id) },
                                onClick = { editing = contact },
                                testTag = "contact-${contact.id}",
                            )
                            if (index < list.lastIndex) ListDivider(inset = 72.dp)
                        }
                    }
                }
                pagedFooter(pages) { scope.launch { pages.loadMore(app) } }
                item { Box(Modifier.navigationBarsPadding()) }
            }
        }
    }
    if (adding || editing != null) {
        ContactEditor(app, editing, onClose = {
            adding = false
            editing = null
        }, onSaved = { scope.launch { pages.refresh(app) } })
    }
}

/** Adicionar ou editar um contato (tela cheia por cima): nome, e-mail, celular, CPF ou CNPJ e empresa; Excluir de vez. */
@Composable
private fun ContactEditor(app: AppModel, contact: Contact?, onClose: () -> Unit, onSaved: () -> Unit) {
    var input by remember { mutableStateOf(contact?.let(::ContactInput) ?: ContactInput()) }
    var errors by remember { mutableStateOf<Map<String, String>>(emptyMap()) }
    // O aviso do app fica atrás desta tela: o erro que não é de um campo aparece aqui.
    var error by remember { mutableStateOf<String?>(null) }
    var saving by remember { mutableStateOf(false) }
    var confirmDelete by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    fun save() = scope.launch {
        error = null
        errors = input.problems
        if (errors.isNotEmpty()) return@launch
        saving = true
        try {
            if (contact == null) app.api.createContact(input) else app.api.updateContact(contact.id, input)
            app.show(if (contact == null) "Contato adicionado." else "Contato atualizado.")
            onSaved()
            onClose()
        } catch (failure: ApiError.Validation) {
            errors = failure.errors.mapValues { it.value.firstOrNull().orEmpty() }
            if (errors.isEmpty()) error = failure.message
        } catch (failure: Exception) {
            error = app.message(failure)
        } finally {
            saving = false
        }
    }

    Dialog(onDismissRequest = onClose, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        BackHandler(onBack = onClose)
        Column(Modifier.fillMaxSize().background(Ods.colors.canvas)) {
            FocusBar(if (contact == null) "Novo contato" else "Contato", onClose, closeLabel = "Cancelar") {
                OdsButton("Salvar", ::save, Modifier.padding(end = 12.dp), enabled = input.name.isNotBlank(), loading = saving, testTag = "contact-save")
            }
            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding().navigationBarsPadding().padding(PageGutter),
                verticalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                error?.let { Callout(it) }
                OdsTextField(
                    input.name, { input = input.copy(name = it) }, "Nome", error = errors["name"], capitalization = KeyboardCapitalization.Words,
                    imeAction = ImeAction.Next, testTag = "contact-name",
                )
                OdsTextField(
                    input.email, { input = input.copy(email = it.trim()) }, "E-mail (opcional)", error = errors["email"], keyboardType = KeyboardType.Email,
                    capitalization = KeyboardCapitalization.None, autoCorrect = false, imeAction = ImeAction.Next, testTag = "contact-email",
                )
                OdsTextField(
                    input.phone, { input = input.copy(phone = PhoneNumber.typing(it)) }, "Celular com DDD (opcional)", error = errors["phone"],
                    keyboardType = KeyboardType.Phone, imeAction = ImeAction.Next, testTag = "contact-phone",
                )
                // O CNPJ também tem letras.
                OdsTextField(
                    input.taxId, { input = input.copy(taxId = it) }, "CPF ou CNPJ (opcional)", error = errors["tax_id"], keyboardType = KeyboardType.Ascii,
                    capitalization = KeyboardCapitalization.Characters, autoCorrect = false, imeAction = ImeAction.Next, testTag = "contact-tax-id",
                )
                OdsTextField(
                    input.company, { input = input.copy(company = it) }, "Empresa (opcional)", error = errors["company"], capitalization = KeyboardCapitalization.Words,
                )
                if (contact != null) {
                    OdsButton(
                        "Excluir contato", { confirmDelete = true }, Modifier.fillMaxWidth().padding(top = 16.dp), kind = ButtonKind.SECONDARY,
                        danger = true, icon = "Trash", testTag = "contact-delete",
                    )
                }
            }
        }
        if (confirmDelete && contact != null) {
            ConfirmDialog(
                title = "Excluir o contato?",
                message = "${contact.name} sai da agenda da conta de vez. Não dá para desfazer.",
                confirm = "Excluir",
                destructive = true,
                onConfirm = {
                    scope.launch {
                        try {
                            app.api.deleteContact(contact.id)
                            app.show("Contato excluído.")
                            onSaved()
                            onClose()
                        } catch (failure: Exception) {
                            error = app.message(failure)
                        }
                    }
                },
                onDismiss = { confirmDelete = false },
            )
        }
    }
}

package br.com.odsign.app.ui.templates

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.design.Icon
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.Chip
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.EmptyState
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.ListRow
import br.com.odsign.app.ui.components.LoadMoreAtTheEnd
import br.com.odsign.app.ui.components.LoadingView
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsIconButton
import br.com.odsign.app.ui.components.OdsTextField
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.PagedModel
import br.com.odsign.app.ui.components.PhoneField
import br.com.odsign.app.ui.components.Refreshable
import br.com.odsign.app.ui.components.SearchPill
import br.com.odsign.app.ui.components.SegmentedControl
import br.com.odsign.app.ui.components.cardSegment
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.pagedFooter
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.api.SendKey
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.EmailAddress
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.TemplateDetail
import br.com.odsign.core.models.TemplateRecipient
import br.com.odsign.core.models.TemplateRole
import br.com.odsign.core.models.TemplateRow
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

/** A lista e a busca ficam guardadas ao trocar de página ou voltar de um modelo. */
class TemplateListModel {
    var search by mutableStateOf("")
    val pages = PagedModel<TemplateRow, String>({ it.id }) { app, text, cursor -> app.api.templates(text, cursor?.toInt() ?: 1).slice }
}

/** Modelos (Templates/Index.vue): a lista da conta com a busca; o toque abre o modelo. Criar e editar seguem no site. */
@Composable
fun TemplatesPage(app: AppModel, model: TemplateListModel) {
    val search = model.search
    val pages = model.pages
    val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) {
        snapshotFlow { model.search }.distinctUntilChanged().collectLatest { text ->
            if (text.isNotEmpty()) delay(300)
            pages.reload(app, text)
        }
    }
    LoadMoreAtTheEnd(app, pages)
    Refreshable(pages.refreshing, onRefresh = { scope.launch { pages.refresh(app) } }) {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
            LazyColumn(
                Modifier.contentWidth().fillMaxSize().testTagged("templates"),
                state = pages.scroll,
                contentPadding = PaddingValues(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 24.dp),
            ) {
                item { PageHeader("Modelos", description = "Use um modelo para enviar o mesmo documento com os papéis já definidos.") }
                item { SearchPill(search, { model.search = it }, "Pesquisar modelos", Modifier.padding(vertical = 16.dp), onClear = { model.search = "" }) }
                pages.error?.let { error ->
                    item { Callout(error, Modifier.padding(bottom = 16.dp), actionTitle = "Tentar de novo", action = { scope.launch { pages.refresh(app) } }) }
                }
                val list = pages.items
                when {
                    pages.loading && list.isEmpty() -> item { LoadingView(Modifier.padding(top = 48.dp)) }
                    pages.isEmpty -> item {
                        ContentCard {
                            EmptyState(
                                "LayoutTemplate", if (search.isEmpty()) "Nenhum modelo ainda" else "Nada encontrado para “$search”.",
                                if (search.isEmpty()) "Crie os modelos no ODSign pelo navegador, em Modelos." else null,
                            )
                        }
                    }
                    else -> itemsIndexed(list, key = { _, row -> row.id }) { index, row ->
                        val c = Ods.colors
                        Column(Modifier.fillMaxWidth().cardSegment(index == 0, index == list.lastIndex, c.card, c.outlineVariant)) {
                            ListRow(
                                row.name,
                                supporting = listOfNotNull(
                                    row.roles.takeIf { it.isNotEmpty() }?.joinToString(", "),
                                    "${row.documents} ${if (row.documents == 1) "documento" else "documentos"} · usado ${row.uses} ${if (row.uses == 1) "vez" else "vezes"}",
                                ).joinToString("\n"),
                                icon = "LayoutTemplate", iconTint = c.accent,
                                trailing = { Icon("ChevronRight", size = 20.dp, tint = c.onSurfaceVariant) },
                                onClick = { app.push(Route.Template(row.id)) },
                                testTag = "template-${row.id}",
                            )
                            if (index < list.lastIndex) ListDivider(inset = 56.dp)
                        }
                    }
                }
                pagedFooter(pages) { scope.launch { pages.loadMore(app) } }
                item { Box(Modifier.navigationBarsPadding()) }
            }
        }
    }
}

/** O máximo de pessoas num envelope. */
private const val MAX_PEOPLE = 50

/** Quem recebe, no formulário de Usar modelo: a pessoa de um papel ou, no modelo só com o documento, a que for adicionada. */
private class RoleInput(val role: TemplateRole? = null, name: String = "", email: String = "", phone: String = "", channel: Channel = Channel.EMAIL) {
    var name by mutableStateOf(name)
    var email by mutableStateOf(email)
    var phone by mutableStateOf(phone)
    var channel by mutableStateOf(channel)
}

/**
 * O modelo: documentos e papéis; Usar modelo pede, para cada papel, o nome, a forma de envio e o e-mail ou o celular e
 * envia o envelope (o mesmo Usar do site, já com o envio).
 */
@Composable
fun TemplatePage(app: AppModel, id: String) {
    var template by remember(id) { mutableStateOf<TemplateDetail?>(null) }
    var error by remember(id) { mutableStateOf<String?>(null) }
    var errors by remember(id) { mutableStateOf<Map<String, String>>(emptyMap()) }
    var sending by remember(id) { mutableStateOf(false) }
    var attempt by remember(id) { mutableIntStateOf(0) }
    val roles = remember(id) { mutableStateListOf<RoleInput>() }
    val sendKey = remember(id) { SendKey<List<TemplateRecipient>>() }
    val c = Ods.colors
    val channels = Channel.entries.filter { app.me?.capabilities?.isAvailable(it) ?: (it == Channel.EMAIL) }
    fun blank() = RoleInput(channel = app.me?.capabilities?.defaultChannel ?: Channel.EMAIL)
    LaunchedEffect(id, attempt) {
        error = null
        try {
            val detail = app.api.template(id)
            template = detail
            roles.clear()
            roles += detail.recipients.map { r ->
                RoleInput(r, r.name.orEmpty(), r.email.orEmpty(), PhoneNumber.editable(r.phone), Channel.from(r.channel) ?: Channel.EMAIL)
            }.ifEmpty { listOf(blank()) }
        } catch (failure: Exception) {
            error = app.message(failure)
        }
    }
    fun tellIfGone(text: String) {
        if (app.stack.lastOrNull() != Route.Template(id)) app.show(text, isError = true)
    }
    // Pelo processo do app: sair da página no meio do envio não esconde como ele terminou.
    fun send() = app.launch {
        sending = true
        errors = emptyMap()
        error = null
        try {
            // Só o campo da forma de envio aparece na tela. O do outro vai se estiver certo: pela metade, a pessoa não teria como corrigir.
            val people = roles.map { r ->
                val byEmail = r.channel == Channel.EMAIL
                val email = r.email.trim().takeIf { it.isNotEmpty() && (byEmail || EmailAddress.isValid(it)) }
                val phone = if (byEmail) PhoneNumber.normalize(r.phone)?.let { "+$it" } else PhoneNumber.sendable(r.phone)
                TemplateRecipient(r.name.trim(), email, phone, r.channel.raw, r.role?.id)
            }
            val sent = app.api.useTemplate(id, people, key = sendKey.of(people))
            app.show("Envelope enviado.")
            if (app.stack.lastOrNull() == Route.Template(id)) {
                app.back()
                app.push(Route.Envelope(sent.id))
            }
        } catch (failure: ApiError.Validation) {
            errors = failure.errors.mapValues { it.value.firstOrNull().orEmpty() }
            error = failure.message
            tellIfGone(failure.message)
        } catch (failure: Exception) {
            val text = app.sendingMessage(failure)
            error = text
            tellIfGone(text)
        } finally {
            sending = false
        }
    }
    val detail = template
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
        if (detail == null) {
            error?.let { Callout(it, Modifier.padding(PageGutter), actionTitle = "Tentar de novo", action = { attempt += 1 }) } ?: LoadingView()
            return@Box
        }
        Column(
            Modifier.contentWidth().fillMaxSize().verticalScroll(rememberScrollState()).imePadding().testTagged("template")
                .padding(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 24.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            PageHeader(detail.name, description = detail.description)
            ContentCard(title = if (detail.documentsList.size == 1) "Documento" else "Documentos") {
                detail.documentsList.forEachIndexed { index, document ->
                    if (index > 0) ListDivider(inset = 56.dp)
                    ListRow(document.name, supporting = document.pages?.let { "$it ${if (it == 1) "página" else "páginas"}" }, icon = "FilePdf", iconTint = c.accent)
                }
            }
            error?.let { Callout(it) }
            ContentCard(title = "Quem recebe", description = if (detail.signingOrder) "Na ordem da lista: cada pessoa recebe o convite depois da anterior." else null) {
                // O modelo só com o documento, sem papéis: quem recebe é dito aqui, como em Preparar.
                val choosesPeople = detail.recipients.isEmpty()
                roles.forEachIndexed { index, input ->
                    if (index > 0) ListDivider()
                    Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        input.role?.let { Chip(it.role, Tone.ACCENT) }
                        if (choosesPeople && roles.size > 1) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text("Destinatário ${index + 1}", style = MaterialTheme.typography.titleSmall, color = c.onSurface, modifier = Modifier.weight(1f))
                                OdsIconButton("Trash", "Remover o destinatário ${index + 1}", { roles.remove(input) }, Modifier.testTagged("role-$index-remove"))
                            }
                        }
                        OdsTextField(
                            input.name, { input.name = it }, "Nome", capitalization = KeyboardCapitalization.Words,
                            error = errors["recipients.$index.name"], testTag = "role-$index-name",
                        )
                        if (channels.size > 1) {
                            SegmentedControl(channels.map { it.label }, channels.indexOf(input.channel).coerceAtLeast(0), { input.channel = channels[it] }, icons = channels.map { it.icon })
                        }
                        if (input.channel == Channel.EMAIL) {
                            OdsTextField(
                                input.email, { input.email = it.trim() }, "E-mail", keyboardType = KeyboardType.Email,
                                capitalization = KeyboardCapitalization.None, autoCorrect = false, error = errors["recipients.$index.email"], testTag = "role-$index-email",
                            )
                        } else {
                            PhoneField(input.phone, { input.phone = it }, "Celular com DDD", error = errors["recipients.$index.phone"], testTag = "role-$index-phone")
                        }
                    }
                }
                if (choosesPeople && roles.size < MAX_PEOPLE) {
                    ListDivider()
                    ListRow(
                        "Adicionar destinatário", icon = "UserPlus", iconTint = c.accent, titleColor = c.accent, onClick = { roles += blank() },
                        testTag = "add-person",
                    )
                }
            }
            OdsButton(
                "Usar modelo e enviar", ::send, Modifier.fillMaxWidth(), icon = "SendFilled",
                enabled = app.me?.user?.canSend == true && roles.all { it.name.isNotBlank() }, loading = sending, testTag = "use-template",
            )
            if (app.me?.user?.canSend != true) {
                Text("O seu perfil não envia envelopes. Fale com o administrador da conta.", style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant, maxLines = 2, overflow = TextOverflow.Ellipsis)
            }
            Box(Modifier.navigationBarsPadding())
        }
    }
}

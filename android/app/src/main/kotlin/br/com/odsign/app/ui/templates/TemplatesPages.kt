package br.com.odsign.app.ui.templates

import androidx.compose.foundation.clickable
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
import br.com.odsign.app.ui.components.OdsTextField
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.PagedModel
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
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.TemplateDetail
import br.com.odsign.core.models.TemplateRecipient
import br.com.odsign.core.models.TemplateRow
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

/** Modelos (Templates/Index.vue): a lista da conta com a busca; o toque abre o modelo. Criar e editar seguem no site. */
@Composable
fun TemplatesPage(app: AppModel) {
    var search by remember { mutableStateOf("") }
    val pages = remember { PagedModel<TemplateRow, String>({ it.id }) { app, text, cursor -> app.api.templates(text, cursor?.toInt() ?: 1).slice } }
    val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) {
        snapshotFlow { search }.distinctUntilChanged().collectLatest { text ->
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
                item { SearchPill(search, { search = it }, "Pesquisar modelos", Modifier.padding(vertical = 16.dp), onClear = { search = "" }) }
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

/** Quem ocupa um papel no formulário de Usar modelo. */
private class RoleInput(name: String, email: String, phone: String, channel: Channel) {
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
    LaunchedEffect(id, attempt) {
        error = null
        try {
            val detail = app.api.template(id)
            template = detail
            roles.clear()
            roles += detail.recipients.map { r ->
                RoleInput(r.name.orEmpty(), r.email.orEmpty(), PhoneNumber.editable(r.phone), Channel.from(r.channel) ?: Channel.EMAIL)
            }
        } catch (failure: Exception) {
            error = app.message(failure)
        }
    }
    // Pelo processo do app: sair da página no meio do envio não esconde como ele terminou.
    fun send() = app.launch {
        sending = true
        errors = emptyMap()
        error = null
        try {
            val people = roles.map { r ->
                TemplateRecipient(
                    r.name.trim(), r.email.trim().ifEmpty { null }, PhoneNumber.normalize(r.phone)?.let { "+$it" }, r.channel.raw,
                )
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
        } catch (failure: Exception) {
            val text = app.sendingMessage(failure)
            error = text
            if (app.stack.lastOrNull() != Route.Template(id)) app.show(text, isError = true)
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
                detail.recipients.forEachIndexed { index, role ->
                    val input = roles.getOrNull(index) ?: return@forEachIndexed
                    if (index > 0) ListDivider()
                    Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Chip(role.role, Tone.ACCENT)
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
                            OdsTextField(
                                input.phone, { input.phone = PhoneNumber.typing(it) }, "Celular com DDD", keyboardType = KeyboardType.Phone,
                                error = errors["recipients.$index.phone"], testTag = "role-$index-phone",
                            )
                        }
                    }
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

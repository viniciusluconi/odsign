package br.com.odsign.app.features.envelopes

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.design.EmptyState
import br.com.odsign.app.design.FormRow
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.IconButton
import br.com.odsign.app.design.LargeTitle
import br.com.odsign.app.design.ListDivider
import br.com.odsign.app.design.LoadingView
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.ProgressBar
import br.com.odsign.app.design.Refreshable
import br.com.odsign.app.design.Spinner
import br.com.odsign.app.design.StatusBarSpacer
import br.com.odsign.app.design.StatusPill
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.medium
import br.com.odsign.app.design.semibold
import br.com.odsign.app.design.testTagged
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.PageMeta
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

class EnvelopeListModel {
    var items by mutableStateOf<List<EnvelopeRow>>(emptyList())
    var meta by mutableStateOf<PageMeta?>(null)
    var search by mutableStateOf("")
    var error by mutableStateOf<String?>(null)
    var loading by mutableStateOf(false)
    var loadingMore by mutableStateOf(false)
    var refreshing by mutableStateOf(false)
    val list = LazyListState()
    private var loadedKey: String? = null

    suspend fun reload(app: AppModel) {
        val key = "${app.envelopesFilter.raw}|$search"
        loading = items.isEmpty() || loadedKey != key
        try {
            val page = app.api.envelopes(app.envelopesFilter, search, 1)
            items = page.data
            meta = page.meta
            if (loadedKey != key) list.scrollToItem(0)
            loadedKey = key
            error = null
        } catch (error: CancellationException) {
            // Nova busca começou antes desta terminar.
            throw error
        } catch (error: Exception) {
            this.error = app.message(error)
        } finally {
            loading = false
        }
    }

    suspend fun loadMore(app: AppModel) {
        val meta = meta ?: return
        if (!meta.hasMore || loadingMore) return
        loadingMore = true
        try {
            val page = app.api.envelopes(app.envelopesFilter, search, meta.page + 1)
            val known = items.map { it.id }.toSet()
            items = items + page.data.filter { it.id !in known }
            this.meta = page.meta
        } catch (error: Exception) {
            this.error = app.message(error)
        } finally {
            loadingMore = false
        }
    }
}

/** Envelopes: filtros (os mesmos números do Início), busca por assunto ou destinatário, páginas sob demanda. */
@Composable
fun EnvelopesScreen(app: AppModel, model: EnvelopeListModel) {
    val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) {
        snapshotFlow { app.envelopesFilter to model.search }.distinctUntilChanged().collectLatest { (_, search) ->
            if (search.isNotEmpty()) delay(350)
            model.reload(app)
        }
    }
    LaunchedEffect(model.list) {
        snapshotFlow { model.list.layoutInfo.visibleItemsInfo.lastOrNull()?.index to model.list.layoutInfo.totalItemsCount }
            .distinctUntilChanged()
            .collectLatest { (last, total) -> if (last != null && total > 0 && last >= total - 2) model.loadMore(app) }
    }
    Column(Modifier.fillMaxSize().background(Theme.background)) {
        StatusBarSpacer()
        LargeTitle("Envelopes") {
            if (app.me?.user?.canSend == true) {
                IconButton("Plus", "Enviar documento", { app.startNewEnvelope() })
            }
        }
        SearchField(model.search, { model.search = it }, "Assunto, nome ou e-mail", Modifier.padding(horizontal = 16.dp, vertical = 4.dp))
        FilterBar(app.envelopesFilter) { app.envelopesFilter = it }
        Refreshable(model.refreshing, onRefresh = {
            scope.launch {
                model.refreshing = true
                model.reload(app)
                model.refreshing = false
            }
        }) {
            Box(Modifier.fillMaxSize()) {
                LazyColumn(Modifier.fillMaxSize().background(Color.White), state = model.list) {
                    model.error?.let { error ->
                        item {
                            Box(Modifier.background(Theme.background).padding(16.dp)) {
                                NoticeBanner(error, actionTitle = "Tentar de novo") { scope.launch { model.reload(app) } }
                            }
                        }
                    }
                    items(model.items, key = { it.id }) { row ->
                        FormRow(onClick = { app.push(Route.Envelope(row.id)) }, vertical = 6.dp, modifier = Modifier.testTagged("row-${row.id}")) {
                            EnvelopeRowView(row)
                        }
                        ListDivider()
                    }
                    if (model.loadingMore) {
                        item { Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) { Spinner() } }
                    }
                }
                if (model.loading && model.items.isEmpty()) {
                    LoadingView(modifier = Modifier.background(Theme.background))
                } else if (model.items.isEmpty() && model.error == null) {
                    Box(Modifier.fillMaxSize().background(Theme.background).padding(top = 60.dp), contentAlignment = Alignment.TopCenter) {
                        EmptyState(
                            icon = if (model.search.isEmpty()) "Inbox" else "Search",
                            title = if (model.search.isEmpty()) app.envelopesFilter.emptyMessage else "Nada encontrado para “${model.search}”.",
                            message = if (model.search.isEmpty()) null else "Busque pelo assunto ou pelo nome ou e-mail de um destinatário.",
                        )
                    }
                }
            }
        }
    }
}

/** Campo de busca (o searchable do iPhone). */
@Composable
fun SearchField(value: String, onValueChange: (String) -> Unit, placeholder: String, modifier: Modifier = Modifier) {
    Row(
        modifier.fillMaxWidth().heightIn(min = 40.dp).clip(RoundedCornerShape(Theme.radiusControl)).background(Theme.rascunho).padding(horizontal = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon("Search", size = 16.dp, tint = Theme.ink500)
        Spacer(Modifier.width(8.dp))
        BasicTextField(
            value = value,
            onValueChange = onValueChange,
            singleLine = true,
            textStyle = Type.body.copy(color = Theme.ink900),
            cursorBrush = SolidColor(Theme.accent),
            keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
            modifier = Modifier.weight(1f).padding(vertical = 9.dp).semantics { contentDescription = placeholder }.testTagged("search"),
            decorationBox = { inner ->
                Box {
                    if (value.isEmpty()) Text(placeholder, style = Type.body, color = Theme.ink500, maxLines = 1)
                    inner()
                }
            },
        )
        if (value.isNotEmpty()) {
            Box(Modifier.clip(CircleShape).clickable { onValueChange("") }.padding(4.dp).semantics { contentDescription = "Limpar a busca" }) {
                Icon("CircleX", size = 16.dp, tint = Theme.ink500)
            }
        }
    }
}

/** Filtros em pílulas roláveis. */
@Composable
fun FilterBar(selection: EnvelopeFilter, onSelect: (EnvelopeFilter) -> Unit) {
    LazyRow(contentPadding = PaddingValues(horizontal = 16.dp, vertical = 10.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        items(EnvelopeFilter.entries) { filter ->
            val active = selection == filter
            Text(
                filter.label,
                style = Type.subheadline.medium(),
                color = if (active) Color.White else Theme.ink900,
                modifier = Modifier
                    .clip(CircleShape)
                    .background(if (active) Theme.accent else Color.White)
                    .border(1.dp, if (active) Theme.accent else Theme.linha, CircleShape)
                    .clickable { onSelect(filter) }
                    .padding(horizontal = 14.dp, vertical = 8.dp)
                    .semantics { selected = active }
                    .testTagged("filter-${filter.raw}"),
            )
        }
    }
}

/** Linha da lista: assunto, destinatários, situação, quem está com a vez e o prazo. */
@Composable
fun EnvelopeRowView(row: EnvelopeRow) {
    Column(Modifier.fillMaxWidth().padding(vertical = 6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Row(verticalAlignment = Alignment.Top) {
            Text(row.subject, style = Type.body.semibold(), color = Theme.ink900, maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
            Spacer(Modifier.width(8.dp))
            Text(Formatting.relative(row.updatedAt), style = Type.caption.medium(), color = Theme.ink500, modifier = Modifier.padding(top = 3.dp))
        }
        Text(row.recipients, style = Type.subheadline, color = Theme.ink700, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Row(verticalAlignment = Alignment.CenterVertically) {
            StatusPill(row.envelopeStatus, row.statusLabel)
            Spacer(Modifier.width(8.dp))
            Box(Modifier.weight(1f)) {
                if (row.isWaitingForMe) {
                    Text("Sua vez de assinar", style = Type.footnote.semibold(), color = Theme.accent, maxLines = 1, overflow = TextOverflow.Ellipsis)
                } else if (row.waitingFor != null) {
                    Text("Aguardando ${row.waitingFor}", style = Type.footnote.medium(), color = Theme.ink700, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
            val expiry = Formatting.expiry(row.expiresAt)
            if (row.envelopeStatus.isInProgress && Formatting.isExpiringSoon(row.expiresAt) && expiry != null) {
                Spacer(Modifier.width(8.dp))
                Text(expiry, style = Type.caption.medium(), color = Theme.warning600, maxLines = 1)
            }
        }
        if (row.envelopeStatus.isInProgress) {
            ProgressBar(row.progress / 100, Modifier.padding(top = 2.dp))
        }
    }
}

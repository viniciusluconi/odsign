package br.com.odsign.app.ui.envelopes

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.material3.MaterialTheme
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
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.EmptyState
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.LoadingView
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.ProgressBar
import br.com.odsign.app.ui.components.Refreshable
import br.com.odsign.app.ui.components.SearchPill
import br.com.odsign.app.ui.components.Spinner
import br.com.odsign.app.ui.components.StatusChip
import br.com.odsign.app.ui.components.cardSegment
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.PageMeta
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

/** O nome da situação no menu e no título da lista (o "Para você" da API é o "Aguardando você" do web). */
fun EnvelopeFilter.label(): String = when (this) {
    EnvelopeFilter.ALL -> "Todos os envelopes"
    EnvelopeFilter.ACTION -> "Aguardando você"
    else -> label
}

/** O filtro da lista na API: a pasta escolhida (`f{id}`) ou a situação. */
fun listKey(app: AppModel): String = app.envelopesFolder?.key ?: app.envelopesFilter.raw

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
        val key = "${listKey(app)}|$search"
        loading = items.isEmpty() || loadedKey != key
        try {
            val page = app.api.envelopes(listKey(app), search, 1)
            items = page.data
            meta = page.meta
            if (loadedKey != key) list.scrollToItem(0)
            loadedKey = key
            error = null
        } catch (error: CancellationException) {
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
            val page = app.api.envelopes(listKey(app), search, meta.page + 1)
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

/**
 * Envelopes: o título é a situação escolhida na gaveta (o web troca o título pela do submenu), a busca em pílula e a
 * lista num cartão (UiListPanel), com puxar para atualizar e as páginas sob demanda.
 */
@Composable
fun EnvelopesPage(app: AppModel, model: EnvelopeListModel) {
    val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) {
        snapshotFlow { listKey(app) to model.search }.distinctUntilChanged().collectLatest { (_, search) ->
            if (search.isNotEmpty()) delay(350)
            model.reload(app)
        }
    }
    LaunchedEffect(model.list) {
        snapshotFlow { model.list.layoutInfo.visibleItemsInfo.lastOrNull()?.index to model.list.layoutInfo.totalItemsCount }
            .distinctUntilChanged()
            .collectLatest { (last, total) -> if (last != null && total > 0 && last >= total - 2) model.loadMore(app) }
    }
    val filter = app.envelopesFilter
    val folder = app.envelopesFolder
    Refreshable(model.refreshing, onRefresh = {
        scope.launch {
            model.refreshing = true
            model.reload(app)
            model.refreshing = false
        }
    }) {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
            LazyColumn(
                Modifier.contentWidth().fillMaxSize().testTagged("envelopes"),
                state = model.list,
                contentPadding = PaddingValues(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 24.dp),
            ) {
                item {
                    PageHeader(
                        folder?.name ?: filter.label(),
                        actions = if (app.me?.user?.canSend == true) {
                            { OdsButton("Enviar documento", { app.startNewEnvelope() }, kind = ButtonKind.PRIMARY, icon = "SendFilled", testTag = "envelopes-send") }
                        } else {
                            null
                        },
                    )
                }
                item {
                    SearchPill(
                        model.search, { model.search = it }, "Pesquisar por assunto, nome ou e-mail",
                        Modifier.padding(top = 16.dp, bottom = 16.dp), testTag = "envelopes-search", onClear = { model.search = "" },
                    )
                }
                model.error?.let { error ->
                    item { Callout(error, Modifier.padding(bottom = 16.dp), actionTitle = "Tentar de novo", action = { scope.launch { model.reload(app) } }) }
                }
                when {
                    model.loading && model.items.isEmpty() -> item { LoadingView(Modifier.padding(top = 48.dp)) }
                    model.items.isEmpty() && model.error == null -> item {
                        ContentCard {
                            EmptyState(
                                icon = if (model.search.isEmpty()) "Inbox" else "Search",
                                title = if (model.search.isEmpty()) (if (folder != null) "Nenhum envelope nesta pasta." else filter.emptyMessage) else "Nada encontrado para “${model.search}”.",
                                message = if (model.search.isEmpty()) null else "Pesquise pelo assunto ou pelo nome ou e-mail de um destinatário.",
                            )
                        }
                    }
                    else -> itemsIndexed(model.items, key = { _, row -> row.id }) { index, row ->
                        EnvelopeListCell(row, index == 0, index == model.items.lastIndex) { app.push(Route.Envelope(row.id)) }
                    }
                }
                if (model.loadingMore) {
                    item { Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) { Spinner() } }
                }
                item { Box(Modifier.navigationBarsPadding()) }
            }
        }
    }
}

/** Uma linha da lista dentro do cartão contínuo (o primeiro e o último fecham os cantos). */
@Composable
fun EnvelopeListCell(row: EnvelopeRow, first: Boolean, last: Boolean, onClick: () -> Unit) {
    val c = Ods.colors
    Column(Modifier.fillMaxWidth().cardSegment(first, last, c.card, c.outlineVariant)) {
        Box(Modifier.fillMaxWidth().clickable(onClick = onClick).testTagged("row-${row.id}")) { EnvelopeRowView(row) }
        if (!last) ListDivider()
    }
}

/** Linha do envelope: assunto, destinatários, o chip da situação, quem falta ou "Sua vez de assinar", o prazo e o progresso. */
@Composable
fun EnvelopeRowView(row: EnvelopeRow) {
    val c = Ods.colors
    Column(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Row(verticalAlignment = Alignment.Top) {
            Text(row.subject, style = MaterialTheme.typography.titleSmall, color = c.onSurface, maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
            Spacer(Modifier.width(8.dp))
            Text(Formatting.relative(row.updatedAt), style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant, modifier = Modifier.padding(top = 2.dp))
        }
        Text(row.recipients, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Row(verticalAlignment = Alignment.CenterVertically) {
            StatusChip(row.envelopeStatus, row.statusLabel)
            Spacer(Modifier.width(8.dp))
            Box(Modifier.weight(1f)) {
                if (row.isWaitingForMe) {
                    Text("Sua vez de assinar", style = MaterialTheme.typography.labelLarge, color = c.accent, maxLines = 1, overflow = TextOverflow.Ellipsis)
                } else if (row.waitingFor != null) {
                    Text("Falta ${row.waitingFor}", style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
            val expiry = Formatting.expiry(row.expiresAt)
            if (row.envelopeStatus.isInProgress && Formatting.isExpiringSoon(row.expiresAt) && expiry != null) {
                Spacer(Modifier.width(8.dp))
                Text(expiry, style = MaterialTheme.typography.labelMedium, color = c.warning, maxLines = 1)
            }
        }
        if (row.envelopeStatus.isInProgress) {
            ProgressBar(row.progress / 100, Modifier.padding(top = 4.dp))
        }
    }
}

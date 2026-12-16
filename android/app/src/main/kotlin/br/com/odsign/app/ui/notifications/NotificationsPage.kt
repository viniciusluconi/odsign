package br.com.odsign.app.ui.notifications

import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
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
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.ConfirmDialog
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.EmptyState
import br.com.odsign.app.ui.components.IconCircle
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.LoadingView
import br.com.odsign.app.ui.components.MenuItem
import br.com.odsign.app.ui.components.OdsIconButton
import br.com.odsign.app.ui.components.OdsMenu
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.PageTabs
import br.com.odsign.app.ui.components.Refreshable
import br.com.odsign.app.ui.components.Spinner
import br.com.odsign.app.ui.components.SwipeAction
import br.com.odsign.app.ui.components.SwipeRow
import br.com.odsign.app.ui.components.UnreadDot
import br.com.odsign.app.ui.components.cardSegment
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.models.AppNotification
import br.com.odsign.core.models.NotificationAction
import br.com.odsign.core.models.NotificationFilter
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

class NotificationsModel {
    var items by mutableStateOf<List<AppNotification>>(emptyList())
    var next by mutableStateOf<String?>(null)
    var filter by mutableStateOf(NotificationFilter.ALL)
    var error by mutableStateOf<String?>(null)
    var loading by mutableStateOf(false)
    var loadingMore by mutableStateOf(false)
    var refreshing by mutableStateOf(false)
    val list = LazyListState()

    suspend fun load(app: AppModel) {
        loading = items.isEmpty()
        try {
            val page = app.api.notifications(filter)
            items = page.data
            next = page.next
            app.summary = page.summary
            error = null
        } catch (failure: Exception) {
            error = app.message(failure)
        } finally {
            loading = false
        }
    }

    suspend fun loadMore(app: AppModel) {
        val cursor = next ?: return
        if (loadingMore) return
        loadingMore = true
        try {
            val page = app.api.notifications(filter, cursor)
            val known = items.map { it.id }.toSet()
            items = items + page.data.filter { it.id !in known }
            next = page.next
        } catch (failure: Exception) {
            error = app.message(failure)
        } finally {
            loadingMore = false
        }
    }

    /** Abriu a página: o número do sino zera (os avisos continuam não lidos). */
    suspend fun markSeen(app: AppModel) {
        if (app.summary.unseen <= 0) return
        runCatching { app.api.markNotificationsSeen() }.onSuccess { app.summary = it }
    }

    suspend fun apply(action: NotificationAction, ids: List<Int>?, app: AppModel) {
        items = action.applied(items, ids, filter)
        try {
            app.summary = app.api.updateNotifications(action, ids).data
        } catch (failure: Exception) {
            app.show(failure)
            load(app)
        }
    }
}

/** Pedido de exclusão esperando a confirmação: um aviso ou, sem ids, "Excluir lidas". */
private data class PendingDelete(val ids: List<Int>?)

/**
 * Notificações (Notifications/Index.vue): o título com o menu ⋮ (Marcar todas como lidas e Excluir lidas), as abas
 * Todas e Não lidas e os avisos num cartão; lida, não lida e Excluir pelo gesto e pelo toque longo, sempre com a
 * confirmação antes de excluir (de vez, sem Arquivar).
 */
@Composable
fun NotificationsPage(app: AppModel, model: NotificationsModel) {
    val scope = rememberCoroutineScope()
    var menu by remember { mutableStateOf(false) }
    var deleting by remember { mutableStateOf<PendingDelete?>(null) }
    LaunchedEffect(Unit) {
        snapshotFlow { model.filter }.distinctUntilChanged().collectLatest {
            model.load(app)
            model.markSeen(app)
        }
    }
    LaunchedEffect(model.list) {
        snapshotFlow { model.list.layoutInfo.visibleItemsInfo.lastOrNull()?.index to model.list.layoutInfo.totalItemsCount }
            .distinctUntilChanged()
            .collectLatest { (last, total) -> if (last != null && total > 0 && last >= total - 2) model.loadMore(app) }
    }

    fun open(item: AppNotification) {
        if (!item.read) scope.launch { model.apply(NotificationAction.READ, listOf(item.id), app) }
        item.envelopeId?.let { app.push(Route.Envelope(it)) }
    }

    Column(Modifier.fillMaxSize()) {
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
            Column(Modifier.contentWidth().fillMaxWidth()) {
                PageHeader(
                    "Notificações", Modifier.padding(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 8.dp),
                    trailing = {
                        Box {
                            OdsIconButton("MoreVertical", "Mais ações", { menu = true }, Modifier.offset(x = 8.dp, y = (-4).dp).testTagged("notifications-more"))
                            OdsMenu(menu, { menu = false }, listOf(
                                MenuItem("Marcar todas como lidas", "CheckCheck", { scope.launch { model.apply(NotificationAction.READ, null, app) } }, tag = "notifications-read-all"),
                                MenuItem("Excluir lidas", "Trash", { deleting = PendingDelete(null) }, tag = "notifications-delete-read", danger = true),
                            ))
                        }
                    },
                )
                PageTabs(
                    NotificationFilter.entries.map { it.label }, NotificationFilter.entries.indexOf(model.filter),
                    { model.filter = NotificationFilter.entries[it] }, tags = NotificationFilter.entries.map { "notifications-${it.raw}" },
                )
            }
        }
        Refreshable(model.refreshing, onRefresh = {
            scope.launch {
                model.refreshing = true
                model.load(app)
                model.refreshing = false
            }
        }, Modifier.weight(1f)) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
                LazyColumn(
                    Modifier.contentWidth().fillMaxSize(),
                    state = model.list,
                    contentPadding = PaddingValues(start = PageGutter, end = PageGutter, top = 16.dp, bottom = 24.dp),
                ) {
                    model.error?.let { error ->
                        item { Callout(error, Modifier.padding(bottom = 16.dp), actionTitle = "Tentar de novo", action = { scope.launch { model.load(app) } }) }
                    }
                    when {
                        model.loading && model.items.isEmpty() -> item { LoadingView(Modifier.padding(top = 48.dp)) }
                        model.items.isEmpty() && model.error == null -> item {
                            ContentCard {
                                EmptyState(
                                    "Bell",
                                    if (model.filter == NotificationFilter.UNREAD) "Tudo lido por aqui" else "Nenhuma notificação",
                                    "Os avisos de assinaturas, recusas e prazos dos seus envelopes aparecem aqui.",
                                )
                            }
                        }
                        else -> itemsIndexed(model.items, key = { _, item -> item.id }) { index, item ->
                            val c = Ods.colors
                            Column(Modifier.fillMaxWidth().cardSegment(index == 0, index == model.items.lastIndex, c.card, c.outlineVariant)) {
                                SwipeRow(
                                    start = SwipeAction(if (item.read) "Não lida" else "Lida", "MailCheck", c.primary, c.onPrimary) {
                                        scope.launch { model.apply(if (item.read) NotificationAction.UNREAD else NotificationAction.READ, listOf(item.id), app) }
                                    },
                                    end = SwipeAction("Excluir", "Trash", c.danger, c.onDanger) { deleting = PendingDelete(listOf(item.id)) },
                                ) {
                                    NotificationRow(
                                        item,
                                        onClick = { open(item) },
                                        onAction = { action -> scope.launch { model.apply(action, listOf(item.id), app) } },
                                        onDelete = { deleting = PendingDelete(listOf(item.id)) },
                                    )
                                }
                                if (index < model.items.lastIndex) ListDivider(inset = 72.dp)
                            }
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

    deleting?.let { pending ->
        val single = pending.ids != null
        ConfirmDialog(
            title = if (single) "Excluir a notificação?" else "Excluir as notificações lidas?",
            message = if (single) "Ela sai da lista de vez. Não dá para desfazer." else "Todas as lidas saem da lista de vez. Não dá para desfazer.",
            confirm = "Excluir",
            onConfirm = { scope.launch { model.apply(NotificationAction.DELETE, pending.ids, app) } },
            onDismiss = { deleting = null },
            destructive = true,
        )
    }
}

/** Aviso: o ícone no círculo cinza-claro, o título (500 se não lido), o texto, quando e o ponto de não lida. */
@OptIn(ExperimentalFoundationApi::class)
@Composable
fun NotificationRow(item: AppNotification, onClick: () -> Unit, onAction: (NotificationAction) -> Unit, onDelete: () -> Unit) {
    val c = Ods.colors
    var menu by remember { mutableStateOf(false) }
    Box {
        Row(
            Modifier
                .fillMaxWidth()
                .combinedClickable(onClick = onClick, onLongClick = { menu = true }, onLongClickLabel = "Mais ações")
                .testTagged("notification-${item.id}")
                .padding(horizontal = 16.dp, vertical = 12.dp),
            horizontalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            IconCircle(item.iconName)
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Text(item.title, style = if (item.read) MaterialTheme.typography.bodyMedium else MaterialTheme.typography.titleSmall, color = c.onSurface)
                item.body?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant) }
                Text(Formatting.relative(item.createdAt), style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant)
            }
            if (!item.read) Box(Modifier.padding(top = 6.dp)) { UnreadDot() }
        }
        OdsMenu(menu, { menu = false }, listOf(
            MenuItem(if (item.read) "Marcar como não lida" else "Marcar como lida", "MailCheck", { onAction(if (item.read) NotificationAction.UNREAD else NotificationAction.READ) }),
            MenuItem("Excluir", "Trash", onDelete, tag = "notification-delete-${item.id}", danger = true),
        ))
    }
}

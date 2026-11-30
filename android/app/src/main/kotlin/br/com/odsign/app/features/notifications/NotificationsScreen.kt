package br.com.odsign.app.features.notifications

import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.foundation.lazy.items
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.design.EmptyState
import br.com.odsign.app.design.IconButton
import br.com.odsign.app.design.LargeTitle
import br.com.odsign.app.design.ListDivider
import br.com.odsign.app.design.LoadingView
import br.com.odsign.app.design.MenuItem
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.OdsMenu
import br.com.odsign.app.design.Refreshable
import br.com.odsign.app.design.SegmentedControl
import br.com.odsign.app.design.Spinner
import br.com.odsign.app.design.StatusBarSpacer
import br.com.odsign.app.design.SwipeAction
import br.com.odsign.app.design.SwipeRow
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.ToneCircle
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.UnreadDot
import br.com.odsign.app.design.medium
import br.com.odsign.app.design.semibold
import br.com.odsign.app.design.testTagged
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

    /** Abriu a aba: o número da aba zera (os avisos continuam não lidos). */
    suspend fun markSeen(app: AppModel) {
        if (app.summary.unseen <= 0) return
        runCatching { app.api.markNotificationsSeen() }.onSuccess { app.summary = it }
    }

    suspend fun apply(action: NotificationAction, ids: List<Int>?, app: AppModel) {
        val targets = (ids ?: items.map { it.id }).toSet()
        items = items.mapNotNull { item ->
            if (item.id !in targets) return@mapNotNull item
            when (action) {
                NotificationAction.READ -> item.marking(read = true)
                NotificationAction.UNREAD -> item.marking(read = false)
                NotificationAction.ARCHIVE -> if (filter == NotificationFilter.ARCHIVED) item.marking(read = true, archived = true) else null
                NotificationAction.UNARCHIVE -> if (filter == NotificationFilter.ARCHIVED) null else item.marking(archived = false)
            }
        }
        if (filter == NotificationFilter.UNREAD && action == NotificationAction.READ) {
            items = items.filterNot { it.id in targets }
        }
        try {
            app.summary = app.api.updateNotifications(action, ids).data
        } catch (failure: Exception) {
            app.show(failure)
            load(app)
        }
    }
}

/** Notificações: os avisos dos envelopes (os mesmos do sino do site), com lida, não lida e arquivar. */
@Composable
fun NotificationsScreen(app: AppModel, model: NotificationsModel) {
    val scope = rememberCoroutineScope()
    var menu by remember { mutableStateOf(false) }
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

    Column(Modifier.fillMaxSize().background(Theme.background)) {
        StatusBarSpacer()
        LargeTitle("Notificações") {
            Box {
                IconButton("MoreHorizontal", "Mais ações", { menu = true }, Modifier.testTagged("notifications-more"))
                OdsMenu(menu, { menu = false }, listOf(
                    MenuItem("Marcar todas como lidas", "CheckCheck", { scope.launch { model.apply(NotificationAction.READ, null, app) } }),
                    MenuItem("Arquivar as lidas", "Archive", { scope.launch { model.apply(NotificationAction.ARCHIVE, null, app) } }),
                ))
            }
        }
        Box(Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
            SegmentedControl(NotificationFilter.entries.map { it.label }, NotificationFilter.entries.indexOf(model.filter), { model.filter = NotificationFilter.entries[it] })
        }
        Refreshable(model.refreshing, onRefresh = {
            scope.launch {
                model.refreshing = true
                model.load(app)
                model.refreshing = false
            }
        }) {
            Box(Modifier.fillMaxSize()) {
                LazyColumn(Modifier.fillMaxSize().background(Color.White), state = model.list) {
                    model.error?.let { error ->
                        item {
                            Box(Modifier.background(Theme.background).padding(16.dp)) {
                                NoticeBanner(error, actionTitle = "Tentar de novo") { scope.launch { model.load(app) } }
                            }
                        }
                    }
                    items(model.items, key = { it.id }) { item ->
                        SwipeRow(
                            start = SwipeAction(if (item.read) "Não lida" else "Lida", "MailCheck", Theme.accent) {
                                scope.launch { model.apply(if (item.read) NotificationAction.UNREAD else NotificationAction.READ, listOf(item.id), app) }
                            },
                            end = SwipeAction(if (item.archived) "Desarquivar" else "Arquivar", if (item.archived) "ArchiveRestore" else "Archive", Theme.grafite) {
                                scope.launch { model.apply(if (item.archived) NotificationAction.UNARCHIVE else NotificationAction.ARCHIVE, listOf(item.id), app) }
                            },
                        ) {
                            NotificationRow(item, onClick = { open(item) }, onAction = { action -> scope.launch { model.apply(action, listOf(item.id), app) } })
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
                    Box(Modifier.fillMaxSize().background(Theme.background).padding(top = 40.dp), contentAlignment = Alignment.TopCenter) {
                        EmptyState(
                            "Bell",
                            when (model.filter) {
                                NotificationFilter.ALL -> "Nenhuma notificação"
                                NotificationFilter.UNREAD -> "Tudo lido por aqui"
                                NotificationFilter.ARCHIVED -> "Nada arquivado"
                            },
                            "Os avisos de assinaturas, recusas e prazos dos seus envelopes aparecem aqui.",
                        )
                    }
                }
            }
        }
    }
}

/** Aviso: ícone no tom, título (em semibold se não lido), texto, quando e o ponto de não lida. Toque longo: ações. */
@OptIn(ExperimentalFoundationApi::class)
@Composable
fun NotificationRow(item: AppNotification, onClick: () -> Unit, onAction: (NotificationAction) -> Unit) {
    var menu by remember { mutableStateOf(false) }
    Box {
        Row(
            Modifier
                .fillMaxWidth()
                .combinedClickable(onClick = onClick, onLongClick = { menu = true }, onLongClickLabel = "Mais ações")
                .padding(horizontal = 16.dp, vertical = 12.dp)
                .testTagged("notification-${item.id}"),
            verticalAlignment = Alignment.Top,
        ) {
            ToneCircle(item.iconName, item.notificationTone)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(item.title, style = if (item.read) Type.subheadline else Type.subheadline.semibold(), color = Theme.ink900)
                item.body?.let { Text(it, style = Type.subheadline, color = Theme.ink700) }
                Text(Formatting.relative(item.createdAt), style = Type.caption.medium(), color = Theme.ink500)
            }
            if (!item.read) {
                Spacer(Modifier.width(8.dp))
                Box(Modifier.padding(top = 6.dp)) { UnreadDot() }
            }
        }
        OdsMenu(menu, { menu = false }, listOf(
            MenuItem(if (item.read) "Marcar como não lida" else "Marcar como lida", "MailCheck", { onAction(if (item.read) NotificationAction.UNREAD else NotificationAction.READ) }),
            MenuItem(if (item.archived) "Desarquivar" else "Arquivar", if (item.archived) "ArchiveRestore" else "Archive", { onAction(if (item.archived) NotificationAction.UNARCHIVE else NotificationAction.ARCHIVE) }),
        ))
    }
}

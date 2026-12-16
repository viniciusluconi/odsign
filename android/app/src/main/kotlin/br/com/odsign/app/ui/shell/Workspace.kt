package br.com.odsign.app.ui.shell

import androidx.activity.compose.BackHandler
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.DrawerValue
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalDrawerSheet
import androidx.compose.material3.ModalNavigationDrawer
import androidx.compose.material3.Text
import androidx.compose.material3.rememberDrawerState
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
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.Destination
import br.com.odsign.app.R
import br.com.odsign.app.Route
import br.com.odsign.app.SettingsSection
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.ui.components.Avatar
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.ConfirmDialog
import br.com.odsign.app.ui.components.CountBadge
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.MenuItem
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsIconButton
import br.com.odsign.app.ui.components.OdsMenu
import br.com.odsign.app.ui.components.tagged
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.envelopes.AuditPage
import br.com.odsign.app.ui.envelopes.EnvelopeListModel
import br.com.odsign.app.ui.envelopes.EnvelopePage
import br.com.odsign.app.ui.envelopes.EnvelopesPage
import br.com.odsign.app.ui.envelopes.label
import br.com.odsign.app.ui.home.HomeModel
import br.com.odsign.app.ui.home.HomePage
import br.com.odsign.app.ui.notifications.NotificationsModel
import br.com.odsign.app.ui.notifications.NotificationsPage
import br.com.odsign.app.ui.root.PdfViewer
import br.com.odsign.app.ui.search.SearchPage
import br.com.odsign.app.ui.send.PreparePage
import br.com.odsign.app.ui.settings.DeleteAccountPage
import br.com.odsign.app.ui.settings.SettingsPage
import br.com.odsign.app.ui.settings.SettingsSectionPage
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.domain.EnvelopeFilter
import kotlinx.coroutines.launch

/** Situações no submenu de Envelopes, na ordem do web (Aguardando você e Encerrados, que o web deixa na URL, entram aqui). */
val DrawerFilters = listOf(EnvelopeFilter.ALL, EnvelopeFilter.ACTION, EnvelopeFilter.DRAFTS, EnvelopeFilter.WAITING, EnvelopeFilter.COMPLETED, EnvelopeFilter.ENDED)

/**
 * O app logado no layout do web (16/12/2026): a gaveta lateral (o menu lateral do web, no estilo do app do Claude), o
 * cabeçalho único (Menu ou Voltar e o símbolo à esquerda; Pesquisar, Notificações e o perfil à direita) e a página da
 * gaveta, com as telas empilhadas por cima. Enviar documento (Preparar) e a prévia do PDF abrem por cima de tudo.
 */
@Composable
fun Workspace(app: AppModel) {
    val home = remember { HomeModel() }
    val envelopes = remember { EnvelopeListModel() }
    val notifications = remember { NotificationsModel() }
    val drawer = rememberDrawerState(DrawerValue.Closed)
    val scope = rememberCoroutineScope()

    // Ao abrir a gaveta, os números e os recentes do Início se atualizam (sem o carregando).
    LaunchedEffect(drawer) {
        snapshotFlow { drawer.targetValue }.collect { if (it == DrawerValue.Open) home.load(app) }
    }
    BackHandler(enabled = drawer.isOpen) { scope.launch { drawer.close() } }
    BackHandler(enabled = !drawer.isOpen && app.newEnvelope == null && (app.preview != null || app.stack.isNotEmpty() || app.destination != Destination.HOME)) {
        app.back()
    }

    fun closeThen(action: () -> Unit) {
        action()
        scope.launch { drawer.close() }
    }

    Box(Modifier.fillMaxSize()) {
        ModalNavigationDrawer(
            drawerState = drawer,
            gesturesEnabled = app.newEnvelope == null && app.preview == null,
            drawerContent = {
                AppDrawer(
                    app, home,
                    onNavigate = { destination -> closeThen { app.navigate(destination) } },
                    onFilter = { filter -> closeThen { app.showEnvelopes(filter) } },
                    onEnvelope = { id -> closeThen { app.navigate(Destination.ENVELOPES); app.push(Route.Envelope(id)) } },
                    onSend = { closeThen { app.startNewEnvelope() } },
                    onAccount = { closeThen { app.navigate(Destination.SETTINGS); app.push(Route.Settings(SettingsSection.PROFILE)) } },
                )
            },
        ) {
            Column(Modifier.fillMaxSize().background(Ods.colors.canvas)) {
                val route = app.stack.lastOrNull()
                TopBar(
                    app,
                    isRoot = route == null,
                    notificationsOpen = route == Route.Notifications,
                    onMenu = { scope.launch { drawer.open() } },
                )
                Box(Modifier.weight(1f).fillMaxWidth()) {
                    if (route == null) {
                        when (app.destination) {
                            Destination.HOME -> HomePage(app, home)
                            Destination.ENVELOPES -> EnvelopesPage(app, envelopes)
                            Destination.SETTINGS -> SettingsPage(app)
                        }
                    } else {
                        androidx.compose.runtime.key(app.stack.size, route) {
                            when (route) {
                                is Route.Envelope -> EnvelopePage(app, route.id)
                                is Route.Audit -> AuditPage(app, route.id)
                                Route.Notifications -> NotificationsPage(app, notifications)
                                Route.Search -> SearchPage(app)
                                is Route.Settings -> SettingsSectionPage(app, route.section)
                                Route.DeleteAccount -> DeleteAccountPage(app)
                            }
                        }
                    }
                }
            }
        }

        AnimatedVisibility(app.preview != null, enter = fadeIn(), exit = fadeOut()) {
            app.preview?.let { document -> PdfViewer(document, onClose = { app.preview = null }) }
        }

        AnimatedVisibility(app.newEnvelope != null, enter = slideInVertically { it } + fadeIn(), exit = slideOutVertically { it } + fadeOut()) {
            app.newEnvelope?.let { request ->
                Box(Modifier.semantics { contentDescription = "Enviar documento" }) {
                    androidx.compose.runtime.key(request.id) {
                        PreparePage(app, request, onClose = { app.newEnvelope = null })
                    }
                }
            }
        }
    }
}

/**
 * Cabeçalho único (a barra do web abaixo de 1024 px): 56 no canvas, sem título. À esquerda, o Menu (na página da
 * gaveta) ou a seta Voltar (nas telas empilhadas) e o símbolo; à direita, Pesquisar, o sino com as não vistas e o perfil.
 */
@Composable
private fun TopBar(app: AppModel, isRoot: Boolean, notificationsOpen: Boolean, onMenu: () -> Unit) {
    val c = Ods.colors
    Row(
        Modifier.fillMaxWidth().background(c.canvas).statusBarsPadding().height(56.dp).padding(horizontal = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (isRoot) {
            OdsIconButton("Menu", "Abrir menu", onMenu, Modifier.testTagged("menu-button"), tint = c.onSurface)
        } else {
            OdsIconButton("ArrowLeft", "Voltar", { app.back() }, Modifier.testTagged("nav-back"), tint = c.onSurface)
        }
        Box(
            Modifier.clip(CircleShape).clickable(role = Role.Button) { app.navigate(Destination.HOME) }
                .semantics { contentDescription = "Início" }.padding(6.dp),
        ) {
            Image(painterResource(R.drawable.brand_symbol), contentDescription = null, modifier = Modifier.size(28.dp))
        }
        Spacer(Modifier.weight(1f))
        OdsIconButton("Search", "Pesquisar", { app.push(Route.Search) }, Modifier.testTagged("header-search"))
        val unseen = app.summary.unseen
        BadgedBox(
            badge = {
                if (unseen > 0) {
                    Badge(Modifier.padding(top = 6.dp, end = 6.dp), containerColor = c.danger, contentColor = c.onDanger) { Text(if (unseen > 99) "99+" else "$unseen") }
                }
            },
        ) {
            OdsIconButton(
                "Bell", if (unseen > 0) "Notificações, $unseen novas" else "Notificações",
                { if (!notificationsOpen) app.push(Route.Notifications) }, Modifier.testTagged("header-notifications"), selected = notificationsOpen,
            )
        }
        ProfileButton(app)
    }
}

/** Perfil (UserMenu do web): o avatar de 32 no botão de 40 e o menu com o nome e o e-mail no topo. */
@Composable
private fun ProfileButton(app: AppModel) {
    val c = Ods.colors
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var open by remember { mutableStateOf(false) }
    var confirmSignOut by remember { mutableStateOf(false) }
    val me = app.me
    Box {
        Box(
            Modifier.size(48.dp).clip(CircleShape).clickable(role = Role.Button) { open = true }
                .semantics { contentDescription = "Perfil de ${me?.user?.name.orEmpty()}" }.testTagged("header-profile"),
            contentAlignment = Alignment.Center,
        ) {
            Avatar(me?.user?.name.orEmpty(), me?.user?.id ?: 0, 32.dp)
        }
        val section = { s: SettingsSection -> { app.push(Route.Settings(s)) } }
        OdsMenu(
            open, { open = false },
            listOfNotNull(
                MenuItem("Meu perfil", "CircleUser", section(SettingsSection.PROFILE), tag = "profile-menu-profile"),
                MenuItem("Segurança", "ShieldLock", section(SettingsSection.SECURITY)),
                MenuItem("Notificações", "Bell", section(SettingsSection.NOTIFICATIONS)),
                me?.links?.help?.let { help -> MenuItem("Central de ajuda", "CircleHelp", { WebPages.open(context, help) }, divider = true) },
                MenuItem("Sair", "LogOut", { confirmSignOut = true }, tag = "profile-menu-sign-out", divider = true),
            ),
            header = {
                Column(Modifier.padding(horizontal = 16.dp, vertical = 8.dp).width(240.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    Text(me?.user?.name.orEmpty(), style = MaterialTheme.typography.titleSmall, color = c.onSurface, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(me?.user?.email.orEmpty(), style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            },
        )
    }
    if (confirmSignOut) {
        ConfirmDialog(
            title = "Sair do ODSign neste aparelho?",
            message = "O aparelho é desconectado e deixa de receber as notificações.",
            confirm = "Sair",
            destructive = true,
            onConfirm = { scope.launch { app.signOut() } },
            onDismiss = { confirmSignOut = false },
        )
    }
}

/**
 * Gaveta lateral (o menu lateral do web no estilo do app do Claude): logotipo, Enviar documento, Início e Envelopes
 * (as situações abrem na própria lista), os envelopes recentes e, no pé, Configurações e a conta.
 */
@Composable
private fun AppDrawer(
    app: AppModel,
    home: HomeModel,
    onNavigate: (Destination) -> Unit,
    onFilter: (EnvelopeFilter) -> Unit,
    onEnvelope: (String) -> Unit,
    onSend: () -> Unit,
    onAccount: () -> Unit,
) {
    val c = Ods.colors
    val root = app.stack.isEmpty()
    val overview = home.data?.overview
    var envelopesOpen by remember { mutableStateOf(app.destination == Destination.ENVELOPES) }
    BoxWithConstraints {
        val width = minOf(maxWidth * 0.85f, 320.dp)
        ModalDrawerSheet(
            modifier = Modifier.width(width).fillMaxHeight().testTagged("drawer"),
            drawerContainerColor = c.card,
            drawerContentColor = c.onSurface,
            drawerShape = RoundedCornerShape(topEnd = 16.dp, bottomEnd = 16.dp),
            windowInsets = androidx.compose.foundation.layout.WindowInsets(0, 0, 0, 0),
        ) {
            Column(Modifier.fillMaxHeight().statusBarsPadding().navigationBarsPadding()) {
                Box(Modifier.fillMaxWidth().height(64.dp).padding(horizontal = 20.dp), contentAlignment = Alignment.CenterStart) {
                    Image(
                        painterResource(if (c.dark) R.drawable.brand_logo_negativo else R.drawable.brand_logo_horizontal),
                        contentDescription = "ODSign", modifier = Modifier.height(28.dp),
                    )
                }
                if (app.me?.user?.canSend == true) {
                    OdsButton(
                        "Enviar documento", onSend, Modifier.fillMaxWidth().padding(horizontal = 12.dp).padding(bottom = 12.dp),
                        kind = ButtonKind.PRIMARY, icon = "SendFilled", testTag = "drawer-send",
                    )
                }
                Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(horizontal = 12.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    DrawerItem("Início", "House", selected = root && app.destination == Destination.HOME, testTag = "nav-home") { onNavigate(Destination.HOME) }
                    DrawerItem(
                        "Envelopes", "Mail", selected = !envelopesOpen && app.destination == Destination.ENVELOPES,
                        count = overview?.action?.takeIf { it > 0 }, strongCount = true, expanded = envelopesOpen, testTag = "nav-envelopes",
                    ) { envelopesOpen = !envelopesOpen }
                    if (envelopesOpen) {
                        DrawerFilters.forEach { filter ->
                            val count = when (filter) {
                                EnvelopeFilter.ACTION -> overview?.action
                                EnvelopeFilter.DRAFTS -> overview?.drafts
                                else -> null
                            }
                            DrawerSubItem(
                                filter.label(), selected = root && app.destination == Destination.ENVELOPES && app.envelopesFilter == filter,
                                count = count?.takeIf { it > 0 }, testTag = "nav-envelopes-${filter.raw}",
                            ) { onFilter(filter) }
                        }
                    }
                    val recent = home.data?.recent.orEmpty()
                    if (recent.isNotEmpty()) {
                        Text(
                            "Recentes", style = MaterialTheme.typography.labelMedium, color = c.onSurfaceVariant,
                            modifier = Modifier.padding(start = 16.dp, top = 20.dp, bottom = 6.dp).semantics { heading() },
                        )
                        recent.take(5).forEach { row ->
                            val current = (app.stack.lastOrNull() as? Route.Envelope)?.id == row.id
                            Text(
                                row.subject, style = MaterialTheme.typography.bodyMedium,
                                color = if (current) c.onPrimaryContainer else c.onSurface, maxLines = 1, overflow = TextOverflow.Ellipsis,
                                modifier = Modifier.fillMaxWidth().clip(CircleShape)
                                    .background(if (current) c.primaryContainer else androidx.compose.ui.graphics.Color.Transparent)
                                    .clickable(role = Role.Button) { onEnvelope(row.id) }
                                    .tagged("nav-recent-${row.id}")
                                    .padding(horizontal = 16.dp, vertical = 10.dp),
                            )
                        }
                    }
                    Spacer(Modifier.height(12.dp))
                }
                ListDivider()
                Column(Modifier.padding(horizontal = 12.dp, vertical = 8.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    DrawerItem("Configurações", "Settings", selected = root && app.destination == Destination.SETTINGS, testTag = "nav-settings") {
                        onNavigate(Destination.SETTINGS)
                    }
                    app.me?.let { me ->
                        Row(
                            Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).clickable(role = Role.Button, onClick = onAccount)
                                .testTagged("nav-account").padding(horizontal = 8.dp, vertical = 8.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(12.dp),
                        ) {
                            Avatar(me.user.name, me.user.id, 32.dp)
                            Column(Modifier.weight(1f)) {
                                Text(me.user.name, style = MaterialTheme.typography.labelLarge, color = c.onSurface, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                Text(
                                    me.account.name?.takeIf { it.isNotBlank() } ?: me.user.roleLabel, style = MaterialTheme.typography.bodySmall,
                                    color = c.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis,
                                )
                            }
                        }
                    }
                }
            }
        }
    }
}

/** Item da gaveta: 48 em pílula, ícone de 24 a 12 do texto 14/20; o da página atual no contêiner do primary. */
@Composable
private fun DrawerItem(
    label: String,
    icon: String,
    selected: Boolean,
    count: Int? = null,
    strongCount: Boolean = false,
    expanded: Boolean? = null,
    testTag: String? = null,
    onClick: () -> Unit,
) {
    val c = Ods.colors
    Row(
        Modifier
            .fillMaxWidth()
            .heightIn(min = 48.dp)
            .clip(CircleShape)
            .background(if (selected) c.primaryContainer else androidx.compose.ui.graphics.Color.Transparent)
            .clickable(role = Role.Button, onClick = onClick)
            .tagged(testTag)
            .semantics {
                this.selected = selected
                if (expanded != null) stateDescription = if (expanded) "Aberto" else "Fechado"
            }
            .padding(start = 16.dp, end = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        val tint = if (selected) c.onPrimaryContainer else c.onSurfaceVariant
        Icon(icon, size = 24.dp, tint = tint)
        Text(label, style = MaterialTheme.typography.bodyMedium, color = if (selected) c.onPrimaryContainer else c.onSurface, modifier = Modifier.weight(1f))
        count?.let { CountBadge(it, strong = strongCount) }
        if (expanded != null) Icon("ChevronDown", size = 20.dp, tint = tint, modifier = Modifier.rotate(if (expanded) 180f else 0f))
    }
}

/** Subitem (as situações de Envelopes), com o texto na coluna do nome do item. */
@Composable
private fun DrawerSubItem(label: String, selected: Boolean, count: Int?, testTag: String, onClick: () -> Unit) {
    val c = Ods.colors
    Row(
        Modifier
            .fillMaxWidth()
            .padding(start = 36.dp)
            .heightIn(min = 44.dp)
            .clip(CircleShape)
            .background(if (selected) c.primaryContainer else androidx.compose.ui.graphics.Color.Transparent)
            .clickable(role = Role.Button, onClick = onClick)
            .testTagged(testTag)
            .semantics { this.selected = selected; role = Role.Button }
            .padding(start = 16.dp, end = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(label, style = MaterialTheme.typography.bodyMedium, color = if (selected) c.onPrimaryContainer else c.onSurfaceVariant, modifier = Modifier.weight(1f))
        count?.let { CountBadge(it) }
    }
}

/**
 * Barra das telas de foco (FocusLayout do web: Preparar, destinatário, anular, a prévia): 64 no card, o botão de ícone
 * de fechar (ou voltar), o título 22/28 e as ações à direita.
 */
@Composable
fun FocusBar(
    title: String,
    onClose: () -> Unit,
    closeIcon: String = "X",
    closeLabel: String = "Fechar",
    actions: @Composable RowScope.() -> Unit = {},
) {
    val c = Ods.colors
    Row(
        Modifier.fillMaxWidth().background(c.card).statusBarsPadding().height(64.dp).padding(horizontal = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        OdsIconButton(closeIcon, closeLabel, onClose, Modifier.testTagged("focus-close"), tint = c.onSurface)
        Text(
            title, style = MaterialTheme.typography.titleLarge, color = c.onSurface, maxLines = 1, overflow = TextOverflow.Ellipsis,
            modifier = Modifier.weight(1f).padding(start = 4.dp).semantics { heading() },
        )
        actions()
    }
}

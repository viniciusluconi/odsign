package br.com.odsign.app.ui.shell

import androidx.activity.compose.BackHandler
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.spring
import androidx.compose.foundation.gestures.Orientation
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.gestures.draggable
import androidx.compose.foundation.gestures.rememberDraggableState
import androidx.compose.foundation.layout.offset
import androidx.compose.material3.LocalTextStyle
import androidx.compose.runtime.Stable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.Layout
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.unit.Constraints
import androidx.compose.ui.unit.IntOffset
import br.com.odsign.app.ui.components.inFixedShape
import br.com.odsign.app.ui.contacts.ContactsPage
import br.com.odsign.app.ui.reports.ReportsPage
import br.com.odsign.app.ui.templates.TemplatePage
import br.com.odsign.app.ui.templates.TemplateListModel
import br.com.odsign.app.ui.templates.TemplatesPage
import br.com.odsign.app.ui.whatsapp.WhatsAppPage
import br.com.odsign.core.models.FeatureItem
import br.com.odsign.core.models.Folder
import kotlin.math.roundToInt
import androidx.compose.runtime.snapshotFlow
import kotlinx.coroutines.flow.first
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
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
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
import br.com.odsign.app.ui.home.HomeModel
import br.com.odsign.app.ui.home.HomePage
import br.com.odsign.app.ui.notifications.NotificationsModel
import br.com.odsign.app.ui.notifications.NotificationsPage
import br.com.odsign.app.ui.root.PdfViewer
import br.com.odsign.app.ui.search.SearchModel
import br.com.odsign.app.ui.search.SearchPage
import br.com.odsign.app.ui.send.PreparePage
import br.com.odsign.app.ui.settings.DeleteAccountPage
import br.com.odsign.app.ui.settings.SettingsPage
import br.com.odsign.app.ui.settings.SettingsSectionPage
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.domain.EnvelopeFilter
import kotlinx.coroutines.launch

/** Situações no submenu de Envelopes, as do web (Aguardando você e Encerrados seguem pelo Início e pela busca). */
val DrawerFilters = listOf(EnvelopeFilter.ALL, EnvelopeFilter.DRAFTS, EnvelopeFilter.WAITING, EnvelopeFilter.COMPLETED)

/**
 * O app logado no layout do web (16/12/2026): a gaveta lateral (o menu lateral do web, no estilo do app do Claude: a
 * página desliza junto, segue o dedo e escurece), o cabeçalho único (Menu ou Voltar e o símbolo à esquerda; Pesquisar,
 * Notificações e o perfil à direita) e a página da gaveta, com as telas empilhadas por cima. Escolher um item fecha a
 * gaveta e só então troca a página, sem mudar o conteúdo no meio da animação. Enviar documento (Preparar) e a prévia do
 * PDF abrem por cima de tudo.
 */
@Composable
fun Workspace(app: AppModel) {
    val home = remember { HomeModel() }
    val envelopes = remember { EnvelopeListModel() }
    val notifications = remember { NotificationsModel() }
    val templates = remember { TemplateListModel() }
    // Guardada enquanto está aberta, também por baixo de um envelope; aberta de novo, começa vazia.
    val search = remember(Route.Search in app.stack) { SearchModel() }
    val drawer = remember { DrawerController() }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var folders by remember { mutableStateOf<List<Folder>>(emptyList()) }

    // Ao abrir a gaveta, os números do Início e as pastas se atualizam (sem o carregando).
    LaunchedEffect(drawer.open) {
        if (drawer.open) {
            launch { home.load(app) }
            if (app.me?.features?.folders?.available == true) {
                runCatching { app.api.folders() }.onSuccess { folders = it }
            }
        }
    }
    BackHandler(enabled = drawer.open) { drawer.open = false }
    BackHandler(enabled = !drawer.open && app.newEnvelope == null && (app.preview != null || app.stack.isNotEmpty() || app.destination != Destination.HOME)) {
        app.back()
    }

    /** Fecha a gaveta e, quando ela termina de fechar, faz a escolha. */
    fun choose(action: () -> Unit) {
        scope.launch {
            drawer.closeAndWait()
            action()
        }
    }

    Box(Modifier.fillMaxSize()) {
        PushDrawer(
            drawer,
            gesturesEnabled = app.newEnvelope == null && app.preview == null && app.stack.isEmpty(),
            drawerContent = {
                AppDrawer(
                    app, home, folders,
                    onNavigate = { destination -> choose { app.navigate(destination) } },
                    onFilter = { filter -> choose { app.showEnvelopes(filter) } },
                    onFolder = { folder -> choose { app.showFolder(folder) } },
                    onSend = { choose { app.startNewEnvelope() } },
                    onPlan = { url -> choose { WebPages.open(context, url) } },
                    onLocked = { message -> choose { app.show(message) } },
                    onAccount = { choose { app.navigate(Destination.SETTINGS); app.push(Route.Settings(SettingsSection.PROFILE)) } },
                )
            },
        ) {
            Column(Modifier.fillMaxSize().background(Ods.colors.canvas)) {
                val route = app.stack.lastOrNull()
                TopBar(
                    app,
                    isRoot = route == null,
                    notificationsOpen = route == Route.Notifications,
                    onMenu = { drawer.open = true },
                )
                Box(Modifier.weight(1f).fillMaxWidth()) {
                    if (route == null) {
                        when (app.destination) {
                            Destination.HOME -> HomePage(app, home)
                            Destination.ENVELOPES -> EnvelopesPage(app, envelopes)
                            Destination.WHATSAPP -> WhatsAppPage(app)
                            Destination.TEMPLATES -> TemplatesPage(app, templates)
                            Destination.CONTACTS -> ContactsPage(app)
                            Destination.REPORTS -> ReportsPage(app)
                            Destination.SETTINGS -> SettingsPage(app)
                        }
                    } else {
                        androidx.compose.runtime.key(app.stack.size, route) {
                            when (route) {
                                is Route.Envelope -> EnvelopePage(app, route.id)
                                is Route.Audit -> AuditPage(app, route.id)
                                is Route.Template -> TemplatePage(app, route.id)
                                Route.Notifications -> NotificationsPage(app, notifications)
                                Route.Search -> SearchPage(app, search)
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
                        PreparePage(app, request, onClose = app::closeEnvelope)
                    }
                }
            }
        }
    }
}

/** Estado da gaveta: aberta ou fechada, com a posição animada (0 fechada a 1 aberta). */
@Stable
class DrawerController {
    var open by mutableStateOf(false)
    val progress = Animatable(0f)

    /** Fecha e espera a gaveta chegar a fechada (a animação é a da PushDrawer; a escolha só acontece depois). */
    suspend fun closeAndWait() {
        open = false
        snapshotFlow { progress.value }.first { it <= 0f }
    }
}

private val DrawerSpring = spring<Float>(dampingRatio = Spring.DampingRatioNoBouncy, stiffness = Spring.StiffnessMediumLow)

/**
 * A gaveta no estilo do app do Claude: a página desliza para a direita junto com a gaveta, escurece na mesma medida e
 * acompanha o dedo (arrastar na página abre; arrastar a gaveta ou o fundo fecha; tocar no fundo fecha). A gaveta e o fundo
 * vão de ponta a ponta, por baixo das barras do sistema.
 */
@Composable
private fun PushDrawer(
    state: DrawerController,
    gesturesEnabled: Boolean,
    drawerContent: @Composable () -> Unit,
    content: @Composable () -> Unit,
) {
    val scope = rememberCoroutineScope()
    val c = Ods.colors
    BoxWithConstraints(Modifier.fillMaxSize().background(c.card)) {
        val width = minOf(maxWidth * 0.85f, 320.dp)
        val widthPx = with(LocalDensity.current) { width.toPx() }
        LaunchedEffect(state.open) {
            state.progress.animateTo(if (state.open) 1f else 0f, DrawerSpring)
        }
        val drag = rememberDraggableState { delta ->
            scope.launch { state.progress.snapTo((state.progress.value + delta / widthPx).coerceIn(0f, 1f)) }
        }
        val settle: suspend (Float) -> Unit = { velocity ->
            val target = when {
                velocity > 800f -> true
                velocity < -800f -> false
                else -> state.progress.value > 0.5f
            }
            state.open = target
            state.progress.animateTo(if (target) 1f else 0f, DrawerSpring)
        }
        val progress = state.progress.value
        val offset = (widthPx * progress).roundToInt()
        val canDrag = gesturesEnabled || state.open
        Box(
            Modifier
                .fillMaxSize()
                .offset { IntOffset(offset, 0) }
                .draggable(drag, Orientation.Horizontal, enabled = canDrag, onDragStopped = { velocity -> settle(velocity) }),
        ) {
            Box(Modifier.fillMaxSize().clearAndSetSemanticsIf(state.open)) { content() }
            if (progress > 0f) {
                Box(
                    Modifier
                        .fillMaxSize()
                        .background(Color.Black.copy(alpha = 0.32f * progress))
                        .pointerInput(Unit) { detectTapGestures { state.open = false } }
                        .semantics { contentDescription = "Fechar o menu"; role = Role.Button }
                        .testTagged("drawer-scrim"),
                )
            }
        }
        if (progress > 0f) {
            Box(
                Modifier
                    .width(width)
                    .fillMaxHeight()
                    .offset { IntOffset(offset - widthPx.roundToInt(), 0) }
                    .draggable(drag, Orientation.Horizontal, onDragStopped = { velocity -> settle(velocity) }),
            ) { drawerContent() }
        }
    }
}

/** A página por baixo da gaveta aberta sai da leitura de tela (o foco fica na gaveta). */
private fun Modifier.clearAndSetSemanticsIf(hidden: Boolean): Modifier = if (hidden) this.clearAndSetSemantics { } else this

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
                    Badge(Modifier.padding(top = 6.dp, end = 6.dp), containerColor = c.danger, contentColor = c.onDanger) {
                        Text(if (unseen > 99) "99+" else "$unseen", style = LocalTextStyle.current.inFixedShape())
                    }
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
            onConfirm = app::signOut,
            onDismiss = { confirmSignOut = false },
        )
    }
}

/**
 * Gaveta lateral com os itens do menu lateral do web (AppLayout.vue, 16/12/2026): logotipo, Enviar documento, Início,
 * Envelopes (Todos, Rascunhos, Em curso, Concluídos e as pastas, na própria lista), Aceite via WhatsApp, Plano e
 * cobrança (administrador, no site), Modelos, Contatos e Relatórios (com o cadeado e o plano quando fora do plano) e, no
 * pé, Configurações e a conta.
 */
@Composable
private fun AppDrawer(
    app: AppModel,
    home: HomeModel,
    folders: List<Folder>,
    onNavigate: (Destination) -> Unit,
    onFilter: (EnvelopeFilter) -> Unit,
    onFolder: (Folder) -> Unit,
    onSend: () -> Unit,
    onPlan: (String) -> Unit,
    onLocked: (String) -> Unit,
    onAccount: () -> Unit,
) {
    val c = Ods.colors
    val root = app.stack.isEmpty()
    val overview = home.data?.overview
    val features = app.me?.features
    var envelopesOpen by remember { mutableStateOf(app.destination == Destination.ENVELOPES) }
    fun at(destination: Destination) = root && app.destination == destination
    /** Item do menu com o cadeado: fora do plano, o toque explica (como o openLocked do site). */
    fun gated(label: String, icon: String, destination: Destination, item: FeatureItem?, phrase: String, tag: String): (@Composable () -> Unit)? {
        val locked = item?.locked
        if (item?.available != true && locked == null) return null
        return {
            DrawerItem(label, icon, selected = at(destination), locked = locked, testTag = tag) {
                if (item.available) onNavigate(destination) else onLocked("$phrase parte do plano $locked. Fale com o administrador da conta.")
            }
        }
    }
    Column(
        Modifier.fillMaxSize().background(c.card).statusBarsPadding().navigationBarsPadding().testTagged("drawer")
            .semantics { contentDescription = "Menu" },
    ) {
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
            DrawerItem("Início", "House", selected = at(Destination.HOME), testTag = "nav-home") { onNavigate(Destination.HOME) }
            DrawerItem(
                "Envelopes", "Mail", selected = !envelopesOpen && app.destination == Destination.ENVELOPES,
                count = overview?.action?.takeIf { it > 0 }, strongCount = true, expanded = envelopesOpen, testTag = "nav-envelopes",
            ) { envelopesOpen = !envelopesOpen }
            if (envelopesOpen) {
                DrawerFilters.forEach { filter ->
                    DrawerSubItem(
                        filter.drawerLabel(), selected = at(Destination.ENVELOPES) && app.envelopesFolder == null && app.envelopesFilter == filter,
                        count = (if (filter == EnvelopeFilter.DRAFTS) overview?.drafts else null)?.takeIf { it > 0 }, testTag = "nav-envelopes-${filter.raw}",
                    ) { onFilter(filter) }
                }
                folders.forEach { folder ->
                    DrawerSubItem(
                        folder.name, selected = at(Destination.ENVELOPES) && app.envelopesFolder?.id == folder.id,
                        count = null, testTag = "nav-folder-${folder.id}", icon = "Folder",
                    ) { onFolder(folder) }
                }
            }
            val whatsapp = features?.whatsappSigning
            if (app.me?.user?.canSend == true && whatsapp?.shown == true) {
                DrawerItem("Aceite via WhatsApp", "brand-whatsapp", selected = at(Destination.WHATSAPP), locked = whatsapp.locked, testTag = "nav-whatsapp") {
                    if (whatsapp.locked != null && !whatsapp.available) {
                        onLocked("O aceite via WhatsApp faz parte do plano ${whatsapp.locked}. Fale com o administrador da conta.")
                    } else {
                        onNavigate(Destination.WHATSAPP)
                    }
                }
            }
            app.me?.links?.plan?.let { plan ->
                DrawerItem("Plano e cobrança", "CreditCard", selected = false, trailingIcon = "ExternalLink", testTag = "nav-plan") { onPlan(plan) }
            }
            gated("Modelos", "LayoutTemplate", Destination.TEMPLATES, features?.templates, "Modelos fazem", "nav-templates")?.invoke()
            gated("Contatos", "UserRound", Destination.CONTACTS, features?.contacts, "Contatos fazem", "nav-contacts")?.invoke()
            gated("Relatórios", "BarChart3", Destination.REPORTS, features?.reports, "Relatórios fazem", "nav-reports")?.invoke()
            Spacer(Modifier.height(12.dp))
        }
        ListDivider()
        Column(Modifier.padding(horizontal = 12.dp, vertical = 8.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            DrawerItem("Configurações", "Settings", selected = at(Destination.SETTINGS), testTag = "nav-settings") {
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

/** O nome da situação no submenu (o do web: Todos, Rascunhos, Em curso, Concluídos). */
private fun EnvelopeFilter.drawerLabel(): String = when (this) {
    EnvelopeFilter.ALL -> "Todos"
    else -> label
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
    locked: String? = null,
    trailingIcon: String? = null,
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
        if (locked != null) {
            Icon("Lock", size = 18.dp, tint = c.onSurfaceVariant, contentDescription = "Plano $locked")
        }
        trailingIcon?.let { Icon(it, size = 18.dp, tint = c.onSurfaceVariant) }
        if (expanded != null) Icon("ChevronDown", size = 20.dp, tint = tint, modifier = Modifier.rotate(if (expanded) 180f else 0f))
    }
}

/** Subitem (as situações de Envelopes), com o texto na coluna do nome do item. */
@Composable
private fun DrawerSubItem(label: String, selected: Boolean, count: Int?, testTag: String, icon: String? = null, onClick: () -> Unit) {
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
        horizontalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        icon?.let { Icon(it, size = 18.dp, tint = if (selected) c.onPrimaryContainer else c.onSurfaceVariant) }
        Text(label, style = MaterialTheme.typography.bodyMedium, color = if (selected) c.onPrimaryContainer else c.onSurfaceVariant, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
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
    closeEnabled: Boolean = true,
    singleLine: Boolean = false,
    actions: @Composable RowScope.() -> Unit = {},
) {
    val c = Ods.colors
    Layout(
        content = {
            OdsIconButton(closeIcon, closeLabel, onClose, Modifier.testTagged("focus-close"), tint = c.onSurface, enabled = closeEnabled)
            Text(
                title, style = MaterialTheme.typography.titleLarge, color = c.onSurface, maxLines = if (singleLine) 1 else 2, overflow = TextOverflow.Ellipsis,
                modifier = Modifier.semantics { heading() },
            )
            Row(verticalAlignment = Alignment.CenterVertically, content = actions)
        },
        modifier = Modifier.fillMaxWidth().background(c.card).statusBarsPadding().padding(horizontal = 4.dp),
    ) { (close, title, actions), constraints ->
        val width = constraints.maxWidth
        val loose = Constraints(maxWidth = width)
        val icon = close.measure(loose)
        val side = actions.measure(loose)
        val start = icon.width + 4.dp.roundToPx()
        val room = width - start - side.width
        // Com a letra grande, a palavra que não cabe entre o fechar e as ações leva o título para a linha de baixo, inteiro.
        val below = !singleLine && title.minIntrinsicWidth(Constraints.Infinity) > room
        val margin = 12.dp.roundToPx()
        val text = title.measure(Constraints(maxWidth = (if (below) width - 2 * margin else room).coerceAtLeast(0)))
        val bar = maxOf(64.dp.roundToPx(), if (below) 0 else text.height + 2 * 8.dp.roundToPx())
        layout(width, bar + if (below) text.height + margin else 0) {
            icon.placeRelative(0, (bar - icon.height) / 2)
            side.placeRelative(width - side.width, (bar - side.height) / 2)
            if (below) text.placeRelative(margin, bar) else text.placeRelative(start, (bar - text.height) / 2)
        }
    }
}

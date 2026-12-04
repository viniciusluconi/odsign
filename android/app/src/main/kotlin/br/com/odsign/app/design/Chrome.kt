package br.com.odsign.app.design

import androidx.compose.animation.core.Animatable
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectHorizontalDragGestures
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ListItem
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.material3.TopAppBarScrollBehavior
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.ExperimentalComposeUiApi
import androidx.compose.ui.Modifier
import androidx.compose.ui.autofill.ContentType
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.input.nestedscroll.nestedScroll
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.contentType
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.testTagsAsResourceId
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppTab
import br.com.odsign.core.domain.Formatting
import kotlinx.coroutines.launch
import kotlin.math.abs
import kotlin.math.roundToInt

/** Identificador para os testes de interface (o accessibilityIdentifier do iPhone). */
@OptIn(ExperimentalComposeUiApi::class)
fun Modifier.testTagged(tag: String): Modifier = this.semantics { testTagsAsResourceId = true }.testTag(tag)

// Barra de navegação inferior do M3: 80 dp, indicador em pílula de 64 × 32 no primary-container.

data class TabItem(val tab: AppTab, val title: String, val icon: String, val badge: Int = 0, val tag: String? = null)

@Composable
fun TabBar(items: List<TabItem>, selected: AppTab, onSelect: (AppTab) -> Unit) {
    val scheme = MaterialTheme.colorScheme
    NavigationBar(containerColor = scheme.surfaceContainer) {
        items.forEach { item ->
            NavigationBarItem(
                selected = item.tab == selected,
                onClick = { onSelect(item.tab) },
                icon = {
                    BadgedBox(badge = {
                        Formatting.badge(item.badge)?.let { text -> Badge { Text(text) } }
                    }) {
                        Icon(item.icon, size = 24.dp)
                    }
                },
                label = { Text(item.title, maxLines = 1, overflow = TextOverflow.Ellipsis) },
                colors = NavigationBarItemDefaults.colors(
                    selectedIconColor = scheme.onPrimaryContainer,
                    selectedTextColor = scheme.onSurface,
                    indicatorColor = scheme.primaryContainer,
                    unselectedIconColor = scheme.onSurfaceVariant,
                    unselectedTextColor = scheme.onSurfaceVariant,
                ),
                modifier = (if (item.tag != null) Modifier.testTagged(item.tag) else Modifier)
                    .semantics { if (item.badge > 0) contentDescription = "${item.title}, ${item.badge} novas" },
            )
        }
    }
}

// Barra superior do M3: 64 dp, título 22/28, navegação à esquerda e ações à direita.

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun OdsTopBar(
    title: String,
    onBack: (() -> Unit)? = null,
    navigationIcon: String = "ArrowLeft",
    navigationLabel: String = "Voltar",
    scrollBehavior: TopAppBarScrollBehavior? = null,
    actions: @Composable RowScope.() -> Unit = {},
) {
    val scheme = MaterialTheme.colorScheme
    TopAppBar(
        title = {
            Text(title, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.semantics { heading() })
        },
        navigationIcon = {
            if (onBack != null) {
                OdsIconButton(navigationIcon, navigationLabel, onBack, Modifier.testTagged("nav-back"), tint = scheme.onSurface)
            }
        },
        actions = actions,
        colors = TopAppBarDefaults.topAppBarColors(
            containerColor = scheme.surface,
            scrolledContainerColor = scheme.surfaceContainer,
            titleContentColor = scheme.onSurface,
            actionIconContentColor = scheme.onSurfaceVariant,
        ),
        scrollBehavior = scrollBehavior,
    )
}

/**
 * Tela com a barra superior do M3 (a barra fica no tom do contêiner quando o conteúdo rola por baixo). As margens da
 * barra de navegação do sistema ficam com quem chama: nas abas, a barra inferior já cuida delas.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun OdsScreen(
    title: String,
    modifier: Modifier = Modifier,
    onBack: (() -> Unit)? = null,
    navigationIcon: String = "ArrowLeft",
    navigationLabel: String = "Voltar",
    containerColor: Color = MaterialTheme.colorScheme.background,
    actions: @Composable RowScope.() -> Unit = {},
    content: @Composable (PaddingValues) -> Unit,
) {
    val scroll = TopAppBarDefaults.pinnedScrollBehavior()
    Scaffold(
        modifier = modifier.nestedScroll(scroll.nestedScrollConnection),
        topBar = { OdsTopBar(title, onBack, navigationIcon, navigationLabel, scroll, actions) },
        containerColor = containerColor,
        contentWindowInsets = WindowInsets(0, 0, 0, 0),
        content = content,
    )
}

/**
 * Ação em texto na barra das telas que abrem por cima (o padrão de tela cheia do M3: fechar com o X à esquerda, o
 * título e a ação principal à direita).
 */
@Composable
fun TopBarAction(
    text: String,
    onClick: () -> Unit,
    enabled: Boolean = true,
    loading: Boolean = false,
    danger: Boolean = false,
    testTag: String? = null,
) {
    if (loading) {
        Box(Modifier.size(48.dp).padding(end = 8.dp), contentAlignment = androidx.compose.ui.Alignment.Center) { Spinner() }
    } else {
        TextButton(
            onClick, (if (testTag != null) Modifier.testTagged(testTag) else Modifier).padding(end = 4.dp), enabled = enabled,
            colors = ButtonDefaults.textButtonColors(contentColor = if (danger) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.primary),
        ) { Text(text) }
    }
}

/** Puxar para atualizar (o indicador do M3). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun Refreshable(refreshing: Boolean, onRefresh: () -> Unit, modifier: Modifier = Modifier, content: @Composable () -> Unit) {
    PullToRefreshBox(isRefreshing = refreshing, onRefresh = onRefresh, modifier = modifier) {
        content()
    }
}

/** Ação do gesto de deslizar a linha (lida, excluir), com a cor de fundo e o ícone que aparecem por baixo. */
data class SwipeAction(val label: String, val icon: String, val color: Color, val onTrigger: () -> Unit)

/** Linha com os gestos de deslizar: para a direita, a ação do começo; para a esquerda, a do fim. */
@Composable
fun SwipeRow(start: SwipeAction?, end: SwipeAction?, modifier: Modifier = Modifier, content: @Composable () -> Unit) {
    val offset = remember { Animatable(0f) }
    val scope = rememberCoroutineScope()
    val threshold = 220f
    val surface = MaterialTheme.colorScheme.surface
    Box(modifier.fillMaxWidth()) {
        val showing = if (offset.value > 0) start else if (offset.value < 0) end else null
        if (showing != null) {
            Row(
                Modifier.matchParentSize().background(showing.color).padding(horizontal = 24.dp),
                verticalAlignment = androidx.compose.ui.Alignment.CenterVertically,
                horizontalArrangement = if (offset.value > 0) Arrangement.Start else Arrangement.End,
            ) {
                Icon(showing.icon, size = 24.dp, tint = Color.White)
                Spacer(Modifier.width(8.dp))
                Text(showing.label, style = MaterialTheme.typography.labelLarge, color = Color.White)
            }
        }
        Box(
            Modifier
                .offset { IntOffset(offset.value.roundToInt(), 0) }
                .background(surface)
                .pointerInput(start, end) {
                    detectHorizontalDragGestures(
                        onDragEnd = {
                            val value = offset.value
                            val action = if (value > threshold) start else if (value < -threshold) end else null
                            scope.launch { offset.animateTo(0f) }
                            action?.onTrigger?.invoke()
                        },
                        onDragCancel = { scope.launch { offset.animateTo(0f) } },
                    ) { change, amount ->
                        val next = offset.value + amount
                        if ((next > 0 && start != null) || (next < 0 && end != null) || abs(next) < abs(offset.value)) {
                            change.consume()
                            scope.launch { offset.snapTo(next.coerceIn(-size.width * 0.6f, size.width * 0.6f)) }
                        }
                    }
                },
        ) {
            content()
        }
    }
}

/**
 * Campo contornado do M3 (56 dp, raio 4, rótulo flutuante): erro em vermelho com a mensagem embaixo (ou a ajuda),
 * senha com o botão de mostrar e o preenchimento automático pelo [autofill].
 */
@Composable
fun OdsTextField(
    value: String,
    onValueChange: (String) -> Unit,
    label: String,
    modifier: Modifier = Modifier,
    help: String? = null,
    error: String? = null,
    keyboardType: KeyboardType = KeyboardType.Text,
    capitalization: KeyboardCapitalization = KeyboardCapitalization.Sentences,
    autoCorrect: Boolean = true,
    singleLine: Boolean = true,
    minLines: Int = 1,
    maxLines: Int = if (singleLine) 1 else 6,
    password: Boolean = false,
    readOnly: Boolean = false,
    enabled: Boolean = true,
    imeAction: ImeAction = ImeAction.Default,
    onDone: (() -> Unit)? = null,
    autofill: ContentType? = null,
    textStyle: TextStyle = MaterialTheme.typography.bodyLarge,
    testTag: String? = null,
    trailing: (@Composable () -> Unit)? = null,
) {
    var visible by remember { mutableStateOf(false) }
    val supporting = error ?: help
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        modifier = modifier
            .fillMaxWidth()
            .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier)
            .semantics { if (autofill != null) contentType = autofill },
        label = { Text(label) },
        supportingText = supporting?.let { { Text(it) } },
        isError = error != null,
        readOnly = readOnly,
        enabled = enabled,
        textStyle = textStyle,
        singleLine = singleLine,
        minLines = minLines,
        maxLines = maxLines,
        visualTransformation = if (password && !visible) PasswordVisualTransformation() else VisualTransformation.None,
        keyboardOptions = KeyboardOptions(
            capitalization = if (password) KeyboardCapitalization.None else capitalization,
            autoCorrectEnabled = autoCorrect && !password,
            keyboardType = if (password) KeyboardType.Password else keyboardType,
            imeAction = imeAction,
        ),
        keyboardActions = KeyboardActions(onDone = onDone?.let { done -> { done() } }),
        trailingIcon = when {
            password -> {
                {
                    OdsIconButton(
                        if (visible) "VisibilityOff" else "Visibility",
                        if (visible) "Ocultar senha" else "Mostrar senha",
                        { visible = !visible },
                    )
                }
            }
            trailing != null -> trailing
            else -> null
        },
        shape = MaterialTheme.shapes.extraSmall,
    )
}

/** Interruptor do M3 (52 × 32), com o check na bolinha quando ligado. */
@Composable
fun OdsSwitch(checked: Boolean, onCheckedChange: ((Boolean) -> Unit)?) {
    Switch(
        checked = checked,
        onCheckedChange = onCheckedChange,
        thumbContent = if (checked) {
            { Icon("Check", size = SwitchDefaults.IconSize) }
        } else {
            null
        },
    )
}

/** Linha com interruptor (ListItem do M3): ícone opcional, texto e o interruptor; a linha inteira liga e desliga. */
@Composable
fun SwitchRow(text: String, checked: Boolean, onCheckedChange: (Boolean) -> Unit, icon: String? = null, supporting: String? = null, testTag: String? = null) {
    ListItem(
        headlineContent = { Text(text) },
        supportingContent = supporting?.let { { Text(it) } },
        leadingContent = icon?.let { { Icon(it, size = 24.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant) } },
        trailingContent = { OdsSwitch(checked, null) },
        colors = listColors(),
        modifier = Modifier
            .toggleable(value = checked, role = Role.Switch, onValueChange = onCheckedChange)
            .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier),
    )
}

/** Confirmação: a janela do M3 (raio 28, título 24/32, texto 14/20, ações de texto à direita). */
@Composable
fun ConfirmDialog(
    title: String,
    message: String,
    confirm: String,
    onConfirm: () -> Unit,
    onDismiss: () -> Unit,
    destructive: Boolean = false,
    cancel: String = "Cancelar",
) {
    val scheme = MaterialTheme.colorScheme
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(title) },
        text = { Text(message) },
        confirmButton = {
            TextButton(
                {
                    onDismiss()
                    onConfirm()
                },
                Modifier.testTagged("dialog-confirm"),
                colors = ButtonDefaults.textButtonColors(contentColor = if (destructive) scheme.error else scheme.primary),
            ) { Text(confirm) }
        },
        dismissButton = { TextButton(onDismiss) { Text(cancel) } },
    )
}

/** Item de menu com ícone (o menu do M3: raio 4, elevação 2, ícones de 20 em on-surface-variant). */
data class MenuItem(val label: String, val icon: String, val onClick: () -> Unit, val tag: String? = null)

@Composable
fun OdsMenu(expanded: Boolean, onDismiss: () -> Unit, items: List<MenuItem>) {
    DropdownMenu(
        expanded = expanded, onDismissRequest = onDismiss,
        containerColor = MaterialTheme.colorScheme.surfaceContainerLowest, shape = MaterialTheme.shapes.extraSmall,
    ) {
        items.forEach { item ->
            DropdownMenuItem(
                text = { Text(item.label, style = MaterialTheme.typography.bodyLarge) },
                leadingIcon = { Icon(item.icon, size = 20.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant) },
                onClick = {
                    onDismiss()
                    item.onClick()
                },
                modifier = if (item.tag != null) Modifier.testTagged(item.tag) else Modifier,
            )
        }
    }
}

/** Telas que abrem por cima: o toque não passa para a tela de baixo. */
fun Modifier.consumeTouches(): Modifier = this.pointerInput(Unit) { detectTapGestures { } }

/** Marcador de "não lida" (o selo pequeno do M3, no primary). */
@Composable
fun UnreadDot() {
    Badge(
        containerColor = MaterialTheme.colorScheme.primary,
        modifier = Modifier.size(8.dp).semantics { contentDescription = "Não lida" },
    )
}

/** Linha com rótulo e valor à direita (situação das notificações do Android). */
@Composable
fun ValueRow(icon: String, text: String, value: String, valueColor: Color) {
    OdsListItem(text, icon = icon, trailing = { Text(value, style = MaterialTheme.typography.labelLarge, color = valueColor) })
}

/** Ação em linha (Ativar notificações, Sair, Remover destinatário): o texto na cor da ação. */
@Composable
fun ActionRow(
    text: String,
    onClick: () -> Unit,
    color: Color = MaterialTheme.colorScheme.primary,
    icon: String? = null,
    enabled: Boolean = true,
    loading: Boolean = false,
    tag: String? = null,
    trailingIcon: String? = null,
) {
    OdsListItem(
        text,
        modifier = if (tag != null) Modifier.testTagged(tag) else Modifier,
        icon = icon, iconTint = color, headlineColor = color,
        onClick = onClick, enabled = enabled && !loading,
        trailing = when {
            loading -> {
                { Spinner() }
            }
            trailingIcon != null -> {
                { Icon(trailingIcon, size = 20.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant) }
            }
            else -> null
        },
    )
}

/** Campo de busca em pílula (56 dp, fundo do contêiner mais alto), como a busca do M3 e do Firebase. */
@Composable
fun SearchField(value: String, onValueChange: (String) -> Unit, placeholder: String, modifier: Modifier = Modifier) {
    val scheme = MaterialTheme.colorScheme
    Row(
        modifier.fillMaxWidth().height(56.dp)
            .background(scheme.surfaceContainerHighest, androidx.compose.foundation.shape.CircleShape)
            .padding(start = 16.dp, end = 4.dp),
        verticalAlignment = androidx.compose.ui.Alignment.CenterVertically,
    ) {
        Icon("Search", size = 24.dp, tint = scheme.onSurfaceVariant)
        Spacer(Modifier.width(16.dp))
        androidx.compose.foundation.text.BasicTextField(
            value = value,
            onValueChange = onValueChange,
            singleLine = true,
            textStyle = MaterialTheme.typography.bodyLarge.copy(color = scheme.onSurface),
            cursorBrush = androidx.compose.ui.graphics.SolidColor(scheme.primary),
            keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
            modifier = Modifier.weight(1f).semantics { contentDescription = placeholder }.testTagged("search"),
            decorationBox = { inner ->
                Box {
                    if (value.isEmpty()) Text(placeholder, style = MaterialTheme.typography.bodyLarge, color = scheme.onSurfaceVariant, maxLines = 1)
                    inner()
                }
            },
        )
        if (value.isNotEmpty()) {
            OdsIconButton("X", "Limpar a busca", { onValueChange("") })
        } else {
            Spacer(Modifier.width(12.dp))
        }
    }
}

package br.com.odsign.app.design

import androidx.compose.animation.core.Animatable
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.gestures.detectHorizontalDragGestures
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBars
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBars
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.ExperimentalComposeUiApi
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.testTagsAsResourceId
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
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

// Barra de abas: ícone em contorno nas duas situações, a aba ativa se destaca pela cor (como no iPhone e no menu do site).

data class TabItem(val tab: AppTab, val title: String, val icon: String, val badge: Int = 0, val tag: String? = null)

@Composable
fun TabBar(items: List<TabItem>, selected: AppTab, onSelect: (AppTab) -> Unit) {
    Column(Modifier.fillMaxWidth().background(Color.White)) {
        HorizontalDivider(thickness = 0.5.dp, color = Theme.linha)
        Row(Modifier.fillMaxWidth().windowInsetsPadding(WindowInsets.navigationBars).height(56.dp)) {
            items.forEach { item ->
                val active = item.tab == selected
                val color = if (active) Theme.accent else Theme.ink500
                Column(
                    Modifier
                        .weight(1f)
                        .fillMaxWidth()
                        .clickable(remember { MutableInteractionSource() }, null, role = Role.Tab) { onSelect(item.tab) }
                        .then(if (item.tag != null) Modifier.testTagged(item.tag) else Modifier)
                        .semantics { contentDescription = item.title + if (item.badge > 0) ", ${item.badge} novas" else "" }
                        .padding(top = 6.dp),
                    horizontalAlignment = Alignment.CenterHorizontally,
                ) {
                    Box {
                        Icon(item.icon, size = 24.dp, tint = color)
                        Formatting.badge(item.badge)?.let { text ->
                            Text(
                                text,
                                style = Type.caption2.semibold(),
                                color = Color.White,
                                textAlign = TextAlign.Center,
                                modifier = Modifier
                                    .align(Alignment.TopEnd)
                                    .offset(x = 10.dp, y = (-4).dp)
                                    .clip(CircleShape)
                                    .background(Theme.danger600)
                                    .heightIn(min = 16.dp)
                                    .padding(horizontal = 5.dp, vertical = 1.dp),
                            )
                        }
                    }
                    Spacer(Modifier.height(3.dp))
                    Text(item.title, style = Type.caption2.medium(), color = color, maxLines = 1)
                }
            }
        }
    }
}

// Títulos: o título grande do topo das abas e a barra das telas internas (voltar, título e ações).

@Composable
fun LargeTitle(title: String, modifier: Modifier = Modifier, actions: @Composable RowScope.() -> Unit = {}) {
    Row(
        modifier.fillMaxWidth().padding(start = 16.dp, end = 4.dp, top = 8.dp, bottom = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(title, style = Type.largeTitle, color = Theme.ink900, modifier = Modifier.weight(1f).semantics { heading() })
        actions()
    }
}

/** Topo das abas: só o espaço da barra de status, com o fundo da tela. */
@Composable
fun StatusBarSpacer(color: Color = Theme.background) {
    Spacer(Modifier.fillMaxWidth().background(color).windowInsetsPadding(WindowInsets.statusBars))
}

@Composable
fun InlineTopBar(
    title: String,
    onBack: (() -> Unit)?,
    background: Color = Theme.background,
    navigationIcon: String = "ArrowLeft",
    navigationLabel: String = "Voltar",
    actions: @Composable RowScope.() -> Unit = {},
) {
    Column(Modifier.fillMaxWidth().background(background).windowInsetsPadding(WindowInsets.statusBars)) {
        Box(Modifier.fillMaxWidth().height(56.dp)) {
            if (onBack != null) {
                IconButton(navigationIcon, navigationLabel, onBack, Modifier.align(Alignment.CenterStart).padding(start = 4.dp).testTagged("nav-back"), tint = Theme.ink900)
            }
            Text(
                title,
                style = Type.headline,
                color = Theme.ink900,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
                textAlign = TextAlign.Center,
                modifier = Modifier.align(Alignment.Center).padding(horizontal = 72.dp).semantics { heading() },
            )
            Row(Modifier.align(Alignment.CenterEnd).padding(end = 4.dp), verticalAlignment = Alignment.CenterVertically, content = actions)
        }
        HorizontalDivider(thickness = 0.5.dp, color = Theme.linha)
    }
}

/**
 * Barra das telas que abrem por cima (enviar documento, destinatário, anular): fechar à esquerda (o "Cancelar" do
 * iPhone vira o X do Android), título e a ação principal em texto à direita.
 */
@Composable
fun ModalTopBar(
    title: String,
    onClose: (() -> Unit)?,
    confirm: String? = null,
    onConfirm: (() -> Unit)? = null,
    confirmEnabled: Boolean = true,
    confirmLoading: Boolean = false,
    confirmColor: Color = Theme.accent,
    confirmTag: String? = null,
    closeLabel: String = "Cancelar",
) {
    InlineTopBar(title, onBack = onClose, navigationIcon = "X", navigationLabel = closeLabel) {
        if (confirm != null && onConfirm != null) {
            if (confirmLoading) {
                Box(Modifier.size(48.dp), contentAlignment = Alignment.Center) { Spinner() }
            } else {
                TextButton(
                    confirm, onConfirm,
                    style = Type.body.semibold(), color = confirmColor, enabled = confirmEnabled,
                    modifier = Modifier.padding(end = 8.dp).then(if (confirmTag != null) Modifier.testTagged(confirmTag) else Modifier),
                )
            }
        }
    }
}

/** Puxar para atualizar (o refreshable do iPhone). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun Refreshable(refreshing: Boolean, onRefresh: () -> Unit, modifier: Modifier = Modifier, content: @Composable () -> Unit) {
    PullToRefreshBox(isRefreshing = refreshing, onRefresh = onRefresh, modifier = modifier) {
        content()
    }
}

/** Ação do gesto de deslizar a linha (lida, arquivar), com a cor de fundo e o ícone que aparecem por baixo. */
data class SwipeAction(val label: String, val icon: String, val color: Color, val onTrigger: () -> Unit)

/** Linha com os gestos de deslizar do iPhone: para a direita, a ação do começo; para a esquerda, a do fim. */
@Composable
fun SwipeRow(start: SwipeAction?, end: SwipeAction?, modifier: Modifier = Modifier, content: @Composable () -> Unit) {
    val offset = remember { Animatable(0f) }
    val scope = rememberCoroutineScope()
    val threshold = 220f
    Box(modifier.fillMaxWidth()) {
        val showing = if (offset.value > 0) start else if (offset.value < 0) end else null
        if (showing != null) {
            Row(
                Modifier.matchParentSize().background(showing.color).padding(horizontal = 24.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = if (offset.value > 0) Arrangement.Start else Arrangement.End,
            ) {
                Icon(showing.icon, size = 24.dp, tint = Color.White)
                Spacer(Modifier.width(8.dp))
                Text(showing.label, style = Type.subheadline.semibold(), color = Color.White)
            }
        }
        Box(
            Modifier
                .offset { IntOffset(offset.value.roundToInt(), 0) }
                .background(Color.White)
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

/** Campo de texto das linhas de formulário: o texto de exemplo some ao digitar, como no Form do iPhone. */
@Composable
fun FormTextField(
    value: String,
    onValueChange: (String) -> Unit,
    placeholder: String,
    modifier: Modifier = Modifier,
    keyboardType: KeyboardType = KeyboardType.Text,
    capitalization: KeyboardCapitalization = KeyboardCapitalization.Sentences,
    autoCorrect: Boolean = true,
    singleLine: Boolean = true,
    minLines: Int = 1,
    maxLines: Int = if (singleLine) 1 else 6,
    style: TextStyle = Type.body,
    testTag: String? = null,
) {
    BasicTextField(
        value = value,
        onValueChange = onValueChange,
        modifier = modifier
            .fillMaxWidth()
            .heightIn(min = 48.dp)
            .padding(horizontal = 16.dp, vertical = 13.dp)
            .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier)
            .semantics { contentDescription = placeholder },
        textStyle = style.copy(color = Theme.ink900),
        singleLine = singleLine,
        minLines = minLines,
        maxLines = maxLines,
        cursorBrush = SolidColor(Theme.accent),
        keyboardOptions = KeyboardOptions(capitalization = capitalization, autoCorrectEnabled = autoCorrect, keyboardType = keyboardType),
        decorationBox = { inner ->
            Box {
                if (value.isEmpty()) {
                    Text(placeholder, style = style, color = Theme.ink300)
                }
                inner()
            }
        },
    )
}

@Composable
fun OdsSwitch(checked: Boolean, onCheckedChange: (Boolean) -> Unit) {
    Switch(
        checked = checked,
        onCheckedChange = onCheckedChange,
        colors = SwitchDefaults.colors(
            checkedThumbColor = Color.White,
            checkedTrackColor = Theme.selo,
            checkedBorderColor = Theme.selo,
            uncheckedThumbColor = Color.White,
            uncheckedTrackColor = Theme.rascunho,
            uncheckedBorderColor = Theme.linha,
        ),
    )
}

/** Linha com chave (Toggle do Form do iPhone): ícone opcional, texto e a chave. */
@Composable
fun SwitchRow(text: String, checked: Boolean, onCheckedChange: (Boolean) -> Unit, icon: String? = null) {
    FormRow(onClick = { onCheckedChange(!checked) }, vertical = 8.dp) {
        if (icon != null) {
            Icon(icon, size = 20.dp, tint = Theme.accent)
            Spacer(Modifier.width(14.dp))
        }
        Text(text, style = Type.body, color = Theme.ink900, modifier = Modifier.weight(1f))
        OdsSwitch(checked, onCheckedChange)
    }
}

/** Confirmação (o confirmationDialog e o alert do iPhone viram o diálogo do Android). */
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
    AlertDialog(
        onDismissRequest = onDismiss,
        containerColor = Color.White,
        shape = RoundedCornerShape(Theme.radiusCard + 4.dp),
        title = { Text(title, style = Type.headline, color = Theme.ink900) },
        text = { Text(message, style = Type.subheadline, color = Theme.ink700) },
        confirmButton = {
            TextButton(confirm, {
                onDismiss()
                onConfirm()
            }, style = Type.subheadline.semibold(), color = if (destructive) Theme.danger600 else Theme.accent, modifier = Modifier.testTagged("dialog-confirm"))
        },
        dismissButton = { TextButton(cancel, onDismiss, style = Type.subheadline.medium(), color = Theme.ink700) },
    )
}

/** Item de menu com ícone (o Menu do iPhone vira o menu suspenso do Android). */
data class MenuItem(val label: String, val icon: String, val onClick: () -> Unit, val tag: String? = null)

@Composable
fun OdsMenu(expanded: Boolean, onDismiss: () -> Unit, items: List<MenuItem>) {
    DropdownMenu(expanded = expanded, onDismissRequest = onDismiss, containerColor = Color.White, shape = RoundedCornerShape(Theme.radiusCard)) {
        items.forEach { item ->
            DropdownMenuItem(
                text = { Text(item.label, style = Type.body, color = Theme.ink900) },
                leadingIcon = { Icon(item.icon, size = 20.dp, tint = Theme.ink900) },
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

/** Caixa com o fundo do Form agrupado (as listas e formulários do iPhone). */
@Composable
fun GroupedBackground(modifier: Modifier = Modifier, content: @Composable () -> Unit) {
    Box(modifier.background(Theme.background)) { content() }
}

/** Marcador redondo de "não lida". */
@Composable
fun UnreadDot() {
    Box(Modifier.size(8.dp).clip(CircleShape).background(Theme.accent).semantics { contentDescription = "Não lida" })
}

/** Separador de lista do iPhone, rente ao texto. */
@Composable
fun ListDivider() {
    HorizontalDivider(thickness = 1.dp, color = Theme.linhaTabela)
}

/** Linha de texto com rótulo e valor alinhado à direita (situação das notificações). */
@Composable
fun ValueRow(icon: String, text: String, value: String, valueColor: Color) {
    FormRow {
        Icon(icon, size = 20.dp, tint = Theme.accent)
        Spacer(Modifier.width(14.dp))
        Text(text, style = Type.body, color = Theme.ink900, modifier = Modifier.weight(1f))
        Text(value, style = Type.subheadline.medium(), color = valueColor)
    }
}

/** Botão de texto em linha de formulário (Ativar notificações, Remover destinatário). */
@Composable
fun ActionRow(text: String, onClick: () -> Unit, color: Color = Theme.accent, icon: String? = null, enabled: Boolean = true, loading: Boolean = false, tag: String? = null) {
    FormRow(onClick = onClick, enabled = enabled && !loading, modifier = if (tag != null) Modifier.testTagged(tag) else Modifier) {
        if (icon != null) {
            Icon(icon, size = 20.dp, tint = color)
            Spacer(Modifier.width(14.dp))
        }
        if (loading) Spinner() else Text(text, style = Type.body.semibold(), color = color.copy(alpha = if (enabled) 1f else 0.45f))
    }
}

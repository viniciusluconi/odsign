package br.com.odsign.app.ui.components

import androidx.activity.compose.BackHandler
import androidx.compose.animation.core.Animatable
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectHorizontalDragGestures
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.MenuDefaults
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.material3.pulltorefresh.PullToRefreshDefaults
import androidx.compose.material3.pulltorefresh.rememberPullToRefreshState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import br.com.odsign.app.design.Icon
import br.com.odsign.app.ui.theme.Ods
import kotlinx.coroutines.launch
import kotlin.math.abs
import kotlin.math.roundToInt

/**
 * O app está bloqueado pela biometria. As janelas do Android ficam acima da tela, e portanto acima do bloqueio: enquanto ele
 * durar, confirmações, menus e telas em janela saem de cena, e o que a pessoa digitou nelas fica guardado.
 */
val LocalAppLocked = staticCompositionLocalOf { false }

/** Tela em janela própria, por cima do app inteiro (o contato, anular): o voltar fecha. */
@Composable
fun FullScreenDialog(onClose: () -> Unit, content: @Composable () -> Unit) {
    if (LocalAppLocked.current) return
    Dialog(onDismissRequest = onClose, properties = DialogProperties(usePlatformDefaultWidth = false, decorFitsSystemWindows = false)) {
        BackHandler(onBack = onClose)
        content()
    }
}

/** Confirmação (ConfirmDialog do web, na janela do M3 de raio 28): o título, a frase e as ações de texto à direita. */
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
    if (LocalAppLocked.current) return
    val c = Ods.colors
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(title) },
        text = { Text(message) },
        containerColor = c.floating,
        titleContentColor = c.onSurface,
        textContentColor = c.onSurfaceVariant,
        confirmButton = {
            TextButton(
                {
                    onDismiss()
                    onConfirm()
                },
                Modifier.testTagged("dialog-confirm"),
            ) { Text(confirm, color = if (destructive) c.danger else c.accent) }
        },
        dismissButton = { TextButton(onDismiss) { Text(cancel, color = c.accent) } },
    )
}

/** Item de menu; [divider] desenha a linha antes dele. */
data class MenuItem(
    val label: String,
    val icon: String? = null,
    val onClick: () -> Unit,
    val tag: String? = null,
    val danger: Boolean = false,
    val divider: Boolean = false,
)

/**
 * Menu (UiDropdown, o do submenu do menu lateral do web): raio 16, itens de 48 com o texto 14/20 e o ícone de 20
 * em on-surface-variant; [header] fica no topo (o nome e o e-mail no menu do perfil).
 */
@Composable
fun OdsMenu(expanded: Boolean, onDismiss: () -> Unit, items: List<MenuItem>, header: (@Composable () -> Unit)? = null) {
    if (LocalAppLocked.current) return
    val c = Ods.colors
    DropdownMenu(
        expanded = expanded, onDismissRequest = onDismiss,
        containerColor = c.floating, shape = MaterialTheme.shapes.large,
        shadowElevation = 3.dp, tonalElevation = 0.dp,
    ) {
        header?.let {
            it()
            HorizontalDivider(Modifier.padding(vertical = 4.dp), color = c.outlineVariant)
        }
        items.forEach { item ->
            if (item.divider) HorizontalDivider(Modifier.padding(vertical = 4.dp), color = c.outlineVariant)
            DropdownMenuItem(
                text = { Text(item.label, style = MaterialTheme.typography.bodyMedium) },
                leadingIcon = item.icon?.let { icon -> { Icon(icon, size = 20.dp) } },
                onClick = {
                    onDismiss()
                    item.onClick()
                },
                colors = MenuDefaults.itemColors(
                    textColor = if (item.danger) c.danger else c.onSurface,
                    leadingIconColor = if (item.danger) c.danger else c.onSurfaceVariant,
                ),
                modifier = Modifier.tagged(item.tag),
            )
        }
    }
}

/** Puxar para atualizar (o indicador do M3, no card com o primary). */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun Refreshable(refreshing: Boolean, onRefresh: () -> Unit, modifier: Modifier = Modifier, content: @Composable () -> Unit) {
    val state = rememberPullToRefreshState()
    val c = Ods.colors
    PullToRefreshBox(
        isRefreshing = refreshing, onRefresh = onRefresh, modifier = modifier, state = state,
        indicator = {
            PullToRefreshDefaults.Indicator(
                state = state, isRefreshing = refreshing, modifier = Modifier.align(Alignment.TopCenter),
                containerColor = c.card, color = c.accent,
            )
        },
    ) { content() }
}

/** Ação do gesto de deslizar a linha (lida, excluir), com a cor e o ícone que aparecem por baixo. */
data class SwipeAction(val label: String, val icon: String, val color: Color, val onColor: Color, val onTrigger: () -> Unit)

/** Linha com os gestos de deslizar: para a direita, a ação do começo; para a esquerda, a do fim. */
@Composable
fun SwipeRow(start: SwipeAction?, end: SwipeAction?, modifier: Modifier = Modifier, background: Color = Ods.colors.card, content: @Composable () -> Unit) {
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
                Icon(showing.icon, size = 24.dp, tint = showing.onColor)
                Spacer(Modifier.width(8.dp))
                Text(showing.label, style = MaterialTheme.typography.labelLarge, color = showing.onColor)
            }
        }
        Box(
            Modifier
                .offset { IntOffset(offset.value.roundToInt(), 0) }
                .background(background)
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
        ) { content() }
    }
}

/** Tela por cima que não deixa o toque passar para a de baixo. */
fun Modifier.consumeTouches(): Modifier = this.pointerInput(Unit) { detectTapGestures { } }

/** O ponto de não lida (8, no primary). */
@Composable
fun UnreadDot() {
    Box(Modifier.padding(4.dp).size(8.dp).background(Ods.colors.accent, androidx.compose.foundation.shape.CircleShape))
}

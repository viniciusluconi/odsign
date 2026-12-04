package br.com.odsign.app.design

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CardColors
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.IconButton
import androidx.compose.material3.IconButtonDefaults
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.ListItem
import androidx.compose.material3.ListItemColors
import androidx.compose.material3.ListItemDefaults
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.SegmentedButton
import androidx.compose.material3.SegmentedButtonDefaults
import androidx.compose.material3.SingleChoiceSegmentedButtonRow
import androidx.compose.material3.Snackbar
import androidx.compose.material3.SnackbarDuration
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import br.com.odsign.app.Toast
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.RecipientStatus
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.Initials

// Botões do M3: pílula de 40 dp (48 de toque), 14/20 500, ícone de 18 à esquerda.

enum class ButtonKind { FILLED, TONAL, OUTLINED, TEXT }

/**
 * Botão do M3 nas quatro formas (preenchido, tonal, contornado e de texto). [danger] pinta o preenchido com o erro e
 * o texto dos outros na cor do erro. Carregando, o ícone vira o indicador circular e o toque fica sem efeito.
 */
@Composable
fun OdsButton(
    text: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    kind: ButtonKind = ButtonKind.FILLED,
    enabled: Boolean = true,
    loading: Boolean = false,
    icon: String? = null,
    danger: Boolean = false,
    testTag: String? = null,
    /** Marca no lugar do ícone (ex.: o "G" colorido do Continuar com o Google). */
    leading: (@Composable () -> Unit)? = null,
) {
    val scheme = MaterialTheme.colorScheme
    val tagged = if (testTag != null) modifier.testTagged(testTag) else modifier
    val click = { if (!loading) onClick() }
    val hasLeading = icon != null || leading != null || loading
    val padding = when {
        kind == ButtonKind.TEXT && hasLeading -> ButtonDefaults.TextButtonWithIconContentPadding
        kind == ButtonKind.TEXT -> ButtonDefaults.TextButtonContentPadding
        hasLeading -> ButtonDefaults.ButtonWithIconContentPadding
        else -> ButtonDefaults.ContentPadding
    }
    val content: @Composable () -> Unit = {
        when {
            loading -> Spinner(size = 18.dp, color = LocalContentColor.current)
            leading != null -> Box(Modifier.size(18.dp), contentAlignment = Alignment.Center) { leading() }
            icon != null -> Icon(icon, size = ButtonDefaults.IconSize)
        }
        if (hasLeading) Spacer(Modifier.width(ButtonDefaults.IconSpacing))
        Text(text, maxLines = 1, overflow = TextOverflow.Ellipsis, textAlign = TextAlign.Center)
    }
    when (kind) {
        ButtonKind.FILLED -> Button(
            click, tagged, enabled = enabled,
            colors = if (danger) ButtonDefaults.buttonColors(containerColor = scheme.error, contentColor = scheme.onError) else ButtonDefaults.buttonColors(),
            contentPadding = padding,
        ) { content() }
        ButtonKind.TONAL -> FilledTonalButton(click, tagged, enabled = enabled, contentPadding = padding) { content() }
        ButtonKind.OUTLINED -> OutlinedButton(
            click, tagged, enabled = enabled,
            colors = ButtonDefaults.outlinedButtonColors(contentColor = if (danger) scheme.error else scheme.primary),
            border = BorderStroke(1.dp, if (enabled) scheme.outlineVariant else scheme.onSurface.copy(alpha = 0.12f)),
            contentPadding = padding,
        ) { content() }
        ButtonKind.TEXT -> TextButton(
            click, tagged, enabled = enabled,
            colors = ButtonDefaults.textButtonColors(contentColor = if (danger) scheme.error else scheme.primary),
            contentPadding = padding,
        ) { content() }
    }
}

/** Botão de ícone do M3 (40 dp, 48 de toque), ícone de 24 em on-surface-variant. */
@Composable
fun OdsIconButton(
    icon: String,
    contentDescription: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    tint: Color = MaterialTheme.colorScheme.onSurfaceVariant,
    enabled: Boolean = true,
    size: Dp = 24.dp,
) {
    IconButton(onClick, modifier, enabled = enabled, colors = IconButtonDefaults.iconButtonColors(contentColor = tint)) {
        Icon(icon, size = size, contentDescription = contentDescription)
    }
}

// Selos de situação: 24 dp em pílula, 12/16 500, fundo claro da cor e o texto na cor.

fun statusColors(status: EnvelopeStatus): Pair<Color, Color> = when (status) {
    EnvelopeStatus.COMPLETED -> Theme.selo to Theme.success100
    EnvelopeStatus.CREATED, EnvelopeStatus.VOIDED, EnvelopeStatus.UNKNOWN -> Theme.mutedForeground to Theme.muted
    EnvelopeStatus.SENT, EnvelopeStatus.DELIVERED, EnvelopeStatus.CORRECT -> Theme.ultramar to Theme.primaryContainer
    EnvelopeStatus.DECLINED -> Theme.danger600 to Theme.danger100
    EnvelopeStatus.EXPIRED -> Theme.warning600 to Theme.warning100
}

@Composable
private fun Badge24(text: String, foreground: Color, background: Color, modifier: Modifier = Modifier, icon: String? = null) {
    Row(
        modifier.heightIn(min = 24.dp).clip(CircleShape).background(background).padding(horizontal = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (icon != null) {
            Icon(icon, size = 16.dp, tint = foreground)
            Spacer(Modifier.width(4.dp))
        }
        Text(text, style = MaterialTheme.typography.labelMedium, color = foreground, maxLines = 1)
    }
}

@Composable
fun StatusPill(status: EnvelopeStatus, label: String? = null) {
    val (foreground, background) = statusColors(status)
    val text = label ?: status.label
    Badge24(text, foreground, background, Modifier.clearAndSetSemantics { contentDescription = "Situação: $text" })
}

@Composable
fun RecipientStatusBadge(status: RecipientStatus) {
    val (foreground, background) = Theme.colors(status.tone)
    Badge24(status.label, foreground, background, icon = status.icon)
}

// Cartões e listas (o cartão contornado do console do Firebase: raio 12, contorno de 1 dp em on-surface a 10%, sem
// sombra, sobre o fundo neutro).

@Composable
fun cardColors(container: Color = MaterialTheme.colorScheme.surfaceContainerLow): CardColors =
    CardDefaults.outlinedCardColors(containerColor = container)

@Composable
fun OdsCard(
    modifier: Modifier = Modifier,
    onClick: (() -> Unit)? = null,
    colors: CardColors = cardColors(),
    content: @Composable ColumnScope.() -> Unit,
) {
    val border = BorderStroke(1.dp, MaterialTheme.colorScheme.onSurface.copy(alpha = 0.10f))
    if (onClick != null) {
        OutlinedCard(onClick, modifier.fillMaxWidth(), shape = MaterialTheme.shapes.medium, colors = colors, border = border, content = content)
    } else {
        OutlinedCard(modifier.fillMaxWidth(), shape = MaterialTheme.shapes.medium, colors = colors, border = border, content = content)
    }
}

/** Rótulo acima do cartão (14/20 500 em on-surface-variant), com o botão de texto opcional à direita. */
@Composable
fun SectionTitle(text: String, modifier: Modifier = Modifier, trailing: String? = null, action: (() -> Unit)? = null) {
    Row(modifier.fillMaxWidth().heightIn(min = 40.dp).padding(start = 4.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(
            text, style = MaterialTheme.typography.titleSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.weight(1f).semantics { heading() },
        )
        if (trailing != null && action != null) {
            OdsButton(trailing, action, kind = ButtonKind.TEXT)
        }
    }
}

/** Grupo de linhas: rótulo, cartão com as linhas e a nota embaixo (12/16 em on-surface-variant). */
@Composable
fun ListSection(header: String? = null, footer: String? = null, modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    Column(modifier.fillMaxWidth()) {
        if (header != null) SectionTitle(header)
        OdsCard(content = content)
        if (footer != null) {
            Text(
                footer, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = 8.dp),
            )
        }
    }
}

/** Cores das linhas do M3 sobre o cartão ou a tela (sem fundo próprio). */
@Composable
fun listColors(): ListItemColors = ListItemDefaults.colors(containerColor = Color.Transparent)

/**
 * Linha do M3 (ListItem): ícone à esquerda em on-surface-variant (ou na cor dada), título, texto de apoio e o
 * conteúdo à direita; com [onClick], a linha inteira é o alvo do toque.
 */
@Composable
fun OdsListItem(
    headline: String,
    modifier: Modifier = Modifier,
    supporting: String? = null,
    overline: String? = null,
    icon: String? = null,
    iconTint: Color = MaterialTheme.colorScheme.onSurfaceVariant,
    headlineColor: Color = MaterialTheme.colorScheme.onSurface,
    onClick: (() -> Unit)? = null,
    enabled: Boolean = true,
    role: Role = Role.Button,
    trailing: (@Composable () -> Unit)? = null,
) {
    ListItem(
        headlineContent = { Text(headline, color = if (enabled) headlineColor else headlineColor.copy(alpha = 0.38f)) },
        modifier = modifier.then(if (onClick != null) Modifier.clickable(enabled = enabled, role = role, onClick = onClick) else Modifier),
        overlineContent = overline?.let { { Text(it) } },
        supportingContent = supporting?.let { { Text(it) } },
        leadingContent = icon?.let { { Icon(it, size = 24.dp, tint = if (enabled) iconTint else iconTint.copy(alpha = 0.38f)) } },
        trailingContent = trailing,
        colors = listColors(),
    )
}

@Composable
fun ListDivider(modifier: Modifier = Modifier, inset: Dp = 0.dp) {
    HorizontalDivider(modifier.padding(start = inset), thickness = 1.dp, color = MaterialTheme.colorScheme.outlineVariant)
}

/** Indicador linear do M3 (4 dp, trilho na cor a 12%); verde quando completo. */
@Composable
fun ProgressBar(value: Double, modifier: Modifier = Modifier, color: Color? = null) {
    val fraction = value.coerceIn(0.0, 1.0).toFloat()
    val bar = color ?: if (value >= 1) Theme.selo else MaterialTheme.colorScheme.primary
    LinearProgressIndicator(
        progress = { fraction },
        modifier = modifier.fillMaxWidth().semantics { contentDescription = "Andamento: ${(value * 100).toInt()} por cento" },
        color = bar,
        trackColor = bar.copy(alpha = 0.12f),
        strokeCap = StrokeCap.Round,
    )
}

// Avatar (iniciais, cor pelo id como no site)

private val avatarPalette = listOf(
    Theme.primaryContainer to Theme.ultramar,
    Theme.success100 to Theme.selo,
    Theme.info100 to Theme.info600,
    Theme.muted to Theme.mutedForeground,
)

@Composable
fun Avatar(name: String, colorIndex: Int = 0, size: Dp = 40.dp) {
    val (background, foreground) = avatarPalette[Math.floorMod(colorIndex, avatarPalette.size)]
    val initials = Initials.of(name).ifEmpty { "?" }
    Box(Modifier.size(size).clip(CircleShape).background(background).clearAndSetSemantics { }, contentAlignment = Alignment.Center) {
        Text(
            initials,
            style = if (size >= 56.dp) MaterialTheme.typography.titleLarge.medium() else MaterialTheme.typography.titleMedium,
            color = foreground,
        )
    }
}

// Estados: vazio, aviso, carregando, snackbar

@Composable
fun EmptyState(icon: String, title: String, message: String? = null, actionTitle: String? = null, action: (() -> Unit)? = null, modifier: Modifier = Modifier) {
    Column(
        modifier.fillMaxWidth().padding(horizontal = 32.dp, vertical = 24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        Icon(icon, size = 48.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.height(4.dp))
        Text(title, style = MaterialTheme.typography.titleMedium, color = MaterialTheme.colorScheme.onSurface, textAlign = TextAlign.Center)
        if (message != null) {
            Text(message, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
        }
        if (actionTitle != null && action != null) {
            OdsButton(actionTitle, action, Modifier.padding(top = 8.dp))
        }
    }
}

/** Aviso (o callout do Firebase): fundo claro da cor, raio 8, ícone de 20 na cor, texto 14/20 e a ação de texto. */
@Composable
fun NoticeBanner(message: String, tone: Tone = Tone.DANGER, actionTitle: String? = null, modifier: Modifier = Modifier, action: (() -> Unit)? = null) {
    val (foreground, background) = Theme.colors(tone)
    val withAction = actionTitle != null && action != null
    Column(
        modifier.fillMaxWidth().clip(MaterialTheme.shapes.small).background(background)
            .padding(start = 16.dp, end = 8.dp, top = 12.dp, bottom = if (withAction) 4.dp else 12.dp),
    ) {
        Row(verticalAlignment = Alignment.Top, modifier = Modifier.padding(end = 8.dp)) {
            Icon(
                when (tone) {
                    Tone.DANGER -> "CircleAlert"
                    Tone.WARNING -> "TriangleAlert"
                    Tone.SUCCESS -> "CircleCheck"
                    else -> "Info"
                },
                size = 20.dp, tint = foreground,
            )
            Spacer(Modifier.width(12.dp))
            Text(message, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurface, modifier = Modifier.weight(1f))
        }
        if (withAction) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
                TextButton(action!!, colors = ButtonDefaults.textButtonColors(contentColor = foreground)) { Text(actionTitle!!) }
            }
        }
    }
}

/** Indicador circular do M3, pequeno (dentro de linhas e botões). */
@Composable
fun Spinner(modifier: Modifier = Modifier, color: Color = MaterialTheme.colorScheme.primary, size: Dp = 20.dp) {
    CircularProgressIndicator(modifier = modifier.size(size), color = color, strokeWidth = if (size <= 20.dp) 2.dp else 3.dp, trackColor = Color.Transparent)
}

@Composable
fun LoadingView(text: String = "Carregando…", modifier: Modifier = Modifier) {
    Column(modifier.fillMaxSize(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
        CircularProgressIndicator()
        Spacer(Modifier.height(16.dp))
        Text(text, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

/** Snackbar do M3 (inverso, raio 4) com os avisos rápidos do app; some sozinho. */
@Composable
fun OdsSnackbarHost(toast: Toast?, onDismiss: () -> Unit, modifier: Modifier = Modifier) {
    val state = remember { SnackbarHostState() }
    LaunchedEffect(toast?.id) {
        val current = toast ?: return@LaunchedEffect
        state.showSnackbar(current.message, duration = SnackbarDuration.Short)
        onDismiss()
    }
    SnackbarHost(state, modifier) { data ->
        Snackbar(data, modifier = Modifier.padding(horizontal = 8.dp))
    }
}

// Controles

/** Botões segmentados do M3 (40 dp, contorno, escolhido em primary-container com o check). */
@Composable
fun SegmentedControl(options: List<String>, selected: Int, onSelect: (Int) -> Unit, modifier: Modifier = Modifier) {
    SingleChoiceSegmentedButtonRow(modifier.fillMaxWidth()) {
        options.forEachIndexed { index, option ->
            SegmentedButton(
                selected = index == selected,
                onClick = { onSelect(index) },
                shape = SegmentedButtonDefaults.itemShape(index, options.size),
            ) {
                Text(option, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

/** Caixa de seleção do M3 com o texto ao lado; a linha inteira marca e desmarca. */
@Composable
fun CheckboxRow(text: String, checked: Boolean, onCheckedChange: (Boolean) -> Unit, modifier: Modifier = Modifier) {
    Row(
        modifier.fillMaxWidth().clip(MaterialTheme.shapes.extraSmall)
            .toggleable(value = checked, role = Role.Checkbox, onValueChange = onCheckedChange),
        verticalAlignment = Alignment.Top,
    ) {
        Box(Modifier.size(48.dp), contentAlignment = Alignment.Center) { Checkbox(checked = checked, onCheckedChange = null) }
        Text(
            text, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurface,
            modifier = Modifier.weight(1f).padding(top = 14.dp, bottom = 8.dp, end = 4.dp),
        )
    }
}

/** Ícone num círculo com o fundo do tom (avisos e notificações). */
@Composable
fun ToneCircle(icon: String, tone: Tone, size: Dp = 40.dp, iconSize: Dp = 20.dp) {
    val (foreground, background) = Theme.colors(tone)
    Box(Modifier.size(size).clip(CircleShape).background(background), contentAlignment = Alignment.Center) {
        Icon(icon, size = iconSize, tint = foreground)
    }
}

/** Número de ordem (os passos do M3): círculo no primary com o número 12/16 500. */
@Composable
fun OrderBadge(order: Int, size: Dp = 20.dp) {
    Box(
        Modifier.size(size).clip(CircleShape).background(MaterialTheme.colorScheme.primary).semantics { contentDescription = "Ordem $order" },
        contentAlignment = Alignment.Center,
    ) {
        Text("$order", style = MaterialTheme.typography.labelMedium.tabular(), color = MaterialTheme.colorScheme.onPrimary)
    }
}

@Composable
fun ProvideContentColor(color: Color, content: @Composable () -> Unit) {
    CompositionLocalProvider(LocalContentColor provides color, content = content)
}

@Composable
fun CenteredBox(modifier: Modifier = Modifier, content: @Composable BoxScope.() -> Unit) {
    Box(modifier.fillMaxSize(), contentAlignment = Alignment.Center, content = content)
}

/** Largura máxima do conteúdo em telas largas (formulários da entrada). */
fun Modifier.contentWidth(): Modifier = this.widthIn(max = 560.dp)

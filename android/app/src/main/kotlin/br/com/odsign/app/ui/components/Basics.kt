package br.com.odsign.app.ui.components

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.IconButton
import androidx.compose.material3.IconButtonDefaults
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Snackbar
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawWithContent
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.layout.Layout
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.testTagsAsResourceId
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Constraints
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import br.com.odsign.app.Toast
import br.com.odsign.app.design.Icon
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.app.ui.theme.tabular
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.RecipientStatus
import br.com.odsign.core.domain.Tone
import kotlinx.coroutines.delay

/** Marca o elemento para os testes (e para o UI Automator, pelo resource-id). */
fun Modifier.testTagged(tag: String): Modifier = this.semantics { testTagsAsResourceId = true }.testTag(tag)

fun Modifier.tagged(tag: String?): Modifier = if (tag == null) this else testTagged(tag)

/** Largura máxima do conteúdo em telas largas (tablet na horizontal). */
fun Modifier.contentWidth(): Modifier = this.widthIn(max = 640.dp)

/** Celular estreito ou letra grande: o que fica lado a lado aperta ou passa para a linha de baixo. */
@Composable
fun isTight(): Boolean = LocalConfiguration.current.screenWidthDp < 400 || LocalDensity.current.fontScale > 1f

// Botões (UiButton do web): pílula de 40 (48 de toque), 14/20 500, ícone de 18 a 8 do texto.

enum class ButtonKind {
    /** Preenchido no ultramar (a ação principal). */
    PRIMARY,

    /** Tonal no contêiner do primary. */
    TONAL,

    /** Contornado em outline-control (secundário). */
    SECONDARY,

    /** De texto (ghost). */
    GHOST,
}

@Composable
fun OdsButton(
    text: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    kind: ButtonKind = ButtonKind.PRIMARY,
    enabled: Boolean = true,
    loading: Boolean = false,
    icon: String? = null,
    danger: Boolean = false,
    compact: Boolean = false,
    testTag: String? = null,
    leading: (@Composable () -> Unit)? = null,
) {
    val c = Ods.colors
    val click = { if (!loading) onClick() }
    val hasLeading = icon != null || leading != null || loading
    // O texto que não cabe numa linha vai para a segunda, e o botão cresce; numa linha, a altura é a de sempre.
    val padding = PaddingValues(start = if (hasLeading || compact) 16.dp else 24.dp, end = if (compact) 16.dp else 24.dp, top = 8.dp, bottom = 8.dp)
    val content: @Composable RowScope.() -> Unit = {
        when {
            loading -> Spinner(size = 18.dp, color = LocalContentColor.current)
            leading != null -> Box(Modifier.size(18.dp), contentAlignment = Alignment.Center) { leading() }
            icon != null -> Icon(icon, size = 18.dp)
        }
        if (hasLeading) Spacer(Modifier.width(8.dp))
        Text(text, style = MaterialTheme.typography.labelLarge, maxLines = 3, overflow = TextOverflow.Ellipsis, textAlign = TextAlign.Center)
    }
    val base = modifier.heightIn(min = 40.dp).tagged(testTag)
    when (kind) {
        ButtonKind.PRIMARY -> Button(
            click, base, enabled = enabled, contentPadding = padding,
            colors = ButtonDefaults.buttonColors(
                containerColor = if (danger) c.danger else c.primary,
                contentColor = if (danger) c.onDanger else c.onPrimary,
                disabledContainerColor = c.onSurface.copy(alpha = 0.12f),
                disabledContentColor = c.onSurface.copy(alpha = 0.38f),
            ),
            content = content,
        )
        ButtonKind.TONAL -> Button(
            click, base, enabled = enabled, contentPadding = padding,
            colors = ButtonDefaults.buttonColors(
                containerColor = c.primaryContainer, contentColor = c.onPrimaryContainer,
                disabledContainerColor = c.onSurface.copy(alpha = 0.12f), disabledContentColor = c.onSurface.copy(alpha = 0.38f),
            ),
            content = content,
        )
        ButtonKind.SECONDARY -> OutlinedButton(
            click, base, enabled = enabled, contentPadding = padding,
            colors = ButtonDefaults.outlinedButtonColors(
                contentColor = if (danger) c.danger else c.accent,
                disabledContentColor = c.onSurface.copy(alpha = 0.38f),
            ),
            border = BorderStroke(1.dp, if (enabled) c.outlineControl else c.onSurface.copy(alpha = 0.12f)),
            content = content,
        )
        ButtonKind.GHOST -> TextButton(
            click, base, enabled = enabled,
            contentPadding = PaddingValues(horizontal = 12.dp, vertical = 8.dp),
            colors = ButtonDefaults.textButtonColors(contentColor = if (danger) c.danger else c.accent),
            content = content,
        )
    }
}

/**
 * Duas ações na mesma linha, a principal por último e na largura que sobra. Quando os textos não cabem lado a lado (celular
 * estreito ou letra grande), uma embaixo da outra, na largura toda. [content] tem os dois botões, nessa ordem.
 */
@Composable
fun ActionPair(modifier: Modifier = Modifier, content: @Composable () -> Unit) {
    Layout(content, modifier.fillMaxWidth()) { (first, main), constraints ->
        val gap = 8.dp.roundToPx()
        val width = constraints.maxWidth
        if (first.maxIntrinsicWidth(Constraints.Infinity) + gap + main.maxIntrinsicWidth(Constraints.Infinity) <= width) {
            val a = first.measure(Constraints(maxWidth = width))
            val b = main.measure(Constraints.fixedWidth(width - gap - a.width))
            layout(width, maxOf(a.height, b.height)) {
                a.placeRelative(0, (maxOf(a.height, b.height) - a.height) / 2)
                b.placeRelative(a.width + gap, (maxOf(a.height, b.height) - b.height) / 2)
            }
        } else {
            val a = first.measure(Constraints.fixedWidth(width))
            val b = main.measure(Constraints.fixedWidth(width))
            layout(width, a.height + gap + b.height) {
                a.placeRelative(0, 0)
                b.placeRelative(0, a.height + gap)
            }
        }
    }
}

/**
 * O texto dentro de uma forma de tamanho fixo (as iniciais no avatar, o número no sino) não cresce com a letra do aparelho,
 * que o cortaria na borda; o nome ou a descrição ao lado diz a mesma coisa.
 */
@Composable
fun TextStyle.inFixedShape(): TextStyle = with(LocalDensity.current) { copy(fontSize = fontSize.value.dp.toSp(), lineHeight = lineHeight.value.dp.toSp()) }

/** Botão de ícone (40, 48 de toque), ícone de 24 em on-surface-variant; [selected] no contêiner do primary (o sino aberto). */
@Composable
fun OdsIconButton(
    icon: String,
    contentDescription: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    tint: Color = Ods.colors.onSurfaceVariant,
    enabled: Boolean = true,
    selected: Boolean = false,
    size: Dp = 24.dp,
) {
    val c = Ods.colors
    IconButton(
        onClick, modifier, enabled = enabled,
        colors = IconButtonDefaults.iconButtonColors(
            containerColor = if (selected) c.primaryContainer else Color.Transparent,
            contentColor = if (selected) c.onPrimaryContainer else tint,
        ),
    ) {
        Icon(icon, size = size, contentDescription = contentDescription)
    }
}

// Cartões (UiCard: card, contorno de 1 em outline-variant, raio 12, sem sombra).

@Composable
fun ContentCard(
    modifier: Modifier = Modifier,
    title: String? = null,
    description: String? = null,
    actions: (@Composable RowScope.() -> Unit)? = null,
    onClick: (() -> Unit)? = null,
    content: @Composable ColumnScope.() -> Unit,
) {
    val c = Ods.colors
    Column(
        modifier
            .fillMaxWidth()
            .clip(MaterialTheme.shapes.medium)
            .background(c.card)
            .border(1.dp, c.outlineVariant, MaterialTheme.shapes.medium)
            .then(if (onClick != null) Modifier.clickable(onClick = onClick) else Modifier),
    ) {
        if (title != null) {
            Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 8.dp, top = 12.dp, bottom = if (description == null) 4.dp else 0.dp), verticalAlignment = Alignment.CenterVertically) {
                Text(
                    title, style = MaterialTheme.typography.titleMedium, color = c.onSurface,
                    modifier = Modifier.weight(1f).padding(vertical = 6.dp).semantics { heading() },
                )
                actions?.invoke(this)
            }
            if (description != null) {
                Text(description, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant, modifier = Modifier.padding(horizontal = 16.dp).padding(bottom = 8.dp))
            }
        }
        content()
    }
}

/**
 * Um pedaço de cartão contínuo numa lista preguiçosa: o primeiro arredonda em cima, o último embaixo, e o contorno de 1
 * em outline-variant fica só nas bordas de fora (as linhas entre os itens são as divisórias).
 */
fun Modifier.cardSegment(first: Boolean, last: Boolean, fill: Color, stroke: Color): Modifier {
    val radius = 12.dp
    val shape = androidx.compose.foundation.shape.RoundedCornerShape(
        topStart = if (first) radius else 0.dp, topEnd = if (first) radius else 0.dp,
        bottomStart = if (last) radius else 0.dp, bottomEnd = if (last) radius else 0.dp,
    )
    return this.clip(shape).background(fill).drawWithContent {
        drawContent()
        val width = 1.dp.toPx()
        val extra = radius.toPx() * 2
        val top = if (first) width / 2 else -extra
        val bottom = if (last) size.height - width / 2 else size.height + extra
        drawRoundRect(
            color = stroke,
            topLeft = androidx.compose.ui.geometry.Offset(width / 2, top),
            size = androidx.compose.ui.geometry.Size(size.width - width, bottom - top),
            cornerRadius = androidx.compose.ui.geometry.CornerRadius(radius.toPx()),
            style = androidx.compose.ui.graphics.drawscope.Stroke(width),
        )
    }
}

/** Divisória das linhas dentro do cartão (outline-variant). */
@Composable
fun ListDivider(modifier: Modifier = Modifier, inset: Dp = 0.dp) {
    HorizontalDivider(modifier.padding(start = inset), thickness = 1.dp, color = Ods.colors.outlineVariant)
}

/** Linha de lista do kit (.ods-list-item): ícone ou avatar à esquerda, título, apoio e o que vai à direita. */
@Composable
fun ListRow(
    title: String,
    modifier: Modifier = Modifier,
    supporting: String? = null,
    icon: String? = null,
    iconTint: Color = Ods.colors.onSurfaceVariant,
    titleColor: Color = Ods.colors.onSurface,
    leading: (@Composable () -> Unit)? = null,
    trailing: (@Composable () -> Unit)? = null,
    onClick: (() -> Unit)? = null,
    testTag: String? = null,
) {
    val c = Ods.colors
    Row(
        modifier
            .fillMaxWidth()
            .then(if (onClick != null) Modifier.clickable(onClick = onClick) else Modifier)
            .tagged(testTag)
            .heightIn(min = 56.dp)
            .padding(horizontal = 16.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        when {
            leading != null -> leading()
            icon != null -> Icon(icon, size = 24.dp, tint = iconTint)
        }
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(title, style = MaterialTheme.typography.bodyLarge, color = titleColor)
            supporting?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant) }
        }
        trailing?.invoke()
    }
}

// Chips (UiBadge): pílula de 24, 12/16 500, contêiner e tinta da situação.

@Composable
fun Chip(text: String, tone: Tone, modifier: Modifier = Modifier, icon: String? = null) {
    val colors = Ods.colors.tone(tone)
    Row(
        modifier.heightIn(min = 24.dp).clip(CircleShape).background(colors.container).padding(horizontal = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (icon != null) {
            Icon(icon, size = 16.dp, tint = colors.ink)
            Spacer(Modifier.width(4.dp))
        }
        Text(text, style = MaterialTheme.typography.labelMedium, color = colors.ink, maxLines = 1)
    }
}

@Composable
fun StatusChip(status: EnvelopeStatus, label: String? = null) {
    val text = label ?: status.label
    Chip(text, status.tone, Modifier.clearAndSetSemantics { contentDescription = "Situação: $text" })
}

@Composable
fun RecipientStatusChip(status: RecipientStatus) {
    Chip(status.label, status.tone, icon = status.icon)
}

// Callout (UiAlert): raio 8, contêiner da situação, ícone de 20, a tinta no texto.

@Composable
fun Callout(
    message: String,
    modifier: Modifier = Modifier,
    tone: Tone = Tone.DANGER,
    title: String? = null,
    icon: String? = null,
    actionTitle: String? = null,
    action: (() -> Unit)? = null,
) {
    val colors = Ods.colors.tone(tone)
    val symbol = icon ?: when (tone) {
        Tone.DANGER -> "CircleAlert"
        Tone.WARNING -> "TriangleAlert"
        Tone.SUCCESS -> "CircleCheck"
        else -> "Info"
    }
    Row(
        modifier.fillMaxWidth().clip(MaterialTheme.shapes.small).background(colors.container).padding(start = 16.dp, end = 8.dp, top = 12.dp, bottom = 12.dp),
        verticalAlignment = Alignment.Top,
    ) {
        Icon(symbol, size = 20.dp, tint = colors.ink)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f).padding(end = 8.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            title?.let { Text(it, style = MaterialTheme.typography.titleSmall, color = colors.ink) }
            Text(message, style = MaterialTheme.typography.bodyMedium, color = colors.ink)
            if (actionTitle != null && action != null) {
                TextButton(action, Modifier.padding(top = 2.dp), contentPadding = PaddingValues(horizontal = 0.dp)) {
                    Text(actionTitle, style = MaterialTheme.typography.labelLarge, color = colors.ink)
                }
            }
        }
    }
}

/** Lista de problemas (as conferências antes de enviar): o callout de erro com uma linha por problema. */
@Composable
fun ProblemList(problems: List<String>, modifier: Modifier = Modifier, title: String? = null) {
    val colors = Ods.colors.tone(Tone.DANGER)
    Column(
        modifier.fillMaxWidth().clip(MaterialTheme.shapes.small).background(colors.container).padding(vertical = 12.dp),
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        title?.let { Text(it, style = MaterialTheme.typography.titleSmall, color = colors.ink, modifier = Modifier.padding(horizontal = 16.dp)) }
        problems.forEach { problem ->
            Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp), verticalAlignment = Alignment.Top) {
                Icon("CircleAlert", size = 20.dp, tint = colors.ink)
                Spacer(Modifier.width(12.dp))
                Text(problem, style = MaterialTheme.typography.bodyMedium, color = colors.ink)
            }
        }
    }
}

// Avatar (UiAvatar): iniciais nas quatro cores do web.

@Composable
fun Avatar(name: String, colorIndex: Int = 0, size: Dp = 40.dp) {
    val (background, foreground) = Ods.colors.avatar(colorIndex)
    val initials = br.com.odsign.core.models.Initials.of(name).ifEmpty { "?" }
    Box(Modifier.size(size).clip(CircleShape).background(background), contentAlignment = Alignment.Center) {
        Text(
            initials,
            style = (if (size >= 40.dp) MaterialTheme.typography.titleSmall else MaterialTheme.typography.labelMedium).copy(fontWeight = FontWeight.W500).inFixedShape(),
            color = foreground,
        )
    }
}

/** Ícone num círculo (ícone das notificações: cinza-claro padrão, como no web desde 12/12/2026). */
@Composable
fun IconCircle(icon: String, size: Dp = 40.dp, iconSize: Dp = 20.dp, background: Color = Ods.colors.surfaceContainerHigh, tint: Color = Ods.colors.onSurfaceVariant) {
    Box(Modifier.size(size).clip(CircleShape).background(background), contentAlignment = Alignment.Center) {
        Icon(icon, size = iconSize, tint = tint)
    }
}

/** Número da ordem de assinatura (círculo do primary com o número). */
@Composable
fun OrderBadge(order: Int, size: Dp = 24.dp) {
    val c = Ods.colors
    Box(Modifier.size(size).clip(CircleShape).background(c.primary), contentAlignment = Alignment.Center) {
        Text("$order", style = MaterialTheme.typography.labelMedium.tabular().inFixedShape(), color = c.onPrimary)
    }
}

// Indicadores, carregando e vazio.

@Composable
fun Spinner(modifier: Modifier = Modifier, color: Color = Ods.colors.accent, size: Dp = 20.dp) {
    CircularProgressIndicator(modifier.size(size), color = color, strokeWidth = if (size > 24.dp) 4.dp else 2.dp)
}

@Composable
fun ProgressBar(value: Double, modifier: Modifier = Modifier, color: Color = Ods.colors.accent) {
    LinearProgressIndicator(
        progress = { value.toFloat().coerceIn(0f, 1f) },
        modifier = modifier.fillMaxWidth().height(4.dp),
        color = color,
        trackColor = Ods.colors.surfaceContainerHighest,
        strokeCap = StrokeCap.Round,
        gapSize = 0.dp,
        drawStopIndicator = {},
    )
}

@Composable
fun LoadingView(modifier: Modifier = Modifier) {
    Box(modifier.fillMaxSize(), contentAlignment = Alignment.Center) { Spinner(size = 40.dp) }
}

/** Estado vazio (o do web): ícone de 48, título 16/24 500, a frase e a ação. */
@Composable
fun EmptyState(icon: String, title: String, message: String? = null, actionTitle: String? = null, action: (() -> Unit)? = null, modifier: Modifier = Modifier) {
    val c = Ods.colors
    Column(modifier.fillMaxWidth().padding(horizontal = 24.dp, vertical = 32.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Icon(icon, size = 48.dp, tint = c.onSurfaceVariant)
        Text(title, style = MaterialTheme.typography.titleMedium, color = c.onSurface, textAlign = TextAlign.Center)
        message?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant, textAlign = TextAlign.Center) }
        if (actionTitle != null && action != null) {
            OdsButton(actionTitle, action, Modifier.padding(top = 8.dp), kind = ButtonKind.SECONDARY)
        }
    }
}

/** Aviso passageiro (o toast do web, na snackbar do M3 em inverse-surface); some em 4 s. */
@Composable
fun OdsSnackbarHost(toast: Toast?, onDismiss: () -> Unit, modifier: Modifier = Modifier) {
    if (toast == null) return
    LaunchedEffect(toast.id) {
        delay(4_000)
        onDismiss()
    }
    val c = Ods.colors
    Snackbar(
        modifier.padding(16.dp).widthIn(max = 560.dp),
        containerColor = c.inverseSurface,
        contentColor = c.inverseOnSurface,
        shape = MaterialTheme.shapes.extraSmall,
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            if (toast.isError) {
                Icon("CircleAlert", size = 20.dp, tint = Ods.colors.inverseOnSurface)
                Spacer(Modifier.width(12.dp))
            }
            Text(toast.message, style = MaterialTheme.typography.bodyMedium)
        }
    }
}

@Composable
fun ProvideContentColor(color: Color, content: @Composable () -> Unit) {
    CompositionLocalProvider(LocalContentColor provides color, content = content)
}

@Composable
fun CenteredBox(modifier: Modifier = Modifier, content: @Composable BoxScope.() -> Unit) {
    Box(modifier.fillMaxWidth(), contentAlignment = Alignment.TopCenter, content = content)
}

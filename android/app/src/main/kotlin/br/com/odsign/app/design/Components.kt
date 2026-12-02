package br.com.odsign.app.design

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBars
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.style.LineHeightStyle
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import br.com.odsign.app.Toast
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.RecipientStatus
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.Initials
import kotlinx.coroutines.delay

// Botões (raio 8, rótulo sem caixa-alta, opacidade ao tocar como no iPhone)

@Composable
private fun pressedAlpha(interaction: MutableInteractionSource, pressed: Float): Float {
    val isPressed by interaction.collectIsPressedAsState()
    return if (isPressed) pressed else 1f
}

@Composable
fun PrimaryButton(
    text: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    enabled: Boolean = true,
    loading: Boolean = false,
    icon: String? = null,
    tone: Color = Theme.accent,
    testTag: String? = null,
) {
    val interaction = remember { MutableInteractionSource() }
    Box(
        modifier = modifier
            .fillMaxWidth()
            .heightIn(min = 44.dp)
            .alpha(pressedAlpha(interaction, 0.85f))
            .clip(RoundedCornerShape(Theme.radiusControl))
            .background(tone.copy(alpha = if (enabled) 1f else 0.45f))
            .clickable(interaction, null, enabled = enabled && !loading, role = Role.Button, onClick = onClick)
            .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier)
            .padding(horizontal = 16.dp, vertical = 12.dp),
        contentAlignment = Alignment.Center,
    ) {
        if (loading) {
            Spinner(color = Color.White)
        } else {
            ButtonLabel(text, icon, Color.White)
        }
    }
}

@Composable
fun SecondaryButton(
    text: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    enabled: Boolean = true,
    loading: Boolean = false,
    icon: String? = null,
    tone: Color = Theme.ink900,
    testTag: String? = null,
    /** Marca no lugar do ícone (ex.: o "G" colorido do Continuar com o Google). */
    leading: (@Composable () -> Unit)? = null,
) {
    val interaction = remember { MutableInteractionSource() }
    val shape = RoundedCornerShape(Theme.radiusControl)
    Box(
        modifier = modifier
            .fillMaxWidth()
            .heightIn(min = 44.dp)
            .alpha(pressedAlpha(interaction, 0.8f))
            .clip(shape)
            .background(Theme.secondary)
            .clickable(interaction, null, enabled = enabled && !loading, role = Role.Button, onClick = onClick)
            .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier)
            .padding(horizontal = 16.dp, vertical = 12.dp),
        contentAlignment = Alignment.Center,
    ) {
        if (loading) {
            Spinner(color = tone)
        } else {
            ButtonLabel(text, icon, tone.copy(alpha = if (enabled) 1f else 0.45f), leading)
        }
    }
}

@Composable
private fun ButtonLabel(text: String, icon: String?, color: Color, leading: (@Composable () -> Unit)? = null) {
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.Center) {
        if (leading != null) {
            leading()
            Spacer(Modifier.width(10.dp))
        } else if (icon != null) {
            Icon(icon, size = 20.dp, tint = color)
            Spacer(Modifier.width(8.dp))
        }
        Text(text, style = Type.callout.medium(), color = color, textAlign = TextAlign.Center)
    }
}

/** Botão de texto (os links da barra de navegação e das linhas do iPhone). */
@Composable
fun TextButton(
    text: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    style: TextStyle = Type.subheadline.medium(),
    color: Color = Theme.accent,
    enabled: Boolean = true,
) {
    val interaction = remember { MutableInteractionSource() }
    Text(
        text,
        style = style,
        color = color.copy(alpha = if (enabled) 1f else 0.4f),
        modifier = modifier
            .alpha(pressedAlpha(interaction, 0.5f))
            .clip(RoundedCornerShape(4.dp))
            .clickable(interaction, null, enabled = enabled, role = Role.Button, onClick = onClick)
            .padding(horizontal = 4.dp, vertical = 6.dp),
    )
}

/** Botão só com ícone (barra de navegação), com a área de toque de 48 dp do Android. */
@Composable
fun IconButton(icon: String, contentDescription: String, onClick: () -> Unit, modifier: Modifier = Modifier, tint: Color = Theme.accent, size: Dp = 24.dp) {
    val interaction = remember { MutableInteractionSource() }
    Box(
        modifier = modifier
            .size(48.dp)
            .alpha(pressedAlpha(interaction, 0.5f))
            .clip(CircleShape)
            .clickable(interaction, null, role = Role.Button, onClick = onClick)
            .semantics { this.contentDescription = contentDescription },
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon, size = size, tint = tint)
    }
}

// Situação em pílula (Concluído em selo, Rascunho/Anulado em rascunho, em curso em névoa)

fun statusColors(status: EnvelopeStatus): Pair<Color, Color> = when (status) {
    EnvelopeStatus.COMPLETED -> Color.White to Theme.selo
    EnvelopeStatus.CREATED, EnvelopeStatus.VOIDED, EnvelopeStatus.UNKNOWN -> Theme.grafite to Theme.rascunho
    EnvelopeStatus.SENT, EnvelopeStatus.DELIVERED, EnvelopeStatus.CORRECT -> Theme.ultramar to Theme.nevoa
    EnvelopeStatus.DECLINED -> Theme.danger600 to Theme.danger100
    EnvelopeStatus.EXPIRED -> Theme.warning600 to Theme.warning100
}

@Composable
fun StatusPill(status: EnvelopeStatus, label: String? = null) {
    val (foreground, background) = statusColors(status)
    val text = label ?: status.label
    Text(
        text,
        style = Type.caption.medium(),
        color = foreground,
        maxLines = 1,
        modifier = Modifier
            .clip(CircleShape)
            .background(background)
            .padding(horizontal = 10.dp, vertical = 4.dp)
            .clearAndSetSemantics { contentDescription = "Situação: $text" },
    )
}

@Composable
fun RecipientStatusBadge(status: RecipientStatus) {
    val (foreground, background) = Theme.colors(status.tone)
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier.clip(CircleShape).background(background).padding(horizontal = 8.dp, vertical = 3.dp),
    ) {
        Icon(status.icon, size = 16.dp, tint = foreground)
        Spacer(Modifier.width(4.dp))
        Text(status.label, style = Type.caption.medium(), color = foreground, maxLines = 1)
    }
}

// Cartão, títulos, barra de progresso

fun Modifier.card(padding: Dp = 16.dp): Modifier = this
    .fillMaxWidth()
    // A sombra do cartão do web (shadow-md), leve.
    .shadow(3.dp, RoundedCornerShape(Theme.radiusCard), ambientColor = Color.Black.copy(alpha = 0.06f), spotColor = Color.Black.copy(alpha = 0.08f))
    .clip(RoundedCornerShape(Theme.radiusCard))
    .background(Color.White)
    .border(1.dp, Theme.linha, RoundedCornerShape(Theme.radiusCard))
    .padding(padding)

@Composable
fun SectionTitle(text: String, trailing: String? = null, action: (() -> Unit)? = null) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Text(text, style = Type.headline.medium(), color = Theme.ink900, modifier = Modifier.weight(1f).semantics { heading() })
        if (trailing != null && action != null) {
            TextButton(trailing, action)
        }
    }
}

@Composable
fun ProgressBar(value: Double, modifier: Modifier = Modifier) {
    val fraction = value.coerceIn(0.0, 1.0).toFloat()
    Box(
        modifier
            .fillMaxWidth()
            .height(6.dp)
            .clip(CircleShape)
            .background(Theme.nevoa)
            .semantics { contentDescription = "Andamento: ${(value * 100).toInt()} por cento" },
    ) {
        if (fraction > 0f) {
            Box(Modifier.fillMaxWidth(fraction).height(6.dp).clip(CircleShape).background(if (value >= 1) Theme.selo else Theme.ultramar))
        }
    }
}

// Avatar (iniciais, cor pelo id como no site)

private val avatarPalette = listOf(Theme.nevoa to Theme.ultramar, Theme.success100 to Theme.selo, Theme.luz to Theme.nanquim, Theme.linha to Theme.grafite)

@Composable
fun Avatar(name: String, colorIndex: Int = 0, size: Dp = 40.dp) {
    val (background, foreground) = avatarPalette[Math.floorMod(colorIndex, avatarPalette.size)]
    val initials = Initials.of(name).ifEmpty { "?" }
    Box(Modifier.size(size).clip(CircleShape).background(background).clearAndSetSemantics { }, contentAlignment = Alignment.Center) {
        Text(
            initials,
            style = Type.body.semibold().copy(
                fontSize = (size.value * 0.38f).sp,
                lineHeight = (size.value * 0.38f).sp,
                lineHeightStyle = LineHeightStyle(LineHeightStyle.Alignment.Center, LineHeightStyle.Trim.Both),
            ),
            color = foreground,
        )
    }
}

// Estados: vazio, erro, carregando, aviso rápido

@Composable
fun EmptyState(icon: String, title: String, message: String? = null, actionTitle: String? = null, action: (() -> Unit)? = null, modifier: Modifier = Modifier) {
    Column(modifier.fillMaxWidth().padding(32.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Icon(icon, size = 40.dp, tint = Theme.ink500)
        Text(title, style = Type.headline.medium(), color = Theme.ink900, textAlign = TextAlign.Center)
        if (message != null) {
            Text(message, style = Type.subheadline, color = Theme.ink700, textAlign = TextAlign.Center)
        }
        if (actionTitle != null && action != null) {
            PrimaryButton(actionTitle, action, Modifier.widthIn(max = 260.dp).padding(top = 4.dp))
        }
    }
}

/** Alerta com canto reto (identidade v2), nas cores de feedback. */
@Composable
fun NoticeBanner(message: String, tone: Tone = Tone.DANGER, actionTitle: String? = null, modifier: Modifier = Modifier, action: (() -> Unit)? = null) {
    val (foreground, background) = Theme.colors(tone)
    Row(
        modifier.fillMaxWidth().clip(RoundedCornerShape(2.dp)).background(background).padding(12.dp),
        verticalAlignment = Alignment.Top,
    ) {
        Icon(if (tone == Tone.DANGER) "CircleAlert" else if (tone == Tone.WARNING) "TriangleAlert" else "Info", size = 20.dp, tint = foreground)
        Spacer(Modifier.width(10.dp))
        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Text(message, style = Type.subheadline, color = Theme.ink900)
            if (actionTitle != null && action != null) {
                TextButton(actionTitle, action, style = Type.subheadline.semibold(), color = foreground, modifier = Modifier.padding(start = 0.dp))
            }
        }
    }
}

@Composable
fun Spinner(modifier: Modifier = Modifier, color: Color = Theme.ink500, size: Dp = 20.dp) {
    CircularProgressIndicator(modifier = modifier.size(size), color = color, strokeWidth = 2.dp, trackColor = Color.Transparent)
}

@Composable
fun LoadingView(text: String = "Carregando…", modifier: Modifier = Modifier) {
    Column(modifier.fillMaxSize(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) {
        Spinner(size = 28.dp)
        Spacer(Modifier.height(12.dp))
        Text(text, style = Type.subheadline.medium(), color = Theme.ink700)
    }
}

@Composable
fun ToastHost(toast: Toast?, onDismiss: () -> Unit, modifier: Modifier = Modifier) {
    Box(modifier.fillMaxWidth().windowInsetsPadding(WindowInsets.statusBars), contentAlignment = Alignment.TopCenter) {
        AnimatedVisibility(toast != null, enter = slideInVertically { -it } + fadeIn(), exit = slideOutVertically { -it } + fadeOut()) {
            val current = toast ?: return@AnimatedVisibility
            Row(
                Modifier
                    .padding(horizontal = 16.dp, vertical = 8.dp)
                    .fillMaxWidth()
                    .clip(RoundedCornerShape(Theme.radiusCard))
                    .background(Theme.nanquim)
                    .clickable(onClick = onDismiss)
                    .padding(horizontal = 16.dp, vertical = 12.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon(if (current.isError) "CircleAlert" else "CircleCheck", size = 20.dp, tint = if (current.isError) Theme.danger600 else Theme.success600)
                Spacer(Modifier.width(10.dp))
                Text(current.message, style = Type.subheadline.medium(), color = Color.White)
            }
        }
    }
    LaunchedEffect(toast?.id) {
        if (toast != null) {
            delay(3_500)
            onDismiss()
        }
    }
}

// Formulário (o Form agrupado do iPhone): cabeçalho, linhas num cartão branco e rodapé.

@Composable
fun FormSection(header: String? = null, footer: String? = null, modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    Column(modifier.fillMaxWidth()) {
        if (header != null) {
            Text(header.uppercase(), style = Type.footnote, color = Theme.ink700, modifier = Modifier.padding(start = 16.dp, end = 16.dp, bottom = 6.dp).semantics { heading() })
        }
        Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(Theme.radiusCard)).background(Color.White).border(1.dp, Theme.border, RoundedCornerShape(Theme.radiusCard)), content = content)
        if (footer != null) {
            Text(footer, style = Type.footnote, color = Theme.ink700, modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = 6.dp))
        }
    }
}

/** Linha de formulário ou de lista, com o toque que destaca a linha. */
@Composable
fun FormRow(
    modifier: Modifier = Modifier,
    onClick: (() -> Unit)? = null,
    enabled: Boolean = true,
    padding: Dp = 16.dp,
    vertical: Dp = 12.dp,
    content: @Composable RowScope.() -> Unit,
) {
    val interaction = remember { MutableInteractionSource() }
    val pressed by interaction.collectIsPressedAsState()
    Row(
        modifier
            .fillMaxWidth()
            .heightIn(min = 48.dp)
            .background(if (pressed) Theme.muted else Color.Transparent)
            .then(if (onClick != null) Modifier.clickable(interaction, null, enabled = enabled, role = Role.Button, onClick = onClick) else Modifier)
            .padding(horizontal = padding, vertical = vertical),
        verticalAlignment = Alignment.CenterVertically,
        content = content,
    )
}

@Composable
fun RowDivider(start: Dp = 16.dp) {
    HorizontalDivider(Modifier.padding(start = start), thickness = 1.dp, color = Theme.linhaTabela)
}

/** Controle segmentado do iPhone (formas de envio, filtros das notificações). */
@Composable
fun SegmentedControl(options: List<String>, selected: Int, onSelect: (Int) -> Unit, modifier: Modifier = Modifier) {
    Row(
        modifier.fillMaxWidth().clip(RoundedCornerShape(Theme.radiusControl)).background(Theme.rascunho).padding(2.dp),
    ) {
        options.forEachIndexed { index, option ->
            val active = index == selected
            Box(
                Modifier
                    .weight(1f)
                    .heightIn(min = 34.dp)
                    .clip(RoundedCornerShape(Theme.radiusControl - 1.dp))
                    .background(if (active) Color.White else Color.Transparent)
                    .then(if (active) Modifier.border(BorderStroke(0.5.dp, Theme.linha), RoundedCornerShape(Theme.radiusControl - 1.dp)) else Modifier)
                    .clickable(role = Role.Tab) { onSelect(index) }
                    .semantics { if (active) contentDescription = "$option, selecionado" },
                contentAlignment = Alignment.Center,
            ) {
                Text(option, style = if (active) Type.subheadline.semibold() else Type.subheadline.medium(), color = Theme.ink900, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
    }
}

/** Ícone num círculo com o fundo do tom (indicadores do Início, avisos). */
@Composable
fun ToneCircle(icon: String, tone: Tone, size: Dp = 40.dp, iconSize: Dp = 20.dp) {
    val (foreground, background) = Theme.colors(tone)
    Box(Modifier.size(size).clip(CircleShape).background(background), contentAlignment = Alignment.Center) {
        Icon(icon, size = iconSize, tint = foreground)
    }
}

/** Número de ordem num quadrado nanquim de canto reto (ordem de assinatura). */
@Composable
fun OrderBadge(order: Int, size: Dp = 18.dp, shape: Shape = RoundedCornerShape(2.dp)) {
    Box(Modifier.size(size).clip(shape).background(Theme.nanquim).semantics { contentDescription = "Ordem $order" }, contentAlignment = Alignment.Center) {
        Text("$order", style = Type.caption2.bold(), color = Color.White)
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

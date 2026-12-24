package br.com.odsign.app.ui.components

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.PrimaryScrollableTabRow
import androidx.compose.material3.Tab
import androidx.compose.material3.TabRowDefaults
import androidx.compose.material3.TabRowDefaults.tabIndicatorOffset
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import br.com.odsign.app.design.Icon
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.app.ui.theme.semibold
import br.com.odsign.app.ui.theme.tabular

/** Respiro lateral das páginas no celular (o --page-gutter do web abaixo de 640 px). */
val PageGutter: Dp = 16.dp

/**
 * Cabeçalho da página (UiPageHeader): o título 24/32, a descrição 14/20 embaixo e as ações logo abaixo (no celular
 * elas descem do lado do título para a linha de baixo, como no web estreito).
 */
@Composable
fun PageHeader(
    title: String,
    modifier: Modifier = Modifier,
    description: String? = null,
    leading: (@Composable () -> Unit)? = null,
    trailing: (@Composable () -> Unit)? = null,
    actions: (@Composable RowScope.() -> Unit)? = null,
) {
    val c = Ods.colors
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        leading?.invoke()
        Row(verticalAlignment = Alignment.Top) {
            Text(
                title, style = MaterialTheme.typography.headlineSmall, color = c.onSurface,
                modifier = Modifier.weight(1f).semantics { heading() }.testTagged("page-title"),
            )
            trailing?.let {
                Spacer(Modifier.width(8.dp))
                it()
            }
        }
        description?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant) }
        if (actions != null) {
            Row(Modifier.padding(top = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically, content = actions)
        }
    }
}

/** Título de bloco do Início (.ods-home-links-title): 20/28 com o ícone de 24 antes. */
@Composable
fun SectionHeading(title: String, icon: String? = null, modifier: Modifier = Modifier, action: (@Composable () -> Unit)? = null) {
    val c = Ods.colors
    Row(modifier.fillMaxWidth().heightIn(min = 40.dp), verticalAlignment = Alignment.CenterVertically) {
        icon?.let {
            Icon(it, size = 24.dp, tint = c.onSurface)
            Spacer(Modifier.width(8.dp))
        }
        Text(title, style = MaterialTheme.typography.titleLarge.copy(fontSize = MaterialTheme.typography.titleLarge.fontSize * (20f / 22f)), color = c.onSurface, modifier = Modifier.weight(1f).semantics { heading() })
        action?.invoke()
    }
}

/**
 * Cartão de destaque (.ods-feature-card, o do Incluído em todos os planos): contêiner do primary, sem contorno, raio
 * 12, o ícone de 20 num círculo de 40 no card, o nome 14/20 600, o texto 12/16 e, à direita, o número.
 */
@Composable
fun FeatureCard(
    title: String,
    icon: String,
    modifier: Modifier = Modifier,
    text: String? = null,
    value: String? = null,
    onClick: (() -> Unit)? = null,
    testTag: String? = null,
) {
    val c = Ods.colors
    Row(
        modifier
            .fillMaxWidth()
            .clip(MaterialTheme.shapes.medium)
            .background(c.primaryContainer)
            .then(if (onClick != null) Modifier.clickable(onClick = onClick) else Modifier)
            .tagged(testTag)
            .clearAndSetSemantics {
                contentDescription = listOfNotNull(title, value, text).joinToString(": ")
                if (onClick != null) role = Role.Button
            }
            .padding(12.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        IconCircle(icon, background = c.card, tint = c.onPrimaryContainer)
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(title, style = MaterialTheme.typography.bodyMedium.semibold(), color = c.onPrimaryContainer)
            text?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant) }
        }
        value?.let { Text(it, style = MaterialTheme.typography.titleLarge.tabular().semibold(), color = c.onPrimaryContainer) }
    }
}

/**
 * Área de envio (.ods-dropzone--button): tracejada em outline-control, raio 16, o ícone de envio preenchido num
 * círculo do primary-container, o título e a frase; o bloco inteiro é o botão. [compact] é a faixa "Adicionar mais".
 * Direto na página (Início e Aceite via WhatsApp), sem [outlined]: os blocos brancos não têm borda.
 */
@Composable
fun Dropzone(
    title: String,
    detail: String?,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    compact: Boolean = false,
    busy: Boolean = false,
    outlined: Boolean = true,
    testTag: String? = null,
) {
    val c = Ods.colors
    val shape = RoundedCornerShape(16.dp)
    val stroke = c.outlineControl
    val content: @Composable ColumnScope.() -> Unit = {
        if (busy) Spinner(size = 24.dp) else IconCircle("UploadFilled", size = if (compact) 40.dp else 48.dp, iconSize = 24.dp, background = c.primaryContainer, tint = c.onPrimaryContainer)
    }
    val body = modifier
        .fillMaxWidth()
        .clip(shape)
        .background(c.card)
        .drawBehind {
            if (!outlined) return@drawBehind
            val width = 1.5.dp.toPx()
            drawRoundRect(
                color = stroke,
                style = Stroke(width = width, pathEffect = PathEffect.dashPathEffect(floatArrayOf(8.dp.toPx(), 6.dp.toPx()))),
                cornerRadius = CornerRadius(16.dp.toPx()),
                topLeft = androidx.compose.ui.geometry.Offset(width / 2, width / 2),
                size = androidx.compose.ui.geometry.Size(size.width - width, size.height - width),
            )
        }
        .clickable(enabled = !busy, role = Role.Button, onClick = onClick)
        .tagged(testTag)
    if (compact) {
        Row(body.padding(horizontal = 16.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(16.dp)) {
            Column { content() }
            Text(title, style = MaterialTheme.typography.titleSmall, color = c.onSurface)
        }
    } else {
        Column(
            body.heightIn(min = 180.dp).padding(24.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(12.dp, Alignment.CenterVertically),
        ) {
            content()
            Text(title, style = MaterialTheme.typography.headlineSmall.copy(fontSize = MaterialTheme.typography.titleLarge.fontSize, lineHeight = MaterialTheme.typography.titleLarge.lineHeight), color = c.onSurface, textAlign = TextAlign.Center)
            detail?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant, textAlign = TextAlign.Center) }
        }
    }
}

/** Abas da página do M3 (UiPageTabs): só o texto, alinhadas à margem, o indicador de 3 no primary. */
@Composable
fun PageTabs(options: List<String>, selected: Int, onSelect: (Int) -> Unit, modifier: Modifier = Modifier, tags: List<String>? = null) {
    val c = Ods.colors
    PrimaryScrollableTabRow(
        selectedTabIndex = selected,
        modifier = modifier.fillMaxWidth(),
        containerColor = c.canvas,
        contentColor = c.accent,
        edgePadding = PageGutter - 16.dp,
        divider = { androidx.compose.material3.HorizontalDivider(color = c.outlineVariant) },
        indicator = {
            TabRowDefaults.PrimaryIndicator(Modifier.tabIndicatorOffset(selected, matchContentSize = true), width = Dp.Unspecified, color = c.accent)
        },
    ) {
        options.forEachIndexed { index, option ->
            Tab(
                selected = index == selected,
                onClick = { onSelect(index) },
                selectedContentColor = c.accent,
                unselectedContentColor = c.onSurfaceVariant,
                modifier = Modifier.tagged(tags?.getOrNull(index)),
                text = { Text(option, style = MaterialTheme.typography.titleSmall) },
            )
        }
    }
}

/** Número em pílula (os contadores do menu lateral). */
@Composable
fun CountBadge(count: Int, modifier: Modifier = Modifier, strong: Boolean = false) {
    val c = Ods.colors
    Box(
        modifier
            .heightIn(min = 20.dp)
            .clip(CircleShape)
            .background(if (strong) c.danger else c.surfaceContainerHigh)
            .padding(horizontal = 6.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(
            if (count > 99) "99+" else "$count", style = MaterialTheme.typography.labelSmall.tabular(),
            color = if (strong) c.onDanger else c.onSurfaceVariant,
        )
    }
}

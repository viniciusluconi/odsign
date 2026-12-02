package br.com.odsign.app.design

import androidx.compose.foundation.text.selection.LocalTextSelectionColors
import androidx.compose.foundation.text.selection.TextSelectionColors
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.LineHeightStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import br.com.odsign.app.R
import br.com.odsign.core.domain.Tone

/**
 * Design system do app web (preset shadcn "Luma", 02/12/2026; docs/design-system.md), o mesmo do Theme.swift do iPhone:
 * a primária é o ultramar do logotipo, os neutros do preset (texto #0A0A0A, secundário #737373, bordas #E5E5E5, muted
 * #F5F5F5, fundo #FAFAFA), botões e campos em pílula (44 dp no toque), cartões com raio 20, borda e sombra leve, e as
 * cores de feedback de antes. Tipografia Inter (a do ODSign) com a escala dos estilos do iPhone, em sp.
 */
object Theme {
    // Marca
    val branco = Color.White
    val nanquim = Color(0xFF0E132F)
    val ultramar = Color(0xFF2F4BE3)
    val luz = Color(0xFF8EA5FD)
    val selo = Color(0xFF098356)

    // Neutros do preset (shadcn Luma)
    val foreground = Color(0xFF0A0A0A)
    val mutedForeground = Color(0xFF737373)
    val border = Color(0xFFE5E5E5)
    val muted = Color(0xFFF5F5F5)
    val secondary = Color(0xFFF4F4F5)
    val page = Color(0xFFFAFAFA)

    /** Primária a 8% sobre o branco (atalhos e destaques do Início) e a 14% (pressionado). */
    val primaryTint = Color(0xFFEEF1FD)
    val primaryTintPressed = Color(0xFFE2E6FB)

    // Nomes de sempre, ligados ao preset
    val nevoa = primaryTint
    val grafite = mutedForeground
    val linha = border
    val linhaTabela = border
    val rascunho = muted
    val surfaceMuted = page

    // Papéis
    val accent = ultramar
    val ink900 = foreground
    val ink700 = mutedForeground
    val ink500 = mutedForeground.copy(alpha = 0.8f)
    val ink300 = mutedForeground.copy(alpha = 0.4f)
    val background = page

    // Feedback (alertas, avisos, situação)
    val success600 = Color(0xFF00875C)
    val success100 = Color(0xFFE1F5EC)
    val danger600 = Color(0xFFEC004C)
    val danger100 = Color(0xFFFDE6EE)
    val warning600 = Color(0xFFB25E00)
    val warning100 = Color(0xFFFFF2DF)
    val info600 = Color(0xFF2463D1)
    val info100 = Color(0xFFE7EEFB)

    /** Pílula: metade da altura mínima de toque (44 dp). */
    val radiusControl = 22.dp
    val radiusCard = 20.dp
    /** Linhas de lista e menus (o rounded-row do web). */
    val radiusRow = 12.dp

    /** Cores de um tom (texto/ícone e fundo). */
    fun colors(tone: Tone): Pair<Color, Color> = when (tone) {
        Tone.ACCENT -> ultramar to nevoa
        Tone.SUCCESS -> success600 to success100
        Tone.DANGER -> danger600 to danger100
        Tone.WARNING -> warning600 to warning100
        Tone.INFO -> info600 to info100
        Tone.NEUTRAL -> grafite to rascunho
    }
}

val Inter = FontFamily(
    Font(R.font.inter_regular, FontWeight.Normal),
    Font(R.font.inter_medium, FontWeight.Medium),
    Font(R.font.inter_semibold, FontWeight.SemiBold),
    Font(R.font.inter_bold, FontWeight.Bold),
)

/** Inter Display: o corte óptico dos títulos grandes, como no app web. */
val InterDisplay = FontFamily(Font(R.font.inter_display_semibold, FontWeight.SemiBold))

/** Os estilos de texto do iPhone (Dynamic Type no tamanho padrão), com as mesmas regras de peso das telas do iOS. */
object Type {
    private val trim = LineHeightStyle(LineHeightStyle.Alignment.Center, LineHeightStyle.Trim.None)
    private fun style(size: Int, line: Int, weight: FontWeight = FontWeight.Normal, family: FontFamily = Inter) =
        TextStyle(fontFamily = family, fontSize = size.sp, lineHeight = line.sp, fontWeight = weight, lineHeightStyle = trim)

    val largeTitle = style(34, 41, FontWeight.SemiBold, InterDisplay)
    val title = style(28, 34, FontWeight.SemiBold, InterDisplay)
    val title2 = style(22, 28, FontWeight.SemiBold, InterDisplay)
    val title3 = style(20, 25, FontWeight.SemiBold)
    val headline = style(17, 22, FontWeight.SemiBold)
    val body = style(17, 22)
    val callout = style(16, 21)
    val subheadline = style(15, 20)
    val footnote = style(13, 18)
    val caption = style(12, 16)
    val caption2 = style(11, 13)
}

fun TextStyle.medium() = copy(fontWeight = FontWeight.Medium)
fun TextStyle.semibold() = copy(fontWeight = FontWeight.SemiBold)
fun TextStyle.bold() = copy(fontWeight = FontWeight.Bold)

/** Números alinhados (horários, hash), como o monospacedDigit do iPhone. */
fun TextStyle.tabular() = copy(fontFeatureSettings = "tnum")

@Composable
fun OdsTheme(content: @Composable () -> Unit) {
    val scheme = lightColorScheme(
        primary = Theme.ultramar,
        onPrimary = Color.White,
        primaryContainer = Theme.nevoa,
        onPrimaryContainer = Theme.ultramar,
        secondary = Theme.grafite,
        onSecondary = Color.White,
        background = Theme.background,
        onBackground = Theme.ink900,
        surface = Color.White,
        onSurface = Theme.ink900,
        surfaceVariant = Theme.rascunho,
        onSurfaceVariant = Theme.ink700,
        surfaceContainer = Color.White,
        surfaceContainerHigh = Color.White,
        surfaceContainerHighest = Color.White,
        surfaceContainerLow = Color.White,
        outline = Theme.linha,
        outlineVariant = Theme.linhaTabela,
        error = Theme.danger600,
        onError = Color.White,
    )
    MaterialTheme(colorScheme = scheme, typography = MaterialTheme.typography.copy(
        bodyLarge = Type.body, bodyMedium = Type.subheadline, bodySmall = Type.footnote,
        labelLarge = Type.subheadline.semibold(), labelMedium = Type.caption.medium(), labelSmall = Type.caption2.medium(),
        titleLarge = Type.title3, titleMedium = Type.headline, titleSmall = Type.subheadline.semibold(),
        headlineSmall = Type.title2, headlineMedium = Type.title, headlineLarge = Type.largeTitle,
    )) {
        CompositionLocalProvider(
            LocalContentColor provides Theme.ink900,
            LocalTextSelectionColors provides TextSelectionColors(Theme.ultramar, Theme.ultramar.copy(alpha = 0.25f)),
            content = content,
        )
    }
}

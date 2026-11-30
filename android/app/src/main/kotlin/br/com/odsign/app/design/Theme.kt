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
 * Identidade visual v2 no app, a mesma do Theme.swift do iPhone: só a paleta oficial (mais as cores de feedback), raio 8
 * em botões e campos, 10 em cartões. Tipografia Inter (a do ODSign; a fonte do sistema do Android é a Roboto, que a marca
 * não usa) com a escala dos estilos do iPhone, em sp para seguir o tamanho de fonte escolhido no Android.
 */
object Theme {
    // Paleta oficial
    val branco = Color.White
    val nanquim = Color(0xFF0E132F)
    val ultramar = Color(0xFF2F4BE3)
    val luz = Color(0xFF8EA5FD)
    val nevoa = Color(0xFFE9EEFF)
    val grafite = Color(0xFF575D6F)
    val selo = Color(0xFF098356)
    val linha = Color(0xFFE4E3E4)

    // Cores de apoio do handoff
    val linhaTabela = Color(0xFFF0EEF4)
    val rascunho = Color(0xFFF0EFF0)
    val surfaceMuted = Color(0xFFF4F7FF)

    // Papéis
    val accent = ultramar
    val ink900 = nanquim
    val ink700 = grafite
    val ink500 = grafite.copy(alpha = 0.7f)
    val ink300 = grafite.copy(alpha = 0.35f)
    val background = surfaceMuted

    // Feedback (alertas, avisos, situação)
    val success600 = Color(0xFF00875C)
    val success100 = Color(0xFFE1F5EC)
    val danger600 = Color(0xFFEC004C)
    val danger100 = Color(0xFFFDE6EE)
    val warning600 = Color(0xFFB25E00)
    val warning100 = Color(0xFFFFF2DF)
    val info600 = Color(0xFF2463D1)
    val info100 = Color(0xFFE7EEFB)

    val radiusControl = 8.dp
    val radiusCard = 10.dp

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

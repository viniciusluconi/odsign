package br.com.odsign.app.ui.theme

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.selection.LocalTextSelectionColors
import androidx.compose.foundation.text.selection.TextSelectionColors
import androidx.compose.material3.ColorScheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Shapes
import androidx.compose.material3.Typography
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.ReadOnlyComposable
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontVariation
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import br.com.odsign.app.R
import br.com.odsign.core.domain.Tone

/**
 * Cores do app (16/12/2026, docs/design-system.md › Apps do celular): os papéis do M3 de resources/css/palette.css, os
 * mesmos do app web, claro e escuro. O primary é o ultramar #2F4BE3 nos dois temas, mas no escuro só como fundo; texto,
 * ícone e traço no primary usam o [accent] (o --accent-600 do web). Nada fora daqui: as telas leem [Ods.colors].
 */
@Immutable
data class OdsColors(
    val dark: Boolean,
    /** Fundo cheio do primary (botão preenchido, item escolhido cheio). */
    val primary: Color,
    val onPrimary: Color,
    val primaryContainer: Color,
    val onPrimaryContainer: Color,
    /** Texto, ícone, foco e traços no primary (--accent-600). */
    val accent: Color,
    /** Fundo das telas e da barra superior (--canvas). */
    val canvas: Color,
    /** Cartões, gaveta, folhas e janelas (--card). */
    val card: Color,
    /** O que flutua sobre o cartão: menus e janelas (no escuro, um tom acima). */
    val floating: Color,
    val surfaceContainerLow: Color,
    val surfaceContainer: Color,
    val surfaceContainerHigh: Color,
    val surfaceContainerHighest: Color,
    val onSurface: Color,
    val onSurfaceVariant: Color,
    /** Contorno dos campos. */
    val outline: Color,
    /** Contorno de botão, chip, filtro e da área de envio. */
    val outlineControl: Color,
    /** Linhas e o contorno dos cartões. */
    val outlineVariant: Color,
    val inverseSurface: Color,
    val inverseOnSurface: Color,
    val inversePrimary: Color,
    val danger: Color,
    val onDanger: Color,
    val dangerContainer: Color,
    val dangerInk: Color,
    val success: Color,
    val successContainer: Color,
    val successInk: Color,
    val warning: Color,
    val onWarning: Color,
    val warningContainer: Color,
    val warningInk: Color,
    val info: Color,
    val infoContainer: Color,
    val infoInk: Color,
) {
    /** Cor, contêiner e tinta de um tom (chips, callouts e ícones de situação). */
    fun tone(tone: Tone): ToneColors = when (tone) {
        Tone.ACCENT -> ToneColors(accent, primaryContainer, onPrimaryContainer)
        Tone.SUCCESS -> ToneColors(success, successContainer, successInk)
        Tone.DANGER -> ToneColors(danger, dangerContainer, dangerInk)
        Tone.WARNING -> ToneColors(warning, warningContainer, warningInk)
        Tone.INFO -> ToneColors(info, infoContainer, infoInk)
        Tone.NEUTRAL -> ToneColors(onSurfaceVariant, surfaceContainerHigh, onSurfaceVariant)
    }

    /** As quatro cores dos avatares do web (contêiner do primary, verde, azul médio e neutro). */
    fun avatar(index: Int): Pair<Color, Color> = when (Math.floorMod(index, 4)) {
        0 -> primaryContainer to onPrimaryContainer
        1 -> successContainer to successInk
        2 -> infoContainer to infoInk
        else -> surfaceContainerHigh to onSurfaceVariant
    }
}

/** Cor (texto e ícone fora do contêiner), contêiner e a tinta dentro dele. */
@Immutable
data class ToneColors(val color: Color, val container: Color, val ink: Color)

private val Ultramar = Color(0xFF2F4BE3)

/** Cores da marca fora das telas da conta: o fundo do topo do site nas boas-vindas (nanquim, ultramar e luz). */
object Brand {
    val nanquim = Color(0xFF0E132F)
    val ultramar = Ultramar
    val luz = Color(0xFF8EA5FD)
}

val LightOdsColors = OdsColors(
    dark = false,
    primary = Ultramar,
    onPrimary = Color(0xFFFFFFFF),
    primaryContainer = Color(0xFFD2E4FF),
    onPrimaryContainer = Color(0xFF1B4975),
    accent = Ultramar,
    canvas = Color(0xFFF7F9FD),
    card = Color(0xFFFFFFFF),
    floating = Color(0xFFFFFFFF),
    surfaceContainerLow = Color(0xFFF1F4F7),
    surfaceContainer = Color(0xFFECEEF1),
    surfaceContainerHigh = Color(0xFFE6E8EC),
    surfaceContainerHighest = Color(0xFFE0E3E6),
    onSurface = Color(0xFF181C1F),
    onSurfaceVariant = Color(0xFF41484D),
    outline = Color(0xFF71787E),
    outlineControl = Color(0xFFC0C7CD),
    outlineVariant = Color(0xFFE6E8EC),
    inverseSurface = Color(0xFF2D3134),
    inverseOnSurface = Color(0xFFEFF1F4),
    inversePrimary = Color(0xFFA1C9FD),
    danger = Color(0xFFBA1A1A),
    onDanger = Color(0xFFFFFFFF),
    dangerContainer = Color(0xFFFFDAD6),
    dangerInk = Color(0xFF93000A),
    success = Color(0xFF236A4C),
    successContainer = Color(0xFFAAF2CB),
    successInk = Color(0xFF005236),
    warning = Color(0xFF825500),
    onWarning = Color(0xFFFFFFFF),
    warningContainer = Color(0xFFFFDDB2),
    warningInk = Color(0xFF624000),
    info = Color(0xFF0B61A4),
    infoContainer = Color(0xFFD2E4FF),
    infoInk = Color(0xFF00497F),
)

val DarkOdsColors = OdsColors(
    dark = true,
    primary = Ultramar,
    onPrimary = Color(0xFFFFFFFF),
    primaryContainer = Color(0xFF1B4975),
    onPrimaryContainer = Color(0xFFD2E4FF),
    accent = Color(0xFFA1C9FD),
    canvas = Color(0xFF101416),
    card = Color(0xFF181C1F),
    floating = Color(0xFF272A2D),
    surfaceContainerLow = Color(0xFF1C2023),
    surfaceContainer = Color(0xFF272A2D),
    surfaceContainerHigh = Color(0xFF323538),
    surfaceContainerHighest = Color(0xFF363A3C),
    onSurface = Color(0xFFE0E3E6),
    onSurfaceVariant = Color(0xFFC0C7CD),
    outline = Color(0xFF8B9297),
    outlineControl = Color(0xFF41484D),
    outlineVariant = Color(0xFF41484D),
    inverseSurface = Color(0xFFE0E3E6),
    inverseOnSurface = Color(0xFF2D3134),
    inversePrimary = Ultramar,
    danger = Color(0xFFFFB4AB),
    onDanger = Color(0xFF690005),
    dangerContainer = Color(0xFF93000A),
    dangerInk = Color(0xFFFFDAD6),
    success = Color(0xFF8ED5B0),
    successContainer = Color(0xFF005236),
    successInk = Color(0xFFAAF2CB),
    warning = Color(0xFFFFB94E),
    onWarning = Color(0xFF452B00),
    warningContainer = Color(0xFF624000),
    warningInk = Color(0xFFFFDDB2),
    info = Color(0xFFA0C9FF),
    infoContainer = Color(0xFF00497F),
    infoInk = Color(0xFFD2E4FF),
)

/**
 * O esquema do M3 montado com os mesmos papéis, para os componentes do material3 (campos, interruptores, abas,
 * indicadores, puxar para atualizar). O `primary` do esquema é o de texto e traço ([OdsColors.accent]): no escuro, o
 * tom 80; os fundos cheios no ultramar passam pelos componentes do ODSign (ui/components).
 */
private fun OdsColors.scheme(): ColorScheme {
    val base = if (dark) darkColorScheme() else lightColorScheme()
    return base.copy(
        primary = accent,
        onPrimary = if (dark) primaryContainer else onPrimary,
        primaryContainer = primaryContainer,
        onPrimaryContainer = onPrimaryContainer,
        inversePrimary = inversePrimary,
        secondary = onSurfaceVariant,
        onSecondary = card,
        secondaryContainer = primaryContainer,
        onSecondaryContainer = onPrimaryContainer,
        tertiary = success,
        onTertiary = if (dark) Color(0xFF005236) else Color.White,
        tertiaryContainer = successContainer,
        onTertiaryContainer = successInk,
        background = canvas,
        onBackground = onSurface,
        surface = canvas,
        onSurface = onSurface,
        surfaceVariant = surfaceContainerHigh,
        onSurfaceVariant = onSurfaceVariant,
        surfaceTint = Color.Transparent,
        inverseSurface = inverseSurface,
        inverseOnSurface = inverseOnSurface,
        error = danger,
        onError = onDanger,
        errorContainer = dangerContainer,
        onErrorContainer = dangerInk,
        outline = outline,
        outlineVariant = outlineVariant,
        scrim = Color.Black,
        surfaceBright = card,
        surfaceDim = canvas,
        surfaceContainerLowest = card,
        surfaceContainerLow = card,
        surfaceContainer = floating,
        surfaceContainerHigh = floating,
        surfaceContainerHighest = surfaceContainerHighest,
    )
}

/** Google Sans Flex (variável): o eixo de peso fixado em 400, 500 e 600. */
val GoogleSansFlex = FontFamily(
    Font(R.font.google_sans_flex, weight = FontWeight.W400, variationSettings = FontVariation.Settings(FontVariation.weight(400))),
    Font(R.font.google_sans_flex, weight = FontWeight.W500, variationSettings = FontVariation.Settings(FontVariation.weight(500))),
    Font(R.font.google_sans_flex, weight = FontWeight.W600, variationSettings = FontVariation.Settings(FontVariation.weight(600))),
)

private fun style(size: Int, line: Int, weight: FontWeight = FontWeight.W400, tracking: Double = 0.0) = TextStyle(
    fontFamily = GoogleSansFlex,
    fontWeight = weight,
    fontSize = size.sp,
    lineHeight = line.sp,
    letterSpacing = tracking.sp,
)

/** Escala do M3 nas medidas do web (tokens.css): título da página 24/32, títulos de bloco 20/28 e 22/28, corpo 14/20. */
val OdsTypography = Typography(
    displayLarge = style(57, 64),
    displayMedium = style(45, 52),
    displaySmall = style(36, 44),
    headlineLarge = style(32, 40),
    headlineMedium = style(28, 36),
    headlineSmall = style(24, 32),
    titleLarge = style(22, 28),
    titleMedium = style(16, 24, FontWeight.W500, 0.15),
    titleSmall = style(14, 20, FontWeight.W500, 0.1),
    bodyLarge = style(16, 24, tracking = 0.5),
    bodyMedium = style(14, 20, tracking = 0.25),
    bodySmall = style(12, 16, tracking = 0.4),
    labelLarge = style(14, 20, FontWeight.W500, 0.1),
    labelMedium = style(12, 16, FontWeight.W500, 0.5),
    labelSmall = style(11, 16, FontWeight.W500, 0.5),
)

/** Formas do M3 (--shape-*): 4 campos e menus, 8 callouts e caixas do código, 12 cartões, 16 gaveta e itens, 28 folhas e janelas. */
val OdsShapes = Shapes(
    extraSmall = RoundedCornerShape(4.dp),
    small = RoundedCornerShape(8.dp),
    medium = RoundedCornerShape(12.dp),
    large = RoundedCornerShape(16.dp),
    extraLarge = RoundedCornerShape(28.dp),
)

/** Números alinhados (horários, hash, contagens que mudam). */
fun TextStyle.tabular() = copy(fontFeatureSettings = "tnum")

fun TextStyle.medium() = copy(fontWeight = FontWeight.W500)

fun TextStyle.semibold() = copy(fontWeight = FontWeight.W600)

private val LocalOdsColors = staticCompositionLocalOf { LightOdsColors }

/** Acesso às cores do ODSign nas telas: `Ods.colors.card`. */
object Ods {
    val colors: OdsColors
        @Composable @ReadOnlyComposable get() = LocalOdsColors.current
}

/** Tema do app: claro ou escuro pelo aparelho, como o tema do navegador no web. */
@Composable
fun OdsTheme(darkTheme: Boolean = isSystemInDarkTheme(), content: @Composable () -> Unit) {
    val colors = if (darkTheme) DarkOdsColors else LightOdsColors
    val scheme = colors.scheme()
    CompositionLocalProvider(LocalOdsColors provides colors) {
        MaterialTheme(colorScheme = scheme, typography = OdsTypography, shapes = OdsShapes) {
            CompositionLocalProvider(
                LocalTextSelectionColors provides TextSelectionColors(colors.accent, colors.accent.copy(alpha = 0.3f)),
                content = content,
            )
        }
    }
}

package br.com.odsign.app.design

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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.compositeOver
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
 * Design system dos apps (04/12/2026, docs/design-system.md › Apps do celular): Material Design 3 no padrão móvel,
 * espelhado no console do Firebase. Do design anterior ficam SÓ as cores do ODSign (primária ultramar #2F4BE3, texto
 * #0A0A0A, secundário #737373, bordas #E5E5E5, muted #F5F5F5, fundo das telas #FAFAFA, cartões brancos e as cores de
 * situação); os papéis do M3 (primaryContainer, surfaceContainer*, outline…) derivam delas, sem matiz novo. Tipografia
 * Google Sans Flex (fonte variável oficial, OFL 1.1) na escala do M3, em sp; formas da escala do M3 (4, 8, 12, 16, 28).
 */
object Theme {
    // Marca
    val branco = Color.White
    val nanquim = Color(0xFF0E132F)
    val ultramar = Color(0xFF2F4BE3)
    val luz = Color(0xFF8EA5FD)
    val selo = Color(0xFF098356)

    // Neutros (os de sempre)
    val foreground = Color(0xFF0A0A0A)
    val mutedForeground = Color(0xFF737373)
    val border = Color(0xFFE5E5E5)
    val muted = Color(0xFFF5F5F5)
    val page = Color(0xFFFAFAFA)

    // Situação (alertas, avisos, selos)
    val success600 = Color(0xFF00875C)
    val success100 = Color(0xFFE1F5EC)
    val danger600 = Color(0xFFEC004C)
    val danger100 = Color(0xFFFDE6EE)
    val warning600 = Color(0xFFB25E00)
    val warning100 = Color(0xFFFFF2DF)
    val info600 = Color(0xFF2463D1)
    val info100 = Color(0xFFE7EEFB)

    // Escuro (os neutros do escuro da paleta do web, resources/css/palette.css)
    val darkBackground = Color(0xFF0A0A0A)
    val darkCard = Color(0xFF171717)
    val darkMuted = Color(0xFF262626)
    val darkForeground = Color(0xFFFAFAFA)
    val darkMutedForeground = Color(0xFFA1A1A1)
    val darkOnPrimary = Color(0xFFEEF2FF)
    val darkDanger = Color(0xFFFF6467)

    /** Primária a 12% sobre o fundo das telas (primaryContainer: indicador da barra inferior, chips e blocos escolhidos). */
    val primaryContainer = ultramar.copy(alpha = 0.12f).compositeOver(page)

    /** Cores de um tom: conteúdo (texto e ícone) e fundo claro. */
    fun colors(tone: Tone): Pair<Color, Color> = when (tone) {
        Tone.ACCENT -> ultramar to primaryContainer
        Tone.SUCCESS -> success600 to success100
        Tone.DANGER -> danger600 to danger100
        Tone.WARNING -> warning600 to warning100
        Tone.INFO -> info600 to info100
        Tone.NEUTRAL -> mutedForeground to muted
    }
}

/** Neutro derivado: a cor da paleta a [amount] sobre o fundo (camadas do M3, sem cor nova). */
private fun tint(content: Color, amount: Float, over: Color) = content.copy(alpha = amount).compositeOver(over)

val OdsLightColors: ColorScheme = lightColorScheme(
    primary = Theme.ultramar,
    onPrimary = Color.White,
    primaryContainer = Theme.primaryContainer,
    onPrimaryContainer = Theme.ultramar,
    inversePrimary = Theme.luz,
    secondary = Theme.mutedForeground,
    onSecondary = Color.White,
    secondaryContainer = Theme.primaryContainer,
    onSecondaryContainer = Theme.foreground,
    tertiary = Theme.selo,
    onTertiary = Color.White,
    tertiaryContainer = Theme.success100,
    onTertiaryContainer = Theme.success600,
    background = Theme.page,
    onBackground = Theme.foreground,
    surface = Theme.page,
    onSurface = Theme.foreground,
    surfaceVariant = Theme.muted,
    onSurfaceVariant = Theme.mutedForeground,
    surfaceTint = Theme.ultramar,
    inverseSurface = Theme.foreground,
    inverseOnSurface = Theme.page,
    error = Theme.danger600,
    onError = Color.White,
    errorContainer = Theme.danger100,
    onErrorContainer = Theme.danger600,
    outline = Theme.mutedForeground,
    outlineVariant = Theme.border,
    scrim = Color.Black,
    surfaceBright = Color.White,
    surfaceDim = Theme.border,
    surfaceContainerLowest = Color.White,
    surfaceContainerLow = Color.White,
    surfaceContainer = Theme.muted,
    surfaceContainerHigh = Color.White,
    surfaceContainerHighest = tint(Theme.foreground, 0.06f, Theme.page),
)

val OdsDarkColors: ColorScheme = darkColorScheme(
    primary = Theme.ultramar,
    onPrimary = Theme.darkOnPrimary,
    primaryContainer = tint(Theme.ultramar, 0.24f, Theme.darkBackground),
    onPrimaryContainer = tint(Theme.ultramar, 0.55f, Theme.darkForeground),
    inversePrimary = Theme.ultramar,
    secondary = Theme.darkMutedForeground,
    onSecondary = Theme.darkBackground,
    secondaryContainer = tint(Theme.ultramar, 0.24f, Theme.darkBackground),
    onSecondaryContainer = Theme.darkForeground,
    tertiary = Theme.success600,
    onTertiary = Color.White,
    background = Theme.darkBackground,
    onBackground = Theme.darkForeground,
    surface = Theme.darkBackground,
    onSurface = Theme.darkForeground,
    surfaceVariant = Theme.darkMuted,
    onSurfaceVariant = Theme.darkMutedForeground,
    surfaceTint = Theme.ultramar,
    inverseSurface = Theme.darkForeground,
    inverseOnSurface = Theme.darkBackground,
    error = Theme.darkDanger,
    onError = Theme.darkBackground,
    errorContainer = tint(Theme.darkDanger, 0.10f, Theme.darkBackground),
    onErrorContainer = Theme.darkDanger,
    outline = Theme.darkMutedForeground,
    outlineVariant = tint(Color.White, 0.10f, Theme.darkBackground),
    scrim = Color.Black,
    surfaceBright = Theme.darkMuted,
    surfaceDim = Theme.darkBackground,
    surfaceContainerLowest = Theme.darkBackground,
    surfaceContainerLow = Theme.darkCard,
    surfaceContainer = Theme.darkMuted,
    surfaceContainerHigh = Theme.darkCard,
    surfaceContainerHighest = Theme.darkMuted,
)

/** Google Sans Flex (variável): o eixo de peso fixado em 400, 500 e 600 (600 só em números de destaque). */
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

/** Escala do M3 nas medidas do design system (display 36/44, headline 24/32 e 28/36, título da barra 22/28…). */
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

/** Escala de formas do M3: campos e menus 4, avisos e caixas do código 8, cartões 12, painéis 16, janelas e folhas 28. */
val OdsShapes = Shapes(
    extraSmall = RoundedCornerShape(4.dp),
    small = RoundedCornerShape(8.dp),
    medium = RoundedCornerShape(12.dp),
    large = RoundedCornerShape(16.dp),
    extraLarge = RoundedCornerShape(28.dp),
)

/** Números alinhados (horários, hash, contagem regressiva). */
fun TextStyle.tabular() = copy(fontFeatureSettings = "tnum")

fun TextStyle.medium() = copy(fontWeight = FontWeight.W500)

/**
 * Tema do app. Só o modo claro por enquanto (como o iPhone, docs/modulos/app-android.md); o esquema escuro fica pronto
 * com os neutros do escuro da paleta.
 */
@Composable
fun OdsTheme(darkTheme: Boolean = false, content: @Composable () -> Unit) {
    val scheme = if (darkTheme) OdsDarkColors else OdsLightColors
    MaterialTheme(colorScheme = scheme, typography = OdsTypography, shapes = OdsShapes) {
        CompositionLocalProvider(
            LocalTextSelectionColors provides TextSelectionColors(scheme.primary, scheme.primary.copy(alpha = 0.3f)),
            content = content,
        )
    }
}

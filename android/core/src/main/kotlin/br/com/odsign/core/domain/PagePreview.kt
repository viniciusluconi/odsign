package br.com.odsign.core.domain

import kotlin.math.roundToInt
import kotlin.math.sqrt

/** As páginas na prévia do documento: o tamanho do desenho e o número. */
object PagePreview {
    /** Cada desenho ocupa 4 bytes por ponto: com 12 milhões, no máximo uns 46 MB, e só os das páginas à vista. */
    private const val MAX_PIXELS = 12_000_000.0

    /** A página na largura da tela; a muito comprida é desenhada menor, na mesma proporção, para caber na memória. */
    fun pixels(screenWidth: Int, pageWidth: Int, pageHeight: Int): Pair<Int, Int> {
        val height = screenWidth.toDouble() * pageHeight / pageWidth.coerceAtLeast(1)
        val scale = sqrt(MAX_PIXELS / (screenWidth * height).coerceAtLeast(1.0)).coerceAtMost(1.0)
        return (screenWidth * scale).roundToInt().coerceAtLeast(1) to (height * scale).roundToInt().coerceAtLeast(1)
    }

    fun label(index: Int, count: Int): String = "Página ${index + 1} de $count"
}

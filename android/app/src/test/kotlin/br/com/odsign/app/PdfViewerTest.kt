package br.com.odsign.app

import android.graphics.Bitmap
import androidx.compose.ui.test.onAllNodesWithContentDescription
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.performScrollToIndex
import androidx.core.graphics.createBitmap
import br.com.odsign.app.ui.root.DocumentPages
import br.com.odsign.app.ui.root.PdfViewer
import br.com.odsign.app.ui.theme.OdsTheme
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import java.io.File
import java.util.Collections

/** A prévia com um documento de mentira (o PdfRenderer não roda na JVM). */
class PdfViewerTest : ScreenTest() {
    private class FakePages(override val count: Int) : DocumentPages {
        val drawn: MutableMap<Int, Bitmap> = Collections.synchronizedMap(sortedMapOf())
        @Volatile var closed = false

        // Cada página com a sua altura, para a lista não depender de todas serem iguais.
        override fun draw(index: Int, width: Int): Bitmap = createBitmap(100, 120 + index % 3 * 20).also { drawn[index] = it }

        override fun close() {
            closed = true
        }
    }

    private fun page(number: Int, count: Int) =
        compose.onAllNodesWithContentDescription("Página $number de $count").fetchSemanticsNodes().isNotEmpty()

    @Test
    fun longDocumentShowsEveryPageAndKeepsFewInMemory() {
        val pages = FakePages(70)
        compose.setContent { OdsTheme(darkTheme = false) { PdfViewer(PreviewDocument("Contrato", File("contrato.pdf")), onClose = {}, open = { pages }) } }
        waitUntil { page(1, 70) && pages.drawn.isNotEmpty() }
        assertTrue("abriu desenhando só o começo: ${pages.drawn.keys}", pages.drawn.size < 8)
        for (index in listOf(30, 60, 69)) {
            compose.onNodeWithTag("preview-pages").performScrollToIndex(index)
            waitUntil { page(index + 1, 70) && index in pages.drawn }
        }
        val alive = pages.drawn.values.count { !it.isRecycled }
        assertTrue("em memória, só as páginas à vista e as vizinhas: $alive de ${pages.drawn.size}", alive < 8)
    }

    @Test
    fun damagedFileSaysWhatToDo() {
        compose.setContent { OdsTheme(darkTheme = false) { PdfViewer(PreviewDocument("Contrato", File("x.pdf")), onClose = {}, open = { error("não abre") }) } }
        waitFor("Não foi possível abrir o documento")
        assertEquals(0, compose.onAllNodesWithContentDescription("Página", substring = true).fetchSemanticsNodes().size)
    }
}

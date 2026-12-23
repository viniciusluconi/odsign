package br.com.odsign.app

import androidx.compose.ui.semantics.SemanticsActions
import androidx.compose.ui.semantics.SemanticsNode
import androidx.compose.ui.semantics.SemanticsProperties
import androidx.compose.ui.semantics.getOrNull
import androidx.compose.ui.test.SemanticsMatcher
import androidx.compose.ui.test.getUnclippedBoundsInRoot
import androidx.compose.ui.test.hasTextExactly
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.text.TextLayoutResult
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.mock.MockTransport
import br.com.odsign.core.mock.SampleData
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Before
import org.junit.Test
import org.robolectric.RuntimeEnvironment
import org.robolectric.annotation.Config

/** Celular de 360 dp com a letra no tamanho normal, a 130% e na maior: nenhum texto do app aparece cortado. */
@Config(qualifiers = "w360dp-h640dp-xhdpi")
abstract class LargeTextTest(private val scale: Float, private val sideBySide: Boolean) : ScreenTest() {
    @Before
    fun fontScale() = RuntimeEnvironment.setFontScale(scale)

    /** O assunto, os nomes e a conta são da pessoa e podem terminar em reticências; a dica da busca, só com a letra grande. */
    private val personal = SampleData.rows().flatMap { listOf(it.subject, it.recipients) } + listOfNotNull(SampleData.me.account?.name)

    private fun check(where: String) {
        live(300)
        val texts = SemanticsMatcher("texto") { it.config.getOrNull(SemanticsActions.GetTextLayoutResult) != null }
        val cut = compose.onAllNodes(texts, useUnmergedTree = true).fetchSemanticsNodes().filter(::isCut).map { it.config[SemanticsProperties.Text].joinToString("") }
        assertEquals(where, emptyList<String>(), cut.filterNot { it in personal || (scale > 1f && it.startsWith("Pesquisar")) })
    }

    /** Com reticências, além do número de linhas ou mais largo que o próprio espaço. */
    private fun isCut(node: SemanticsNode): Boolean {
        val results = mutableListOf<TextLayoutResult>()
        node.config[SemanticsActions.GetTextLayoutResult].action?.invoke(results)
        return node.config.getOrNull(SemanticsProperties.EditableText) == null && results.any { text ->
            text.multiParagraph.didExceedMaxLines || (0 until text.lineCount).any { line ->
                text.isLineEllipsized(line) || text.getLineRight(line) - text.getLineLeft(line) > text.size.width + 1
            }
        }
    }

    @Test
    fun workspaceShowsEveryText() {
        val app = launch(MockTransport())
        waitFor("Visão geral")
        check("Início")
        tap("menu-button")
        waitForTag("nav-envelopes")
        compose.onNodeWithTag("nav-envelopes").performClick()
        check("gaveta")
        pressBack()
        live(600)
        compose.runOnIdle { app.showEnvelopes(EnvelopeFilter.ALL) }
        waitForTag("envelopes")
        check("Envelopes")
        compose.runOnIdle { app.push(Route.Envelope("0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")) }
        waitForTag("envelope")
        check("envelope")
        for (page in listOf(Destination.WHATSAPP, Destination.TEMPLATES, Destination.CONTACTS, Destination.REPORTS, Destination.SETTINGS)) {
            compose.runOnIdle { app.navigate(page) }
            check(page.name)
        }
        for (section in SettingsSection.entries) {
            compose.runOnIdle { app.push(Route.Settings(section)) }
            check(section.title)
        }
        compose.runOnIdle { app.push(Route.Notifications) }
        check("Notificações")
    }

    @Test
    fun prepareShowsEveryText() {
        val app = launch(MockTransport())
        waitFor("Visão geral")
        for (whatsapp in listOf(false, true)) {
            compose.runOnIdle { app.newEnvelope = NewEnvelopeRequest(pdf("Contrato.pdf"), whatsapp = whatsapp) }
            waitForTag("send-form")
            check("Preparar")
            val discard = compose.onNodeWithTag("discard-envelope").getUnclippedBoundsInRoot()
            val send = compose.onNodeWithTag("send-envelope").getUnclippedBoundsInRoot()
            assertEquals("Descartar e Enviar na mesma linha", sideBySide, discard.top == send.top)
            assertFalse("o Enviar por último", send.top < discard.top)
            compose.onNodeWithTag("add-recipient").performScrollTo().performClick()
            waitForTag("recipient-name")
            check("destinatário")
            compose.runOnIdle { app.newEnvelope = null }
            waitUntil { !hasTag("send-form") }
        }
    }

    @Test
    fun entryShowsEveryText() {
        tokens.token = null
        launch(MockTransport())
        waitFor("Já tenho uma conta")
        check("boas-vindas")
        tap("welcome-start")
        waitForTag("sheet-email")
        check("Primeiros passos")
        val back = compose.onNodeWithTag("sheet-cancel").getUnclippedBoundsInRoot()
        val title = compose.onNode(SemanticsMatcher.expectValue(SemanticsProperties.Heading, Unit) and hasTextExactly("Primeiros passos")).getUnclippedBoundsInRoot()
        assertFalse("o título não passa por cima da seta", title.left < back.right)
        compose.onNodeWithTag("sheet-email").performClick()
        live(600)
        check("cadastro")
    }
}

class NormalTextTest : LargeTextTest(1.0f, sideBySide = true)

class MediumTextTest : LargeTextTest(1.3f, sideBySide = false)

class LargestTextTest : LargeTextTest(2.0f, sideBySide = false)

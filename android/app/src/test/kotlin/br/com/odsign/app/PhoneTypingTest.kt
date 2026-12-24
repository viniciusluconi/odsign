package br.com.odsign.app

import android.view.View
import android.view.inputmethod.EditorInfo
import android.view.inputmethod.InputConnection
import androidx.compose.ui.node.RootForTest
import androidx.compose.ui.platform.ViewRootForTest
import androidx.compose.ui.semantics.SemanticsProperties
import androidx.compose.ui.test.onAllNodesWithText
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextInput
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * O celular digitado como o teclado do Android digita: uma tecla por vez, pela conexão que o campo abre para ele. Escrever o
 * número inteiro de uma vez não passa pelo cursor que fica atrás da máscara.
 */
class PhoneTypingTest : ScreenTest() {
    /** Uma ação do teclado no campo que está com o foco; a máscara responde antes da próxima. */
    private fun keyboard(tag: String, action: (InputConnection) -> Unit) {
        val root: RootForTest = compose.onNodeWithTag(tag).fetchSemanticsNode().root!!
        compose.runOnIdle {
            val view: View = (root as ViewRootForTest).view
            action(view.onCreateInputConnection(EditorInfo())!!)
        }
        compose.waitForIdle()
    }

    private fun type(tag: String, keys: String) = keys.forEach { key ->
        keyboard(tag) { if (key == '<') it.deleteSurroundingText(1, 0) else it.commitText(key.toString(), 1) }
    }

    private fun cursor(tag: String, after: String) = keyboard(tag) { it.setSelection(after.length, after.length) }

    private fun shown(tag: String) = compose.onNodeWithTag(tag).fetchSemanticsNode().config[SemanticsProperties.EditableText].text

    /** O campo de celular do contato novo, vazio e com o foco. */
    private fun contactPhone(server: TestServer = TestServer()): String {
        val app = launch(server)
        waitFor("Visão geral")
        compose.runOnIdle { app.navigate(Destination.CONTACTS) }
        tap("contact-add")
        waitForTag("contact-phone")
        compose.onNodeWithTag("contact-phone").performClick()
        return "contact-phone"
    }

    @Test
    fun everyDigitStaysInItsPlace() {
        val server = TestServer()
        val phone = contactPhone(server)
        val steps = mutableListOf<String>()
        "11987654321".forEach { type(phone, "$it"); steps += shown(phone) }
        assertEquals(
            listOf("(1", "(11", "(11) 9", "(11) 98", "(11) 987", "(11) 9876", "(11) 9876-5", "(11) 9876-54", "(11) 9876-543", "(11) 9876-5432", "(11) 98765-4321"),
            steps,
        )
        type(phone, "9")
        assertEquals("a tecla a mais é ignorada", "(11) 98765-4321", shown(phone))
        type(phone, "<".repeat(9))
        assertEquals("apagar do fim ao começo passa pela máscara", "(11", shown(phone))
        type(phone, "<<")
        assertEquals("", shown(phone))
        type(phone, "+351912345678")
        assertEquals("+351912345678", shown(phone))
        compose.onNodeWithTag("contact-name").performTextInput("João")
        compose.onNodeWithTag("contact-save").performClick()
        waitUntil { server.calls("POST contacts").isNotEmpty() }
        assertTrue(server.body("POST contacts"), server.body("POST contacts").contains("+351912345678"))
    }

    /** Corrigir no meio: apagar, digitar no lugar, digitar a mais e colar. */
    @Test
    fun fixingTheMiddleOfTheNumber() {
        val phone = contactPhone()
        type(phone, "11987654321")
        cursor(phone, "(11) 987")
        type(phone, "<")
        assertEquals("(11) 9865-4321", shown(phone))
        type(phone, "0")
        assertEquals("(11) 98065-4321", shown(phone))
        type(phone, "<<12")
        assertEquals("(11) 91265-4321", shown(phone))
        type(phone, "7")
        assertEquals("completo, o algarismo a mais no meio não empurra o último", "(11) 91265-4321", shown(phone))
        cursor(phone, "(11) ")
        type(phone, "<")
        assertEquals("o espaço da máscara volta, e o cursor passa por ele", "(11) 91265-4321", shown(phone))
        type(phone, "<<")
        type(phone, "21")
        assertEquals("(21) 91265-4321", shown(phone))
        keyboard(phone) { it.setSelection(0, shown(phone).length); it.commitText("+55 31 99876-5432", 1) }
        assertEquals("+5531998765432", shown(phone))
        keyboard(phone) { it.setSelection(0, 14); it.commitText("5531998765432", 1) }
        assertEquals("colou por cima", "(31) 99876-5432", shown(phone))
    }

    /** Com o 55 do país na frente, inclusive nos DDDs de 91 a 99, que passam por "(55) 9". */
    @Test
    fun withTheCountryCodeInFront() {
        val phone = contactPhone()
        for ((ddd, number) in listOf("11" to "987654321", "91" to "987654321", "99" to "912345678", "55" to "991234567")) {
            type(phone, "55$ddd$number")
            assertEquals("($ddd) ${number.take(5)}-${number.drop(5)}", shown(phone))
            type(phone, "<".repeat(11))
            assertEquals("", shown(phone))
        }
    }

    /** Do teclado até o servidor, nos outros três campos: Preparar, Aceite via WhatsApp e Usar modelo. */
    @Test
    fun theNumberTypedIsTheNumberSent() {
        val server = TestServer().apply {
            answer = { request, route ->
                if (request.method == "GET" && route == "templates/m1") {
                    TestServer.json(
                        """{"data":{"id":"m1","name":"Termo","documents":1,"documents_list":[{"id":1,"name":"Termo.pdf","pages":1}],
                           "recipients":[{"id":1,"role":"Cliente","name":"Ana","channel":"whatsapp"}]}}""",
                    )
                } else {
                    null
                }
            }
        }
        val app = launch(server)
        waitFor("Visão geral")
        for (whatsapp in listOf(false, true)) {
            compose.runOnIdle { app.startNewEnvelope(pdf("Contrato.pdf"), whatsapp = whatsapp) }
            waitForTag("add-recipient")
            compose.onNodeWithTag("add-recipient").performScrollTo().performClick()
            waitForTag("recipient-name")
            compose.onNodeWithTag("recipient-name").performTextInput("Ana Souza")
            compose.onNodeWithTag("recipient-phone").performScrollTo().performClick()
            type("recipient-phone", "11987954321")
            assertEquals("(11) 98795-4321", shown("recipient-phone"))
            compose.onNodeWithTag("save-recipient").performClick()
            waitUntil { !hasTag("recipient-name") }
            tap("send-envelope")
            waitFor("Você recebe um aviso a cada assinatura")
            val fields = formFields(server.calls("POST envelopes").last().body!!.toString(Charsets.UTF_8))
            assertTrue("$fields", "recipients[0][phone]=+5511987954321" in fields)
            compose.runOnIdle { app.closeEnvelope() }
            waitUntil { !hasTag("open-sent") }
        }
        compose.runOnIdle { app.push(Route.Template("m1")) }
        waitForTag("role-0-phone")
        compose.onNodeWithTag("role-0-phone").performClick()
        type("role-0-phone", "11987954321")
        compose.onNodeWithTag("use-template").performScrollTo().performClick()
        waitUntil { server.calls("POST templates/m1/use").isNotEmpty() }
        assertTrue(server.body("POST templates/m1/use").contains("+5511987954321"))
    }

    /** O campo único da entrada: a máscara entra no telefone e sai do e-mail que começa com números, com o cursor no lugar. */
    @Test
    fun theLoginFieldTakesBoth() {
        tokens.delete()
        val app = launch(TestServer().apply {
            answer = { _, route -> if (route == "auth/options") TestServer.json("""{"data":{"signup":true,"phone":{"channels":["whatsapp","sms"]}}}""") else null }
        })
        waitUntil { app.state == SessionState.SignedOut && app.auth.acceptsPhone }
        compose.runOnIdle { app.auth.backToLogin() }
        waitForTag("login-email")
        compose.onNodeWithTag("login-email").performClick()
        for ((keys, expected) in listOf(
            "11987654321" to "(11) 98765-4321", "+351912345678" to "+351912345678", "5511987654321" to "5511987654321",
            "2024ana@empresa.com" to "2024ana@empresa.com", "2024-ana@empresa.com" to "2024-ana@empresa.com", "11987654321@empresa.com" to "11987654321@empresa.com",
        )) {
            type("login-email", keys)
            assertEquals(expected, shown("login-email"))
            keyboard("login-email") { it.setSelection(0, shown("login-email").length); it.commitText("", 1) }
            assertEquals("", shown("login-email"))
        }
        type("login-email", "11987654321")
        cursor("login-email", "(11) 987")
        type("login-email", "<")
        assertEquals("(11) 9865-4321", shown("login-email"))
        type("login-email", "x")
        assertEquals("1198x654321", shown("login-email"))
        type("login-email", "y")
        assertEquals("1198xy654321", shown("login-email"))
    }

    /** Nas caixas do código o cursor não aparece: depois de um toque no meio, a tecla seguinte ainda entra no fim. */
    @Test
    fun theCodeKeepsItsOrder() {
        tokens.delete()
        val server = TestServer().apply {
            answer = { _, route -> if (route == "auth/login") TestServer.json("""{"message":"Digite o código.","code":"two_factor","method":"totp","challenge":"x"}""", 403) else null }
        }
        val app = launch(server)
        waitUntil { app.state == SessionState.SignedOut }
        compose.runOnIdle {
            app.auth.email = "carla@x.test"
            app.auth.password = "segredo"
            app.launch { app.auth.signIn() }
        }
        waitForTag("two-factor-code")
        compose.onNodeWithTag("two-factor-code").performClick()
        type("two-factor-code", "12a34")
        assertEquals("1234", shown("two-factor-code"))
        cursor("two-factor-code", "12")
        type("two-factor-code", "5")
        assertEquals("12345", shown("two-factor-code"))
        type("two-factor-code", "<")
        keyboard("two-factor-code") { it.commitText("987 654", 1) }
        assertEquals("colou o código inteiro", "987654", shown("two-factor-code"))
    }
}

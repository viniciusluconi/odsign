package br.com.odsign.app

import androidx.compose.ui.test.assertIsNotEnabled
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextInput
import br.com.odsign.app.AiFillModel.Status
import br.com.odsign.core.api.NetworkException
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.AiReading
import br.com.odsign.core.models.AiSuggestion
import br.com.odsign.core.models.DataEnvelope
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.Me
import com.github.takahirom.roborazzi.ExperimentalRoborazziApi
import com.github.takahirom.roborazzi.captureScreenRoboImage
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import org.robolectric.shadows.ShadowLooper
import java.util.concurrent.TimeUnit

/** Preencher com IA em Preparar: a pergunta a cada documento, a leitura e as pessoas na lista para conferir. */
class AiFillScreenTest : ScreenTest() {
    private fun me(me: Me) = TestServer.json(JsonCoding.json.encodeToString(DataEnvelope.serializer(Me.serializer()), DataEnvelope(me)))

    /** A conta com a IA; a leitura fica em curso enquanto [hold]. */
    private inner class AiServer(var account: Me = SampleData.meWithAi) {
        @Volatile var hold = false

        @Volatile var refusal: String? = null

        @Volatile var lost = false
        val server = TestServer().apply {
            answer = { request, route ->
                when {
                    route == "me" -> me(account)
                    request.method == "POST" && route == "ai-readings" && lost -> throw NetworkException("sem rede", offline = true)
                    request.method == "POST" && route == "ai-readings" -> refusal?.let { TestServer.json("""{"message":"$it","errors":{"files":["$it"]}}""", 422) }
                    request.method == "GET" && route.startsWith("ai-readings") && hold -> TestServer.json("""{"data":{"id":1,"status":"reading"}}""")
                    else -> null
                }
            }
        }

        fun open(vararg names: String, whatsapp: Boolean = false): AppModel {
            val app = launch(server)
            waitFor("Visão geral")
            compose.runOnIdle {
                app.startNewEnvelope(pdf(names.first()), whatsapp = whatsapp)
                names.drop(1).forEach { app.newEnvelope!!.model.add(pdf(it)) }
            }
            return app
        }
    }

    /** Espera com o relógio do app andando: as consultas da leitura têm intervalo, e no Robolectric ele só corre quando mandado. */
    private fun reads(condition: () -> Boolean) = waitUntil {
        ShadowLooper.idleMainLooper(200, TimeUnit.MILLISECONDS)
        condition()
    }

    @OptIn(ExperimentalRoborazziApi::class)
    private fun capture(name: String) {
        compose.waitForIdle()
        captureScreenRoboImage("build/outputs/roborazzi/$name.png")
    }

    @Test
    fun theQuestionReadsAndFillsThePeople() {
        val ai = AiServer().apply { hold = true }
        val app = ai.open("Contrato.pdf", "Anexo.pdf")
        waitForTag("ai-offer")
        assertTrue("vários arquivos, uma pergunta só", has("A IA só lê os documentos se você permitir."))
        assertTrue(ai.server.calls("POST ai-readings").isEmpty())
        capture("70-ia-pergunta")
        pressBack()
        assertTrue("só as duas respostas fecham a janela", hasTag("ai-offer"))
        tap("ai-accept")
        waitForTag("ai-reading")
        reads { has("Entendendo o tipo de documento") }
        assertFalse(hasTag("add-recipient"))
        assertTrue(ai.server.body("POST ai-readings").contains("Anexo.pdf"))
        capture("71-ia-lendo")
        ai.hold = false
        val model = app.newEnvelope!!.model
        reads { model.draft.recipients.size == 3 && ai.server.calls("DELETE ai-readings/1").isNotEmpty() }
        assertTrue(has("Preenchido pela IA a partir do documento"))
        assertTrue(has("Assina como Contratante e Representante legal"))
        assertTrue(has("Falta o contato."))
        assertTrue(has("Confira o nome."))
        capture("72-ia-preenchido")

        // Um citado entra com um toque, e outro documento pergunta de novo.
        compose.onNodeWithTag("ai-mentioned").performScrollTo().performClick()
        compose.onNodeWithTag("ai-add-Dr. Carlos Lima").performScrollTo().performClick()
        waitUntil { model.draft.recipients.last().name == "Dr. Carlos Lima" }
        assertFalse(hasTag("ai-mentioned"))
        compose.runOnIdle { model.add(pdf("Aditivo.pdf")) }
        waitForTag("ai-offer")
        tap("ai-decline")
        waitUntil { !hasTag("ai-offer") }
        assertEquals(1, ai.server.calls("POST ai-readings").size)
    }

    @Test
    fun theRecipientShowsWhatWasReadAndTheRoleCanChange() {
        val app = AiServer().open("Contrato.pdf")
        tap("ai-accept")
        val model = app.newEnvelope!!.model
        reads { model.draft.recipients.size == 3 && model.ai.status == Status.DONE }
        val marcos = model.draft.recipients[1]
        compose.onNodeWithTag("recipient-${marcos.id}").performScrollTo().performClick()
        waitForTag("ai-note")
        assertTrue(has("figura como fiador MARCOS TEIXEIRA"))
        assertTrue(has("Confira este campo."))
        capture("73-ia-destinatario")
        compose.onNodeWithTag("recipient-name").performTextInput("s")
        waitUntil { !has("Confira este campo.") }
        compose.onNodeWithTag("sign-as-0").performScrollTo().performClick()
        compose.onNodeWithText("Outro").performClick()
        compose.onNodeWithTag("recipient-email").performScrollTo().performTextInput("marcos@x.test")
        tap("save-recipient")
        waitFor("Escreva o papel de")
        compose.onNodeWithTag("sign-as-label").performScrollTo().performTextInput("Síndico")
        tap("save-recipient")
        waitFor("Assina como Síndico")
    }

    @Test
    fun manualFillingIsAlwaysAWayOut() {
        val ai = AiServer().apply { hold = true }
        val app = ai.open("Contrato.pdf")
        tap("ai-accept")
        waitForTag("ai-reading")
        // Documento adicionado com a IA lendo: a pergunta espera, e cancelar a leitura a traz.
        val model = app.newEnvelope!!.model
        reads { ai.server.calls("GET ai-readings/1").isNotEmpty() }
        compose.runOnIdle { model.add(pdf("Anexo.pdf")) }
        assertFalse(hasTag("ai-offer"))
        compose.onNodeWithTag("ai-cancel").performScrollTo().performClick()
        waitForTag("ai-offer")
        reads { ai.server.calls("DELETE ai-readings/1").isNotEmpty() }
        tap("ai-decline")
        addRecipient("Ana Souza", email = "ana@x.test")
        assertEquals(Status.IDLE, model.ai.status)
        tap("send-envelope")
        waitFor("Envelope enviado")
    }

    /** Cada consulta sem resposta gasta 30 s: a espera acaba aos 75 s, e não depois de 50 consultas. */
    @Test
    fun theWaitCountsTheTimeOfTheRequests() {
        val ai = AiServer()
        val sample = ai.server.answer
        ai.server.answer = { request, route ->
            if (request.method == "GET" && route == "ai-readings/1") throw NetworkException("sem resposta", offline = false, sent = true)
            sample(request, route)
        }
        val app = ai.open("Contrato.pdf")
        val asked = { ai.server.calls("GET ai-readings/1").size }
        val model = app.newEnvelope!!.model
        model.ai.now = { 30_000L * asked() }
        tap("ai-accept")
        reads { model.ai.status == Status.FAILED }
        assertEquals(3, asked())
        assertTrue(hasTag("add-recipient"))
    }

    @Test
    fun aRefusedFileSaysWhyAndALostConnectionAsksAgain() {
        val ai = AiServer().apply { lost = true }
        val app = ai.open("Contrato.pdf")
        tap("ai-accept")
        waitFor("Sem conexão com a internet")
        waitForTag("ai-offer")
        ai.lost = false
        ai.refusal = "Este PDF está protegido por senha."
        tap("ai-accept")
        waitForTag("ai-error")
        assertTrue(has("Este PDF está protegido por senha."))
        assertEquals(Status.FAILED, app.newEnvelope!!.model.ai.status)
        assertFalse(hasTag("ai-offer"))
        assertTrue(hasTag("add-recipient"))
    }

    @Test
    fun withoutTheAiNothingAppearsAndWithoutReadingsTheReasonDoes() {
        val reason = "As leituras com IA deste mês acabaram. Preencha os destinatários como sempre."
        val account = SampleData.me.copy(features = SampleData.me.features.copy(aiRecipients = SampleData.me.features.aiRecipients.copy(reason = reason)))
        val ai = AiServer(account)
        val app = ai.open("Contrato.pdf")
        waitFor(reason)
        assertFalse(hasTag("ai-offer"))
        compose.runOnIdle { app.me = SampleData.me }
        waitUntil { !has(reason) }
        assertFalse(hasTag("ai-offer"))
    }

    @Test
    fun aFileTheServerWouldRefuseWaitsAndTheWhatsAppAcceptOnlyAsksForThePhone() {
        val app = AiServer().open("Planilha.xlsx", whatsapp = true)
        waitForTag("add-recipient")
        live(300)
        assertFalse(hasTag("ai-offer"))
        val model = app.newEnvelope!!.model
        compose.runOnIdle { model.edit { it.copy(files = listOf(pdf("Contrato.pdf"))) } }
        tap("ai-accept")
        reads { model.draft.recipients.size == 3 && model.ai.status == Status.DONE }
        assertTrue(model.draft.recipients.all { it.channel == Channel.WHATSAPP && it.email.isEmpty() })
    }

    /** As pessoas entram uma a uma: enviar no meio mandaria o envelope sem parte de quem assina. */
    @Test
    fun sendingWaitsForEveryoneToBeOnTheList() {
        val reading = SampleData.aiReading.copy(recipients = List(6) { AiSuggestion(name = "Pessoa $it", email = "p$it@x.test") })
        val ai = AiServer()
        val sample = ai.server.answer
        ai.server.answer = { request, route ->
            if (request.method == "GET" && route == "ai-readings/1") TestServer.json(JsonCoding.json.encodeToString(DataEnvelope.serializer(AiReading.serializer()), DataEnvelope(reading))) else sample(request, route)
        }
        val app = ai.open("Contrato.pdf")
        tap("ai-accept")
        val model = app.newEnvelope!!.model
        waitUntil(30_000) {
            ShadowLooper.idleMainLooper(50, TimeUnit.MILLISECONDS)
            model.draft.recipients.isNotEmpty()
        }
        assertTrue(model.draft.recipients.size < 6)
        compose.onNodeWithTag("send-envelope").assertIsNotEnabled()
        compose.runOnIdle { app.launch { model.send(app) } }
        assertTrue(ai.server.calls("POST envelopes").isEmpty())
        reads { model.draft.recipients.size == 6 && !model.ai.applying }
        tap("send-envelope")
        waitFor("Envelope enviado")
        assertTrue(ai.server.body("POST envelopes").contains("recipients[5][name]"))
    }

    @Test
    fun closingTheEnvelopeStopsTheReading() {
        val ai = AiServer().apply { hold = true }
        val app = ai.open("Contrato.pdf")
        tap("ai-accept")
        reads { ai.server.calls("GET ai-readings/1").isNotEmpty() }
        val model = app.newEnvelope!!.model
        compose.runOnIdle { app.closeEnvelope() }
        reads { ai.server.calls("DELETE ai-readings/1").isNotEmpty() }
        assertEquals(Status.IDLE, model.ai.status)
    }
}

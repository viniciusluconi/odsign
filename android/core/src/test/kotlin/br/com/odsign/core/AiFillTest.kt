package br.com.odsign.core

import br.com.odsign.core.api.decodeApi
import br.com.odsign.core.domain.AiFill
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.AiMention
import br.com.odsign.core.models.AiReading
import br.com.odsign.core.models.AiSuggestion
import br.com.odsign.core.models.Capabilities
import br.com.odsign.core.models.CapabilityOption
import br.com.odsign.core.models.DataEnvelope
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.EnvelopeDraft
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.UploadFile
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.io.File

/** Preencher com IA: as sugestões na lista, com as regras de Preparar no site (os mesmos casos do ODSignCoreTests). */
class AiFillTest {
    private val me = SampleData.me.user

    private fun fixture(name: String): String = File(System.getProperty("odsign.fixtures"), "$name.json").readText()

    private fun capabilities(whatsapp: Boolean = true, sms: Boolean = true) = SampleData.me.capabilities.copy(
        channels = listOf(CapabilityOption("email", "E-mail", true), CapabilityOption("whatsapp", "WhatsApp", whatsapp), CapabilityOption("sms", "SMS", sms)),
    )

    private fun add(s: AiSuggestion, to: List<DraftRecipient> = emptyList(), caps: Capabilities? = capabilities(), whatsapp: Boolean = false) =
        AiFill.adding(s, to, me, caps, whatsapp)!!

    @Test
    fun theServerAnswerFillsTheList() {
        val reading = decodeApi<DataEnvelope<AiReading>>(fixture("ai-reading")).data
        assertTrue(reading.isDone)
        assertEquals("Contrato de locação residencial", reading.documentType)
        var people = emptyList<DraftRecipient>()
        for (s in reading.recipients) people = add(s, people)
        val (maria, joao, witness) = people
        assertEquals(listOf("Maria da Silva", "maria@exemplo.test", "(11) 99876-5432"), listOf(maria.name, maria.email, maria.phone))
        assertEquals(Channel.WHATSAPP, maria.channel)
        assertEquals("Locadora na qualificação (pág. 1) e assina na pág. 3 · Representa Imobiliária Aurora", maria.ai!!.reason)
        assertEquals("“MARIA DA SILVA, brasileira, CPF 529.982.247-25” (pág. 1)", maria.ai!!.quote)
        assertEquals("CPF/CNPJ no documento: 529.982.247-25", maria.ai!!.taxIdNotice)
        val roles = decodeApi<DataEnvelope<Me>>(fixture("me")).data.signRoles
        assertEquals("Locador", maria.roleText(roles))
        assertEquals("Locatário e Morador", joao.roleText(roles))
        assertTrue(joao.missingContact)
        assertEquals("Confira o nome.", joao.checkNotice)
        assertEquals("Outro nome tira o pedido de conferir.", null, joao.copy(name = "João de Souza").checkNotice)
        assertTrue(joao.ai!!.taxIdNotice!!.startsWith("O CPF/CNPJ do documento não confere"))
        assertEquals("", witness.name)
        assertEquals(listOf("witness"), witness.signAs)
        assertTrue(people.all { it.requireTaxId })
        assertEquals(listOf(AiMention("Dr. Carlos Lima", "Advogado da locadora, não assina")), reading.mentioned)
    }

    @Test
    fun theChannelFollowsTheManualRules() {
        val both = AiSuggestion(name = "Ana", email = "ana@x.test", phone = "5511987654321")
        assertEquals(Channel.WHATSAPP, add(both).single().channel)
        assertEquals(Channel.EMAIL, add(both, caps = capabilities(whatsapp = false)).single().channel)
        val phoneOnly = both.copy(email = null)
        assertEquals(Channel.SMS, add(phoneOnly, caps = capabilities(whatsapp = false)).single().channel)
        assertEquals(Channel.EMAIL, add(phoneOnly, caps = capabilities(whatsapp = false, sms = false)).single().channel)
        assertEquals(Channel.EMAIL, add(both.copy(phone = null)).single().channel)
        val accept = add(both, whatsapp = true).single()
        assertEquals(Channel.WHATSAPP to "", accept.channel to accept.email)
    }

    @Test
    fun whoIsAlreadyThereOnlyGetsTheReason() {
        val typed = DraftRecipient(name = "ana  SOUZA", email = "ana@x.test")
        val s = AiSuggestion(name = "Ana Souza", email = "ana@x.test", phone = "5511987654321", roles = listOf("party"), reason = "Contratante")
        val same = add(s, listOf(typed)).single()
        assertEquals(typed, same.copy(ai = null))
        assertEquals("Contratante", same.ai!!.reason)
        assertFalse("nada que a pessoa digitou pede para conferir", same.copy(ai = same.ai!!.copy(check = listOf("name", "email"))).toCheck("name"))
        // O mesmo nome com outro e-mail é outra pessoa; dois que dividem o e-mail também.
        assertEquals(2, add(s.copy(email = "outra@x.test"), listOf(typed)).size)
        assertEquals(2, add(s.copy(name = "Bruno Lima"), listOf(typed)).size)
        // Sem nome no destinatário, vale o celular.
        assertEquals(1, add(s.copy(email = null), listOf(DraftRecipient(phone = "(11) 98765-4321"))).size)
    }

    @Test
    fun youEnterWithYourOwnData() {
        val byName = add(AiSuggestion(name = me.name.uppercase(), roles = listOf("contractor"), check = listOf("name", "roles"))).single()
        assertEquals(listOf(me.name, me.email), listOf(byName.name, byName.email))
        assertEquals(Channel.EMAIL, byName.channel)
        assertEquals("Confira o papel.", byName.checkNotice)
        assertEquals("", add(AiSuggestion(name = me.name, email = "xara@x.test")).single().phone)
        assertEquals("xara@x.test", add(AiSuggestion(name = me.name, email = "xara@x.test")).single().email)
    }

    @Test
    fun theEnvelopeHoldsFiftyPeople() {
        val full = List(AiFill.MAX_RECIPIENTS) { DraftRecipient(name = "Pessoa $it") }
        assertNull(AiFill.adding(AiSuggestion(name = "Ana"), full, me, capabilities()))
        assertNotNull(AiFill.adding(AiSuggestion(name = "Pessoa 3"), full, me, capabilities()))
        assertNull(AiFill.adding(AiMention("Ana", "x"), full, capabilities()))
        assertEquals("Ana", AiFill.adding(AiMention("Ana", "x"), emptyList(), capabilities())!!.single().name)
        assertEquals("Faltam 2 pessoas que assinam este documento", AiFill.omittedTitle(2))
    }

    @Test
    fun theRolesGoWithTheSendAndTheNotesDoNot() {
        val file = UploadFile(filename = "Contrato.pdf", mimeType = "application/pdf", data = SampleData.pdf)
        var ana = DraftRecipient(name = "Ana", email = "ana@x.test", requireTaxId = false).withRole(0, "party").withRole(1, "other")
        assertEquals(listOf("Escreva o papel de Ana."), ana.problems(capabilities()))
        ana = ana.copy(signAsLabel = " Síndica ", ai = add(AiSuggestion(name = "Ana", reason = "Segredo do documento")).single().ai)
        val body = EnvelopeDraft(subject = "Contrato", files = listOf(file), recipients = listOf(ana)).multipartForm("x").finished().toString(Charsets.UTF_8)
        assertTrue(body.contains("name=\"recipients[0][sign_as][0]\"\r\n\r\nparty\r\n"))
        assertTrue(body.contains("name=\"recipients[0][sign_as][1]\"\r\n\r\nother\r\n"))
        assertTrue(body.contains("name=\"recipients[0][sign_as_label]\"\r\n\r\nSíndica\r\n"))
        assertFalse(body.contains("Segredo"))
        assertTrue("testemunha sempre informa o CPF", ana.withRole(0, "witness").requireTaxId)
        assertEquals(listOf("other"), ana.withRole(0, null).signAs)
        assertEquals(listOf("other"), ana.withRole(0, "other").signAs)
    }

    @Test
    fun onlyDocumentsTheServerAcceptsAreRead() {
        val file = UploadFile(filename = "Contrato.pdf", mimeType = "application/pdf", data = SampleData.pdf)
        assertFalse(EnvelopeDraft().canBeRead(capabilities()))
        assertTrue(EnvelopeDraft(files = listOf(file)).canBeRead(capabilities()))
        assertFalse(EnvelopeDraft(files = listOf(file, file.copy(id = "2", filename = "planilha.xlsx"))).canBeRead(capabilities()))
        assertFalse(EnvelopeDraft(files = listOf(file, file.copy(id = "2")), whatsapp = true).canBeRead(capabilities()))
        val body = EnvelopeDraft(subject = "Segredo", files = listOf(file)).readingForm("x").finished().toString(Charsets.ISO_8859_1)
        assertTrue(body.contains("name=\"files[0]\"; filename=\"Contrato.pdf\""))
        assertFalse(body.contains("Segredo"))
    }

    @Test
    fun theStepsNeverLookReadyBeforeTheAnswer() {
        assertEquals(0, AiFill.step(0))
        assertEquals(1, AiFill.step(3_000))
        assertEquals(AiFill.steps.lastIndex, AiFill.step(60_000))
    }
}

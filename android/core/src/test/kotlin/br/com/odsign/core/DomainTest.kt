package br.com.odsign.core

import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.ContactSuggestions
import br.com.odsign.core.domain.EmailAddress
import br.com.odsign.core.domain.FileNames
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.domain.OneTimeCode
import br.com.odsign.core.domain.PagePreview
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.PlainText
import br.com.odsign.core.domain.RecipientKind
import br.com.odsign.core.domain.RecipientStatus
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.Capabilities
import br.com.odsign.core.models.CapabilityOption
import br.com.odsign.core.models.Contact
import br.com.odsign.core.models.ContactBody
import br.com.odsign.core.models.ContactInput
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.EnvelopeDraft
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.RecentRecipient
import br.com.odsign.core.models.UploadFile
import java.text.Normalizer
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.Duration
import java.time.ZoneId

/** Telefone (as regras de App\Support\Phone), formatação em português e as regras do novo envelope. */
class DomainTest {
    @Test
    fun phoneNormalizeLikeTheServer() {
        assertEquals("5511987654321", PhoneNumber.normalize("(11) 98765-4321"))
        assertEquals("5511987654321", PhoneNumber.normalize("011 98765-4321"))
        assertEquals("5511987654321", PhoneNumber.normalize("+55 11 98765-4321"))
        assertEquals("556133334444", PhoneNumber.normalize("61 3333-4444"))
        assertEquals("351912345678", PhoneNumber.normalize("+351 912 345 678"))
        assertEquals("442079460958", PhoneNumber.normalize("0044 20 7946 0958"))
        assertNull("celular com 9 dígitos começa com 9", PhoneNumber.normalize("11 8765-43210"))
        assertNull("DDD inválido", PhoneNumber.normalize("(10) 98765-4321"))
        assertEquals("o 0 da frente é a discagem nacional, como no servidor", "551987654321", PhoneNumber.normalize("01 98765-4321"))
        assertNull(PhoneNumber.normalize("12345"))
        assertNull(PhoneNumber.normalize(""))
    }

    @Test
    fun phoneFormatting() {
        assertEquals("+55 11 98765-4321", PhoneNumber.format("5511987654321"))
        assertEquals("+55 61 3333-4444", PhoneNumber.format("556133334444"))
        assertEquals("+351912345678", PhoneNumber.format("351912345678"))
        assertEquals("(11) 9876-5", PhoneNumber.typing("1198765"))
        assertEquals("(11) 98765-4321", PhoneNumber.typing("11987654321"))
        assertEquals("+35191", PhoneNumber.typing("+351 91"))
        assertEquals("colou com o 55 na frente", "(11) 98765-4321", PhoneNumber.typing("5511987654321"))
        assertEquals("55 também é um DDD", "(55) 99123-4567", PhoneNumber.typing("55991234567"))
        assertEquals("um dígito a mais não troca o número", "(55) 99123-4567", PhoneNumber.typing("(55) 99123-45678"))
        for (ddd in 11..99) {
            assertEquals("tecla a tecla, com o 55 do país", "($ddd) 98765-4321", "55${ddd}987654321".fold("") { field, key -> PhoneNumber.typing(field + key) })
        }
        assertEquals("colou com o código do país entre parênteses", "(11) 3333-4444", PhoneNumber.typing("(55) 11 3333-4444"))
    }

    /** Contato conferido campo a campo antes de salvar; o celular digitado nunca some em silêncio. */
    @Test
    fun contactFormIsCheckedBeforeSaving() {
        assertEquals(mapOf("name" to "Informe o nome do contato."), ContactInput(name = " ").problems)
        val incomplete = ContactInput(name = "Pedro Alves", email = "pedro@", phone = "98765-4321")
        assertEquals(mapOf("email" to "Informe um e-mail válido.", "phone" to "Informe um celular válido com DDD."), incomplete.problems)
        assertEquals("se chegar a sair, o servidor recusa o número", "98765-4321", incomplete.body.phone)
        val complete = ContactInput(name = " Pedro Alves ", phone = "(11) 98765-4321", taxId = "12.ABC.345/01DE-35", company = " ")
        assertEquals(emptyMap<String, String>(), complete.problems)
        assertEquals(ContactBody("Pedro Alves", phone = "+5511987654321", taxId = "12.ABC.345/01DE-35"), complete.body)
        assertEquals(ContactInput("Ana", "ana@x.test", "(11) 98765-4321"), ContactInput(Contact(1, "Ana", "ana@x.test", "5511987654321")))
    }

    /** O celular opcional (envio por e-mail) incompleto é avisado, em vez de sumir do envelope. */
    @Test
    fun incompleteOptionalPhoneIsNotDropped() {
        val ana = DraftRecipient(name = "Ana", email = "ana@x.test", channel = Channel.EMAIL)
        assertEquals(emptyList<String>(), ana.problems(null))
        assertEquals(listOf("Confira o celular de Ana, com o DDD."), ana.copy(phone = "98765-4321").problems(null))
        assertEquals(listOf("Informe um celular válido com DDD para Ana."), ana.copy(phone = "98765-4321", channel = Channel.WHATSAPP).problems(null))
    }

    /** O nome longo é cortado para o aparelho gravar, com a extensão; o que cabe não muda. */
    @Test
    fun fileNamesFitTheDevice() {
        assertEquals("Contrato de locação.pdf", FileNames.onDisk("Contrato de locação.pdf"))
        assertEquals("Contrato- obra 1-2.pdf", FileNames.onDisk("Contrato: obra 1/2.pdf"))
        for (empty in listOf("", "  ", "..", ".pdf")) assertEquals("documento.pdf", FileNames.onDisk(empty))
        assertEquals("documento.docx", FileNames.onDisk(".docx"))
        assertEquals("ã".repeat(98) + ".pdf", FileNames.onDisk("ã".repeat(150) + ".pdf"))
        assertEquals("a".repeat(200), FileNames.onDisk("a".repeat(300)))
        assertEquals("o ponto no meio do nome não é a extensão", "Aditivo n. 2 ao contrato de locação", FileNames.onDisk("Aditivo n. 2 ao contrato de locação"))
    }

    /**
     * O nome do arquivo e o assunto saem com o acento junto da letra, também quando o arquivo veio com ele separado; o limite do
     * assunto é contado como no servidor, em que um emoji usa vários caracteres.
     */
    @Test
    fun textGoesAsTheServerKeepsAndCounts() {
        val separate = Normalizer.normalize("Locação do imóvel", Normalizer.Form.NFD)
        assertEquals("Locação do imóvel", PlainText.composed(separate))
        assertEquals("Locação do imóvel".length, PlainText.count(separate))
        val draft = EnvelopeDraft(subject = separate, files = listOf(UploadFile(filename = "$separate.pdf", mimeType = "application/pdf", data = ByteArray(1))), recipients = listOf(DraftRecipient(name = separate, email = "ana@x.test")))
        val body = draft.multipartForm().finished().toString(Charsets.UTF_8)
        assertTrue(body.contains("filename=\"Locação do imóvel.pdf\"") && !body.contains(separate))

        assertEquals("ção".repeat(33) + "ç", PlainText.composed(PlainText.limited(Normalizer.normalize("ção".repeat(40), Normalizer.Form.NFD), 100)))
        val thumbs = "\uD83D\uDC4D\uD83C\uDFFD"
        assertEquals("cada um vale dois, e nenhum sai pela metade", thumbs.repeat(50), PlainText.limited(thumbs.repeat(60), 100))
        assertEquals(emptyList<String>(), draft.copy(subject = thumbs.repeat(50)).problems(null))
        assertEquals(listOf("O assunto pode ter até 100 caracteres."), draft.copy(subject = thumbs.repeat(51)).problems(null))
        assertEquals("Contrato", PlainText.limited("Contrato", 100))
    }

    /** A página na largura da tela; a muito comprida encolhe na mesma proporção, para caber na memória. */
    @Test
    fun pagePreviewFitsTheScreenAndTheMemory() {
        assertEquals("A4", 1080 to 1528, PagePreview.pixels(1080, 595, 842))
        assertEquals("deitada", 1080 to 763, PagePreview.pixels(1080, 842, 595))
        val (width, height) = PagePreview.pixels(1080, 200, 14_400)
        assertTrue("$width x $height", width * height <= 12_100_000 && height / width == 72)
        assertEquals(1080 to 1, PagePreview.pixels(1080, 14_400, 0))
        assertEquals("Página 61 de 70", PagePreview.label(60, 70))
    }

    /** Os documentos somados cabem num envio: o limite que o servidor informa ou, sem ele, um pouco menos que os 30 MB. */
    @Test
    fun allFilesTogetherFitOneRequest() {
        fun capabilities(total: String) = JsonCoding.json.decodeFromString(
            Capabilities.serializer(), """{"auth_methods":[],"channels":[],"file_types":["pdf"],"max_files":10,"max_file_mb":25$total}""",
        )
        fun totalProblems(sizes: List<Int>, capabilities: Capabilities) = EnvelopeDraft(
            files = sizes.map { UploadFile(filename = "foto.pdf", mimeType = "application/pdf", data = ByteArray(it * 1024 * 1024)) },
        ).problems(capabilities).filter { it.contains("somam") }
        val informed = capabilities(""","max_total_mb":30""")
        assertEquals(emptyList<String>(), totalProblems(listOf(10, 10, 9), informed))
        assertEquals(
            listOf("Os documentos somam mais de 30 MB. Envie arquivos menores ou em envelopes separados."),
            totalProblems(listOf(8, 8, 8, 8), informed),
        )
        val older = capabilities("")
        assertEquals(emptyList<String>(), totalProblems(listOf(14, 14), older))
        assertEquals(1, totalProblems(listOf(10, 10, 9), older).size)
    }

    /** O número guardado volta igual do campo, em qualquer país: nos recentes, no contato e no papel do modelo. */
    @Test
    fun storedPhoneComesBackTheSameInAnyCountry() {
        val stored = mapOf(
            "Argentina" to "5491112345678", "Portugal" to "351912345678", "Estados Unidos" to "14155552671", "Noruega" to "4791234567",
            "França" to "33912345678", "Dinamarca" to "4532123456", "Brasil" to "5511987654321", "Brasil, fixo" to "556133334444",
        )
        for ((country, digits) in stored) {
            assertEquals(country, digits, PhoneNumber.normalize(PhoneNumber.editable(digits)))
            val recent = DraftRecipient.fromRecent(RecentRecipient("Ana", null, digits, "whatsapp", "link"))
            assertEquals("recente, $country", digits, recent.normalizedPhone)
            assertEquals("recente, $country", emptyList<String>(), recent.problems(null).filter { it.contains("celular") })
        }
        assertEquals("+351912345678", PhoneNumber.editable("351912345678"))
        assertEquals("(11) 98765-4321", PhoneNumber.editable("5511987654321"))
        assertEquals("", PhoneNumber.editable(null))
    }

    @Test
    fun email() {
        assertTrue(EmailAddress.isValid("ana@externo.com.br"))
        assertFalse(EmailAddress.isValid("ana@externo"))
        assertFalse(EmailAddress.isValid("ana externo@x.com"))
        assertFalse(EmailAddress.isValid("@x.com"))
    }

    @Test
    fun relativeDatesAndExpiry() {
        Formatting.zone = ZoneId.of("America/Sao_Paulo")
        val now = JsonCoding.parseDate("2026-11-13T15:00:00-03:00")!!
        assertEquals("agora", Formatting.relative(now.minusSeconds(30), now))
        assertEquals("há 5 min", Formatting.relative(now.minusSeconds(5 * 60), now))
        assertEquals("há 3 h", Formatting.relative(now.minusSeconds(3 * 3600), now))
        assertEquals("ontem", Formatting.relative(now.minusSeconds(20 * 3600), now))
        assertEquals("há 3 dias", Formatting.relative(now.minus(Duration.ofDays(3)), now))
        assertEquals("01/10/2026", Formatting.relative(JsonCoding.parseDate("2026-10-01T10:00:00-03:00"), now))
        assertEquals("13/11/2026 às 15:00", Formatting.dateTime(now))
        assertEquals("Expira hoje", Formatting.expiry(now.plusSeconds(3600), now))
        assertEquals("Expira amanhã", Formatting.expiry(now.plus(Duration.ofDays(1)), now))
        assertEquals("Expira em 3 dias", Formatting.expiry(now.plus(Duration.ofDays(3)), now))
        assertEquals("Expirou em 12/11/2026", Formatting.expiry(now.minus(Duration.ofDays(1)), now))
        assertTrue(Formatting.isExpiringSoon(now.plus(Duration.ofDays(2)), now))
        assertFalse(Formatting.isExpiringSoon(now.plus(Duration.ofDays(20)), now))
    }

    @Test
    fun sizesPagesAndBadges() {
        assertEquals("280 KB", Formatting.fileSize(286_720))
        assertEquals("1,2 MB", Formatting.fileSize(1_258_291))
        assertEquals("1 página", Formatting.pages(1))
        assertEquals("4 páginas", Formatting.pages(4))
        assertNull(Formatting.badge(0))
        assertEquals("99+", Formatting.badge(150))
    }

    @Test
    fun statusesKeepTheSiteNames() {
        assertEquals("Em curso", EnvelopeStatus.DELIVERED.label)
        assertEquals(Tone.SUCCESS, EnvelopeStatus.COMPLETED.tone)
        assertEquals("Anulado", EnvelopeStatus.VOIDED.label)
        assertTrue(EnvelopeStatus.CORRECT.isInProgress)
        assertEquals("Recusou", RecipientStatus.DECLINED.label)
        assertTrue(RecipientStatus.COMPLETED.isDone)
    }

    @Test
    fun draftRules() {
        val caps = SampleData.me.capabilities
        var draft = EnvelopeDraft()
        assertEquals("Adicione pelo menos um documento.", draft.problems(caps).first())

        draft = draft.copy(
            files = listOf(UploadFile(filename = "Contrato.pdf", mimeType = "application/pdf", data = SampleData.pdf)),
            subject = "Contrato",
            recipients = listOf(DraftRecipient(name = "Ana", channel = Channel.WHATSAPP, authMethod = AuthMethod.EMAIL)),
        )
        val problems = draft.problems(caps)
        assertTrue(problems.contains("Informe um celular válido com DDD para Ana."))
        assertTrue(problems.contains("O código por e-mail só funciona com o envio por e-mail."))

        draft = draft.copy(recipients = listOf(DraftRecipient(name = "Ana", phone = "(11) 98765-4321", channel = Channel.WHATSAPP, authMethod = AuthMethod.WHATSAPP)))
        assertEquals(emptyList<String>(), draft.problems(caps))

        draft = draft.copy(recipients = listOf(DraftRecipient(name = "Diego", email = "diego@x.com.br", kind = RecipientKind.CC)))
        assertEquals(listOf("Adicione pelo menos uma pessoa que assina."), draft.problems(caps))

        val noWhatsApp = caps.channels.toMutableList()
        noWhatsApp[1] = CapabilityOption("whatsapp", "WhatsApp", false, "O envio pelo WhatsApp não está disponível para esta conta.")
        val limited = Capabilities(caps.authMethods, noWhatsApp, listOf("pdf"), maxFiles = 1, maxFileMb = 1)
        draft = draft.copy(
            recipients = listOf(DraftRecipient(name = "Ana", phone = "(11) 98765-4321", channel = Channel.WHATSAPP)),
            files = draft.files + UploadFile(filename = "foto.heic", mimeType = "image/heic", data = ByteArray(2 * 1024 * 1024)),
        )
        val more = draft.problems(limited)
        assertTrue(more.contains("O envio pelo WhatsApp não está disponível para esta conta."))
        assertTrue(more.contains("Envie até 1 documentos por envelope."))
        assertTrue(more.contains("foto.heic passa de 1 MB."))
        assertTrue(more.any { it.startsWith("foto.heic: formato não aceito") })
    }

    @Test
    fun documentsTogetherHaveALimit() {
        val file = { mb: Int -> UploadFile(filename = "contrato.pdf", mimeType = "application/pdf", data = ByteArray(mb * 1024 * 1024)) }
        val draft = EnvelopeDraft(subject = "Contrato", files = listOf(file(15), file(15)), recipients = listOf(DraftRecipient(name = "Ana", email = "ana@x.com.br")))
        assertEquals(emptyList<String>(), draft.problems(SampleData.me.capabilities))
        assertEquals(
            listOf("Os documentos somam mais de 30 MB. Envie arquivos menores ou em envelopes separados."),
            draft.copy(files = draft.files + file(1)).problems(SampleData.me.capabilities),
        )
    }

    @Test
    fun defaultChannelAndVisibleMethods() {
        fun caps(whatsapp: Boolean) = Capabilities(
            AuthMethod.entries.map { CapabilityOption(it.raw, it.label, it != AuthMethod.WHATSAPP && it != AuthMethod.SELFIE) },
            Channel.entries.map { CapabilityOption(it.raw, it.label, it != Channel.WHATSAPP || whatsapp) },
            listOf("pdf"), maxFiles = 10, maxFileMb = 25,
        )
        assertEquals(Channel.WHATSAPP, caps(true).defaultChannel)
        assertEquals(Channel.EMAIL, caps(false).defaultChannel)
        assertEquals(AuthMethod.LINK, DraftRecipient().authMethod)
        assertEquals("Assinatura na tela", AuthMethod.SIGNATURE.label)
        assertEquals(listOf(AuthMethod.LINK, AuthMethod.SIGNATURE, AuthMethod.SMS, AuthMethod.DOCUMENT), caps(true).visibleMethods(Channel.WHATSAPP, AuthMethod.LINK))
        assertTrue(AuthMethod.SELFIE in caps(true).visibleMethods(Channel.EMAIL, AuthMethod.SELFIE))
    }

    @Test
    fun recentRecipientFillsTheForm() {
        val recipient = DraftRecipient.fromRecent(RecentRecipient("Ana Souza", null, "5511987654321", "whatsapp", "selfie"))
        assertEquals("(11) 98765-4321", recipient.phone)
        assertEquals("5511987654321", recipient.normalizedPhone)
        assertEquals(Channel.WHATSAPP, recipient.channel)
        assertEquals(AuthMethod.SELFIE, recipient.authMethod)
    }

    private fun contact(id: Int, name: String, email: String? = null, phone: String? = null, company: String? = null) = Contact(id, name, email, phone, null, company)

    /** As sugestões do nome em Preparar: sem acentos, em qualquer ordem, e antes quem começa com o texto. */
    @Test
    fun contactSuggestions() {
        val book = listOf(contact(1, "Adriana Sá"), contact(2, "Ana  Júlia"), contact(3, "Bruno Ana"), contact(4, "Carlos", "ana@x.test", company = "Ana Ltda"), contact(5, "José da Silva"))
        fun names(text: String) = ContactSuggestions.best(book, text).map { it.name }
        assertEquals("o e-mail e a empresa de outra pessoa não a trazem", listOf("Ana  Júlia", "Bruno Ana", "Adriana Sá"), names("ana"))
        assertEquals(listOf("José da Silva"), names("silva JOSE"))
        assertEquals(listOf("Ana  Júlia"), names("ana julia"))
        assertEquals("a partir de 2 letras", emptyList<String>(), names("a"))
        assertEquals("com @, vale o que o servidor achou", listOf("Carlos"), ContactSuggestions.best(listOf(book[3]), "ana@x").map { it.name })
        assertEquals(5, ContactSuggestions.best((1..9).map { contact(it, "Ana $it") }, "ana").size)
    }

    /** O contato escolhido troca a pessoa toda, e a forma de envio segue o que ele tem, como no site. */
    @Test
    fun aChosenContactFillsTheRecipient() {
        fun options(vararg channels: Channel) =
            Capabilities(emptyList(), Channel.entries.map { CapabilityOption(it.raw, it.label, it in channels, null) }, emptyList(), 10, 25)
        fun fill(email: String?, phone: String?, from: Channel, capabilities: Capabilities, auth: AuthMethod = AuthMethod.LINK): DraftRecipient {
            val filled = DraftRecipient(name = "Ma", email = "outra@x.test", kind = RecipientKind.VIEWER, channel = from, authMethod = auth)
                .filledWith(contact(1, "Marcos", email, phone), capabilities)
            assertEquals("Marcos", filled.name)
            assertEquals(email.orEmpty(), filled.email)
            assertEquals(RecipientKind.VIEWER, filled.kind)
            return filled
        }
        val phone = "5561998765432"
        assertEquals(Channel.WHATSAPP, fill("m@x.test", phone, Channel.EMAIL, options(Channel.EMAIL, Channel.WHATSAPP)).channel)
        assertEquals("sem o WhatsApp, o padrão é o e-mail", Channel.EMAIL, fill("m@x.test", phone, Channel.EMAIL, options(Channel.EMAIL, Channel.SMS)).channel)
        assertEquals("só com celular", Channel.SMS, fill(null, phone, Channel.EMAIL, options(Channel.EMAIL, Channel.SMS)).channel)
        assertEquals(phone, fill(null, phone, Channel.EMAIL, options(Channel.EMAIL, Channel.SMS)).normalizedPhone)
        assertEquals("sem celular", Channel.EMAIL, fill("m@x.test", null, Channel.WHATSAPP, options(Channel.EMAIL, Channel.WHATSAPP)).channel)
        assertEquals("o código por e-mail pede o e-mail", Channel.EMAIL, fill("m@x.test", phone, Channel.EMAIL, options(Channel.EMAIL, Channel.WHATSAPP), AuthMethod.EMAIL).channel)
        assertEquals(AuthMethod.LINK, fill(null, phone, Channel.EMAIL, options(Channel.EMAIL, Channel.WHATSAPP), AuthMethod.EMAIL).authMethod)
        assertEquals("só com o nome, nada muda", Channel.WHATSAPP, fill(null, null, Channel.WHATSAPP, options(Channel.EMAIL, Channel.WHATSAPP)).channel)
    }

    /** As caixas do código: sem cursor à vista, cada algarismo entra no fim, e colar um código inteiro troca o que havia. */
    @Test
    fun oneTimeCode() {
        fun typed(input: String, previous: String) = OneTimeCode.typed(input, previous, 6)
        assertEquals("1", typed("1", ""))
        assertEquals("1", typed("1a", "1"))
        assertEquals("a tecla caiu no meio", "12345", typed("12534", "1234"))
        assertEquals("apagou no meio", "123", typed("134", "1234"))
        assertEquals("a mais, com o código completo", "123456", typed("1234567", "123456"))
        assertEquals("987654", typed("987 654", ""))
        assertEquals("987654", typed("123987654", "123"))
        assertEquals("trocou o que estava selecionado", "654321", typed("654321", "123456"))
        assertEquals("", typed("", "123456"))
    }
}

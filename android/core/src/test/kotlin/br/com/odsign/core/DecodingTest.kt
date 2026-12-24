package br.com.odsign.core

import kotlinx.serialization.builtins.ListSerializer
import br.com.odsign.core.models.Report
import br.com.odsign.core.models.Contact
import br.com.odsign.core.models.TemplateDetail
import br.com.odsign.core.models.TemplateRow
import br.com.odsign.core.models.Folder
import br.com.odsign.core.models.MessageData
import br.com.odsign.core.models.Profile
import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.api.decodeApi
import br.com.odsign.core.domain.AuthMethod
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.RecipientKind
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.AppNotification
import br.com.odsign.core.models.AuditEvent
import br.com.odsign.core.models.AuthOptions
import br.com.odsign.core.models.AuthResponse
import br.com.odsign.core.models.AuthResult
import br.com.odsign.core.models.CodeSent
import br.com.odsign.core.models.DataEnvelope
import br.com.odsign.core.models.DeviceState
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.HomeData
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.MessageResponse
import br.com.odsign.core.models.NotificationPage
import br.com.odsign.core.models.NotificationSummary
import br.com.odsign.core.models.Page
import br.com.odsign.core.models.RecentRecipient
import br.com.odsign.core.models.SignupDetailsResponse
import br.com.odsign.core.models.SignupProgress
import br.com.odsign.core.models.SignupStarted
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.io.File

/**
 * As respostas reais da API do app (geradas pelo MobileAppFixturesTest do Laravel) decodificam nos modelos do app. São
 * as mesmas fixtures do núcleo do iPhone (`ios/ODSignCore/Tests/ODSignCoreTests/Fixtures`).
 */
class DecodingTest {
    private fun fixture(name: String): String = File(System.getProperty("odsign.fixtures"), "$name.json").readText()

    /** Login, cadastro e senha nas telas do app (docs/modulos/app-login.md). */
    @Test
    fun nativeAuth() {
        val options = decodeApi<DataEnvelope<AuthOptions>>(fixture("auth-options")).data
        assertTrue(options.signup)
        assertTrue(options.passwordReset)
        assertEquals(6, options.passwordMin)
        assertTrue(options.termsUrl!!.startsWith("https://"))

        val signedIn = decodeApi<AuthResponse>(fixture("auth-signed-in")).result() as AuthResult.SignedIn
        assertTrue(signedIn.session.token.startsWith("ods_"))
        assertEquals("Carla Dias", signedIn.session.data.user.name)

        val code = decodeApi<CodeSent>(fixture("password-code"))
        assertEquals(10, code.ttl)
        assertEquals(60, code.resendIn)
        assertNull(code.masked)
        val sent = decodeApi<SignupDetailsResponse>(fixture("signup-code")).progress() as SignupProgress.Code
        assertEquals("bia@empresa.test", sent.sent.masked)
        assertTrue(decodeApi<SignupDetailsResponse>(fixture("auth-signed-in")).progress() is SignupProgress.SignedIn)

        val started = decodeApi<SignupStarted>(fixture("signup-start"))
        assertTrue(started.signup.isNotEmpty())
        assertFalse(started.identity)

        // Abaixo da versão mínima, o código da conta parada com o `update`.
        val outdated = "Esta versão do app ODSign não funciona mais. Atualize o app na App Store para continuar."
        assertEquals(ApiError.UpdateRequired(outdated), ApiClient.error(403, fixture("update-required").toByteArray()))
        assertEquals(ApiError.Inactive("Suspenso."), ApiClient.error(403, """{"message":"Suspenso.","code":"inactive"}""".toByteArray()))

        val invalid = ApiClient.error(422, fixture("auth-invalid").toByteArray()) as ApiError.Validation
        assertEquals("E-mail ou senha incorretos.", invalid.errors["email"]?.first())
        assertEquals("exists", (ApiClient.error(422, fixture("signup-exists").toByteArray()) as ApiError.Validation).code)
        assertEquals("expired", (ApiClient.error(422, fixture("signup-expired").toByteArray()) as ApiError.Validation).code)
    }

    @Test
    fun me() {
        val me = decodeApi<DataEnvelope<Me>>(fixture("me")).data
        assertEquals("Carla Dias", me.user.name)
        assertTrue(me.user.isAdmin)
        assertTrue(me.user.canSend)
        assertEquals("CD", me.user.initials)
        assertEquals(listOf("email", "whatsapp", "sms"), me.capabilities.channels.map { it.key })
        assertTrue(me.capabilities.isAvailable(Channel.EMAIL))
        assertTrue(me.capabilities.isAvailable(AuthMethod.LINK))
        // O servidor manda também a assinatura pelo WhatsApp, que é do Aceite e não uma forma do envio padrão.
        assertEquals(AuthMethod.entries.map { it.raw }.toSet() + "whatsapp_sign", me.capabilities.authMethods.map { it.key }.toSet())
        assertEquals(25, me.capabilities.maxFileMb)
        assertEquals(30, me.capabilities.maxTotalMb)
        // Plano e cobrança só como o endereço do site para o administrador (16/12/2026); fora dele, nada de plano.
        assertFalse("o app não fala de plano", fixture("me").lowercase().replace("/configuracoes/plano", "").contains("plano"))
        assertTrue(me.links.privacy.endsWith("/privacidade"))
    }

    @Test
    fun envelopeListAndHome() {
        val page = decodeApi<Page<EnvelopeRow>>(fixture("envelopes"))
        assertEquals(1, page.meta.total)
        assertFalse(page.meta.hasMore)
        val row = page.data.first()
        assertEquals("Contrato de locação", row.subject)
        assertEquals(EnvelopeStatus.SENT, row.envelopeStatus)
        assertEquals("Bruno Lima", row.waitingFor)
        assertNotNull(row.updatedAt)
        assertNotNull(row.expiresAt)

        val home = decodeApi<DataEnvelope<HomeData>>(fixture("home")).data
        assertEquals(1, home.overview.waiting)
        assertEquals(row.id, home.recent.first().id)
        for ((count, offers) in listOf(0 to false, 4 to false, 5 to true, 10 to true)) {
            assertEquals("$count na lista", offers, home.copy(tasks = List(count) { row }).offersAllTasks)
        }
        // Uso do mês (02/12/2026), sem plano nem preço.
        assertEquals(40, home.usage?.limit)
        assertEquals(false, home.usage?.full)
    }

    @Test
    fun envelopeDetail() {
        val detail = decodeApi<DataEnvelope<EnvelopeDetail>>(fixture("envelope-detail")).data
        assertEquals(EnvelopeStatus.SENT, detail.envelopeStatus)
        assertTrue(detail.signingOrderEnabled)
        assertTrue(detail.permissions.manage)
        assertTrue(detail.permissions.void)
        assertFalse(detail.permissions.sign)
        assertEquals(listOf("original"), detail.files)
        assertEquals(2, detail.documents.first().pages)
        assertEquals(3, detail.recipients.size)
        assertEquals(AuthMethod.SIGNATURE, detail.recipients[0].authentication)
        assertEquals(true, detail.recipients[1].requireTaxId)
        assertEquals(RecipientKind.CC, detail.recipients[2].kind)
        assertEquals(2, detail.actionableRecipients.size)
        assertEquals(0.0, detail.progress, 0.0)
    }

    @Test
    fun notificationsAuditAndSmallResponses() {
        val page = decodeApi<NotificationPage>(fixture("notifications"))
        assertEquals(NotificationSummary(unseen = 1, unread = 1), page.summary)
        val signed = page.data.first { it.type == "envelope.signed" }
        assertEquals("PenLine", signed.iconName)
        // Nome do site que o catálogo do app não tem (o Trash2 do pedido de exclusão): o aviso usa Info.
        val deletion = AppNotification(9, "platform.account_deletion", "account", null, "Trash2", "neutral", null, "Pedido de exclusão", null, null, read = false, seen = false)
        assertEquals("Info", deletion.iconName)
        assertEquals(Tone.ACCENT, signed.notificationTone)
        assertEquals(36, signed.envelopeId?.length)
        assertFalse(signed.read)

        val audit = decodeApi<DataEnvelope<List<AuditEvent>>>(fixture("audit-events")).data
        assertEquals("created", audit.first().action)
        assertNotNull(audit.first().createdAt)

        assertEquals(DeviceState(pushEnabled = true, pushRegistered = true), decodeApi<DataEnvelope<DeviceState>>(fixture("device")).data)
        val recipients = decodeApi<DataEnvelope<List<RecentRecipient>>>(fixture("recipients")).data
        assertEquals("ana@externo.test", recipients.first { it.name == "Ana Souza" }.subtitle)
        assertTrue(decodeApi<MessageResponse>(fixture("account-deletion")).message.contains("15 dias"))
    }

    @Test
    fun serverErrorsBecomeMessagesForThePerson() {
        val validation = ApiClient.error(422, fixture("validation-error").toByteArray())
        assertEquals(1, validation.errors("reason").size)
        assertTrue(validation is ApiError.Validation)

        assertEquals(ApiError.NotFound("Não há assinatura sua aguardando neste envelope."), ApiClient.error(404, fixture("sign-unavailable").toByteArray()))
        assertEquals(ApiError.Unauthorized, ApiClient.error(401, ByteArray(0)))
        assertEquals(ApiError.Inactive("Suspenso."), ApiClient.error(403, """{"message":"Suspenso.","code":"inactive"}""".toByteArray()))
        assertEquals(ApiError.Forbidden("Sem acesso."), ApiClient.error(403, """{"message":"Sem acesso."}""".toByteArray()))
        val server = ApiClient.error(500, "<html>".toByteArray())
        assertTrue(server is ApiError.Server && server.status == 500 && server.message.contains("servidor"))
    }

    @Test
    fun datesWithOffsetAndFractions() {
        assertNotNull(JsonCoding.parseDate("2026-11-13T23:38:31+00:00"))
        assertNotNull(JsonCoding.parseDate("2026-11-13T20:38:31-03:00"))
        assertNotNull(JsonCoding.parseDate("2026-11-13T23:38:31.123456Z"))
        assertEquals(JsonCoding.parseDate("2026-11-13T23:38:31+00:00"), JsonCoding.parseDate("2026-11-13T20:38:31-03:00"))
        assertNull(JsonCoding.parseDate("13/11/2026"))
    }

    @Test
    fun menuAndSettings() {
        val me = JsonCoding.json.decodeFromString(DataEnvelope.serializer(Me.serializer()), fixture("me")).data
        assertTrue(me.features.templates.available)
        assertFalse(me.features.whatsappSigning.shown)
        assertTrue(me.links.plan!!.endsWith("/configuracoes/plano"))

        val profile = JsonCoding.json.decodeFromString(DataEnvelope.serializer(Profile.serializer()), fixture("profile")).data
        assertEquals("Carla Dias", profile.name)
        assertFalse(profile.twoFactor.enabled)
        val setup = JsonCoding.json.decodeFromString(MessageData.serializer(Profile.serializer()), fixture("two-factor-setup")).data.setup!!
        assertEquals("totp", setup.method)
        assertTrue(setup.uri!!.startsWith("otpauth://totp/"))

        val folders = JsonCoding.json.decodeFromString(DataEnvelope.serializer(ListSerializer(Folder.serializer())), fixture("folders")).data
        assertEquals("Clientes", folders.single().name)
        assertTrue(folders.single().key.startsWith("f"))
        val templates = JsonCoding.json.decodeFromString(Page.serializer(TemplateRow.serializer()), fixture("templates"))
        assertEquals(listOf("Cliente"), templates.data.single().roles)
        val template = JsonCoding.json.decodeFromString(DataEnvelope.serializer(TemplateDetail.serializer()), fixture("template")).data
        assertEquals("Cliente", template.recipients.single().role)
        assertEquals(1, template.documentsList.size)
        val contacts = JsonCoding.json.decodeFromString(Page.serializer(Contact.serializer()), fixture("contacts"))
        assertEquals("Bruno Lima", contacts.data.single().name)
        val report = JsonCoding.json.decodeFromString(DataEnvelope.serializer(Report.serializer()), fixture("reports")).data
        assertEquals(7, report.days)
        assertEquals(7, report.series.size)
        val empty = JsonCoding.json.decodeFromString(DataEnvelope.serializer(Report.serializer()), fixture("reports-empty")).data
        assertEquals(0, empty.totals.sent)
        assertNull("sem envios, a taxa não existe", empty.totals.completionRate)
    }
}

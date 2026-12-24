package br.com.odsign.core

import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.domain.LoginIdentifier
import br.com.odsign.core.models.AuthResult
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.PhoneCodeSent
import java.io.File
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Test

/** Entrar com o número de telefone (docs/modulos/login-telefone.md), com as respostas de verdade do servidor. */
class PhoneLoginTest {
    private fun fixture(name: String): String = File(System.getProperty("odsign.fixtures"), "$name.json").readText()

    private fun client(transport: RecordingTransport) = ApiClient("https://app.odsign.com.br", transport) { null }

    @Test
    fun optionsSayWhenTheFieldTakesAPhone() = runTest {
        assertTrue(client(RecordingTransport(body = fixture("auth-options-phone"))).authOptions("android").acceptsPhone)
        assertFalse(client(RecordingTransport(body = fixture("auth-options"))).authOptions("android").acceptsPhone)
        val unknown = RecordingTransport(body = """{"data":{"phone":{"channels":["telegrama"]}}}""")
        assertFalse("um canal que esta versão não conhece fica de fora", client(unknown).authOptions("android").acceptsPhone)
    }

    @Test
    fun theCodeIsAskedByWhatsAppOrSms() = runTest {
        val transport = RecordingTransport(body = fixture("auth-phone-code"))
        val sent = client(transport).phoneCode("+5511987654321", "sms")
        assertEquals(PhoneCodeSent("+55 11 •••••-4321", "whatsapp", listOf("whatsapp", "sms")), sent)
        assertEquals("sms", sent.other)
        assertEquals("Se o número +55 11 •••••-4321 estiver confirmado numa conta, o código chega pelo WhatsApp em instantes e vale por 10 minutos.", sent.message)
        assertNull(PhoneCodeSent("x", "sms", listOf("sms")).other)
        assertTrue(PhoneCodeSent("x", smsReserve = true).message.contains("pelo WhatsApp ou, se ele estiver fora do ar, por SMS"))
        val request = transport.requests.single()
        assertEquals("https://app.odsign.com.br/api/app/auth/phone/code", request.url)
        val body = request.body!!.toString(Charsets.UTF_8)
        assertTrue(body, "\"phone\":\"+5511987654321\"" in body && "\"channel\":\"sms\"" in body)
    }

    @Test
    fun theCodeSignsInOrAsksForTheSecondStep() = runTest {
        val device = DeviceUpdate(platform = "android")
        val transport = RecordingTransport(body = fixture("auth-signed-in"))
        assertTrue(client(transport).phoneVerify("+5511987654321", "123456", device) is AuthResult.SignedIn)
        assertEquals("https://app.odsign.com.br/api/app/auth/phone/verify", transport.requests.single().url)
        val second = client(RecordingTransport(status = 403, body = fixture("auth-two-factor")))
        assertTrue(second.phoneVerify("+5511987654321", "123456", device) is AuthResult.TwoFactor)
        try {
            client(RecordingTransport(status = 422, body = fixture("auth-phone-invalid"))).phoneVerify("+5511987654321", "000000", device)
            fail("deveria falhar")
        } catch (error: ApiError.Validation) {
            assertEquals(listOf("Código incorreto ou expirado. Confira o código ou peça um novo."), error.errors["code"])
        }
    }

    @Test
    fun theFieldTellsAPhoneFromAnEmail() {
        for (phone in listOf("11", "(11) 98765-4321", "+351 912 345 678", "11.98765-4321")) assertTrue(phone, LoginIdentifier.isPhone(phone))
        for (email in listOf("", "a", "11a", "2024@empresa.com", "11_", "+", "()")) assertFalse(email, LoginIdentifier.isPhone(email))
        assertNull(LoginIdentifier.problem("(11) 98765-4321", phones = true))
        assertNull(LoginIdentifier.problem(" ana@empresa.com ", phones = true))
        assertEquals("Informe um número de telefone válido, com DDD.", LoginIdentifier.problem("(11) 9876", phones = true))
        assertEquals("Informe um e-mail ou um número de telefone com DDD.", LoginIdentifier.problem("ana", phones = true))
        assertEquals("Informe um e-mail válido.", LoginIdentifier.problem("(11) 98765-4321", phones = false))
    }

    /** Tecla a tecla, a máscara entra no telefone e sai do e-mail que começa com números. */
    @Test
    fun theMaskNeverChangesAnEmail() {
        fun next(text: String, previous: String) = LoginIdentifier.typing(text, text.length, previous).text
        fun type(text: String) = text.fold("") { typed, key -> next(typed + key, typed) }
        assertEquals("(11) 98765-4321", type("11987654321"))
        assertEquals("(11) 3333-4444", type("1133334444"))
        assertEquals("+5511987654321", type("+5511987654321"))
        assertEquals("5511987654321", type("5511987654321"))
        for (email in listOf(
            "ana@empresa.com", "2024ana@empresa.com", "11987654321@empresa.com", "2024-ana@empresa.com", "20.24@empresa.com",
            "5511987654321@empresa.com", "123456789012@empresa.com", "11987654-x@empresa.com",
        )) {
            assertEquals(email, type(email))
        }
        assertEquals("colou", "+5511987654321", next("+55 11 98765-4321", ""))
        assertEquals("trocou", "ana@empresa.com", next("ana@empresa.com", "(11) 98765-4321"))
        val middle = LoginIdentifier.typing("(11) 98x765-4321", 8, "(11) 98765-4321")
        assertEquals("1198x7654321", middle.text)
        assertEquals("o cursor fica atrás da letra", 5, middle.cursor)
    }
}

package br.com.odsign.app

import br.com.odsign.core.api.HttpRequest
import br.com.odsign.core.api.HttpResponse
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.auth.DeepLink
import br.com.odsign.core.auth.TwoFactorMode
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.mock.MockTransport
import br.com.odsign.core.mock.SampleData
import br.com.odsign.app.auth.AuthSheet
import br.com.odsign.app.auth.AuthStep
import br.com.odsign.app.ui.notifications.NotificationsModel
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.NotificationAction
import br.com.odsign.core.models.UploadFile
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** Estado do app com o servidor falso: sessão, login nativo (senha, Google, senha nova e cadastro), links que abrem uma tela, o arquivo recebido e o bloqueio. */
@OptIn(ExperimentalCoroutinesApi::class)
class AppModelTest {
    @Test
    fun demoSessionStartsSignedIn() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals("Carla Dias", app.me?.user?.name)
        assertEquals(3, app.summary.unread)
    }

    @Test
    fun appLinkOpensTheEnvelope() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.open(DeepLink.fromUrl("https://app.odsign.com.br/envelopes/0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")!!)
        assertEquals(Destination.ENVELOPES, app.destination)
        assertEquals(listOf(Route.Envelope("0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01")), app.stack.toList())

        app.open(DeepLink.Notifications)
        assertEquals(listOf<Route>(Route.Notifications), app.stack.toList())

        app.open(DeepLink.Home)
        assertEquals(Destination.HOME, app.destination)
        assertTrue(app.stack.isEmpty())
    }

    @Test
    fun linkBeforeLoginWaitsForTheSession() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope, mock = false)
        app.open(DeepLink.Notifications)
        assertEquals("sem sessão, o link espera o login", Destination.HOME, app.destination)
        assertTrue(app.stack.isEmpty())
    }

    @Test
    fun receivedFileStartsANewEnvelope() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.receivedFile(UploadFile(filename = "Contrato recebido.pdf", mimeType = "application/pdf", data = SampleData.pdf, pages = 1))
        assertEquals("Contrato recebido.pdf", app.newEnvelope?.file?.filename)
        assertEquals(1, app.newEnvelope?.file?.pages)
        app.receivedFile(null)
        assertTrue(app.toast!!.isError)
    }

    @Test
    fun showEnvelopesKeepsTheFilterAndBackReturns() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.showEnvelopes(EnvelopeFilter.COMPLETED)
        assertEquals(Destination.ENVELOPES, app.destination)
        assertEquals(EnvelopeFilter.COMPLETED, app.envelopesFilter)
        app.push(Route.Envelope("x"))
        app.push(Route.Envelope("x"))
        assertEquals("a mesma tela no topo não abre de novo", 1, app.stack.size)
        app.push(Route.Audit("x"))
        assertTrue(app.back())
        assertEquals(listOf<Route>(Route.Envelope("x")), app.stack.toList())
        assertTrue(app.back())
        assertTrue(app.stack.isEmpty())
        assertTrue("da página da gaveta volta ao Início", app.back())
        assertEquals(Destination.HOME, app.destination)
        assertFalse("no Início, o voltar fecha o app", app.back())
    }

    @Test
    fun drawerNavigationClearsTheStackAndSendOpensOnTop() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.navigate(Destination.SETTINGS)
        app.push(Route.Settings(SettingsSection.SECURITY))
        app.push(Route.Notifications)
        app.navigate(Destination.ENVELOPES)
        assertEquals(Destination.ENVELOPES, app.destination)
        assertTrue("escolher na gaveta fecha as telas por cima", app.stack.isEmpty())
        app.startNewEnvelope(pick = true)
        assertEquals("Enviar documento abre por cima, na mesma página", Destination.ENVELOPES, app.destination)
        assertNotNull(app.newEnvelope)
        assertTrue("a área de envio já pede os arquivos", app.newEnvelope!!.pick)
        app.signOut()
        assertEquals(Destination.HOME, app.destination)
        assertNull(app.newEnvelope)
    }

    /** Servidor do login com respostas por rota (em fila): guarda o corpo de cada chamada. */
    private class AuthServer(private val routes: Map<String, List<Pair<Int, String>>>) : HttpTransport {
        val calls = mutableListOf<Pair<String, String>>()
        private val queues = routes.mapValues { it.value.toMutableList() }
        override suspend fun send(request: HttpRequest): HttpResponse {
            val route = request.path.substringAfter("/api/app/")
            calls += route to (request.body?.toString(Charsets.UTF_8) ?: "")
            if (route == "device") return HttpResponse(200, """{"data":{"push_enabled":true,"push_registered":true}}""".toByteArray())
            val queue = queues[route] ?: return HttpResponse(404, """{"message":"x"}""".toByteArray())
            val (status, body) = if (queue.size > 1) queue.removeAt(0) else queue.first()
            return HttpResponse(status, body.toByteArray())
        }
        fun body(route: String): String = calls.last { it.first == route }.second
    }

    private val signedIn: String by lazy {
        """{"status":"signed_in","token":"ods_token_novo","data":""" +
            JsonCoding.json.encodeToString(Me.serializer(), SampleData.me) + "}"
    }
    private val options = 200 to """{"data":{"signup":true,"password_reset":true,"google":{"client_id":"web.apps.googleusercontent.com"},"apple":false,"terms_url":"https://odsign.com.br/termos-de-uso","privacy_url":"https://odsign.com.br/privacidade","password_min":6}}"""

    /** Google falso: devolve o resultado combinado e guarda o client_id pedido. */
    private class FakeGoogle(var result: GoogleSignInResult) : GoogleSignIn {
        val clientIds = mutableListOf<String>()
        override suspend fun idToken(serverClientId: String): GoogleSignInResult {
            clientIds += serverClientId
            return result
        }
    }

    @Test
    fun passwordLoginStoresTheDeviceTokenAndRegistersPush() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf("auth/options" to listOf(options), "auth/login" to listOf(200 to signedIn)))
        val tokens = MemoryTokens()
        val platform = FakePlatform()
        val app = model(backgroundScope, mock = false, transport = server, tokens = tokens, platform = platform)
        app.start()
        assertEquals(SessionState.SignedOut, app.state)
        app.auth.loadOptions()
        assertTrue(app.auth.googleAvailable)
        assertTrue(app.auth.signupAvailable)

        app.auth.email = "carla@odsign.com.br"
        app.auth.password = "segredo"
        app.auth.signIn()
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals("ods_token_novo", tokens.token)
        assertEquals("Carla Dias", app.me?.user?.name)
        assertEquals("a senha não fica guardada", "", app.auth.password)
        assertEquals(null, app.auth.busy)
        val body = server.body("auth/login")
        assertTrue(body.contains("\"email\":\"carla@odsign.com.br\""))
        assertTrue(body.contains("\"password\":\"segredo\""))
        assertTrue(body.contains("\"platform\":\"android\""))
        assertEquals(listOf("token-fcm"), platform.pushTokens)
        assertTrue(server.calls.any { it.first == "device" && it.second.contains("\"push_token\":\"token-fcm\"") })
    }

    @Test
    fun optionsAskForTheAndroidPlatformAndFailSoftly() = runTest(UnconfinedTestDispatcher()) {
        val requests = mutableListOf<HttpRequest>()
        val app = model(backgroundScope, mock = false, transport = { request ->
            requests += request
            HttpResponse(500, "{}".toByteArray())
        })
        app.start()
        app.auth.loadOptions()
        assertEquals("android", requests.single().query["platform"])
        assertTrue(requests.single().path.endsWith("/api/app/auth/options"))
        assertNull(app.auth.options)
        assertFalse("sem as opções, o Google some", app.auth.googleAvailable)
        assertFalse("sem as opções, o Criar conta some", app.auth.signupAvailable)
        assertTrue("o e-mail e a senha continuam", app.auth.passwordResetAvailable)
    }

    @Test
    fun wrongPasswordShowsTheFieldError() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf("auth/login" to listOf(422 to """{"message":"E-mail ou senha incorretos.","errors":{"email":["E-mail ou senha incorretos."]}}""")))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        app.auth.signIn()
        assertEquals("o app confere antes de chamar", "Informe o seu e-mail.", app.auth.fieldError("email"))
        assertEquals("Informe a senha.", app.auth.fieldError("password"))
        assertTrue(server.calls.isEmpty())

        app.auth.email = "carla@odsign.com.br"
        app.auth.password = "errada"
        app.auth.signIn()
        assertEquals(SessionState.SignedOut, app.state)
        assertEquals("E-mail ou senha incorretos.", app.auth.fieldError("email"))
        assertNull(app.auth.fieldError("password"))
        assertNull(app.auth.error)
        app.auth.edited("email")
        assertNull("mexeu no campo, o erro some", app.auth.fieldError("email"))
    }

    /** Com o telefone nas opções: o campo pede o código, sem senha; o limite aparece no campo, e as duas etapas, depois do código. */
    @Test
    fun phoneLoginAsksForTheCodeAndNeverForAPassword() = runTest(UnconfinedTestDispatcher()) {
        val sent = { channel: String -> 200 to """{"phone":"+55 11 •••••-4321","channel":"$channel","channels":["whatsapp","sms"],"sms_reserve":false,"ttl":10,"resend_in":60}""" }
        val server = AuthServer(mapOf(
            "auth/options" to listOf(200 to """{"data":{"signup":true,"google":null,"phone":{"channels":["whatsapp","sms"]},"password_min":6}}"""),
            "auth/phone/code" to listOf(
                422 to """{"message":"Muitos pedidos.","errors":{"phone":["Muitos pedidos."]}}""", sent("whatsapp"), sent("sms"),
                422 to """{"message":"Aguarde.","errors":{"phone":["Aguarde."]}}""",
            ),
            "auth/phone/verify" to listOf(
                403 to """{"message":"Digite o código.","code":"two_factor","method":"totp","challenge":"x"}""", 200 to signedIn,
            ),
        ))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        assertTrue("sem as opções, a senha está à vista", app.auth.showsPassword)
        app.auth.loadOptions()
        app.auth.backToLogin()
        assertFalse(app.auth.showsPassword)
        app.auth.updateLogin("ana")
        app.auth.submitLogin()
        assertEquals("Informe um e-mail ou um número de telefone com DDD.", app.auth.fieldError("email"))
        app.auth.updateLogin("ana@empresa.com")
        assertTrue(app.auth.showsPassword)
        app.auth.updateLogin("ana@empresa.")
        assertTrue("corrigir o e-mail não esconde a senha", app.auth.showsPassword)
        app.auth.updateLogin("(11) 98765-4321")
        assertFalse(app.auth.showsPassword)
        app.auth.submitLogin()
        assertEquals("Muitos pedidos.", app.auth.fieldError("email"))
        assertEquals(AuthStep.LOGIN, app.auth.step)
        app.auth.submitLogin()
        assertEquals(AuthStep.PHONE_CODE, app.auth.step)
        assertTrue(server.body("auth/phone/code"), server.body("auth/phone/code").contains("+5511987654321"))
        assertEquals("o outro canal está livre", 0, app.auth.phoneWait("sms"))
        app.auth.code = "12"
        app.auth.resendPhone("sms")
        assertEquals("", app.auth.code)
        assertEquals("sms", app.auth.phoneSent?.channel)
        assertTrue("o intervalo do primeiro canal continua", app.auth.phoneWait("whatsapp") in 50..60)
        app.auth.resendPhone("sms")
        assertEquals("Aguarde.", app.auth.fieldError("code"))
        app.auth.code = "123456"
        app.auth.verifyPhone()
        assertEquals("o app autenticador ainda é pedido", AuthStep.TWO_FACTOR, app.auth.step)
        app.auth.back()
        assertEquals(AuthStep.LOGIN, app.auth.step)
        app.auth.startPasswordReset()
        assertEquals("o número não vai para o campo do e-mail", "", app.auth.email)
    }

    @Test
    fun refusedAccountShowsTheServerMessageOrTheAppText() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf("auth/login" to listOf(
            403 to """{"message":"Este usuário está bloqueado. Fale com o administrador da conta.","code":"bloqueado"}""",
            403 to """{"code":"conta"}""",
        )))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        app.auth.email = "ana@empresa.com"
        app.auth.password = "segredo"
        app.auth.signIn()
        assertEquals("Este usuário está bloqueado. Fale com o administrador da conta.", app.auth.error)
        app.auth.signIn()
        assertTrue(app.auth.error!!.contains("usuários das contas do ODSign"))
        assertEquals(SessionState.SignedOut, app.state)
    }

    @Test
    fun googleConfirmAsksForThePasswordAndRepeatsTheCall() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/options" to listOf(options),
            "auth/google" to listOf(
                200 to """{"status":"confirm","email":"carla@odsign.com.br","message":"Você já tem uma conta. Digite a senha."}""",
                422 to """{"message":"Senha incorreta.","errors":{"password":["Senha incorreta."]}}""",
                200 to signedIn,
            ),
        ))
        val tokens = MemoryTokens()
        val app = model(backgroundScope, mock = false, transport = server, tokens = tokens)
        app.start()
        app.auth.loadOptions()
        val google = FakeGoogle(GoogleSignInResult.Token("id-token-do-google"))

        app.auth.continueWithGoogle(google)
        assertEquals(listOf("web.apps.googleusercontent.com"), google.clientIds)
        assertEquals("carla@odsign.com.br", app.auth.confirm?.email)
        assertEquals("Você já tem uma conta. Digite a senha.", app.auth.confirm?.message)
        assertFalse(server.body("auth/google").contains("password"))

        app.auth.confirmGoogle()
        assertEquals("Informe a senha.", app.auth.confirmError)
        app.auth.confirmPassword = "errada"
        app.auth.confirmGoogle()
        assertEquals("Senha incorreta.", app.auth.confirmError)
        assertNotNull(app.auth.confirm)

        app.auth.confirmPassword = "certa"
        app.auth.confirmGoogle()
        val body = server.body("auth/google")
        assertTrue("a mesma chamada, com a senha", body.contains("\"id_token\":\"id-token-do-google\"") && body.contains("\"password\":\"certa\""))
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals("ods_token_novo", tokens.token)
        assertNull(app.auth.confirm)
    }

    @Test
    fun googleCancelledIsNotAnError() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf("auth/options" to listOf(options)))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        app.auth.continueWithGoogle(FakeGoogle(GoogleSignInResult.Token("x")))
        assertTrue("sem as opções, o Google não roda", server.calls.isEmpty())
        app.auth.loadOptions()
        app.auth.continueWithGoogle(FakeGoogle(GoogleSignInResult.Cancelled))
        assertNull(app.auth.error)
        assertNull(app.auth.busy)
        app.auth.continueWithGoogle(FakeGoogle(GoogleSignInResult.Failed("Não foi possível entrar com o Google.")))
        assertEquals("Não foi possível entrar com o Google.", app.auth.error)
        assertFalse(server.calls.any { it.first == "auth/google" })
    }

    @Test
    fun googleWithoutAccountOpensTheSignupWithoutPassword() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/options" to listOf(options),
            "auth/google" to listOf(200 to """{"status":"signup","identity":"opaco-123","email":"ana@gmail.com","first_name":"Ana","last_name":"Souza"}"""),
            "signup" to listOf(200 to """{"signup":"cad-1","email":"ana@gmail.com","identity":true}"""),
            "signup/details" to listOf(
                422 to """{"message":"A confirmação do Google expirou.","code":"identity_expired","errors":{"password":["Crie uma senha para continuar."]}}""",
                200 to """{"message":"Código enviado para ana@gmail.com.","masked":"ana@gmail.com","ttl":10,"resend_in":60}""",
            ),
            "signup/verify" to listOf(200 to signedIn),
        ))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        app.auth.loadOptions()
        app.auth.openSheet(AuthSheet.START)
        app.auth.continueWithGoogle(FakeGoogle(GoogleSignInResult.Token("tok")))
        assertNull("a folha fecha", app.auth.sheet)
        assertEquals("ana@gmail.com", app.auth.email)
        assertEquals("opaco-123", app.auth.identity)
        assertEquals("Ana", app.auth.firstName)
        assertTrue(server.body("signup").contains("\"identity\":\"opaco-123\""))
        assertEquals("o cadastro abre direto na etapa 2", AuthStep.SIGNUP_DETAILS, app.auth.step)
        assertTrue("a etapa 2 não pede senha", app.auth.withoutPassword)

        app.auth.submitDetails()
        assertFalse(server.body("signup/details").contains("password"))
        assertEquals("o Google venceu: volta à etapa 2 pedindo a senha", AuthStep.SIGNUP_DETAILS, app.auth.step)
        assertFalse(app.auth.withoutPassword)
        assertEquals("Crie uma senha para continuar.", app.auth.fieldError("password"))

        app.auth.password = "nova-senha"
        app.auth.submitDetails()
        assertTrue(server.body("signup/details").contains("\"password\":\"nova-senha\""))
        app.auth.code = "123456"
        app.auth.verifySignup()
        assertEquals(SessionState.SignedIn, app.state)
    }

    @Test
    fun googleSignupEndsWithTheDetailsWithoutACode() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/options" to listOf(options),
            "auth/google" to listOf(200 to """{"status":"signup","identity":"opaco-123","email":"ana@gmail.com","first_name":"Ana","last_name":"Souza"}"""),
            "signup" to listOf(200 to """{"signup":"cad-1","email":"ana@gmail.com","identity":true}"""),
            "signup/details" to listOf(200 to signedIn),
        ))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        app.auth.loadOptions()
        app.auth.continueWithGoogle(FakeGoogle(GoogleSignInResult.Token("tok")))
        assertEquals(AuthStep.SIGNUP_DETAILS, app.auth.step)
        app.auth.submitDetails()
        val details = server.body("signup/details")
        assertTrue("com o aparelho, o servidor cria a conta aqui", details.contains("\"device\":{"))
        assertFalse(details.contains("phone"))
        assertEquals(SessionState.SignedIn, app.state)
    }

    @Test
    fun signupInThreeSteps() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/options" to listOf(options),
            "signup" to listOf(
                422 to """{"message":"Já existe uma conta com este e-mail.","code":"exists","errors":{"email":["Já existe uma conta com este e-mail."]}}""",
                200 to """{"signup":"cad-1","email":"ana@empresa.com","identity":false}""",
            ),
            "signup/details" to listOf(200 to """{"message":"Código enviado para ana@empresa.com.","masked":"ana@empresa.com","ttl":10,"resend_in":45}"""),
            "signup/resend" to listOf(200 to """{"message":"Código enviado para ana@empresa.com.","masked":"ana@empresa.com","ttl":10,"resend_in":60}"""),
            "signup/verify" to listOf(
                422 to """{"message":"Código inválido.","errors":{"code":["Código inválido."]}}""",
                200 to signedIn,
            ),
        ))
        val tokens = MemoryTokens()
        val app = model(backgroundScope, mock = false, transport = server, tokens = tokens)
        app.start()
        app.auth.loadOptions()
        app.auth.startSignup()
        assertEquals(AuthStep.SIGNUP_EMAIL, app.auth.step)

        app.auth.email = "carla@odsign.com.br"
        app.auth.submitSignupEmail()
        assertEquals("Já existe uma conta com este e-mail.", app.auth.existing)
        app.auth.backToLogin(app.auth.email)
        assertEquals(AuthStep.LOGIN, app.auth.step)
        assertEquals("carla@odsign.com.br", app.auth.email)

        app.auth.startSignup()
        app.auth.email = "ana@empresa.com"
        app.auth.submitSignupEmail()
        assertFalse(server.body("signup").contains("identity"))
        assertEquals(AuthStep.SIGNUP_DETAILS, app.auth.step)
        assertFalse(app.auth.withoutPassword)

        app.auth.submitDetails()
        assertEquals("Informe o nome.", app.auth.fieldError("first_name"))
        assertEquals("Crie uma senha.", app.auth.fieldError("password"))
        app.auth.firstName = "Ana"
        app.auth.lastName = "Souza"
        app.auth.password = "12345"
        app.auth.submitDetails()
        assertEquals("A senha precisa ter pelo menos 6 caracteres.", app.auth.fieldError("password"))
        app.auth.password = "123456"
        app.auth.submitDetails()
        val details = server.body("signup/details")
        assertTrue(details.contains("\"signup\":\"cad-1\"") && details.contains("\"first_name\":\"Ana\"") && details.contains("\"password\":\"123456\""))
        assertFalse("empresa em branco não vai", details.contains("company"))
        assertFalse("o cadastro não tem celular", details.contains("phone"))
        assertEquals(AuthStep.SIGNUP_CODE, app.auth.step)
        assertEquals("ana@empresa.com", app.auth.masked)
        assertEquals(45, app.auth.resendIn)

        app.auth.resendSignupCode()
        assertEquals(60, app.auth.resendIn)
        assertEquals(2, app.auth.codeRound)

        app.auth.code = "999999"
        app.auth.verifySignup()
        assertEquals("Código inválido.", app.auth.fieldError("code"))
        app.auth.changeEmail()
        assertEquals(AuthStep.SIGNUP_EMAIL, app.auth.step)
        app.auth.submitSignupEmail()
        assertEquals("os dados já preenchidos ficam", "Ana", app.auth.firstName)
        app.auth.submitDetails()
        app.auth.code = "123456"
        app.auth.verifySignup()
        assertTrue(server.body("signup/verify").contains("\"device\":{"))
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals("ods_token_novo", tokens.token)
    }

    @Test
    fun expiredSignupGoesBackToTheStart() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "signup" to listOf(200 to """{"signup":"cad-1","email":"ana@empresa.com","identity":false}"""),
            "signup/details" to listOf(422 to """{"message":"O cadastro expirou. Comece de novo.","code":"expired","errors":{"signup":["O cadastro expirou. Comece de novo."]}}"""),
        ))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        app.auth.startSignup()
        app.auth.email = "ana@empresa.com"
        app.auth.submitSignupEmail()
        app.auth.firstName = "Ana"
        app.auth.lastName = "Souza"
        app.auth.password = "123456"
        app.auth.submitDetails()
        assertEquals(AuthStep.SIGNUP_EMAIL, app.auth.step)
        assertEquals("O cadastro expirou. Comece de novo.", app.auth.error)
    }

    @Test
    fun passwordResetSignsIn() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/password/code" to listOf(200 to """{"message":"Se houver uma conta, enviamos o código.","ttl":10,"resend_in":60}"""),
            "auth/password/reset" to listOf(
                422 to """{"message":"Código inválido ou expirado.","errors":{"code":["Código inválido ou expirado."]}}""",
                200 to signedIn,
            ),
        ))
        val tokens = MemoryTokens()
        val app = model(backgroundScope, mock = false, transport = server, tokens = tokens)
        app.start()
        app.auth.email = "carla@odsign.com.br"
        app.auth.startPasswordReset()
        assertEquals(AuthStep.FORGOT_EMAIL, app.auth.step)
        app.auth.sendResetCode()
        assertEquals(AuthStep.FORGOT_RESET, app.auth.step)
        assertEquals("{\"email\":\"carla@odsign.com.br\"}", server.body("auth/password/code"))
        assertEquals(60, app.auth.resendIn)

        app.auth.code = "12"
        app.auth.password = "abc"
        app.auth.resetPassword()
        assertEquals("Informe o código de 6 dígitos.", app.auth.fieldError("code"))
        assertEquals("A senha precisa ter pelo menos 6 caracteres.", app.auth.fieldError("password"))

        app.auth.code = "000000"
        app.auth.password = "nova-senha"
        app.auth.resetPassword()
        assertEquals("Código inválido ou expirado.", app.auth.fieldError("code"))
        app.auth.sendResetCode(resend = true)
        assertEquals("reenviar limpa o código", "", app.auth.code)
        assertEquals(AuthStep.FORGOT_RESET, app.auth.step)

        app.auth.code = "123456"
        app.auth.resetPassword()
        assertTrue(server.body("auth/password/reset").contains("\"code\":\"123456\""))
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals("ods_token_novo", tokens.token)
        assertEquals(AuthStep.WELCOME, app.auth.step)
    }

    private val twoFactor = 403 to """{"message":"Atualize o app.","code":"two_factor","challenge":"desafio-1","expires_in":600,"method":"totp"}"""

    @Test
    fun twoFactorWithTheAuthenticatorOrARecoveryCode() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/login" to listOf(twoFactor),
            "auth/two-factor" to listOf(
                422 to """{"message":"Código inválido.","errors":{"code":["Código inválido."]}}""",
                200 to signedIn,
            ),
        ))
        val tokens = MemoryTokens()
        val app = model(backgroundScope, mock = false, transport = server, tokens = tokens)
        app.start()
        app.auth.email = "carla@odsign.com.br"
        app.auth.password = "segredo"
        app.auth.signIn()
        assertEquals(AuthStep.TWO_FACTOR, app.auth.step)
        assertEquals(SessionState.SignedOut, app.state)
        assertEquals(TwoFactorMode.AUTHENTICATOR, app.auth.twoFactorMode)
        assertEquals("a senha não fica guardada", "", app.auth.password)

        app.auth.updateTwoFactorCode("12a3")
        assertEquals("123", app.auth.code)
        app.auth.verifyTwoFactor()
        assertEquals("Informe o código de 6 dígitos.", app.auth.fieldError("code"))
        app.auth.updateTwoFactorCode("000000")
        app.auth.verifyTwoFactor()
        assertEquals("Código inválido.", app.auth.fieldError("code"))
        assertEquals(AuthStep.TWO_FACTOR, app.auth.step)

        app.auth.chooseTwoFactor(TwoFactorMode.RECOVERY)
        assertEquals("trocar de forma limpa o código", "", app.auth.code)
        app.auth.updateTwoFactorCode(" abcd-efgh ")
        app.auth.verifyTwoFactor()
        val body = server.body("auth/two-factor")
        assertTrue(body.contains("\"challenge\":\"desafio-1\"") && body.contains("\"code\":\"abcd-efgh\"") && body.contains("\"platform\":\"android\""))
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals("ods_token_novo", tokens.token)
        assertEquals(AuthStep.WELCOME, app.auth.step)
        assertNull(app.auth.twoFactor)
    }

    @Test
    fun twoFactorByWhatsAppStartsWithTheCodeAlreadySentAndResends() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/login" to listOf(403 to """{"message":"Enviamos um código pelo WhatsApp.","code":"two_factor","challenge":"desafio-2","expires_in":600,"method":"whatsapp","phone":"+55 11 •••••-4321","resend_in":60,"send_error":null}"""),
            "auth/two-factor/whatsapp" to listOf(
                422 to """{"message":"Aguarde 30 s para pedir um novo código.","errors":{"code":["Aguarde 30 s para pedir um novo código."]}}""",
                200 to """{"status":"sent","phone":"+55 11 •••••-4321","resend_in":60}""",
            ),
            "auth/two-factor" to listOf(200 to signedIn),
        ))
        val tokens = MemoryTokens()
        val app = model(backgroundScope, mock = false, transport = server, tokens = tokens)
        app.start()
        app.auth.email = "carla@odsign.com.br"
        app.auth.password = "segredo"
        app.auth.signIn()
        assertEquals(AuthStep.TWO_FACTOR, app.auth.step)
        assertEquals(TwoFactorMode.WHATSAPP, app.auth.twoFactorMode)
        assertEquals("a contagem do Reenviar vem do desafio", 60, app.auth.resendIn)
        assertNull(app.auth.error)

        app.auth.resendTwoFactor()
        assertEquals("Aguarde 30 s para pedir um novo código.", app.auth.fieldError("code"))
        val round = app.auth.codeRound
        app.auth.resendTwoFactor()
        assertTrue(server.body("auth/two-factor/whatsapp").contains("\"challenge\":\"desafio-2\""))
        assertEquals(round + 1, app.auth.codeRound)
        assertNull(app.auth.fieldError("code"))

        app.auth.updateTwoFactorCode("12 34 56")
        app.auth.verifyTwoFactor()
        assertTrue(server.body("auth/two-factor").contains("\"code\":\"123456\""))
        assertEquals(SessionState.SignedIn, app.state)
        assertEquals("ods_token_novo", tokens.token)
    }

    @Test
    fun aWhatsAppCodeThatDidNotGoShowsTheNotice() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/login" to listOf(403 to """{"message":"x","code":"two_factor","challenge":"desafio-3","expires_in":600,"method":"whatsapp","phone":"+55 11 •••••-4321","resend_in":0,"send_error":"O envio pelo WhatsApp não está disponível no momento."}"""),
        ))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        app.auth.email = "carla@odsign.com.br"
        app.auth.password = "segredo"
        app.auth.signIn()
        assertEquals(AuthStep.TWO_FACTOR, app.auth.step)
        assertEquals("O envio pelo WhatsApp não está disponível no momento.", app.auth.error)
        app.auth.chooseTwoFactor(TwoFactorMode.RECOVERY)
        assertNull("trocar de forma limpa o aviso", app.auth.error)
    }

    @Test
    fun expiredChallengeGoesBackToTheLogin() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/login" to listOf(twoFactor),
            "auth/two-factor" to listOf(403 to """{"message":"O tempo para digitar o código acabou. Entre de novo.","code":"refused"}"""),
        ))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        app.auth.email = "carla@odsign.com.br"
        app.auth.password = "segredo"
        app.auth.signIn()
        app.auth.updateTwoFactorCode("123456")
        app.auth.verifyTwoFactor()
        assertEquals(AuthStep.LOGIN, app.auth.step)
        assertEquals("O tempo para digitar o código acabou. Entre de novo.", app.auth.error)
        assertEquals("o e-mail fica", "carla@odsign.com.br", app.auth.email)
        assertNull(app.auth.twoFactor)
    }

    @Test
    fun googleAndNewPasswordAlsoAskForTheCode() = runTest(UnconfinedTestDispatcher()) {
        val server = AuthServer(mapOf(
            "auth/options" to listOf(options),
            "auth/google" to listOf(
                200 to """{"status":"confirm","email":"carla@odsign.com.br","message":"Digite a senha."}""",
                twoFactor,
            ),
            "auth/password/reset" to listOf(twoFactor),
        ))
        val app = model(backgroundScope, mock = false, transport = server)
        app.start()
        app.auth.loadOptions()
        app.auth.continueWithGoogle(FakeGoogle(GoogleSignInResult.Token("id-token")))
        app.auth.confirmPassword = "certa"
        app.auth.confirmGoogle()
        assertNull("a confirmação fecha", app.auth.confirm)
        assertEquals(AuthStep.TWO_FACTOR, app.auth.step)
        assertTrue(app.auth.back())
        assertEquals(AuthStep.LOGIN, app.auth.step)

        app.auth.email = "carla@odsign.com.br"
        app.auth.startPasswordReset()
        app.auth.code = "123456"
        app.auth.password = "nova-senha"
        // Direto na senha nova (o envio do código por e-mail está em passwordResetSignsIn).
        app.auth.resetPassword()
        assertEquals(AuthStep.TWO_FACTOR, app.auth.step)
    }

    @Test
    fun backWalksTheStepsAndSignOutReturnsToTheWelcome() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.auth.openSheet(AuthSheet.START)
        app.auth.startSignup()
        assertNull("trocar de tela fecha a folha", app.auth.sheet)
        assertTrue(app.auth.back())
        assertEquals(AuthStep.WELCOME, app.auth.step)
        assertFalse("nas boas-vindas, o voltar fecha o app", app.auth.back())
        app.auth.backToLogin()
        app.auth.startPasswordReset()
        assertTrue(app.auth.back())
        assertEquals(AuthStep.LOGIN, app.auth.step)
        assertTrue(app.auth.back())
        assertEquals(AuthStep.WELCOME, app.auth.step)
        app.auth.email = "carla@odsign.com.br"
        app.auth.startPasswordReset()
        app.auth.password = "rascunho"
        app.signOut()
        assertEquals(SessionState.SignedOut, app.state)
        assertEquals(AuthStep.WELCOME, app.auth.step)
        assertEquals("", app.auth.password)
        assertEquals("o e-mail fica para a próxima entrada", "carla@odsign.com.br", app.auth.email)
    }

    @Test
    fun revokedTokenGoesBackToTheLogin() = runTest(UnconfinedTestDispatcher()) {
        val platform = FakePlatform()
        val tokens = MemoryTokens("revogado")
        val app = model(backgroundScope, mock = false, transport = { HttpResponse(401, "{}".toByteArray()) }, tokens = tokens, platform = platform)
        app.start()
        assertEquals(SessionState.SignedOut, app.state)
        assertNull(tokens.token)
        assertEquals(1, platform.cleared)
    }

    @Test
    fun suspendedAccountKeepsTheDeviceConnected() = runTest(UnconfinedTestDispatcher()) {
        val tokens = MemoryTokens("ativo")
        val app = model(backgroundScope, mock = false, transport = { HttpResponse(403, """{"message":"Acesso suspenso.","code":"inactive"}""".toByteArray()) }, tokens = tokens)
        app.start()
        assertEquals(SessionState.Inactive("Acesso suspenso."), app.state)
        assertEquals("ativo", tokens.token)
    }

    /** Abaixo da versão mínima, com ou sem conta no aparelho: a tela é a de atualizar, e a sessão continua guardada. */
    @Test
    fun appBelowTheMinimumVersionKeepsTheSession() = runTest(UnconfinedTestDispatcher()) {
        val refused = HttpResponse(403, """{"message":"Atualize o app no Google Play.","code":"inactive","update":true}""".toByteArray())
        for (stored in listOf("ativo", null)) {
            var outdated = true
            val mock = MockTransport()
            val tokens = MemoryTokens(stored)
            val app = model(backgroundScope, mock = false, transport = { if (outdated) refused else mock.send(it) }, tokens = tokens)
            app.start()
            if (stored == null) app.auth.loadOptions()
            assertEquals(SessionState.UpdateRequired("Atualize o app no Google Play."), app.state)
            assertNull("a tela já diz o que fazer", app.toast)
            app.retryInactive()
            assertEquals(SessionState.UpdateRequired("Atualize o app no Google Play."), app.state)
            assertEquals(stored, tokens.token)
            outdated = false
            app.retryInactive()
            assertEquals(if (stored == null) SessionState.SignedOut else SessionState.SignedIn, app.state)
        }
    }

    @Test
    fun lockAfterThirtySecondsAway() = runTest(UnconfinedTestDispatcher()) {
        var now = 1_000_000L
        val prefs = MemoryPreferences().apply { set(AppModel.LOCK_KEY, true) }
        val app = model(backgroundScope, mock = false, transport = { HttpResponse(200, JsonCoding.json.encodeToString(br.com.odsign.core.models.DataEnvelope.serializer(br.com.odsign.core.models.Me.serializer()), br.com.odsign.core.models.DataEnvelope(SampleData.me)).toByteArray()) }, tokens = MemoryTokens("t"), prefs = prefs, clock = { now })
        app.start()
        assertTrue("abre bloqueado com o bloqueio ligado", app.isLocked)
        app.unlocked()
        app.onBackground()
        now += 10_000
        app.onForeground()
        assertFalse(app.isLocked)
        app.onBackground()
        now += 31_000
        app.onForeground()
        assertTrue(app.isLocked)
    }

    @Test
    fun personWhoCannotSendGetsTheMessage() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        app.me = SampleData.me.copy(user = SampleData.me.user.copy(canSend = false))
        app.startNewEnvelope()
        assertNull(app.newEnvelope)
        assertTrue(app.toast!!.message.contains("administrador"))
    }

    @Test
    fun deletedNotificationsLeaveTheListAtOnce() = runTest(UnconfinedTestDispatcher()) {
        val app = model(backgroundScope)
        app.start()
        val notifications = NotificationsModel()
        notifications.load(app)
        assertEquals(listOf(6, 5, 4, 3, 2, 1), notifications.items.map { it.id })
        notifications.apply(NotificationAction.DELETE, listOf(6), app)
        assertFalse(notifications.items.any { it.id == 6 })
        assertEquals(2, app.summary.unread)
        // Excluir lidas: saem só as lidas, aqui e no servidor.
        notifications.apply(NotificationAction.DELETE, null, app)
        assertEquals(listOf(5, 4), notifications.items.map { it.id })
        notifications.load(app)
        assertEquals(listOf(5, 4), notifications.items.map { it.id })
    }
}

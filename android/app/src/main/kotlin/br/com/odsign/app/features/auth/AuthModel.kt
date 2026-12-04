package br.com.odsign.app.features.auth

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import br.com.odsign.app.AppModel
import br.com.odsign.app.GoogleSignIn
import br.com.odsign.app.GoogleSignInResult
import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.auth.TwoFactorFlow
import br.com.odsign.core.auth.TwoFactorMode
import br.com.odsign.core.domain.EmailAddress
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.models.AuthOptions
import br.com.odsign.core.models.AuthResult
import br.com.odsign.core.models.CodeSent
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.SessionResponse
import kotlinx.coroutines.CancellationException

/**
 * Telas da entrada: boas-vindas, login, senha nova (e-mail e código), as três etapas do cadastro, como no site, e o
 * código da verificação em duas etapas (depois do login, do Google ou da senha nova).
 */
enum class AuthStep { WELCOME, LOGIN, FORGOT_EMAIL, FORGOT_RESET, SIGNUP_EMAIL, SIGNUP_DETAILS, SIGNUP_CODE, TWO_FACTOR }

/** Folha das boas-vindas: "Primeiros passos" (cadastro) ou "Já tenho uma conta" (entrar). */
enum class AuthSheet { START, SIGN_IN }

/** O que está carregando (o botão mostra o indicador e os outros esperam). */
enum class AuthBusy { SUBMIT, GOOGLE, RESEND, CONFIRM }

/** O e-mail do Google já tem conta: falta a senha dela para ligar o Google (a mesma chamada, com `password`). */
data class GoogleConfirm(val email: String, val message: String, val idToken: String)

/**
 * Estado do login, do cadastro e da senha nova nas telas do app (docs/modulos/app-login.md), sem nada do Android: os
 * testes rodam na JVM com um servidor falso e um Google falso. A entrada bem-sucedida chama [onSignedIn].
 */
class AuthModel(
    private val api: ApiClient,
    private val device: () -> DeviceUpdate,
    private val onSignedIn: suspend (SessionResponse) -> Unit,
) {
    var step by mutableStateOf(AuthStep.WELCOME)
        private set

    /** Folha aberta sobre as boas-vindas (some ao trocar de tela). */
    var sheet by mutableStateOf<AuthSheet?>(null)
        private set

    /** Opções da tela de login; nulas quando não carregaram (o login por e-mail e senha continua). */
    var options by mutableStateOf<AuthOptions?>(null)
        private set

    var email by mutableStateOf("")
    var password by mutableStateOf("")
    var code by mutableStateOf("")
    var marketing by mutableStateOf(false)
    var firstName by mutableStateOf("")
    var lastName by mutableStateOf("")
    var company by mutableStateOf("")
    var phone by mutableStateOf("")

    var busy by mutableStateOf<AuthBusy?>(null)
        private set

    /** Aviso geral (recusa da conta, sem rede, cadastro expirado). */
    var error by mutableStateOf<String?>(null)

    /** Erros por campo (`email`, `password`, `code`, `first_name`, `last_name`, `company`, `phone`). */
    var fieldErrors by mutableStateOf<Map<String, String>>(emptyMap())
        private set

    /** Cadastro com um e-mail que já tem conta: o texto, com a ação Entrar. */
    var existing by mutableStateOf<String?>(null)
        private set

    var confirm by mutableStateOf<GoogleConfirm?>(null)
        private set
    var confirmPassword by mutableStateOf("")
    var confirmError by mutableStateOf<String?>(null)
        private set

    /** Confirmação do Google para o cadastro (o e-mail fica travado e a conta nasce ligada ao Google). */
    var identity by mutableStateOf<String?>(null)
        private set

    /** O servidor aceitou o Google no cadastro: a etapa 2 não pede senha. */
    var withoutPassword by mutableStateOf(false)
        private set

    /** Celular mascarado do SMS do cadastro, ex.: (11) 9••••-1234. */
    var masked by mutableStateOf<String?>(null)
        private set

    /** Validade do código (minutos) e espera para reenviar (segundos); [codeRound] muda a cada envio. */
    var ttl by mutableIntStateOf(10)
        private set
    var resendIn by mutableIntStateOf(0)
        private set
    var codeRound by mutableIntStateOf(0)
        private set

    private var signup: String? = null

    /** Verificação em duas etapas: o desafio do login e a forma da vez (app autenticador, SMS ou recuperação). */
    var twoFactor by mutableStateOf<TwoFactorFlow?>(null)
        private set
    var twoFactorMode by mutableStateOf(TwoFactorMode.AUTHENTICATOR)
        private set

    /** O SMS da verificação saiu (a frase muda de "Vamos enviar" para "Enviamos"). */
    var twoFactorSent by mutableStateOf(false)
        private set

    val passwordMin: Int get() = options?.passwordMin ?: DEFAULT_PASSWORD_MIN
    val googleAvailable: Boolean get() = options?.google != null
    val signupAvailable: Boolean get() = options?.signup == true
    val passwordResetAvailable: Boolean get() = options?.passwordReset != false
    val termsUrl: String get() = options?.termsUrl ?: TERMS_URL
    val privacyUrl: String get() = options?.privacyUrl ?: PRIVACY_URL

    /** Os links do aceite como vieram do servidor (a folha esconde a frase sem os dois). */
    val termsLink: String? get() = options?.termsUrl
    val privacyLink: String? get() = options?.privacyUrl

    fun fieldError(field: String): String? = fieldErrors[field]

    /** A pessoa mexeu no campo: o erro dele some. */
    fun edited(field: String) {
        if (field in fieldErrors) fieldErrors = fieldErrors - field
        if (field == "email") existing = null
    }

    fun openSheet(kind: AuthSheet) {
        error = null
        sheet = kind
    }

    fun dismissSheet() {
        sheet = null
    }

    /** Ao abrir o login: o que mostrar (Google, Criar conta). Falha não impede o e-mail e a senha. */
    suspend fun loadOptions() {
        options = try {
            api.authOptions(AppModel.PLATFORM)
        } catch (error: CancellationException) {
            throw error
        } catch (_: Exception) {
            null
        }
    }

    // Login

    suspend fun signIn() {
        val address = email.trim()
        val problems = buildMap {
            emailProblem(address)?.let { put("email", it) }
            if (password.isEmpty()) put("password", "Informe a senha.")
        }
        if (problems.isNotEmpty()) {
            fieldErrors = problems
            return
        }
        perform(AuthBusy.SUBMIT) { handle(api.login(address, password, device())) }
    }

    /** Continuar com o Google: o Credential Manager devolve o ID token; fechar a janela não é erro. */
    suspend fun continueWithGoogle(google: GoogleSignIn) {
        val clientId = options?.google?.clientId ?: return
        perform(AuthBusy.GOOGLE) {
            when (val result = google.idToken(clientId)) {
                is GoogleSignInResult.Token -> handle(api.google(result.idToken, null, device()), result.idToken)
                GoogleSignInResult.Cancelled -> Unit
                is GoogleSignInResult.Failed -> error = result.message
            }
        }
    }

    /** Senha da conta que já existe, para ligar o Google a ela. */
    suspend fun confirmGoogle() {
        val pending = confirm ?: return
        if (busy != null) return
        if (confirmPassword.isEmpty()) {
            confirmError = "Informe a senha."
            return
        }
        busy = AuthBusy.CONFIRM
        confirmError = null
        try {
            handle(api.google(pending.idToken, confirmPassword, device()), pending.idToken)
        } catch (error: CancellationException) {
            throw error
        } catch (error: ApiError.Validation) {
            confirmError = error.errors["password"]?.firstOrNull() ?: error.message
        } catch (error: ApiError) {
            confirm = null
            this.error = error.message
        } catch (_: Exception) {
            confirmError = GENERIC
        } finally {
            busy = null
        }
    }

    fun dismissConfirm() {
        confirm = null
        confirmPassword = ""
        confirmError = null
    }

    // Senha nova

    fun startPasswordReset() {
        password = ""
        code = ""
        go(AuthStep.FORGOT_EMAIL)
    }

    suspend fun sendResetCode(resend: Boolean = false) {
        val address = email.trim()
        emailProblem(address)?.let {
            if (resend) go(AuthStep.FORGOT_EMAIL)
            fieldErrors = mapOf("email" to it)
            return
        }
        perform(if (resend) AuthBusy.RESEND else AuthBusy.SUBMIT) {
            val sent = api.passwordCode(address)
            codeSent(sent)
            if (step != AuthStep.FORGOT_RESET) go(AuthStep.FORGOT_RESET)
        }
    }

    suspend fun resetPassword() {
        val problems = buildMap {
            codeProblem()?.let { put("code", it) }
            passwordProblem()?.let { put("password", it) }
        }
        if (problems.isNotEmpty()) {
            fieldErrors = problems
            return
        }
        perform(AuthBusy.SUBMIT) { handle(api.passwordReset(email.trim(), code, password, device())) }
    }

    // Cadastro

    fun startSignup() {
        identity = null
        withoutPassword = false
        signup = null
        password = ""
        code = ""
        go(AuthStep.SIGNUP_EMAIL)
    }

    suspend fun submitSignupEmail() {
        val address = email.trim()
        emailProblem(address)?.let {
            fieldErrors = mapOf("email" to it)
            return
        }
        perform(AuthBusy.SUBMIT) { startSignupCall(address) }
    }

    /** Etapa 1 no servidor: o e-mail (e o Google, com `identity`) abre o cadastro; e-mail com conta mostra o aviso. */
    private suspend fun startSignupCall(address: String) {
        try {
            val started = api.signup(address, marketing, identity)
            signup = started.signup
            email = started.email
            withoutPassword = started.identity
            go(AuthStep.SIGNUP_DETAILS)
        } catch (error: ApiError.Validation) {
            if (error.code != "exists") throw error
            existing = error.errors["email"]?.firstOrNull() ?: error.text
        }
    }

    suspend fun submitDetails() {
        val problems = buildMap {
            if (firstName.isBlank()) put("first_name", "Informe o nome.")
            if (lastName.isBlank()) put("last_name", "Informe o sobrenome.")
            when {
                phone.isBlank() -> put("phone", "Informe o celular com DDD.")
                PhoneNumber.normalize(phone) == null -> put("phone", "Informe um celular válido, com DDD.")
            }
            if (!withoutPassword) passwordProblem()?.let { put("password", it) }
        }
        if (problems.isNotEmpty()) {
            fieldErrors = problems
            return
        }
        perform(AuthBusy.SUBMIT) {
            signupCall { token ->
                val sent = api.signupDetails(
                    token, firstName.trim(), lastName.trim(), company.trim().ifEmpty { null },
                    PhoneNumber.normalize(phone)?.let { "+$it" } ?: phone.trim(),
                    if (withoutPassword) null else password,
                )
                codeSent(sent)
                masked = sent.masked
                go(AuthStep.SIGNUP_CODE)
            }
        }
    }

    suspend fun resendSignupCode() {
        perform(AuthBusy.RESEND) {
            signupCall { token ->
                val sent = api.signupResend(token)
                codeSent(sent)
                sent.masked?.let { masked = it }
            }
        }
    }

    suspend fun verifySignup() {
        codeProblem()?.let {
            fieldErrors = mapOf("code" to it)
            return
        }
        perform(AuthBusy.SUBMIT) { signupCall { token -> handle(api.signupVerify(token, code, device())) } }
    }

    // Verificação em duas etapas

    /** "Tentar de outra forma": troca a forma do código; entrar no SMS pede o envio. */
    suspend fun chooseTwoFactor(mode: TwoFactorMode) {
        val flow = twoFactor ?: return
        if (mode !in flow.modes || busy != null) return
        twoFactorMode = mode
        twoFactorSent = false
        code = ""
        error = null
        fieldErrors = emptyMap()
        if (flow.needsSending(mode)) perform(AuthBusy.RESEND) { twoFactorCall { sendTwoFactorSms(flow) } }
    }

    /** Reenviar o código por SMS (depois da espera do servidor). */
    suspend fun resendTwoFactorSms() {
        val flow = twoFactor ?: return
        perform(AuthBusy.RESEND) { twoFactorCall { sendTwoFactorSms(flow) } }
    }

    /** O campo do código: só dígitos no app e no SMS; o de recuperação como foi digitado. */
    fun updateTwoFactorCode(text: String) {
        code = twoFactor?.normalize(twoFactorMode, text) ?: text
        edited("code")
    }

    suspend fun verifyTwoFactor() {
        val flow = twoFactor ?: return
        flow.problem(twoFactorMode, code)?.let {
            fieldErrors = mapOf("code" to it)
            return
        }
        perform(AuthBusy.SUBMIT) { twoFactorCall { handle(api.twoFactor(flow.challenge.challenge, flow.payload(code), device())) } }
    }

    private suspend fun sendTwoFactorSms(flow: TwoFactorFlow) {
        val sent = api.twoFactorSms(flow.challenge.challenge)
        resendIn = sent.resendIn
        codeRound += 1
        twoFactorSent = true
    }

    /** Desafio vencido ou já usado (403 com `code: refused`) ou recusa da conta: volta ao login com o aviso. */
    private suspend fun twoFactorCall(block: suspend () -> Unit) {
        try {
            block()
        } catch (error: ApiError.Forbidden) {
            backToLogin()
            this.error = error.message
        }
    }

    /** O login pediu o código: abre a tela na forma inicial e, no SMS, já pede o envio. */
    private suspend fun startTwoFactor(flow: TwoFactorFlow) {
        dismissConfirm()
        password = ""
        code = ""
        twoFactor = flow
        twoFactorMode = flow.initialMode
        twoFactorSent = false
        resendIn = 0
        go(AuthStep.TWO_FACTOR)
        if (!flow.needsSending(flow.initialMode)) return
        // O envio falhou: o aviso fica na tela do código, com o Reenviar já liberado.
        try {
            twoFactorCall { sendTwoFactorSms(flow) }
        } catch (error: CancellationException) {
            throw error
        } catch (error: ApiError.Validation) {
            fieldErrors = mapOf("code" to error.message)
        } catch (error: ApiError) {
            this.error = error.message
        } catch (_: Exception) {
            this.error = GENERIC
        }
    }

    // Navegação

    /** Voltar do Android e do botão redondo: a etapa anterior; falso nas boas-vindas (o app fecha). */
    fun back(): Boolean {
        when (step) {
            AuthStep.WELCOME -> return false
            AuthStep.LOGIN, AuthStep.SIGNUP_EMAIL -> backToWelcome()
            AuthStep.FORGOT_EMAIL -> backToLogin()
            AuthStep.FORGOT_RESET -> go(AuthStep.FORGOT_EMAIL)
            AuthStep.SIGNUP_DETAILS -> go(AuthStep.SIGNUP_EMAIL)
            AuthStep.SIGNUP_CODE -> go(AuthStep.SIGNUP_DETAILS)
            AuthStep.TWO_FACTOR -> backToLogin()
        }
        return true
    }

    /** "Alterar celular" na etapa do código. */
    fun changePhone() = go(AuthStep.SIGNUP_DETAILS)

    /** Para o login (com o e-mail já preenchido, no "Entrar com ele" do e-mail já cadastrado). */
    fun backToLogin(email: String? = null) {
        email?.let { this.email = it }
        clearFlow()
        go(AuthStep.LOGIN)
    }

    /** De volta às boas-vindas (o X das telas de e-mail e do login). */
    fun backToWelcome() {
        clearFlow()
        go(AuthStep.WELCOME)
    }

    /** Saiu da conta: volta às boas-vindas, sem senhas nem códigos guardados (o e-mail fica). */
    fun reset() {
        dismissConfirm()
        backToWelcome()
        marketing = false
        error = null
    }

    // Interno

    private fun clearFlow() {
        identity = null
        withoutPassword = false
        signup = null
        masked = null
        twoFactor = null
        twoFactorSent = false
        password = ""
        code = ""
    }

    private fun go(next: AuthStep) {
        step = next
        sheet = null
        error = null
        existing = null
        fieldErrors = emptyMap()
    }

    private fun codeSent(sent: CodeSent) {
        ttl = sent.ttl
        resendIn = sent.resendIn
        codeRound += 1
        code = ""
    }

    private suspend fun handle(result: AuthResult, idToken: String? = null) {
        when (result) {
            is AuthResult.SignedIn -> {
                dismissConfirm()
                onSignedIn(result.session)
                backToWelcome()
                marketing = false
                firstName = ""
                lastName = ""
                company = ""
                phone = ""
            }
            is AuthResult.Confirm -> {
                confirm = GoogleConfirm(
                    result.email,
                    result.message ?: "Você já tem uma conta no ODSign com ${result.email}. Digite a senha dela para ligar a sua conta Google.",
                    requireNotNull(idToken),
                )
                confirmPassword = ""
                confirmError = null
                sheet = null
            }
            is AuthResult.Signup -> {
                // Sem conta com o e-mail do Google: o cadastro começa sozinho com o `identity` (e o aceite das
                // novidades marcado na folha) e abre na etapa 2, sem senha; se algo falhar, fica na etapa 1.
                identity = result.identity
                email = result.email
                firstName = result.firstName.orEmpty()
                lastName = result.lastName.orEmpty()
                withoutPassword = false
                signup = null
                go(AuthStep.SIGNUP_EMAIL)
                startSignupCall(result.email)
            }
            is AuthResult.TwoFactor -> startTwoFactor(TwoFactorFlow(result.challenge))
        }
    }

    /** Chamadas das etapas 2 e 3: cadastro vencido volta ao início; Google vencido volta à etapa 2 pedindo a senha. */
    private suspend fun signupCall(block: suspend (String) -> Unit) {
        val token = signup ?: return expired(null)
        try {
            block(token)
        } catch (error: ApiError.Validation) {
            when (error.code) {
                "expired" -> expired(error.errors.values.firstOrNull()?.firstOrNull() ?: error.text)
                "identity_expired" -> {
                    identity = null
                    withoutPassword = false
                    go(AuthStep.SIGNUP_DETAILS)
                    fieldErrors = mapOf("password" to (error.errors["password"]?.firstOrNull() ?: error.text))
                }
                else -> throw error
            }
        }
    }

    private fun expired(message: String?) {
        signup = null
        identity = null
        withoutPassword = false
        masked = null
        code = ""
        go(AuthStep.SIGNUP_EMAIL)
        error = message ?: "O cadastro expirou. Comece de novo."
    }

    private suspend fun perform(kind: AuthBusy, block: suspend () -> Unit) {
        if (busy != null) return
        busy = kind
        error = null
        try {
            block()
        } catch (error: CancellationException) {
            throw error
        } catch (error: ApiError.Validation) {
            val fields = error.errors.mapNotNull { (field, texts) -> texts.firstOrNull()?.let { field to it } }.toMap()
            if (fields.isEmpty() || fields.keys.none { it in FIELDS }) this.error = error.message else fieldErrors = fields
        } catch (error: ApiError) {
            this.error = error.message
        } catch (_: Exception) {
            this.error = GENERIC
        } finally {
            busy = null
        }
    }

    private fun emailProblem(address: String): String? = when {
        address.isEmpty() -> "Informe o seu e-mail."
        !EmailAddress.isValid(address) -> "Informe um e-mail válido."
        else -> null
    }

    private fun passwordProblem(): String? = when {
        password.isEmpty() -> "Crie uma senha."
        password.length < passwordMin -> "A senha precisa ter pelo menos $passwordMin caracteres."
        else -> null
    }

    private fun codeProblem(): String? = if (code.length == 6 && code.all { it.isDigit() }) null else "Informe o código de 6 dígitos."

    companion object {
        const val DEFAULT_PASSWORD_MIN = 6
        const val TERMS_URL = "https://odsign.com.br/termos-de-uso"
        const val PRIVACY_URL = "https://odsign.com.br/privacidade"
        private const val GENERIC = "Não foi possível falar com o ODSign. Confira a conexão e tente de novo."
        private val FIELDS = setOf("email", "password", "code", "first_name", "last_name", "company", "phone")
    }
}

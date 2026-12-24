package br.com.odsign.core.api

import br.com.odsign.core.auth.AppLogin
import br.com.odsign.core.domain.ContactSuggestions
import br.com.odsign.core.domain.EnvelopeFile
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.models.AiReading
import br.com.odsign.core.models.AuditEvent
import br.com.odsign.core.models.AuthOptions
import br.com.odsign.core.models.AuthResponse
import br.com.odsign.core.models.AuthResult
import br.com.odsign.core.models.CodeSent
import br.com.odsign.core.models.Contact
import br.com.odsign.core.models.ContactBody
import br.com.odsign.core.models.ContactInput
import br.com.odsign.core.models.Folder
import br.com.odsign.core.models.MessageData
import br.com.odsign.core.models.Profile
import br.com.odsign.core.models.Report
import br.com.odsign.core.models.TemplateDetail
import br.com.odsign.core.models.TemplateRecipient
import br.com.odsign.core.models.TemplateRow
import br.com.odsign.core.models.DataEnvelope
import br.com.odsign.core.models.DeviceState
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.EnvelopeDraft
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.HomeData
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.MessageResponse
import br.com.odsign.core.models.NotificationAction
import br.com.odsign.core.models.NotificationFilter
import br.com.odsign.core.models.NotificationPage
import br.com.odsign.core.models.NotificationSummary
import br.com.odsign.core.models.NotificationUpdate
import br.com.odsign.core.models.Page
import br.com.odsign.core.models.PhoneCodeSent
import br.com.odsign.core.models.RecentRecipient
import br.com.odsign.core.models.SignupDetailsResponse
import br.com.odsign.core.models.SignupProgress
import br.com.odsign.core.models.SignupStarted
import br.com.odsign.core.models.TwoFactorChallenge
import br.com.odsign.core.models.TwoFactorCodeSent
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.serialization.KSerializer
import kotlinx.serialization.Serializable
import kotlinx.serialization.builtins.ListSerializer
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.jsonArray
import kotlinx.serialization.json.jsonPrimitive
import kotlinx.serialization.serializer
import java.net.URLDecoder
import java.net.URLEncoder

/**
 * Cliente da API do app (`/api/app/` no servidor, docs/modulos/app-ios.md e app-android.md). Cada chamada lê o token
 * do aparelho na hora; sem token, as rotas protegidas respondem 401 e o app volta ao login.
 */
class ApiClient(
    val baseUrl: String,
    private val transport: HttpTransport = UrlConnectionTransport(),
    private val userAgent: String = "ODSign-Android",
    /** Sessão do Firebase (Fase 3); sem ela, o app usa só o token do aparelho, como as versões anteriores. */
    private val firebase: FirebaseSessionStore? = null,
    private val clock: () -> Long = System::currentTimeMillis,
    private val token: () -> String?,
) {
    private val json: Json = JsonCoding.json

    /** Uma renovação por vez (várias chamadas ao mesmo tempo esperam a mesma). */
    private val refreshLock = Mutex()

    // Login, cadastro e senha (sem token; docs/modulos/app-login.md)

    /** O que a tela de login mostra: cadastro, Google (com o client_id do cliente Web), termos e o mínimo da senha. */
    suspend fun authOptions(platform: String): AuthOptions =
        send("GET", "auth/options", query = listOf("platform" to platform), serializer = dataOf(AuthOptions.serializer())).data

    /** E-mail e senha. Senha errada: 422 com `errors.email`. */
    suspend fun login(email: String, password: String, device: DeviceUpdate): AuthResult =
        auth("auth/login", LoginBody(email, password, device), LoginBody.serializer())

    /** Código para entrar com o número de telefone, pelo WhatsApp (o padrão) ou por SMS. A resposta é a mesma com e sem conta. */
    suspend fun phoneCode(phone: String, channel: String? = null): PhoneCodeSent =
        sendJson("POST", "auth/phone/code", PhoneBody(phone, channel), PhoneBody.serializer(), PhoneCodeSent.serializer())

    /** Entra com o código recebido no telefone. Código errado ou vencido: 422 com `errors.code`. */
    suspend fun phoneVerify(phone: String, code: String, device: DeviceUpdate): AuthResult =
        auth("auth/phone/verify", PhoneVerifyBody(phone, code, device), PhoneVerifyBody.serializer())

    /** ID token do Google (Credential Manager); com `password`, confirma o vínculo a uma conta que já existe. */
    suspend fun google(idToken: String, password: String?, device: DeviceUpdate): AuthResult =
        auth("auth/google", GoogleBody(idToken, password, device), GoogleBody.serializer())

    /** Código de 6 dígitos por e-mail para criar uma senha nova (responde igual exista ou não a conta). */
    suspend fun passwordCode(email: String): CodeSent =
        sendJson("POST", "auth/password/code", EmailBody(email), EmailBody.serializer(), CodeSent.serializer())

    /** Senha nova com o código: a pessoa já entra. */
    suspend fun passwordReset(email: String, code: String, password: String, device: DeviceUpdate): AuthResult =
        auth("auth/password/reset", ResetBody(email, code, password, device), ResetBody.serializer())

    /** Cadastro, etapa 1: e-mail (e o `identity` do Google, quando veio dele). E-mail já cadastrado: 422 com `code: exists`. */
    suspend fun signup(email: String, identity: String? = null): SignupStarted =
        sendJson("POST", "signup", SignupBody(email, identity), SignupBody.serializer(), SignupStarted.serializer())

    /**
     * Cadastro, etapa 2: os dados. O código vai para o e-mail; pelo Google, a conta já nasce e a pessoa entra (o servidor
     * só responde assim a quem manda o [device] aqui).
     */
    suspend fun signupDetails(signup: String, firstName: String, lastName: String, company: String?, password: String?, device: DeviceUpdate): SignupProgress {
        val body = DetailsBody(signup, firstName, lastName, company, password, device)
        val response = sendJson("POST", "signup/details", body, DetailsBody.serializer(), SignupDetailsResponse.serializer())
        return try {
            response.progress()
        } catch (error: IllegalArgumentException) {
            throw ApiError.Decoding(error.toString())
        }
    }

    suspend fun signupResend(signup: String): CodeSent =
        sendJson("POST", "signup/resend", SignupTokenBody(signup), SignupTokenBody.serializer(), CodeSent.serializer())

    /** Cadastro, etapa 3: o código do e-mail cria a conta e a pessoa entra. */
    suspend fun signupVerify(signup: String, code: String, device: DeviceUpdate): AuthResult =
        auth("signup/verify", VerifyBody(signup, code, device), VerifyBody.serializer())

    /**
     * Verificação em duas etapas: o código (app autenticador, WhatsApp ou recuperação) com o `challenge` do login. Código
     * errado: 422 com `errors.code`; desafio vencido ou já usado: 403 com `code: refused` (volte ao login).
     */
    suspend fun twoFactor(challenge: String, code: String, device: DeviceUpdate): AuthResult =
        auth("auth/two-factor", TwoFactorBody(challenge, code, device), TwoFactorBody.serializer())

    /** Reenvia (depois do `resend_in`) o código da verificação em duas etapas pelo WhatsApp; o primeiro sai com o desafio. */
    suspend fun twoFactorWhatsApp(challenge: String): TwoFactorCodeSent =
        sendJson("POST", "auth/two-factor/whatsapp", ChallengeBody(challenge), ChallengeBody.serializer(), TwoFactorCodeSent.serializer())

    // Sessão e conta

    suspend fun logout() {
        try {
            raw("DELETE", "sessions/current")
        } finally {
            firebase?.saveFirebase(null)
        }
    }

    /** A sessão deste aparelho agora, para encerrar no servidor depois de sair ([end]). */
    fun currentSession(): EndedSession? = token()?.let { EndedSession(it, firebase?.loadFirebase()) }

    /** Encerra no servidor uma sessão que já saiu deste aparelho; falso quando vale tentar de novo depois. */
    suspend fun end(session: EndedSession): Boolean {
        val client = ApiClient(baseUrl, transport, userAgent, firebase?.let { MemoryFirebaseSessionStore(session.firebase) }, clock) { session.token }
        return try {
            client.logout()
            true
        } catch (error: ApiError) {
            // Só a resposta de que ela não existe mais encerra o assunto. Sem rede, com o servidor fora ou com a conta parada, a
            // sessão continua aberta lá.
            error is ApiError.Unauthorized || error is ApiError.NotFound
        }
    }

    /**
     * Conta e permissões. Com a sessão do Firebase disponível para a pessoa (`firebase_session: available`), liga a sessão
     * do aparelho já conectado, sem pedir a senha; com `off`, esquece a sessão guardada.
     */
    suspend fun me(): Me {
        val me = send("GET", "me", serializer = dataOf(Me.serializer())).data
        val store = firebase ?: return me
        when (me.firebaseSession) {
            "available" -> if (store.loadFirebase() == null) {
                runCatching { raw("POST", "auth/firebase/session") }
            }
            "off" -> if (store.loadFirebase() != null) store.saveFirebase(null)
        }
        return me
    }

    suspend fun home(): HomeData = send("GET", "home", serializer = dataOf(HomeData.serializer())).data

    suspend fun updateDevice(update: DeviceUpdate): DeviceState =
        sendJson("PUT", "device", update, DeviceUpdate.serializer(), dataOf(DeviceState.serializer())).data

    suspend fun recentRecipients(): List<RecentRecipient> =
        send("GET", "recipients", serializer = dataOf(ListSerializer(RecentRecipient.serializer()))).data

    suspend fun requestAccountDeletion(reason: String?): String =
        sendJson("POST", "account-deletion", ReasonBody(reason), ReasonBody.serializer(), MessageResponse.serializer()).message

    // Envelopes

    suspend fun envelopes(filter: EnvelopeFilter, search: String? = null, page: Int = 1): Page<EnvelopeRow> = envelopes(filter.raw, search, page)

    /** A lista por um filtro em texto: as situações ou uma pasta da pessoa (`f{id}`). */
    suspend fun envelopes(filter: String, search: String? = null, page: Int = 1): Page<EnvelopeRow> {
        val query = mutableListOf("filter" to filter, "page" to page.toString())
        if (!search.isNullOrBlank()) {
            query += "q" to search
        }
        return send("GET", "envelopes", query = query, serializer = Page.serializer(EnvelopeRow.serializer()))
    }

    suspend fun envelope(id: String): EnvelopeDetail = send("GET", "envelopes/$id", serializer = dataOf(EnvelopeDetail.serializer())).data

    /** Cria e envia o envelope; com a [key] da tentativa anterior ([SendKey]), o servidor pode reconhecer o mesmo envio. */
    suspend fun createEnvelope(draft: EnvelopeDraft, key: String? = null): EnvelopeDetail {
        val form = draft.multipartForm()
        return send(
            "POST", "envelopes", body = form.finished(), contentType = form.contentType, headers = sendKey(key), timeoutMillis = SENDING_TIMEOUT,
            serializer = dataOf(EnvelopeDetail.serializer()),
        ).data
    }

    /** Preencher com IA: manda os documentos do envelope em montagem só para a leitura. */
    suspend fun startAiReading(draft: EnvelopeDraft): AiReading {
        val form = draft.readingForm()
        return send(
            "POST", "ai-readings", body = form.finished(), contentType = form.contentType, timeoutMillis = SENDING_TIMEOUT,
            serializer = dataOf(AiReading.serializer()),
        ).data
    }

    suspend fun aiReading(id: Int, timeoutMillis: Int = 30_000): AiReading =
        send("GET", "ai-readings/$id", timeoutMillis = timeoutMillis, serializer = dataOf(AiReading.serializer())).data

    /** As sugestões já estão na tela, ou a pessoa preferiu preencher: nada da leitura fica no servidor. */
    suspend fun deleteAiReading(id: Int) {
        raw("DELETE", "ai-readings/$id")
    }

    suspend fun sendDraft(id: String): EnvelopeDetail =
        send("POST", "envelopes/$id/send", timeoutMillis = SENDING_TIMEOUT, serializer = dataOf(EnvelopeDetail.serializer())).data

    suspend fun resend(id: String): EnvelopeDetail = send("POST", "envelopes/$id/resend", serializer = dataOf(EnvelopeDetail.serializer())).data

    suspend fun void(id: String, reason: String): EnvelopeDetail =
        sendJson("POST", "envelopes/$id/void", VoidBody(reason), VoidBody.serializer(), dataOf(EnvelopeDetail.serializer())).data

    /** Endereço da página de assinatura da própria pessoa ("Assinar agora"). */
    suspend fun signingUrl(id: String): String {
        val url = send("POST", "envelopes/$id/sign", serializer = dataOf(Signing.serializer())).data.url
        if (!url.startsWith("https://") && !url.startsWith("http://")) throw ApiError.Decoding("url")
        return url
    }

    suspend fun auditEvents(id: String): List<AuditEvent> =
        send("GET", "envelopes/$id/audit-events", serializer = dataOf(ListSerializer(AuditEvent.serializer()))).data

    /** PDF de um documento do envelope. */
    suspend fun document(envelopeId: String, documentId: Int): ByteArray = raw("GET", "envelopes/$envelopeId/documents/$documentId").body

    /** Arquivo da conclusão, com o nome que o servidor sugere. */
    suspend fun file(envelopeId: String, kind: EnvelopeFile): DownloadedFile {
        val response = raw("GET", "envelopes/$envelopeId/files/${kind.raw}")
        val name = filename(response.header("Content-Disposition").orEmpty())
            ?: "${kind.raw}.${if (kind == EnvelopeFile.PACKAGE) "zip" else "pdf"}"
        return DownloadedFile(response.body, name)
    }

    // Notificações

    suspend fun notifications(filter: NotificationFilter, cursor: String? = null): NotificationPage {
        val query = mutableListOf("filter" to filter.raw)
        if (cursor != null) {
            query += "cursor" to cursor
        }
        return send("GET", "notifications", query = query, serializer = NotificationPage.serializer())
    }

    suspend fun notificationSummary(): NotificationSummary =
        send("GET", "notifications/summary", serializer = dataOf(NotificationSummary.serializer())).data

    suspend fun markNotificationsSeen(): NotificationSummary =
        send("POST", "notifications/seen", serializer = dataOf(NotificationSummary.serializer())).data

    suspend fun updateNotifications(action: NotificationAction, ids: List<Int>? = null): NotificationUpdate =
        sendJson(
            "POST", "notifications/update",
            UpdateBody(action.raw, ids, if (ids == null) true else null), UpdateBody.serializer(), NotificationUpdate.serializer(),
        )

    // Configurações (16/12/2026): perfil, senha e verificação em duas etapas

    suspend fun profile(): Profile = send("GET", "profile", serializer = dataOf(Profile.serializer())).data

    suspend fun updateProfile(name: String): MessageData<Profile> =
        sendJson("PUT", "profile", NameBody(name), NameBody.serializer(), MessageData.serializer(Profile.serializer()))

    /** Pede a troca do e-mail de login (o código vai ao endereço novo). */
    suspend fun requestEmailChange(email: String, currentPassword: String): MessageData<Profile> =
        sendJson("POST", "profile/email", EmailChangeBody(email, currentPassword), EmailChangeBody.serializer(), MessageData.serializer(Profile.serializer()))

    suspend fun confirmEmailChange(code: String): MessageData<Profile> =
        sendJson("POST", "profile/email/confirm", CodeBody(code), CodeBody.serializer(), MessageData.serializer(Profile.serializer()))

    suspend fun cancelEmailChange(): MessageData<Profile> = send("DELETE", "profile/email", serializer = MessageData.serializer(Profile.serializer()))

    suspend fun changePassword(current: String, password: String, confirmation: String): String =
        sendJson("PUT", "profile/password", PasswordBody(current, password, confirmation), PasswordBody.serializer(), MessageResponse.serializer()).message

    /** "Não sabe a senha atual?": o link para criar uma senha nova vai ao e-mail. */
    suspend fun passwordLink(): String = send("POST", "profile/password/link", serializer = MessageResponse.serializer()).message

    /** Ativar (ou trocar para) o app autenticador; [code] é o código atual de quem já usa a verificação. */
    suspend fun twoFactorAuthenticator(code: String? = null): MessageData<Profile> =
        sendJson("POST", "two-factor/totp", OptionalCodeBody(code), OptionalCodeBody.serializer(), MessageData.serializer(Profile.serializer()))

    /** Ativar (ou trocar para) o código pelo WhatsApp; chamar de novo reenvia. */
    suspend fun twoFactorSetupWhatsApp(code: String? = null): MessageData<Profile> =
        sendJson("POST", "two-factor/whatsapp", OptionalCodeBody(code), OptionalCodeBody.serializer(), MessageData.serializer(Profile.serializer()))

    /** Código pelo WhatsApp para confirmar a troca, a desativação ou os códigos novos. */
    suspend fun twoFactorSendCode(): String = send("POST", "two-factor/code", serializer = MessageResponse.serializer()).message

    suspend fun twoFactorConfirm(code: String): MessageData<Profile> =
        sendJson("POST", "two-factor/confirm", CodeBody(code), CodeBody.serializer(), MessageData.serializer(Profile.serializer()))

    suspend fun twoFactorCancel(): Profile = send("DELETE", "two-factor/setup", serializer = dataOf(Profile.serializer())).data

    suspend fun twoFactorRecoveryCodes(code: String): MessageData<Profile> =
        sendJson("POST", "two-factor/recovery-codes", CodeBody(code), CodeBody.serializer(), MessageData.serializer(Profile.serializer()))

    suspend fun twoFactorDisable(code: String): MessageData<Profile> =
        sendJson("DELETE", "two-factor", CodeBody(code), CodeBody.serializer(), MessageData.serializer(Profile.serializer()))

    // O menu do site: pastas, modelos, contatos e relatórios

    suspend fun folders(): List<Folder> = send("GET", "folders", serializer = dataOf(ListSerializer(Folder.serializer()))).data

    suspend fun templates(search: String? = null, page: Int = 1): Page<TemplateRow> {
        val query = mutableListOf("page" to page.toString())
        if (!search.isNullOrBlank()) query += "q" to search
        return send("GET", "templates", query = query, serializer = Page.serializer(TemplateRow.serializer()))
    }

    suspend fun template(id: String): TemplateDetail = send("GET", "templates/$id", serializer = dataOf(TemplateDetail.serializer())).data

    /** Usar modelo: quem ocupa cada papel, na ordem do modelo; o envelope sai enviado. */
    suspend fun useTemplate(id: String, recipients: List<TemplateRecipient>, subject: String? = null, message: String? = null, key: String? = null): EnvelopeDetail =
        sendJson(
            "POST", "templates/$id/use", UseTemplateBody(recipients, subject, message), UseTemplateBody.serializer(), dataOf(EnvelopeDetail.serializer()),
            headers = sendKey(key), timeoutMillis = SENDING_TIMEOUT,
        ).data

    suspend fun contacts(search: String? = null, page: Int = 1): Page<Contact> {
        val query = mutableListOf("page" to page.toString())
        if (!search.isNullOrBlank()) query += "q" to search
        return send("GET", "contacts", query = query, serializer = Page.serializer(Contact.serializer()))
    }

    /** As sugestões do nome em Preparar: antes, os contatos que começam com o texto. */
    suspend fun suggestedContacts(text: String): List<Contact> {
        val query = listOf("page" to "1", "q" to text.trim(), "suggest" to "1")
        return ContactSuggestions.best(send("GET", "contacts", query = query, serializer = Page.serializer(Contact.serializer())).data, text)
    }

    suspend fun createContact(input: ContactInput): Contact =
        sendJson("POST", "contacts", input.body, ContactBody.serializer(), dataOf(Contact.serializer())).data

    suspend fun updateContact(id: Int, input: ContactInput): Contact =
        sendJson("PUT", "contacts/$id", input.body, ContactBody.serializer(), dataOf(Contact.serializer())).data

    suspend fun deleteContact(id: Int): String = send("DELETE", "contacts/$id", serializer = MessageResponse.serializer()).message

    suspend fun reports(days: Int): Report = send("GET", "reports", query = listOf("days" to days.toString()), serializer = dataOf(Report.serializer())).data

    // HTTP

    fun request(
        method: String,
        path: String,
        query: List<Pair<String, String>> = emptyList(),
        body: ByteArray? = null,
        contentType: String? = null,
        headers: Map<String, String> = emptyMap(),
        timeoutMillis: Int = TIMEOUT,
    ): HttpRequest {
        val base = baseUrl.trimEnd('/')
        val queryString = if (query.isEmpty()) "" else "?" + query.joinToString("&") { (k, v) -> "${encode(k)}=${encode(v)}" }
        val all = linkedMapOf(
            "Accept" to "application/json",
            "Accept-Language" to "pt-BR",
            "User-Agent" to userAgent,
        )
        if (contentType != null) {
            all["Content-Type"] = contentType
        }
        all += headers
        token()?.let { all["Authorization"] = "Bearer $it" }
        firebase?.let { store ->
            all[FIREBASE_CAPABLE] = "firebase"
            store.loadFirebase()?.let { all[FIREBASE_TOKEN] = it.idToken }
        }
        return HttpRequest(method, "$base/api/app/$path$queryString", all, body, timeoutMillis)
    }

    suspend fun raw(
        method: String,
        path: String,
        query: List<Pair<String, String>> = emptyList(),
        body: ByteArray? = null,
        contentType: String? = null,
        headers: Map<String, String> = emptyMap(),
        timeoutMillis: Int = TIMEOUT,
    ): HttpResponse {
        // Montado a cada tentativa: a repetição já leva a sessão renovada.
        fun make() = request(method, path, query, body, contentType, headers, timeoutMillis)
        // Sessão do Firebase vencendo: renova antes (as entradas, sem token do aparelho, não têm sessão).
        val store = firebase
        if (store != null && token() != null && store.loadFirebase()?.expiring(clock()) == true) {
            refreshFirebase(store.loadFirebase())
        }
        var response = transmit(make())
        // O servidor pediu a sessão renovada (`code: firebase_session`): renova uma vez e repete o pedido.
        if (store != null && response.status == 401 && codeOf(response.body) == "firebase_session") {
            val before = store.loadFirebase()
            if (before != null && refreshFirebase(before)) {
                response = transmit(make())
            } else {
                store.saveFirebase(null)
            }
        }
        if (response.status !in 200..299) {
            throw error(response.status, response.body)
        }
        if (store != null) {
            firebaseTokens(response.body)?.let { store.saveFirebase(it.session(clock())) }
        }
        return response
    }

    private suspend fun transmit(request: HttpRequest): HttpResponse = try {
        transport.send(request)
    } catch (error: CancellationException) {
        throw error
    } catch (error: ApiError) {
        throw error
    } catch (error: NetworkException) {
        throw when {
            error.sent -> ApiError.NoAnswer
            error.offline -> ApiError.Offline
            else -> ApiError.Server(0, "Não foi possível falar com o servidor. Tente de novo.")
        }
    } catch (error: java.io.IOException) {
        throw ApiError.Offline
    }

    /**
     * Renova o ID token pelo servidor. `refreshed`: guarda a sessão nova; `legacy` (a sessão do Firebase foi desligada
     * para a pessoa): esquece a sessão e segue com o token do aparelho. Recusada: esquece e devolve false (o próximo 401
     * leva ao login). Sem rede, o erro sobe e a sessão fica guardada.
     */
    private suspend fun refreshFirebase(seen: FirebaseSession?): Boolean = refreshLock.withLock {
        val store = firebase ?: return@withLock false
        val current = store.loadFirebase() ?: return@withLock false
        // Outra chamada já renovou enquanto esta esperava.
        if (current != seen && !current.expiring(clock())) return@withLock true
        val body = json.encodeToString(RefreshBody.serializer(), RefreshBody(current.refreshToken)).toByteArray(Charsets.UTF_8)
        val headers = request("POST", "auth/firebase/refresh", body = body, contentType = "application/json")
        val response = transmit(headers.copy(headers = headers.headers - FIREBASE_TOKEN))
        // Só a recusa (401) termina a sessão. O limite de pedidos, o servidor fora ou uma resposta que não se entende passam, e a
        // sessão continua guardada para a próxima tentativa.
        if (response.status == 401) {
            store.saveFirebase(null)
            return@withLock false
        }
        if (response.status !in 200..299) throw error(response.status, response.body)
        val status = runCatching { (json.parseToJsonElement(response.body.toString(Charsets.UTF_8)) as? JsonObject)?.get("status")?.jsonPrimitive?.contentOrNull }.getOrNull()
        val tokens = firebaseTokens(response.body)
        when {
            status == "refreshed" && tokens != null -> store.saveFirebase(tokens.session(clock()))
            status == "legacy" -> store.saveFirebase(null)
            else -> throw ApiError.Decoding("auth/firebase/refresh")
        }
        true
    }

    /** O objeto `firebase` de uma resposta (login, ligação, renovação), quando houver. */
    private fun firebaseTokens(body: ByteArray): FirebaseTokens? {
        if (body.size > 64_000) return null
        val text = body.toString(Charsets.UTF_8)
        if (!text.contains("\"firebase\"")) return null
        return runCatching {
            val element = (json.parseToJsonElement(text) as? JsonObject)?.get("firebase") as? JsonObject ?: return null
            json.decodeFromJsonElement(FirebaseTokens.serializer(), element)
        }.getOrNull()
    }

    private fun codeOf(body: ByteArray): String? = runCatching {
        (json.parseToJsonElement(body.toString(Charsets.UTF_8)) as? JsonObject)?.get("code")?.jsonPrimitive?.contentOrNull
    }.getOrNull()

    private suspend fun <T> send(
        method: String,
        path: String,
        query: List<Pair<String, String>> = emptyList(),
        body: ByteArray? = null,
        contentType: String? = null,
        headers: Map<String, String> = emptyMap(),
        timeoutMillis: Int = TIMEOUT,
        serializer: KSerializer<T>,
    ): T {
        val response = raw(method, path, query, body, contentType, headers, timeoutMillis)
        return try {
            json.decodeFromString(serializer, response.body.toString(Charsets.UTF_8))
        } catch (error: Exception) {
            throw ApiError.Decoding(error.toString())
        }
    }

    private suspend fun <B, T> sendJson(
        method: String,
        path: String,
        payload: B,
        bodySerializer: KSerializer<B>,
        serializer: KSerializer<T>,
        headers: Map<String, String> = emptyMap(),
        timeoutMillis: Int = TIMEOUT,
    ): T {
        val body = json.encodeToString(bodySerializer, payload).toByteArray(Charsets.UTF_8)
        return send(method, path, body = body, contentType = "application/json", headers = headers, timeoutMillis = timeoutMillis, serializer = serializer)
    }

    private fun sendKey(key: String?): Map<String, String> = if (key == null) emptyMap() else mapOf(SEND_KEY to key)

    private fun <T> dataOf(serializer: KSerializer<T>): KSerializer<DataEnvelope<T>> = DataEnvelope.serializer(serializer)

    /**
     * Resposta com `status` (signed_in, confirm, signup); um status que o app não conhece é erro de leitura. O 403 da
     * verificação em duas etapas (`code: two_factor`) vira [AuthResult.TwoFactor].
     */
    private suspend fun <B> auth(path: String, payload: B, bodySerializer: KSerializer<B>): AuthResult {
        val response = try {
            sendJson("POST", path, payload, bodySerializer, AuthResponse.serializer())
        } catch (required: ApiError.TwoFactorRequired) {
            return AuthResult.TwoFactor(required.challenge)
        }
        return try {
            response.result()
        } catch (error: IllegalArgumentException) {
            throw ApiError.Decoding(error.toString())
        }
    }

    @Serializable
    private data class LoginBody(val email: String, val password: String, val device: DeviceUpdate)

    @Serializable
    private data class PhoneBody(val phone: String, val channel: String?)

    @Serializable
    private data class PhoneVerifyBody(val phone: String, val code: String, val device: DeviceUpdate)

    @Serializable
    private data class GoogleBody(val idToken: String, val password: String?, val device: DeviceUpdate)

    @Serializable
    private data class EmailBody(val email: String)

    @Serializable
    private data class ResetBody(val email: String, val code: String, val password: String, val device: DeviceUpdate)

    @Serializable
    private data class SignupBody(val email: String, val identity: String?)

    @Serializable
    private data class DetailsBody(
        val signup: String,
        val firstName: String,
        val lastName: String,
        val company: String?,
        val password: String?,
        val device: DeviceUpdate,
    )

    @Serializable
    private data class SignupTokenBody(val signup: String)

    @Serializable
    private data class VerifyBody(val signup: String, val code: String, val device: DeviceUpdate)

    @Serializable
    private data class TwoFactorBody(val challenge: String, val code: String, val device: DeviceUpdate)

    @Serializable
    private data class ChallengeBody(val challenge: String)

    @Serializable
    private data class ReasonBody(val reason: String?)

    @Serializable
    private data class RefreshBody(val refreshToken: String)

    @Serializable
    private data class VoidBody(val reason: String)

    @Serializable
    private data class NameBody(val name: String)

    @Serializable
    private data class EmailChangeBody(val email: String, val currentPassword: String)

    @Serializable
    private data class CodeBody(val code: String)

    @Serializable
    private data class OptionalCodeBody(val code: String?)

    @Serializable
    private data class PasswordBody(val currentPassword: String, val password: String, val passwordConfirmation: String)

    @Serializable
    private data class UseTemplateBody(val recipients: List<TemplateRecipient>, val subject: String?, val message: String?)

    @Serializable
    private data class Signing(val url: String)

    @Serializable
    private data class UpdateBody(val action: String, val ids: List<Int>?, val all: Boolean?)

    data class DownloadedFile(val data: ByteArray, val filename: String)

    companion object {
        /** O app sabe usar a sessão do Firebase (o servidor só liga o token de quem manda). */
        const val FIREBASE_CAPABLE = "X-ODSign-Session"

        /** ID token do Firebase do aparelho. */
        const val FIREBASE_TOKEN = "X-Firebase-Token"

        /** A chave do envio ([SendKey]): a mesma nas novas tentativas do mesmo envelope. */
        const val SEND_KEY = "Idempotency-Key"

        private const val TIMEOUT = 30_000

        /** Quanto esperar o envio de um envelope: os arquivos sobem e o servidor converte o Word antes de responder. */
        internal const val SENDING_TIMEOUT = 180_000

        private fun encode(text: String): String = URLEncoder.encode(text, "UTF-8").replace("+", "%20")

        /** Erro a partir do status e do corpo JSON do Laravel ({message, code, errors}). */
        fun error(status: Int, data: ByteArray): ApiError {
            val body = try {
                JsonCoding.json.parseToJsonElement(data.toString(Charsets.UTF_8)) as? JsonObject
            } catch (_: Exception) {
                null
            }
            val serverMessage = body?.get("message")?.jsonPrimitive?.contentOrNull?.takeIf { it.isNotBlank() }
            val message = serverMessage ?: "Algo deu errado. Tente de novo."
            val code = body?.get("code")?.jsonPrimitive?.contentOrNull
            val errors = (body?.get("errors") as? JsonObject)?.mapValues { (_, value) ->
                runCatching { value.jsonArray.mapNotNull { it.jsonPrimitive.contentOrNull } }.getOrDefault(emptyList())
            } ?: emptyMap()
            return when (status) {
                401 -> ApiError.Unauthorized
                // Recusas do login (conta, bloqueado, suspensa, plano, celular, refused): o texto do servidor vale; sem ele, o do app.
                403 -> when {
                    code == "inactive" && body?.get("update")?.jsonPrimitive?.booleanOrNull == true -> ApiError.UpdateRequired(message)
                    code == "inactive" -> ApiError.Inactive(message)
                    // Verificação em duas etapas: o desafio; sem ele legível, a mensagem do servidor (pede para atualizar).
                    code == "two_factor" -> twoFactorChallenge(body)?.let { ApiError.TwoFactorRequired(it) } ?: ApiError.Forbidden(message, code)
                    else -> ApiError.Forbidden(serverMessage ?: code?.let(AppLogin::refusalMessage) ?: message, code)
                }
                404 -> ApiError.NotFound(message)
                413 -> ApiError.Server(status, ApiError.TOO_LARGE)
                422 -> ApiError.Validation(message, errors, code)
                429 -> ApiError.RateLimited(message)
                else -> ApiError.Server(status, if (status >= 500) "O servidor não respondeu como esperado. Tente de novo em instantes." else message)
            }
        }

        private fun twoFactorChallenge(body: JsonObject): TwoFactorChallenge? =
            runCatching { JsonCoding.json.decodeFromJsonElement(TwoFactorChallenge.serializer(), body) }.getOrNull()
                ?.takeIf { it.challenge.isNotBlank() }

        /**
         * Nome do arquivo no Content-Disposition: o filename* em UTF-8 (RFC 6266, com os acentos), quando houver, ou o
         * filename (attachment; filename="contrato.pdf").
         */
        fun filename(disposition: String): String? {
            val star = disposition.indexOf("filename*=", ignoreCase = true)
            if (star >= 0) {
                val value = disposition.substring(star + "filename*=".length).split(";").first().trim()
                val parts = value.split("'", limit = 3)
                if (parts.size == 3 && parts[0].lowercase() == "utf-8") {
                    val name = runCatching { URLDecoder.decode(parts[2].replace("+", "%2B"), "UTF-8") }.getOrNull()
                    if (!name.isNullOrEmpty()) return name
                }
            }
            val plain = Regex("(?i)(?<![*\\w])filename=").find(disposition) ?: return null
            val value = disposition.substring(plain.range.last + 1).split(";").first()
            val name = value.trim('"', ' ').replace("\\", "")
            return name.ifEmpty { null }
        }
    }
}

/** Para os testes e a prévia: decodifica qualquer tipo serializável com as regras da API. */
inline fun <reified T> decodeApi(text: String): T = JsonCoding.json.decodeFromString(serializer<T>(), text)

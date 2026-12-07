package br.com.odsign.core.api

import br.com.odsign.core.auth.AppLogin
import br.com.odsign.core.domain.EnvelopeFile
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.models.AuditEvent
import br.com.odsign.core.models.AuthOptions
import br.com.odsign.core.models.AuthResponse
import br.com.odsign.core.models.AuthResult
import br.com.odsign.core.models.CodeSent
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
import br.com.odsign.core.models.RecentRecipient
import br.com.odsign.core.models.SignupDetailsResponse
import br.com.odsign.core.models.SignupProgress
import br.com.odsign.core.models.SignupStarted
import br.com.odsign.core.models.TwoFactorChallenge
import br.com.odsign.core.models.TwoFactorSmsSent
import kotlinx.coroutines.CancellationException
import kotlinx.serialization.KSerializer
import kotlinx.serialization.Serializable
import kotlinx.serialization.builtins.ListSerializer
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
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
    private val token: () -> String?,
) {
    private val json: Json = JsonCoding.json

    // Login, cadastro e senha (sem token; docs/modulos/app-login.md)

    /** O que a tela de login mostra: cadastro, Google (com o client_id do cliente Web), termos e o mínimo da senha. */
    suspend fun authOptions(platform: String): AuthOptions =
        send("GET", "auth/options", query = listOf("platform" to platform), serializer = dataOf(AuthOptions.serializer())).data

    /** E-mail e senha. Senha errada: 422 com `errors.email`. */
    suspend fun login(email: String, password: String, device: DeviceUpdate): AuthResult =
        auth("auth/login", LoginBody(email, password, device), LoginBody.serializer())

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
    suspend fun signup(email: String, marketing: Boolean, identity: String? = null): SignupStarted =
        sendJson("POST", "signup", SignupBody(email, marketing, identity), SignupBody.serializer(), SignupStarted.serializer())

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
     * Verificação em duas etapas: o código (app autenticador, SMS ou recuperação) com o `challenge` do login. Código
     * errado: 422 com `errors.code`; desafio vencido ou já usado: 403 com `code: refused` (volte ao login).
     */
    suspend fun twoFactor(challenge: String, code: String, device: DeviceUpdate): AuthResult =
        auth("auth/two-factor", TwoFactorBody(challenge, code, device), TwoFactorBody.serializer())

    /** Envia (ou reenvia) o código da verificação em duas etapas por SMS. Recusa: 422 com `message` e `errors.code`. */
    suspend fun twoFactorSms(challenge: String): TwoFactorSmsSent =
        sendJson("POST", "auth/two-factor/sms", ChallengeBody(challenge), ChallengeBody.serializer(), TwoFactorSmsSent.serializer())

    // Sessão e conta

    suspend fun logout() {
        raw("DELETE", "sessions/current")
    }

    suspend fun me(): Me = send("GET", "me", serializer = dataOf(Me.serializer())).data

    suspend fun home(): HomeData = send("GET", "home", serializer = dataOf(HomeData.serializer())).data

    suspend fun updateDevice(update: DeviceUpdate): DeviceState =
        sendJson("PUT", "device", update, DeviceUpdate.serializer(), dataOf(DeviceState.serializer())).data

    suspend fun recentRecipients(): List<RecentRecipient> =
        send("GET", "recipients", serializer = dataOf(ListSerializer(RecentRecipient.serializer()))).data

    suspend fun requestAccountDeletion(reason: String?): String =
        sendJson("POST", "account-deletion", ReasonBody(reason), ReasonBody.serializer(), MessageResponse.serializer()).message

    // Envelopes

    suspend fun envelopes(filter: EnvelopeFilter, search: String? = null, page: Int = 1): Page<EnvelopeRow> {
        val query = mutableListOf("filter" to filter.raw, "page" to page.toString())
        if (!search.isNullOrBlank()) {
            query += "q" to search
        }
        return send("GET", "envelopes", query = query, serializer = Page.serializer(EnvelopeRow.serializer()))
    }

    suspend fun envelope(id: String): EnvelopeDetail = send("GET", "envelopes/$id", serializer = dataOf(EnvelopeDetail.serializer())).data

    suspend fun createEnvelope(draft: EnvelopeDraft): EnvelopeDetail {
        val form = draft.multipartForm()
        return send("POST", "envelopes", body = form.finished(), contentType = form.contentType, serializer = dataOf(EnvelopeDetail.serializer())).data
    }

    suspend fun sendDraft(id: String): EnvelopeDetail = send("POST", "envelopes/$id/send", serializer = dataOf(EnvelopeDetail.serializer())).data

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

    // HTTP

    fun request(method: String, path: String, query: List<Pair<String, String>> = emptyList(), body: ByteArray? = null, contentType: String? = null): HttpRequest {
        val base = baseUrl.trimEnd('/')
        val queryString = if (query.isEmpty()) "" else "?" + query.joinToString("&") { (k, v) -> "${encode(k)}=${encode(v)}" }
        val headers = linkedMapOf(
            "Accept" to "application/json",
            "Accept-Language" to "pt-BR",
            "User-Agent" to userAgent,
        )
        if (contentType != null) {
            headers["Content-Type"] = contentType
        }
        token()?.let { headers["Authorization"] = "Bearer $it" }
        val timeout = if (body != null && body.size > 1_000_000) 180_000 else 30_000
        return HttpRequest(method, "$base/api/app/$path$queryString", headers, body, timeout)
    }

    suspend fun raw(method: String, path: String, query: List<Pair<String, String>> = emptyList(), body: ByteArray? = null, contentType: String? = null): HttpResponse {
        val response = try {
            transport.send(request(method, path, query, body, contentType))
        } catch (error: CancellationException) {
            throw error
        } catch (error: ApiError) {
            throw error
        } catch (error: NetworkException) {
            throw if (error.offline) ApiError.Offline else ApiError.Server(0, "Não foi possível falar com o servidor. Tente de novo.")
        } catch (error: java.io.IOException) {
            throw ApiError.Offline
        }
        if (response.status !in 200..299) {
            throw error(response.status, response.body)
        }
        return response
    }

    private suspend fun <T> send(
        method: String,
        path: String,
        query: List<Pair<String, String>> = emptyList(),
        body: ByteArray? = null,
        contentType: String? = null,
        serializer: KSerializer<T>,
    ): T {
        val response = raw(method, path, query, body, contentType)
        return try {
            json.decodeFromString(serializer, response.body.toString(Charsets.UTF_8))
        } catch (error: Exception) {
            throw ApiError.Decoding(error.toString())
        }
    }

    private suspend fun <B, T> sendJson(method: String, path: String, payload: B, bodySerializer: KSerializer<B>, serializer: KSerializer<T>): T {
        val body = json.encodeToString(bodySerializer, payload).toByteArray(Charsets.UTF_8)
        return send(method, path, body = body, contentType = "application/json", serializer = serializer)
    }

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
    private data class GoogleBody(val idToken: String, val password: String?, val device: DeviceUpdate)

    @Serializable
    private data class EmailBody(val email: String)

    @Serializable
    private data class ResetBody(val email: String, val code: String, val password: String, val device: DeviceUpdate)

    @Serializable
    private data class SignupBody(val email: String, val marketing: Boolean, val identity: String?)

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
    private data class VoidBody(val reason: String)

    @Serializable
    private data class Signing(val url: String)

    @Serializable
    private data class UpdateBody(val action: String, val ids: List<Int>?, val all: Boolean?)

    data class DownloadedFile(val data: ByteArray, val filename: String)

    companion object {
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
                    code == "inactive" -> ApiError.Inactive(message)
                    // Verificação em duas etapas: o desafio; sem ele legível, a mensagem do servidor (pede para atualizar).
                    code == "two_factor" -> twoFactorChallenge(body)?.let { ApiError.TwoFactorRequired(it) } ?: ApiError.Forbidden(message, code)
                    else -> ApiError.Forbidden(serverMessage ?: code?.let(AppLogin::refusalMessage) ?: message, code)
                }
                404 -> ApiError.NotFound(message)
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

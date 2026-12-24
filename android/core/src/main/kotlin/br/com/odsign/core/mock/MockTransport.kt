package br.com.odsign.core.mock

import br.com.odsign.core.api.HttpRequest
import br.com.odsign.core.api.HttpResponse
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.models.AiReading
import br.com.odsign.core.models.AppNotification
import br.com.odsign.core.models.AuthOptions
import br.com.odsign.core.models.CodeSent
import br.com.odsign.core.models.Contact
import br.com.odsign.core.models.DataEnvelope
import br.com.odsign.core.models.DeviceState
import br.com.odsign.core.models.DocumentInfo
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.Folder
import br.com.odsign.core.models.GoogleOptions
import br.com.odsign.core.models.HomeData
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.MessageData
import br.com.odsign.core.models.MessageResponse
import br.com.odsign.core.models.NotificationFilter
import br.com.odsign.core.models.NotificationPage
import br.com.odsign.core.models.NotificationSummary
import br.com.odsign.core.models.NotificationUpdate
import br.com.odsign.core.models.Page
import br.com.odsign.core.models.PageMeta
import br.com.odsign.core.models.Permissions
import br.com.odsign.core.models.Person
import br.com.odsign.core.models.PhoneCodeSent
import br.com.odsign.core.models.PhoneOptions
import br.com.odsign.core.models.Profile
import br.com.odsign.core.models.Proofs
import br.com.odsign.core.models.Recipient
import br.com.odsign.core.models.Report
import br.com.odsign.core.models.SignupStarted
import br.com.odsign.core.models.TemplateDetail
import br.com.odsign.core.models.TemplateRow
import br.com.odsign.core.models.TwoFactorChallenge
import br.com.odsign.core.models.TwoFactorCodeSent
import br.com.odsign.core.models.TwoFactorSetup
import kotlinx.coroutines.delay
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.serialization.KSerializer
import kotlinx.serialization.Serializable
import kotlinx.serialization.builtins.ListSerializer
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.put
import kotlinx.serialization.json.putJsonArray
import kotlinx.serialization.json.putJsonObject
import java.time.Duration
import java.time.Instant

/**
 * Servidor falso em memória, com os dados de SampleData: o app roda sem rede nas prévias, nos testes de interface e
 * nas capturas da Play Store (o `-ODSignMock` do iPhone). Responde no formato da API do app.
 */
class MockStore(now: Instant = Instant.now()) {
    private val mutex = Mutex()
    private var rows: MutableList<EnvelopeRow> = SampleData.rows(now).toMutableList()
    private val details: MutableMap<String, EnvelopeDetail> = mutableMapOf()
    private var notifications: List<AppNotification> = SampleData.notifications(now)
    private var created = 0
    private val json = JsonCoding.json

    init {
        for (row in rows) {
            SampleData.detail(row.id, now)?.let { details[row.id] = it }
        }
    }

    private fun summary(): NotificationSummary {
        val open = notifications.filter { !it.read }
        return NotificationSummary(unseen = open.count { !it.seen }, unread = open.size)
    }

    private fun me(): Me = SampleData.me.copy(notifications = summary())

    private fun <T> ok(serializer: KSerializer<T>, value: T, status: Int = 200) =
        HttpResponse(status, json.encodeToString(serializer, value).toByteArray(), mapOf("Content-Type" to "application/json"))

    private fun <T> data(serializer: KSerializer<T>, value: T, status: Int = 200) = ok(DataEnvelope.serializer(serializer), DataEnvelope(value), status)

    private fun fail(status: Int, message: String) = ok(MessageResponse.serializer(), MessageResponse(message), status)

    private fun fail(status: Int, message: String, code: String) = HttpResponse(
        status,
        buildJsonObject {
            put("message", message)
            put("code", code)
        }.toString().toByteArray(),
        mapOf("Content-Type" to "application/json"),
    )

    /** 403 da verificação em duas etapas, como o servidor (`code: two_factor` e o desafio). */
    private fun twoFactor(challenge: TwoFactorChallenge) = HttpResponse(
        403,
        buildJsonObject {
            put("message", "Sua conta usa a verificação em duas etapas. Atualize o app para entrar com o código.")
            put("code", "two_factor")
            put("challenge", challenge.challenge)
            put("expires_in", challenge.expiresIn)
            put("method", challenge.method)
            challenge.phone?.let { put("phone", it) }
            if (challenge.whatsapp) put("resend_in", challenge.resendIn)
        }.toString().toByteArray(),
        mapOf("Content-Type" to "application/json"),
    )

    suspend fun handle(method: String, path: String, query: Map<String, String>, body: ByteArray?): HttpResponse = mutex.withLock {
        val parts = path.split("/").filter { it.isNotEmpty() }
        val first = parts.firstOrNull().orEmpty()
        when {
            first == "auth" || first == "signup" -> auth(method, parts, query, body)
            method == "DELETE" && first == "sessions" && parts.size == 2 -> HttpResponse(204, ByteArray(0))
            method == "GET" && first == "me" -> data(Me.serializer(), me())
            method == "PUT" && first == "device" -> data(DeviceState.serializer(), DeviceState(pushEnabled = true, pushRegistered = true))
            method == "GET" && first == "home" -> {
                val home = SampleData.home()
                data(HomeData.serializer(), HomeData(home.overview, rows.filter { it.isWaitingForMe }, rows.filter { it.envelopeStatus != EnvelopeStatus.CREATED }.take(6)))
            }
            method == "GET" && first == "recipients" -> data(ListSerializer(br.com.odsign.core.models.RecentRecipient.serializer()), SampleData.recentRecipients)
            method == "POST" && first == "account-deletion" -> ok(
                MessageResponse.serializer(),
                MessageResponse("Recebemos o seu pedido de exclusão da conta. A equipe do ODSign confirma pelo seu e-mail em até 15 dias. Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei."),
            )
            first in setOf("profile", "two-factor", "folders", "templates", "contacts", "reports") -> settings(method, parts, query, body)
            method == "GET" && first == "envelopes" && parts.size == 1 && query["filter"].orEmpty().matches(Regex("f\\d+")) -> {
                // Pasta: os primeiros envelopes da lista, como exemplo.
                val list = rows.take(if (query["filter"] == "f1") 2 else 1)
                ok(Page.serializer(EnvelopeRow.serializer()), Page(list, PageMeta(1, 20, list.size, 1)))
            }
            method == "GET" && first == "envelopes" && parts.size == 1 -> {
                val filter = EnvelopeFilter.from(query["filter"]) ?: EnvelopeFilter.ALL
                val search = query["q"].orEmpty().lowercase()
                val list = rows.filter { row ->
                    val byFilter = when (filter) {
                        EnvelopeFilter.ALL -> true
                        EnvelopeFilter.ACTION -> row.isWaitingForMe
                        EnvelopeFilter.WAITING -> row.envelopeStatus.isInProgress
                        EnvelopeFilter.COMPLETED -> row.envelopeStatus == EnvelopeStatus.COMPLETED
                        EnvelopeFilter.DRAFTS -> row.envelopeStatus == EnvelopeStatus.CREATED
                        EnvelopeFilter.ENDED -> row.envelopeStatus in setOf(EnvelopeStatus.DECLINED, EnvelopeStatus.VOIDED, EnvelopeStatus.EXPIRED)
                    }
                    byFilter && (search.isEmpty() || row.subject.lowercase().contains(search) || row.recipients.lowercase().contains(search))
                }
                ok(Page.serializer(EnvelopeRow.serializer()), Page(list, PageMeta(1, 20, list.size, 1)))
            }
            // A leitura começa em curso, e a primeira consulta já traz as sugestões.
            first == "ai-readings" -> when (method) {
                "POST" -> data(AiReading.serializer(), AiReading(id = SampleData.aiReading.id, status = "reading"), status = 201)
                "GET" -> data(AiReading.serializer(), SampleData.aiReading)
                else -> HttpResponse(204, ByteArray(0))
            }
            method == "POST" && first == "envelopes" && parts.size == 1 -> createEnvelope(body)
            first == "envelopes" && parts.size >= 2 -> envelopeAction(method, parts)
            method == "GET" && first == "notifications" && parts.size == 1 -> {
                val filter = NotificationFilter.from(query["filter"]) ?: NotificationFilter.ALL
                val list = if (filter == NotificationFilter.UNREAD) notifications.filter { !it.read } else notifications
                ok(NotificationPage.serializer(), NotificationPage(list, null, summary()))
            }
            method == "GET" && first == "notifications" && parts.size == 2 -> data(NotificationSummary.serializer(), summary())
            method == "POST" && first == "notifications" && parts.getOrNull(1) == "seen" -> {
                notifications = notifications.map { it.marking(read = it.read) }
                data(NotificationSummary.serializer(), summary())
            }
            method == "POST" && first == "notifications" && parts.getOrNull(1) == "update" -> {
                val request = json.decodeFromString(UpdateRequest.serializer(), body?.toString(Charsets.UTF_8) ?: "{}")
                // Como o servidor: sem ids, "Marcar todas como lidas" ou "Excluir lidas" (só as lidas); excluir é de vez.
                val targets = (request.ids ?: notifications.map { it.id }).toSet()
                when (request.action) {
                    "read", "unread" -> {
                        val read = request.action == "read"
                        val changed = notifications.filter { it.id in targets && it.read != read }.map { it.id }
                        notifications = notifications.map { if (it.id in targets) it.marking(read = read) else it }
                        ok(NotificationUpdate.serializer(), NotificationUpdate(changed, summary()))
                    }
                    "delete" -> {
                        val changed = notifications.filter { it.id in targets && (request.ids != null || it.read) }.map { it.id }
                        notifications = notifications.filterNot { it.id in changed }
                        ok(NotificationUpdate.serializer(), NotificationUpdate(changed, summary()))
                    }
                    else -> fail(422, "Ação desconhecida.")
                }
            }
            else -> fail(404, "Endpoint não encontrado.")
        }
    }

    private var profile = SampleData.profile
    private var contacts = SampleData.contacts
    private var pendingSetup: TwoFactorSetup? = null

    /**
     * Perfil, senha, duas etapas, pastas, modelos, contatos e relatórios (16/12/2026). A senha atual certa é "segredo1";
     * o código da verificação e o do e-mail novo são 123456.
     */
    private fun settings(method: String, parts: List<String>, query: Map<String, String>, body: ByteArray?): HttpResponse {
        val input = runCatching { json.parseToJsonElement(body?.toString(Charsets.UTF_8) ?: "{}") as JsonObject }.getOrDefault(JsonObject(emptyMap()))
        fun text(name: String): String? = (input[name] as? JsonPrimitive)?.contentOrNull?.takeIf { it.isNotBlank() }
        fun withProfile(message: String?, value: Profile = profile) = ok(MessageData.serializer(Profile.serializer()), MessageData(message, value))
        val route = parts.joinToString("/")
        return when {
            method == "GET" && route == "profile" -> data(Profile.serializer(), profile)
            method == "PUT" && route == "profile" -> {
                val name = text("name") ?: return invalid(mapOf("name" to "Informe o nome."))
                profile = profile.copy(name = name)
                withProfile("Perfil atualizado.")
            }
            method == "POST" && route == "profile/email" -> when {
                text("current_password") != "segredo1" -> invalid(mapOf("current_password" to "Senha atual incorreta."))
                text("email")?.contains("@") != true -> invalid(mapOf("email" to "Informe um e-mail válido."))
                else -> {
                    profile = profile.copy(emailChange = text("email"))
                    withProfile("Enviamos um código para ${text("email")}.")
                }
            }
            method == "POST" && route == "profile/email/confirm" -> if (text("code") != CODE) {
                invalid(mapOf("code" to "Código incorreto. Confira o e-mail e tente de novo."))
            } else {
                profile = profile.copy(email = profile.emailChange ?: profile.email, emailChange = null)
                withProfile("E-mail de login trocado. Use o novo endereço para entrar.")
            }
            method == "DELETE" && route == "profile/email" -> {
                profile = profile.copy(emailChange = null)
                withProfile("Troca de e-mail cancelada.")
            }
            method == "PUT" && route == "profile/password" -> when {
                text("current_password") != "segredo1" -> invalid(mapOf("current_password" to "Senha atual incorreta."))
                text("password").orEmpty().length < 6 -> invalid(mapOf("password" to "A senha precisa ter pelo menos 6 caracteres."))
                text("password") != text("password_confirmation") -> invalid(mapOf("password" to "As senhas não conferem."))
                else -> ok(MessageResponse.serializer(), MessageResponse("Senha alterada."))
            }
            method == "POST" && route == "profile/password/link" ->
                ok(MessageResponse.serializer(), MessageResponse("Enviamos para ${profile.email} um link para criar uma nova senha. Ele vale por 7 dias."))
            method == "POST" && (route == "two-factor/totp" || route == "two-factor/whatsapp") -> {
                if (profile.twoFactor.enabled && text("code") != CODE) return invalid(mapOf("code" to "Digite o código da verificação em duas etapas."))
                val setup = if (route.endsWith("totp")) {
                    TwoFactorSetup("totp", "JBSW Y3DP EHPK 3PXP", "otpauth://totp/ODSign:${profile.email}?secret=JBSWY3DPEHPK3PXP&issuer=ODSign")
                } else {
                    TwoFactorSetup("whatsapp", phone = "+55 11 •••••-4300", resendIn = 60)
                }
                pendingSetup = setup
                withProfile(if (setup.method == "whatsapp") "Enviamos um código pelo WhatsApp para +55 11 •••••-4300." else null, profile.copy(setup = setup))
            }
            method == "POST" && route == "two-factor/code" -> ok(MessageResponse.serializer(), MessageResponse("Enviamos um código pelo WhatsApp para +55 11 •••••-4300."))
            method == "POST" && route == "two-factor/confirm" -> {
                val setup = pendingSetup ?: return invalid(mapOf("code" to "O tempo para ativar acabou. Comece de novo."))
                if (text("code") != CODE) return invalid(mapOf("code" to "Código incorreto. Confira o código no app autenticador e o horário do celular."))
                val switching = profile.twoFactor.enabled
                pendingSetup = null
                profile = profile.copy(twoFactor = profile.twoFactor.copy(enabled = true, method = setup.method, codesLeft = if (switching) profile.twoFactor.codesLeft else 8))
                withProfile(
                    if (switching) "Forma da verificação em duas etapas alterada." else "Verificação em duas etapas ativada. Guarde os códigos de recuperação.",
                    profile.copy(recoveryCodes = if (switching) emptyList() else RECOVERY_CODES),
                )
            }
            method == "DELETE" && route == "two-factor/setup" -> {
                pendingSetup = null
                data(Profile.serializer(), profile)
            }
            method == "POST" && route == "two-factor/recovery-codes" -> if (text("code") != CODE) {
                invalid(mapOf("code" to "Código inválido. Tente de novo."))
            } else {
                profile = profile.copy(twoFactor = profile.twoFactor.copy(codesLeft = 8))
                withProfile("Códigos de recuperação novos gerados.", profile.copy(recoveryCodes = RECOVERY_CODES))
            }
            method == "DELETE" && route == "two-factor" -> if (text("code") != CODE) {
                invalid(mapOf("code" to "Código inválido. Tente de novo."))
            } else {
                profile = profile.copy(twoFactor = profile.twoFactor.copy(enabled = false, method = null, codesLeft = 0))
                withProfile("Verificação em duas etapas desativada.")
            }
            method == "GET" && route == "folders" -> data(ListSerializer(Folder.serializer()), SampleData.folders)
            method == "GET" && route == "templates" -> {
                val search = query["q"].orEmpty().lowercase()
                val list = SampleData.templates.filter { search.isEmpty() || it.name.lowercase().contains(search) }
                    .map { TemplateRow(it.id, it.name, it.description, it.owner, it.roles, it.documents, it.uses) }
                ok(Page.serializer(TemplateRow.serializer()), Page(list, PageMeta(1, 30, list.size, 1)))
            }
            method == "GET" && parts.size == 2 && first(parts) == "templates" ->
                SampleData.templates.firstOrNull { it.id == parts[1] }?.let { data(TemplateDetail.serializer(), it) } ?: fail(404, "Modelo não encontrado.")
            method == "POST" && parts.size == 3 && first(parts) == "templates" && parts[2] == "use" -> {
                val template = SampleData.templates.firstOrNull { it.id == parts[1] } ?: return fail(404, "Modelo não encontrado.")
                val row = EnvelopeRow(
                    id = "d0d0d0d0-0000-4000-8000-${(++created).toString().padStart(12, '0')}", subject = template.subject ?: template.name,
                    status = "sent", statusLabel = "Em curso", recipients = template.roles.joinToString(", "), progress = 0.0, updatedAt = Instant.now(),
                )
                rows.add(0, row)
                val detail = (details.values.firstOrNull() ?: return fail(500, "Sem exemplo.")).copy(id = row.id, subject = row.subject, status = "sent", statusLabel = "Em curso")
                details[row.id] = detail
                data(EnvelopeDetail.serializer(), detail, 201)
            }
            method == "GET" && route == "contacts" -> {
                val search = query["q"].orEmpty().lowercase()
                val list = contacts.filter { search.isEmpty() || it.name.lowercase().contains(search) || it.email.orEmpty().contains(search) }
                ok(Page.serializer(Contact.serializer()), Page(list, PageMeta(1, 30, list.size, 1)))
            }
            (method == "POST" && route == "contacts") || (method == "PUT" && parts.size == 2 && first(parts) == "contacts") -> {
                val name = text("name") ?: return invalid(mapOf("name" to "Informe o nome."))
                val id = parts.getOrNull(1)?.toIntOrNull() ?: ((contacts.maxOfOrNull { it.id } ?: 0) + 1)
                val contact = Contact(id, name, text("email"), text("phone"), text("tax_id"), text("company"))
                contacts = if (contacts.any { it.id == id }) contacts.map { if (it.id == id) contact else it } else (contacts + contact).sortedBy { it.name }
                data(Contact.serializer(), contact, if (method == "POST") 201 else 200)
            }
            method == "DELETE" && parts.size == 2 && first(parts) == "contacts" -> {
                contacts = contacts.filterNot { it.id == parts[1].toIntOrNull() }
                ok(MessageResponse.serializer(), MessageResponse("Contato excluído."))
            }
            method == "GET" && route == "reports" -> data(Report.serializer(), SampleData.report(query["days"]?.toIntOrNull()?.takeIf { it in setOf(7, 30, 90, 365) } ?: 30))
            else -> fail(404, "Endpoint não encontrado.")
        }
    }

    private fun first(parts: List<String>) = parts.firstOrNull().orEmpty()

    /**
     * Login, cadastro e senha (docs/modulos/app-login.md). Senha "errada" recusa; o código certo é 123456; o e-mail da
     * Carla já tem conta; no Google, um token com "novo" leva ao cadastro e um com "existente" pede a senha. Verificação
     * em duas etapas: a senha "duas-etapas" pede o código do app autenticador; vale o 123456 ou o código de
     * recuperação abcd-efgh.
     */
    private fun auth(method: String, parts: List<String>, query: Map<String, String>, body: ByteArray?): HttpResponse {
        val input = runCatching { json.parseToJsonElement(body?.toString(Charsets.UTF_8) ?: "{}") as JsonObject }.getOrDefault(JsonObject(emptyMap()))
        fun text(name: String): String? = (input[name] as? JsonPrimitive)?.contentOrNull?.takeIf { it.isNotBlank() }
        val route = parts.joinToString("/")
        return when {
            method == "GET" && route == "auth/options" -> data(
                AuthOptions.serializer(),
                AuthOptions(
                    signup = true, passwordReset = true, google = GoogleOptions("000000000000-exemplo.apps.googleusercontent.com"),
                    apple = query["platform"] == "ios", phone = PhoneOptions(PhoneCodeSent.CHANNELS.toList()), termsUrl = "https://odsign.com.br/termos-de-uso",
                    privacyUrl = "https://odsign.com.br/privacidade", passwordMin = 6,
                ),
            )
            method == "POST" && route == "auth/login" -> when (text("password")) {
                null, "errada" -> invalid(mapOf("email" to "E-mail ou senha incorretos."))
                "duas-etapas" -> twoFactor(TwoFactorChallenge(TWO_FACTOR))
                // Pelo WhatsApp: o código "já foi enviado" com o desafio; vale o mesmo código de exemplo.
                "duas-etapas-whatsapp" -> twoFactor(TwoFactorChallenge(TWO_FACTOR, method = "whatsapp", phone = "+55 11 •••••-4321", resendIn = 60))
                else -> signedIn()
            }
            method == "POST" && route == "auth/phone/code" ->
                ok(PhoneCodeSent.serializer(), PhoneCodeSent("+55 11 •••••-4321", text("channel") ?: PhoneCodeSent.WHATSAPP, PhoneCodeSent.CHANNELS.toList()))
            method == "POST" && route == "auth/phone/verify" ->
                if (text("code") == CODE) signedIn() else invalid(mapOf("code" to "Código incorreto ou expirado. Confira o código ou peça um novo."))
            method == "POST" && parts.take(2) == listOf("auth", "two-factor") && text("challenge") != TWO_FACTOR ->
                fail(403, "O tempo para digitar o código acabou. Entre de novo.", "refused")
            method == "POST" && route == "auth/two-factor/whatsapp" ->
                ok(TwoFactorCodeSent.serializer(), TwoFactorCodeSent(phone = "+55 11 •••••-4321", resendIn = 60))
            method == "POST" && route == "auth/two-factor" ->
                if (text("code") == CODE || text("code") == RECOVERY) signedIn() else invalid(mapOf("code" to "Código inválido. Tente de novo."))
            method == "POST" && route == "auth/google" -> {
                val token = text("id_token").orEmpty()
                when {
                    text("password") == "errada" -> invalid(mapOf("password" to "Senha incorreta."))
                    text("password") != null -> signedIn()
                    "novo" in token -> status(
                        "signup", "identity" to "identidade-de-exemplo", "email" to "ana.souza@gmail.com", "first_name" to "Ana", "last_name" to "Souza",
                    )
                    "existente" in token -> status(
                        "confirm", "email" to SampleData.me.user.email,
                        "message" to "Você já tem uma conta no ODSign com ${SampleData.me.user.email}. Digite a senha dela para ligar a sua conta Google.",
                    )
                    else -> signedIn()
                }
            }
            method == "POST" && route == "auth/password/code" ->
                ok(CodeSent.serializer(), CodeSent("Se houver uma conta com este e-mail, enviamos um código de 6 dígitos.", null, 10, 60))
            method == "POST" && route == "auth/password/reset" -> when {
                text("code") != CODE -> invalid(mapOf("code" to "Código inválido ou expirado."))
                text("password").orEmpty().length < 6 -> invalid(mapOf("password" to "A senha precisa ter pelo menos 6 caracteres."))
                else -> signedIn()
            }
            method == "POST" && route == "signup" -> {
                val email = text("email").orEmpty()
                if (email.equals(SampleData.me.user.email, ignoreCase = true)) {
                    invalid(mapOf("email" to "Já existe uma conta com este e-mail. Entre para continuar."), "exists")
                } else {
                    ok(SignupStarted.serializer(), SignupStarted(SIGNUP, email, identity = text("identity") != null))
                }
            }
            method == "POST" && parts.firstOrNull() == "signup" && text("signup") != SIGNUP ->
                invalid(mapOf("signup" to "O cadastro expirou. Comece de novo."), "expired")
            method == "POST" && route == "signup/details" -> {
                val errors = buildMap {
                    if (text("first_name") == null) put("first_name", "Informe o nome.")
                    if (text("last_name") == null) put("last_name", "Informe o sobrenome.")
                }
                // Sem senha é o cadastro pelo Google: o e-mail já está confirmado e a conta nasce aqui.
                if (errors.isNotEmpty()) invalid(errors) else if (text("password") == null) signedIn() else codeSent()
            }
            method == "POST" && route == "signup/resend" -> codeSent()
            method == "POST" && route == "signup/verify" ->
                if (text("code") != CODE) invalid(mapOf("code" to "Código inválido. Confira o e-mail e tente de novo.")) else signedIn()
            else -> fail(404, "Endpoint não encontrado.")
        }
    }

    private fun codeSent() = ok(CodeSent.serializer(), CodeSent("Código enviado para ana@empresa.com.br.", "ana@empresa.com.br", 10, 60))

    private fun signedIn() = HttpResponse(
        200,
        buildJsonObject {
            put("status", "signed_in")
            put("token", "ods_exemplo_do_app")
            put("data", json.encodeToJsonElement(Me.serializer(), me()))
        }.toString().toByteArray(),
        mapOf("Content-Type" to "application/json"),
    )

    private fun status(status: String, vararg fields: Pair<String, String>) = HttpResponse(
        200,
        buildJsonObject {
            put("status", status)
            fields.forEach { (key, value) -> put(key, value) }
        }.toString().toByteArray(),
        mapOf("Content-Type" to "application/json"),
    )

    private fun invalid(errors: Map<String, String>, code: String? = null) = HttpResponse(
        422,
        buildJsonObject {
            put("message", errors.values.first())
            if (code != null) put("code", code)
            putJsonObject("errors") { errors.forEach { (field, text) -> putJsonArray(field) { add(JsonPrimitive(text)) } } }
        }.toString().toByteArray(),
        mapOf("Content-Type" to "application/json"),
    )

    private fun createEnvelope(body: ByteArray?): HttpResponse {
        created += 1
        val subject = field("subject", body) ?: "Novo envelope"
        val id = "9f000000-0000-4000-8000-%012d".format(created)
        val now = Instant.now()
        val firstName = field("recipients[0][name]", body)
        val row = EnvelopeRow(
            id, subject, "sent", "Em curso", firstName ?: "Destinatário", 0.0, firstName,
            SampleData.me.user.name, SampleData.me.user.id, now, now.plus(Duration.ofDays(30)),
        )
        rows.add(0, row)
        val template = details.getValue(SampleData.seeds[1].id)
        val detail = EnvelopeDetail(
            id = id, subject = subject, message = field("message", body), status = "sent", statusLabel = "Em curso",
            signingOrderEnabled = field("signing_order", body) == "1", currentRoutingOrder = 1, expireEnabled = true, category = null,
            sender = Person(SampleData.me.user.name, SampleData.me.user.email), voidReason = null, finalSha256 = null,
            originalSha256 = template.originalSha256, hasFinal = false, proofs = Proofs(null, null, false),
            createdAt = now, sentAt = now, expiresAt = row.expiresAt, updatedAt = now,
            documents = listOf(DocumentInfo(990 + created, "documento.pdf", 1, 1, SampleData.pdf.size.toLong())),
            recipients = listOf(
                Recipient(
                    id = 990, type = "signer", typeLabel = "Assina", name = firstName, email = field("recipients[0][email]", body), routingOrder = 1,
                    status = "sent", statusLabel = "Enviado", channel = field("recipients[0][channel]", body) ?: "email",
                    authMethod = field("recipients[0][auth_method]", body), requireTaxId = true, sentAt = now,
                ),
            ),
            permissions = Permissions(manage = true, send = false, resend = true, void = true, sign = false, audit = true),
            files = listOf("original"),
        )
        details[id] = detail
        return data(EnvelopeDetail.serializer(), detail, 201)
    }

    private fun envelopeAction(method: String, parts: List<String>): HttpResponse {
        val id = parts[1]
        val detail = details[id] ?: return fail(404, "Envelope não encontrado.")
        val action = parts.getOrNull(2).orEmpty()
        return when {
            method == "GET" && action.isEmpty() -> data(EnvelopeDetail.serializer(), detail)
            method == "POST" && action == "resend" -> data(EnvelopeDetail.serializer(), detail)
            method == "POST" && action == "void" -> {
                val voided = voided(detail)
                details[id] = voided
                rows = rows.map { if (it.id == id) it.copy(status = "voided", statusLabel = "Anulado", waitingFor = null, updatedAt = Instant.now()) else it }.toMutableList()
                data(EnvelopeDetail.serializer(), voided)
            }
            method == "POST" && action == "sign" ->
                if (!detail.permissions.sign) fail(404, "Não há assinatura sua aguardando neste envelope.")
                else data(SigningUrl.serializer(), SigningUrl("https://app.odsign.com.br/assinar/ExemploApp1"))
            method == "GET" && action == "audit-events" -> data(ListSerializer(br.com.odsign.core.models.AuditEvent.serializer()), SampleData.audit(id))
            method == "GET" && (action == "documents" || action == "files") -> {
                val name = if (action == "files" && parts.last() == "package") "provas.zip" else "${detail.displaySubject}.pdf"
                HttpResponse(200, SampleData.pdf, mapOf("Content-Type" to "application/pdf", "Content-Disposition" to "attachment; filename=\"$name\""))
            }
            else -> fail(404, "Endpoint não encontrado.")
        }
    }

    @Serializable
    private data class UpdateRequest(val action: String, val ids: List<Int>? = null)

    @Serializable
    private data class SigningUrl(val url: String)

    companion object {
        /** Código certo do servidor falso (senha nova e cadastro). */
        const val CODE = "123456"
        private const val SIGNUP = "cadastro-de-exemplo"
        private const val TWO_FACTOR = "desafio-de-exemplo"
        private const val RECOVERY = "abcd-efgh"
        private val RECOVERY_CODES = listOf("abcd-efgh", "ijkl-mnop", "qrst-uvwx", "yzab-cdef", "ghij-klmn", "opqr-stuv", "wxyz-abcd", "efgh-ijkl")

        fun field(name: String, body: ByteArray?): String? {
            val text = body?.toString(Charsets.UTF_8) ?: return null
            val marker = "name=\"$name\"\r\n\r\n"
            val start = text.indexOf(marker)
            if (start < 0) return null
            val rest = text.substring(start + marker.length)
            val end = rest.indexOf("\r\n")
            return if (end < 0) null else rest.substring(0, end)
        }

        fun voided(d: EnvelopeDetail): EnvelopeDetail = d.copy(
            status = EnvelopeStatus.VOIDED.raw, statusLabel = EnvelopeStatus.VOIDED.label, voidReason = "Anulado pelo app.",
            voidedAt = Instant.now(), updatedAt = Instant.now(),
            permissions = Permissions(manage = d.permissions.manage, send = false, resend = false, void = false, sign = false, audit = d.permissions.audit),
        )
    }
}

class MockTransport(private val store: MockStore = MockStore(), private val latencyMillis: Long = 0) : HttpTransport {
    override suspend fun send(request: HttpRequest): HttpResponse {
        if (latencyMillis > 0) delay(latencyMillis)
        val path = request.path
        val index = path.indexOf("/api/app/")
        require(index >= 0) { "Endereço fora da API do app: ${request.url}" }
        return store.handle(request.method, path.substring(index + "/api/app/".length), request.query, request.body)
    }
}

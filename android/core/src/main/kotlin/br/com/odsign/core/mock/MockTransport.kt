package br.com.odsign.core.mock

import br.com.odsign.core.api.HttpRequest
import br.com.odsign.core.api.HttpResponse
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.models.AppNotification
import br.com.odsign.core.models.DataEnvelope
import br.com.odsign.core.models.DeviceState
import br.com.odsign.core.models.DocumentInfo
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.HomeData
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.MessageResponse
import br.com.odsign.core.models.NotificationFilter
import br.com.odsign.core.models.NotificationPage
import br.com.odsign.core.models.NotificationSummary
import br.com.odsign.core.models.NotificationUpdate
import br.com.odsign.core.models.Page
import br.com.odsign.core.models.PageMeta
import br.com.odsign.core.models.Permissions
import br.com.odsign.core.models.Person
import br.com.odsign.core.models.Proofs
import br.com.odsign.core.models.Recipient
import br.com.odsign.core.models.SessionResponse
import kotlinx.coroutines.delay
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.serialization.KSerializer
import kotlinx.serialization.Serializable
import kotlinx.serialization.builtins.ListSerializer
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
        val open = notifications.filter { !it.archived && !it.read }
        return NotificationSummary(unseen = open.count { !it.seen }, unread = open.size)
    }

    private fun me(): Me = SampleData.me.copy(notifications = summary())

    private fun <T> ok(serializer: KSerializer<T>, value: T, status: Int = 200) =
        HttpResponse(status, json.encodeToString(serializer, value).toByteArray(), mapOf("Content-Type" to "application/json"))

    private fun <T> data(serializer: KSerializer<T>, value: T, status: Int = 200) = ok(DataEnvelope.serializer(serializer), DataEnvelope(value), status)

    private fun fail(status: Int, message: String) = ok(MessageResponse.serializer(), MessageResponse(message), status)

    suspend fun handle(method: String, path: String, query: Map<String, String>, body: ByteArray?): HttpResponse = mutex.withLock {
        val parts = path.split("/").filter { it.isNotEmpty() }
        val first = parts.firstOrNull().orEmpty()
        when {
            method == "POST" && first == "sessions" && parts.size == 1 -> ok(SessionResponse.serializer(), SessionResponse("ods_exemplo_do_app", me()), 201)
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
            method == "POST" && first == "envelopes" && parts.size == 1 -> createEnvelope(body)
            first == "envelopes" && parts.size >= 2 -> envelopeAction(method, parts)
            method == "GET" && first == "notifications" && parts.size == 1 -> {
                val filter = NotificationFilter.from(query["filter"]) ?: NotificationFilter.ALL
                val list = notifications.filter {
                    when (filter) {
                        NotificationFilter.ALL -> !it.archived
                        NotificationFilter.UNREAD -> !it.archived && !it.read
                        NotificationFilter.ARCHIVED -> it.archived
                    }
                }
                ok(NotificationPage.serializer(), NotificationPage(list, null, summary()))
            }
            method == "GET" && first == "notifications" && parts.size == 2 -> data(NotificationSummary.serializer(), summary())
            method == "POST" && first == "notifications" && parts.getOrNull(1) == "seen" -> {
                notifications = notifications.map { it.marking(read = it.read) }
                data(NotificationSummary.serializer(), summary())
            }
            method == "POST" && first == "notifications" && parts.getOrNull(1) == "update" -> {
                val request = json.decodeFromString(UpdateRequest.serializer(), body?.toString(Charsets.UTF_8) ?: "{}")
                val targets = (request.ids ?: notifications.map { it.id }).toSet()
                notifications = notifications.map { item ->
                    if (item.id !in targets) {
                        item
                    } else {
                        when (request.action) {
                            "read" -> item.marking(read = true)
                            "unread" -> item.marking(read = false)
                            "archive" -> item.marking(read = true, archived = true)
                            else -> item.marking(archived = false)
                        }
                    }
                }
                ok(NotificationUpdate.serializer(), NotificationUpdate(targets.toList(), summary()))
            }
            else -> fail(404, "Endpoint não encontrado.")
        }
    }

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

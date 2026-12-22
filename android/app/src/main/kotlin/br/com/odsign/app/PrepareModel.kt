package br.com.odsign.app

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.api.SendKey
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.EnvelopeDraft
import br.com.odsign.core.models.RecentRecipient
import br.com.odsign.core.models.UploadFile

/** O envelope em montagem em Preparar; [whatsapp] é o Aceite via WhatsApp, e o modo do rascunho é o único que vale. */
class PrepareModel(whatsapp: Boolean = false) {
    var draft by mutableStateOf(EnvelopeDraft(whatsapp = whatsapp))
    var recent by mutableStateOf<List<RecentRecipient>>(emptyList())
    var sending by mutableStateOf(false)
    var attempted by mutableStateOf(false)
    var error by mutableStateOf<String?>(null)
    var created by mutableStateOf<EnvelopeDetail?>(null)
    var subjectEdited = false

    /** A última tentativa ficou sem resposta: o envelope pode ter saído. */
    var unanswered by mutableStateOf(false)
    private val sendKey = SendKey<EnvelopeDraft>()

    val isDirty: Boolean get() = draft.files.isNotEmpty() || draft.recipients.isNotEmpty() || draft.subject.isNotEmpty()

    fun add(file: UploadFile) {
        draft = draft.copy(files = draft.files + file)
        if (!subjectEdited && draft.subject.isEmpty()) {
            draft = draft.copy(subject = file.baseName.take(100))
        }
    }

    fun upsert(recipient: DraftRecipient) {
        val index = draft.recipients.indexOfFirst { it.id == recipient.id }
        draft = draft.copy(recipients = if (index >= 0) draft.recipients.toMutableList().also { it[index] = recipient } else draft.recipients + recipient)
    }

    fun remove(id: String) {
        draft = draft.copy(recipients = draft.recipients.filterNot { it.id == id })
    }

    fun move(from: Int, to: Int) {
        if (to !in draft.recipients.indices) return
        draft = draft.copy(recipients = draft.recipients.toMutableList().also { it.add(to, it.removeAt(from)) })
    }

    suspend fun loadRecent(app: AppModel) {
        recent = runCatching { app.api.recentRecipients() }.getOrDefault(emptyList())
    }

    suspend fun send(app: AppModel) {
        attempted = true
        error = null
        if (draft.problems(app.me?.capabilities).isNotEmpty()) return
        sending = true
        try {
            created = app.api.createEnvelope(draft, sendKey.of(draft))
            app.incrementSent()
            app.refreshSummary()
        } catch (failure: Exception) {
            unanswered = failure == ApiError.NoAnswer
            error = app.sendingMessage(failure)
        } finally {
            sending = false
        }
    }
}

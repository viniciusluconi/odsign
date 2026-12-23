package br.com.odsign.app

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.api.SendKey
import br.com.odsign.core.domain.DraftStage
import br.com.odsign.core.domain.PlainText
import br.com.odsign.core.models.Contact
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.EnvelopeDraft
import br.com.odsign.core.models.RecentRecipient
import br.com.odsign.core.models.UploadFile
import kotlinx.coroutines.CancellationException

/** O envelope em montagem em Preparar; [whatsapp] é o Aceite via WhatsApp, e o modo do rascunho é o único que vale. */
class PrepareModel(whatsapp: Boolean = false) {
    var draft by mutableStateOf(EnvelopeDraft(whatsapp = whatsapp))
        private set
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
    val stage: DraftStage
        get() = when {
            sending -> DraftStage.SENDING
            created != null -> DraftStage.NONE
            else -> if (isDirty) DraftStage.EDITING else DraftStage.EMPTY
        }

    /** O que se perde ao descartar; depois de um envio sem resposta, o envelope pode ter saído. */
    val discardMessage: String
        get() = if (unanswered) {
            "O envelope pode ter saído na última tentativa: confira em Envelopes. O que está nesta tela será descartado."
        } else {
            "Os documentos e destinatários escolhidos não serão enviados."
        }

    /** Muda o envelope. Com o envio em curso, nada muda: o que está na tela é o que está saindo. */
    fun edit(change: (EnvelopeDraft) -> EnvelopeDraft) {
        if (!sending) draft = change(draft)
    }

    fun add(file: UploadFile) = edit {
        val subject = if (!subjectEdited && it.subject.isEmpty()) PlainText.limited(file.baseName, PlainText.SUBJECT) else it.subject
        it.copy(files = it.files + file, subject = subject)
    }

    fun upsert(recipient: DraftRecipient) = edit { draft ->
        val people = draft.recipients.toMutableList()
        val index = people.indexOfFirst { it.id == recipient.id }
        if (index >= 0) people[index] = recipient else people += recipient
        draft.copy(recipients = people)
    }

    fun remove(id: String) = edit { draft -> draft.copy(recipients = draft.recipients.filterNot { it.id == id }) }

    fun move(from: Int, to: Int) {
        if (to !in draft.recipients.indices) return
        edit { draft -> draft.copy(recipients = draft.recipients.toMutableList().also { it.add(to, it.removeAt(from)) }) }
    }

    suspend fun loadRecent(app: AppModel) {
        recent = runCatching { app.api.recentRecipients() }.getOrDefault(emptyList())
    }

    /** Os contatos da conta com o nome digitado; sem resposta, a pessoa segue digitando. */
    suspend fun suggestContacts(app: AppModel, text: String): List<Contact> {
        if (app.me?.features?.contacts?.available != true) return emptyList()
        return try {
            app.api.suggestedContacts(text)
        } catch (failure: CancellationException) {
            throw failure
        } catch (_: Exception) {
            emptyList()
        }
    }

    /** Envia pelo processo do app ([AppModel.launch]): se Preparar fechar no meio, a pessoa fica sabendo como terminou. */
    suspend fun send(app: AppModel) {
        attempted = true
        error = null
        if (sending || draft.problems(app.me?.capabilities).isNotEmpty()) return
        sending = true
        try {
            created = app.api.createEnvelope(draft, sendKey.of(draft))
            // Saiu: o que vem agora é só atualizar os contadores, e a tela já é a da confirmação.
            sending = false
            if (app.newEnvelope?.model !== this) app.show("Envelope enviado.")
            app.incrementSent()
            app.refreshSummary()
        } catch (failure: Exception) {
            // Uma tentativa sem resposta pode ter saído, seja qual for o erro das seguintes.
            unanswered = unanswered || failure == ApiError.NoAnswer
            val text = app.sendingMessage(failure)
            error = text
            if (app.state == SessionState.SignedIn && app.newEnvelope?.model !== this) app.show(text, isError = true)
        } finally {
            sending = false
        }
        app.sendingFinished(this)
    }
}

package br.com.odsign.app

import android.os.SystemClock
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.domain.AiFill
import br.com.odsign.core.models.AiMention
import br.com.odsign.core.models.AiReading
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay

/**
 * Preencher com IA em Preparar (24/12/2026, docs/integracoes/anthropic.md), como no site: a cada documento adicionado, a pergunta; com o
 * sim, os documentos vão só para a leitura, e as pessoas entram uma a uma para conferir. Falhou, demorou ou a pessoa cancelou, a
 * tela segue no preenchimento manual.
 */
class AiFillModel(private val prepare: PrepareModel) {
    enum class Status { IDLE, READING, DONE, FAILED }

    var status by mutableStateOf(Status.IDLE)
        private set
    var error by mutableStateOf<String?>(null)
        private set
    var documentType by mutableStateOf<String?>(null)
        private set

    /** Quem assina e não coube no envelope. */
    var omitted by mutableIntStateOf(0)
        private set
    var mentioned by mutableStateOf<List<AiMention>>(emptyList())
        private set
    var step by mutableIntStateOf(0)
        private set

    /** Entrou um documento e a pergunta ainda não teve resposta; a que chega com a IA lendo espera ela terminar. */
    private var asking by mutableStateOf(false)

    /** As pessoas estão entrando na lista, uma a uma: Enviar espera a última. */
    var applying by mutableStateOf(false)
        private set
    private var job: Job? = null

    /** O relógio da espera (os testes o adiantam). */
    internal var now: () -> Long = SystemClock::uptimeMillis

    fun documentAdded() {
        asking = true
    }

    /**
     * A janela está aberta: há o que perguntar, a IA está disponível, todos os arquivos escolhidos já entraram e o servidor aceita
     * todos.
     */
    fun isAsking(app: AppModel): Boolean = asking && app.me?.features?.aiRecipients?.available == true && status != Status.READING && !applying &&
        !prepare.isAdding && !prepare.sending && prepare.created == null && prepare.draft.canBeRead(app.me?.capabilities)

    /** Preencher manualmente, na pergunta: ela não volta até entrar outro documento. */
    fun decline() {
        asking = false
    }

    /** Preencher com IA. A leitura vai até o fim no processo do app, e para se este envelope sair da tela. */
    fun accept(app: AppModel) {
        if (status == Status.READING || applying) return
        asking = false
        error = null
        step = 0
        status = Status.READING
        job = app.launch { read(app) }
    }

    /** Preencher manualmente durante a leitura, ou o envelope saiu: o que chegar depois é descartado. */
    fun cancel() {
        if (status != Status.READING) return
        status = Status.IDLE
        job?.cancel()
    }

    fun add(mention: AiMention, app: AppModel) {
        val people = AiFill.adding(mention, prepare.draft.recipients, app.me?.capabilities, prepare.draft.whatsapp) ?: return
        prepare.edit { it.copy(recipients = people) }
        mentioned = mentioned - mention
    }

    private suspend fun read(app: AppModel) {
        var id: Int? = null
        try {
            val started = app.api.startAiReading(prepare.draft)
            id = started.id
            val reading = wait(started, app) ?: return
            if (reading.isDone) apply(reading, app) else fail(reading.error)
        } catch (cancelled: CancellationException) {
            throw cancelled
        } catch (refused: ApiError.Validation) {
            // O arquivo não se lê ou as leituras do mês acabaram: perguntar de novo daria no mesmo.
            fail(refused.message)
        } catch (failure: Exception) {
            // Sem rede ou sem resposta: a pergunta volta, para tentar de novo.
            status = Status.IDLE
            asking = true
            app.show(failure)
        } finally {
            app.launch {
                id?.let { runCatching { app.api.deleteAiReading(it) } }
                // As leituras que restam no mês decidem se a próxima pergunta aparece.
                app.refreshAccount()
            }
        }
    }

    /** Consulta até a resposta; nula quando o envelope saiu da tela. O tempo máximo conta também o das consultas, que na rede ruim demoram. */
    private suspend fun wait(started: AiReading, app: AppModel): AiReading? {
        var reading = started
        val start = now()
        while (reading.isReading) {
            delay(AiFill.POLL_MILLIS)
            if (app.newEnvelope?.model !== prepare) {
                status = Status.IDLE
                return null
            }
            val elapsed = now() - start
            if (elapsed >= AiFill.TIMEOUT_MILLIS) return started.copy(status = "failed")
            step = AiFill.step(elapsed)
            try {
                reading = app.api.aiReading(started.id, (AiFill.TIMEOUT_MILLIS - elapsed).coerceIn(1_000, 30_000).toInt())
            } catch (_: ApiError.Offline) {
                // Falha de rede passageira: tenta de novo na próxima vez (o tempo máximo ainda vale).
            } catch (_: ApiError.NoAnswer) {
            }
        }
        return reading
    }

    private suspend fun apply(reading: AiReading, app: AppModel) {
        applying = true
        try {
            status = Status.DONE
            documentType = reading.documentType
            omitted = reading.omitted
            mentioned = reading.mentioned
            error = if (reading.recipients.isEmpty()) AiFill.NOBODY else null
            for (suggestion in reading.recipients) {
                val people = AiFill.adding(suggestion, prepare.draft.recipients, app.me?.user, app.me?.capabilities, prepare.draft.whatsapp)
                if (people == null) omitted += 1 else prepare.edit { it.copy(recipients = people) }
                delay(ENTER_MILLIS)
            }
        } finally {
            applying = false
        }
    }

    private fun fail(message: String?) {
        status = Status.FAILED
        error = message ?: AiFill.FAILED
    }

    private companion object {
        /** O intervalo entre uma pessoa e outra, para dar para acompanhar. */
        const val ENTER_MILLIS = 150L
    }
}

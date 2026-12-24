package br.com.odsign.app

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import br.com.odsign.app.auth.AuthModel
import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.api.EndedSessionStore
import br.com.odsign.core.api.MemoryEndedSessionStore
import br.com.odsign.core.auth.DeepLink
import br.com.odsign.core.domain.Arrivals
import br.com.odsign.core.domain.DraftStage
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.domain.SessionStage
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.Folder
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.NotificationSummary
import br.com.odsign.core.models.SessionResponse
import br.com.odsign.core.models.UploadFile
import java.io.File
import java.time.Instant
import java.util.UUID
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Job
import kotlinx.coroutines.launch
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock

sealed class SessionState {
    data object Launching : SessionState()
    data object SignedOut : SessionState()
    data object SignedIn : SessionState()

    /** Conta ou usuário parado: o aparelho continua conectado e volta quando a conta for reativada. */
    data class Inactive(val message: String) : SessionState()

    /** O app está abaixo da versão mínima: só atualizando na loja. */
    data class UpdateRequired(val message: String) : SessionState()
}

/** Páginas da gaveta lateral (os itens do menu lateral do web, 16/12/2026). */
enum class Destination { HOME, ENVELOPES, WHATSAPP, TEMPLATES, CONTACTS, REPORTS, SETTINGS }

/** Seções de Configurações que a API do app tem (as do web, na mesma ordem). */
enum class SettingsSection(val title: String, val icon: String) {
    PROFILE("Meu perfil", "CircleUser"),
    SECURITY("Segurança", "ShieldLock"),
    NOTIFICATIONS("Notificações", "Bell"),
    HELP("Ajuda e informações", "CircleHelp"),
}

/** Telas empilhadas sobre a página da gaveta (o cabeçalho troca o Menu pela seta Voltar). */
sealed class Route {
    data class Envelope(val id: String) : Route()
    data class Audit(val id: String) : Route()
    data class Template(val id: String) : Route()
    data object Notifications : Route()
    data object Search : Route()
    data class Settings(val section: SettingsSection) : Route()
    data object DeleteAccount : Route()
}

/** Pedido para abrir Preparar (com o arquivo que veio do "Compartilhar", quando houver), com o envelope em montagem. */
data class NewEnvelopeRequest(
    val file: UploadFile? = null,
    val pick: Boolean = false,
    /** Aceite via WhatsApp: Preparar no modo WhatsApp (um documento, cada pessoa pelo celular). */
    val whatsapp: Boolean = false,
    val id: String = UUID.randomUUID().toString(),
) {
    val model = PrepareModel(whatsapp).apply { file?.let(::add) }
    private var picked = false

    /** A escolha dos arquivos abre uma vez só, também se a tela for desenhada de novo. */
    fun takePick(): Boolean = (pick && !picked).also { picked = true }
}

data class Toast(val message: String, val isError: Boolean = false, val id: String = UUID.randomUUID().toString())

/** Documento aberto na prévia (o Quick Look do iPhone). */
data class PreviewDocument(val title: String, val file: File)

/** Guarda simples de preferências (SharedPreferences no app; em memória nos testes). */
interface Preferences {
    fun bool(key: String): Boolean
    fun int(key: String): Int
    fun string(key: String): String?
    fun set(key: String, value: Any?)
}

/** Token do aparelho guardado com uma chave do Android Keystore (o Keychain do iPhone). */
interface TokenStore {
    fun read(): String?
    fun save(token: String)
    fun delete()
}

/** Plataforma: o que depende do Android (push, biometria, avaliação da loja), trocado por falsos nos testes. */
interface Platform {
    val deviceName: String
    val deviceUpdate: DeviceUpdate
    val pushConfigured: Boolean
    fun pushPermissionGranted(): Boolean
    fun requestPushToken(onToken: (String) -> Unit)

    /** Desliga o push no próprio aparelho: ao sair, os avisos param mesmo que o servidor ainda não saiba. */
    fun stopPush()
    fun clearNotifications()

    /** Apaga os documentos que a prévia e o compartilhar deixaram no aparelho. */
    fun clearFiles()
    fun canUseDeviceLock(): Boolean
    val biometryName: String
}

/** Resultado do Continuar com o Google: o ID token, a pessoa fechou a janela (sem erro) ou uma falha com o texto. */
sealed class GoogleSignInResult {
    data class Token(val idToken: String) : GoogleSignInResult()
    data object Cancelled : GoogleSignInResult()
    data class Failed(val message: String) : GoogleSignInResult()
}

/** Continuar com o Google: o Credential Manager no app (CredentialManagerGoogleSignIn), um falso nos testes. */
fun interface GoogleSignIn {
    suspend fun idToken(serverClientId: String): GoogleSignInResult
}

/** Estado do app: sessão, quem está logado, contadores, a página da gaveta com a pilha de telas e os links que abrem uma tela. */
class AppModel(
    val api: ApiClient,
    val isMock: Boolean,
    private val scope: CoroutineScope,
    private val prefs: Preferences,
    private val tokens: TokenStore,
    private val platform: Platform,
    val baseUrl: String,
    private val clock: () -> Long = System::currentTimeMillis,
    private val ended: EndedSessionStore = MemoryEndedSessionStore(),
) {
    var state by mutableStateOf<SessionState>(SessionState.Launching)
    var me by mutableStateOf<Me?>(null)
    var summary by mutableStateOf(NotificationSummary.ZERO)

    /** A página escolhida na gaveta e as telas abertas por cima dela. */
    var destination by mutableStateOf(Destination.HOME)
    val stack = mutableStateListOf<Route>()

    /** A situação escolhida na lista de envelopes fica guardada ao trocar de página ou voltar de um envelope. */
    var envelopesFilter by mutableStateOf(EnvelopeFilter.ALL)

    /** Pasta escolhida no submenu de Envelopes (no lugar da situação), ou nula. */
    var envelopesFolder by mutableStateOf<Folder?>(null)
    var newEnvelope by mutableStateOf<NewEnvelopeRequest?>(null)
    var preview by mutableStateOf<PreviewDocument?>(null)

    /** Telas de login, cadastro e senha nova (sem navegador); a entrada termina em [signedIn]. */
    val auth = AuthModel(api, { platform.deviceUpdate }, ::signedIn, ::stopped)

    var toast by mutableStateOf<Toast?>(null)

    var isLocked by mutableStateOf(false)
    var lockEnabled by mutableStateOf(if (isMock) false else prefs.bool(LOCK_KEY))
        private set

    /** Envelopes enviados pelo app (para pedir a avaliação na Play Store só depois de alguns sucessos). */
    var sentCount by mutableIntStateOf(prefs.int(SENT_KEY))
        private set

    /** Pede a permissão das notificações (a Activity mostra o pedido do sistema). */
    var pushPermissionRequest by mutableIntStateOf(0)

    /** O que chegou de fora do app e ainda não pôde abrir ([Arrivals]). */
    private var waitingLink: DeepLink? = null
    private val waitingFiles = mutableStateListOf<UploadFile>()

    /** Os documentos que abrem depois do envelope em montagem. */
    val waitingNotice: String? get() = Arrivals.waitingNotice(waitingFiles.map { it.filename })

    /** Os envelopes abertos neste aparelho e a última mudança de cada um: a linha antiga deles numa lista não vale mais. */
    private val seen = mutableMapOf<String, Instant>()

    fun saw(envelope: EnvelopeDetail) {
        envelope.updatedAt?.let { seen[envelope.id] = it }
    }

    fun isStale(row: EnvelopeRow): Boolean = row.updatedAt?.let { it < (seen[row.id] ?: it) } ?: false

    /** Link ou aviso tocado com um envelope em montagem: Preparar pergunta antes de descartar. */
    var linkToConfirm by mutableStateOf<DeepLink?>(null)

    /** O envelope em montagem quando a sessão caiu, com o usuário dele: volta se a mesma pessoa entrar de novo. */
    private var keptEnvelope: Pair<Int, NewEnvelopeRequest>? = null

    /** Os arquivos que esperavam quando a sessão caiu, com o dono: o que chega depois, na entrada, é de quem entrar. */
    private var keptFiles: Pair<Int, List<UploadFile>>? = null
    private var loadingAccount = false
    private val logouts = Mutex()
    private var backgroundedAt: Long? = null

    val biometryName: String get() = platform.biometryName

    /** Trabalho que vai até o fim mesmo se a tela fechar (o envio de um envelope). */
    fun launch(block: suspend () -> Unit): Job = scope.launch { block() }

    fun updateLockEnabled(value: Boolean) {
        lockEnabled = value
        prefs.set(LOCK_KEY, value)
    }

    fun incrementSent() {
        sentCount += 1
        prefs.set(SENT_KEY, sentCount)
    }

    // Sessão

    /** Abertura do app: com o token guardado, confere a conta; sem ele, a tela de login. */
    suspend fun start() {
        if (state != SessionState.Launching) return
        platform.clearFiles()
        launch { finishLogouts() }
        if (isMock) {
            me = SampleData.me
            summary = SampleData.me.notifications
            state = SessionState.SignedIn
            openWaiting()
            return
        }
        if (tokens.read() == null) {
            state = SessionState.SignedOut
            return
        }
        isLocked = lockEnabled && platform.canUseDeviceLock()
        try {
            loadMe()
            state = SessionState.SignedIn
            openWaiting()
            registerForPushIfAllowed()
        } catch (_: ApiError.Unauthorized) {
            sessionEnded()
        } catch (error: Exception) {
            if (stopped(error)) return
            // Sem rede: entra com o que der; as telas mostram o erro e tentam de novo, e a conta também (ensureAccount).
            state = SessionState.SignedIn
            openWaiting()
        }
    }

    /**
     * Entrou sem rede: carrega a conta que faltou e abre o que esperava por ela. Chamado ao carregar o Início (também ao
     * puxar para atualizar), ao abrir a gaveta e ao voltar para o app; com a conta carregada, não faz nada.
     */
    suspend fun ensureAccount() {
        if (state != SessionState.SignedIn || me != null || loadingAccount) return
        loadingAccount = true
        try {
            loadMe()
            openWaiting()
            registerForPushIfAllowed()
        } catch (error: CancellationException) {
            throw error
        } catch (error: Exception) {
            message(error)
        } finally {
            loadingAccount = false
        }
    }

    /** Entrou (senha, Google, senha nova ou cadastro): guarda o token no Keystore e abre o app. */
    private suspend fun signedIn(session: SessionResponse) {
        tokens.save(session.token)
        me = session.data
        prefs.set(PERSON_KEY, session.data.user.id)
        summary = session.data.notifications
        state = SessionState.SignedIn
        keptEnvelope?.let { (person, request) ->
            request.model.error = null
            if (person == session.data.user.id) newEnvelope = request
        }
        keptEnvelope = null
        keptFiles?.let { (person, files) -> if (person == session.data.user.id) waitingFiles.addAll(0, files) }
        keptFiles = null
        openWaiting()
        requestPushPermission()
        launch { finishLogouts() }
    }

    /** Sair vale na hora, com ou sem rede: o aparelho esquece a conta e desliga o push; o servidor fica sabendo em seguida. */
    fun signOut() {
        // Sair não depende de guardar a sessão para encerrar no servidor.
        if (!isMock) runCatching { api.currentSession()?.let { ended.saveEnded(ended.loadEnded() + it) } }
        waitingLink = null
        waitingFiles.clear()
        keptEnvelope = null
        keptFiles = null
        forgetSession()
        launch { finishLogouts() }
    }

    /** Encerra no servidor as sessões que já saíram deste aparelho; a que ficou sem rede tenta de novo ao abrir e ao voltar ao app. */
    private suspend fun finishLogouts() = logouts.withLock {
        for (session in ended.loadEnded()) {
            // Sem rede, o Firebase também não desligou o push: repete junto.
            if (!hasSession) platform.stopPush()
            if (api.end(session)) ended.saveEnded(ended.loadEnded() - session)
        }
    }

    /** Há uma conta neste aparelho (o aviso que chega depois de sair não aparece). */
    val hasSession: Boolean get() = isMock || tokens.read() != null

    /** A sessão terminou no servidor: a entrada diz o motivo, e o envelope em montagem espera a mesma pessoa voltar. */
    private fun sessionEnded() {
        if (state == SessionState.SignedOut) return
        // Aberto sem rede, a conta não carregou: o que chegou é de quem usou o app por último.
        val person = me?.user?.id ?: prefs.int(PERSON_KEY)
        val open = newEnvelope?.takeIf { it.model.stage == DraftStage.EDITING || it.model.stage == DraftStage.SENDING }
        forgetSession()
        if (open != null) keptEnvelope = person to open
        if (waitingFiles.isNotEmpty()) {
            keptFiles = person to waitingFiles.toList()
            waitingFiles.clear()
        }
        auth.error = ApiError.Unauthorized.message
    }

    private fun forgetSession() {
        tokens.delete()
        me = null
        seen.clear()
        summary = NotificationSummary.ZERO
        stack.clear()
        destination = Destination.HOME
        newEnvelope = null
        linkToConfirm = null
        preview = null
        isLocked = false
        auth.reset()
        state = SessionState.SignedOut
        if (!isMock) platform.stopPush()
        platform.clearNotifications()
        platform.clearFiles()
    }

    suspend fun loadMe() {
        val fresh = api.me()
        me = fresh
        prefs.set(PERSON_KEY, fresh.user.id)
        summary = fresh.notifications
    }

    /** Relê a conta sem incomodar a pessoa: sem resposta, fica o que já estava. */
    suspend fun refreshAccount() {
        if (state != SessionState.SignedIn || isMock) return
        runCatching { loadMe() }.onFailure { if (it is CancellationException) throw it }
    }

    /** Conta parada e app desatualizado trocam de tela, já com o motivo. */
    private fun stopped(error: Throwable): Boolean {
        state = when (error) {
            is ApiError.Inactive -> SessionState.Inactive(error.text)
            is ApiError.UpdateRequired -> SessionState.UpdateRequired(error.text)
            else -> return false
        }
        return true
    }

    /** Tela de conta parada ou de atualização: tenta de novo. */
    suspend fun retryInactive() {
        try {
            if (hasSession) {
                loadMe()
                state = SessionState.SignedIn
                openWaiting()
            } else {
                // Sem conta no aparelho, a versão é conferida nas opções de entrar.
                api.authOptions(PLATFORM)
                state = SessionState.SignedOut
            }
        } catch (error: Exception) {
            show(error)
        }
    }

    /** Texto do erro para a tela; token revogado leva ao login e conta parada, ao aviso. */
    fun message(error: Throwable): String {
        // A tela mudou e o pedido dela foi cancelado: não é erro, e quem chamou termina aqui.
        if (error is CancellationException) throw error
        if (error is ApiError) {
            if (error is ApiError.Unauthorized) sessionEnded() else stopped(error)
            return error.message
        }
        return "Algo deu errado. Tente de novo."
    }

    /** O texto do erro ao enviar um envelope: sem a resposta do servidor, ele pode ter saído. */
    fun sendingMessage(error: Throwable): String {
        val text = message(error)
        return (error as? ApiError)?.sendingMessage ?: text
    }

    fun show(error: Throwable) {
        val text = message(error)
        val changedScreen = error is ApiError.Unauthorized || error is ApiError.Inactive || error is ApiError.UpdateRequired
        if (!changedScreen) show(text, isError = true)
    }

    fun show(message: String, isError: Boolean = false) {
        toast = Toast(message, isError)
    }

    // Contadores e push

    suspend fun refreshSummary() {
        if (state != SessionState.SignedIn) return
        runCatching { api.notificationSummary() }.onSuccess { summary = it }
    }

    /** Pede a permissão das notificações (uma vez; o push nunca é obrigatório para usar o app). */
    fun requestPushPermission() {
        if (isMock) return
        if (platform.pushPermissionGranted()) {
            pushPermissionResult(true)
        } else {
            pushPermissionRequest += 1
        }
    }

    /** Resposta do pedido de permissão: o servidor fica sabendo e, com o Firebase configurado, recebe o token. */
    fun pushPermissionResult(granted: Boolean) {
        if (isMock) return
        scope.launch { runCatching { api.updateDevice(DeviceUpdate(platform = PLATFORM, pushEnabled = granted)) } }
        if (granted) {
            registerForPushIfAllowed()
        }
    }

    fun registerForPushIfAllowed() {
        if (isMock || !platform.pushConfigured || !platform.pushPermissionGranted()) return
        platform.requestPushToken { token -> registerPushToken(token) }
    }

    fun registerPushToken(token: String) {
        if (isMock || tokens.read() == null) return
        val update = platform.deviceUpdate.copy(pushToken = token, pushEnvironment = "production", pushEnabled = true)
        scope.launch { runCatching { api.updateDevice(update) } }
    }

    /** Chegou um push com o app aberto: os contadores mudam na hora. */
    fun notificationArrived() {
        scope.launch { refreshSummary() }
    }

    // Navegação

    private val sessionStage: SessionStage
        get() = when (state) {
            SessionState.Launching -> SessionStage.STARTING
            SessionState.SignedOut -> SessionStage.SIGNED_OUT
            is SessionState.Inactive, is SessionState.UpdateRequired -> SessionStage.SUSPENDED
            SessionState.SignedIn -> if (me == null) SessionStage.WITHOUT_ACCOUNT else SessionStage.READY
        }

    private val draftStage: DraftStage get() = newEnvelope?.model?.stage ?: DraftStage.NONE

    fun open(link: DeepLink) {
        when (Arrivals.link(sessionStage, draftStage)) {
            Arrivals.Link.OPEN -> show(link)
            Arrivals.Link.WAIT -> waitingLink = link
            Arrivals.Link.ASK -> linkToConfirm = link
        }
    }

    /** A pessoa escolheu descartar o envelope em montagem para abrir o que tocou. */
    fun discardAndOpen(link: DeepLink) {
        linkToConfirm = null
        newEnvelope = null
        open(link)
        openWaiting()
    }

    /** Preparar fechou, com o envelope enviado ou descartado: abre o que esperava por isso. */
    fun closeEnvelope() {
        newEnvelope = null
        openWaiting()
    }

    private fun show(link: DeepLink) {
        when (link) {
            is DeepLink.Envelope -> {
                newEnvelope = null
                destination = Destination.ENVELOPES
                stack.clear()
                stack.add(Route.Envelope(link.id))
            }
            DeepLink.Notifications -> {
                newEnvelope = null
                stack.clear()
                stack.add(Route.Notifications)
            }
            DeepLink.Home -> navigate(Destination.HOME)
        }
    }

    /** Abre o link e os arquivos que esperavam a conta, a entrada ou o fim de um envio. */
    private fun openWaiting() {
        waitingLink?.let {
            waitingLink = null
            open(it)
        }
        // Com um envelope em montagem na tela (o envio dele falhou, ou ele voltou com a sessão), o arquivo que chegou depois é de
        // outro envio: espera este sair ou fechar.
        if (draftStage == DraftStage.EDITING || draftStage == DraftStage.SENDING) return
        val files = waitingFiles.toList()
        waitingFiles.clear()
        files.forEach(::receivedFile)
    }

    /** Um envio terminou: abre o que chegou no meio dele, e a confirmação do envio vira um aviso. Se ele falhou, os arquivos esperam. */
    fun sendingFinished(model: PrepareModel) {
        if (waitingLink == null && waitingFiles.isEmpty()) return
        if (model.created != null) show("Envelope enviado.")
        openWaiting()
    }

    /** Abre uma tela por cima da página atual (a mesma tela no topo não abre de novo). */
    fun push(route: Route) {
        if (stack.lastOrNull() != route) stack.add(route)
    }

    /** Escolha na gaveta: a página, sem as telas que estavam por cima. */
    fun navigate(to: Destination) {
        stack.clear()
        destination = to
    }

    /** Volta uma tela (botão voltar do Android e a seta do cabeçalho); falso quando não há o que voltar. */
    fun back(): Boolean {
        preview?.let {
            preview = null
            return true
        }
        if (stack.isNotEmpty()) {
            stack.removeAt(stack.lastIndex)
            return true
        }
        if (destination != Destination.HOME) {
            destination = Destination.HOME
            return true
        }
        return false
    }

    /** Arquivo do "Compartilhar"/"Abrir com" de outro app. */
    fun receivedFile(file: UploadFile?) {
        if (file == null) {
            toast = Toast("Não foi possível abrir o arquivo.", isError = true)
            return
        }
        // Compartilhou de novo o que já está esperando: ele não entra no envelope aberto, que é de outra pessoa.
        val notice = waitingNotice
        if (notice != null && draftStage != DraftStage.NONE && waitingFiles.any { it.filename == file.filename && it.data.contentEquals(file.data) }) {
            show(notice)
            return
        }
        val step = Arrivals.file(sessionStage, draftStage, me?.user?.canSend == true)
        when {
            step == Arrivals.File.START -> startNewEnvelope(file)
            step == Arrivals.File.ADD -> newEnvelope?.model?.add(file)
            step.waits -> waitingFiles += file
        }
        step.message?.let { show(it, isError = step == Arrivals.File.REFUSE) }
        if (step == Arrivals.File.WAIT_FOR_CONNECTION) launch { ensureAccount() }
    }

    /** Abre Enviar documento (Preparar); [pick] já abre a escolha dos arquivos (a área de envio do Início). */
    fun startNewEnvelope(file: UploadFile? = null, pick: Boolean = false, whatsapp: Boolean = false) {
        val user = me?.user
        if (user?.canSend != true) {
            show(if (user == null) ApiError.Offline.message else Arrivals.File.REFUSE.message!!, isError = true)
            return
        }
        newEnvelope = NewEnvelopeRequest(file, pick = pick && file == null, whatsapp = whatsapp)
    }

    fun showEnvelopes(filter: EnvelopeFilter) {
        envelopesFilter = filter
        envelopesFolder = null
        navigate(Destination.ENVELOPES)
    }

    /** Uma pasta da pessoa no submenu de Envelopes. */
    fun showFolder(folder: Folder) {
        envelopesFolder = folder
        navigate(Destination.ENVELOPES)
    }

    // Bloqueio com a biometria

    fun onBackground() {
        backgroundedAt = clock()
    }

    fun onForeground() {
        val since = backgroundedAt
        if (lockEnabled && state == SessionState.SignedIn && since != null && clock() - since > LOCK_AFTER_MILLIS && platform.canUseDeviceLock()) {
            isLocked = true
        }
        backgroundedAt = null
        scope.launch {
            ensureAccount()
            refreshSummary()
        }
        launch { finishLogouts() }
    }

    fun unlocked() {
        isLocked = false
    }

    companion object {
        const val PLATFORM = "android"
        const val LOCK_KEY = "appLockEnabled"
        const val SENT_KEY = "sentFromApp"
        const val PERSON_KEY = "lastPerson"
        const val LOCK_AFTER_MILLIS = 30_000L
    }
}

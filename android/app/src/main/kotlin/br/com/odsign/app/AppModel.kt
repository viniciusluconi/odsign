package br.com.odsign.app

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import br.com.odsign.app.auth.AuthModel
import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.auth.DeepLink
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.Folder
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.NotificationSummary
import br.com.odsign.core.models.SessionResponse
import br.com.odsign.core.models.UploadFile
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Job
import kotlinx.coroutines.launch
import java.io.File
import java.util.UUID

sealed class SessionState {
    data object Launching : SessionState()
    data object SignedOut : SessionState()
    data object SignedIn : SessionState()

    /** Conta ou usuário parado: o aparelho continua conectado e volta quando a conta for reativada. */
    data class Inactive(val message: String) : SessionState()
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
    fun clearNotifications()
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
    val auth = AuthModel(api, { platform.deviceUpdate }, ::signedIn)

    var toast by mutableStateOf<Toast?>(null)

    var isLocked by mutableStateOf(false)
    var lockEnabled by mutableStateOf(if (isMock) false else prefs.bool(LOCK_KEY))
        private set

    /** Envelopes enviados pelo app (para pedir a avaliação na Play Store só depois de alguns sucessos). */
    var sentCount by mutableIntStateOf(prefs.int(SENT_KEY))
        private set

    /** Pede a permissão das notificações (a Activity mostra o pedido do sistema). */
    var pushPermissionRequest by mutableIntStateOf(0)

    private var pendingLink: DeepLink? = null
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
        if (isMock) {
            me = SampleData.me
            summary = SampleData.me.notifications
            state = SessionState.SignedIn
            consumePendingLink()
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
            consumePendingLink()
            registerForPushIfAllowed()
        } catch (_: ApiError.Unauthorized) {
            forgetSession()
        } catch (error: ApiError.Inactive) {
            state = SessionState.Inactive(error.text)
        } catch (_: Exception) {
            // Sem rede: entra com o que der; as telas mostram o erro e tentam de novo.
            state = SessionState.SignedIn
        }
    }

    /** Entrou (senha, Google, senha nova ou cadastro): guarda o token no Keystore e abre o app. */
    private suspend fun signedIn(session: SessionResponse) {
        tokens.save(session.token)
        me = session.data
        summary = session.data.notifications
        state = SessionState.SignedIn
        consumePendingLink()
        requestPushPermission()
    }

    suspend fun signOut() {
        if (!isMock) {
            runCatching { api.logout() }
        }
        forgetSession()
    }

    private fun forgetSession() {
        tokens.delete()
        me = null
        summary = NotificationSummary.ZERO
        stack.clear()
        destination = Destination.HOME
        newEnvelope = null
        preview = null
        isLocked = false
        auth.reset()
        state = SessionState.SignedOut
        platform.clearNotifications()
    }

    suspend fun loadMe() {
        val fresh = api.me()
        me = fresh
        summary = fresh.notifications
    }

    /** Tela de conta parada: tenta de novo. */
    suspend fun retryInactive() {
        try {
            loadMe()
            state = SessionState.SignedIn
        } catch (_: ApiError.Unauthorized) {
            forgetSession()
        } catch (error: ApiError.Inactive) {
            state = SessionState.Inactive(error.text)
        } catch (error: Exception) {
            show(error)
        }
    }

    /** Texto do erro para a tela; token revogado leva ao login e conta parada, ao aviso. */
    fun message(error: Throwable): String {
        if (error is ApiError) {
            when (error) {
                is ApiError.Unauthorized -> forgetSession()
                is ApiError.Inactive -> state = SessionState.Inactive(error.text)
                else -> Unit
            }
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
        toast = Toast(message(error), isError = true)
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

    fun open(link: DeepLink) {
        if (state != SessionState.SignedIn) {
            pendingLink = link
            return
        }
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

    private fun consumePendingLink() {
        pendingLink?.let {
            pendingLink = null
            open(it)
        }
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
        if (state == SessionState.SignedIn) {
            startNewEnvelope(file)
        } else {
            toast = Toast("Entre na sua conta para enviar o documento.")
        }
    }

    /** Abre Enviar documento (Preparar); [pick] já abre a escolha dos arquivos (a área de envio do Início). */
    fun startNewEnvelope(file: UploadFile? = null, pick: Boolean = false, whatsapp: Boolean = false) {
        if (me?.user?.canSend != true) {
            toast = Toast("O seu perfil não envia envelopes. Fale com o administrador da conta.", isError = true)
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
        scope.launch { refreshSummary() }
    }

    fun unlocked() {
        isLocked = false
    }

    companion object {
        const val PLATFORM = "android"
        const val LOCK_KEY = "appLockEnabled"
        const val SENT_KEY = "sentFromApp"
        const val LOCK_AFTER_MILLIS = 30_000L
    }
}

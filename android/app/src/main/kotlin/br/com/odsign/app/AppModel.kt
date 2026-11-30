package br.com.odsign.app

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshots.SnapshotStateList
import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.auth.AppLogin
import br.com.odsign.core.auth.DeepLink
import br.com.odsign.core.auth.Pkce
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.DeviceUpdate
import br.com.odsign.core.models.Me
import br.com.odsign.core.models.NotificationSummary
import br.com.odsign.core.models.UploadFile
import kotlinx.coroutines.CoroutineScope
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

enum class AppTab { HOME, ENVELOPES, SEND, NOTIFICATIONS, ACCOUNT }

/** Telas empilhadas dentro de uma aba (o NavigationStack do iPhone). */
sealed class Route {
    data class Envelope(val id: String) : Route()
    data class Audit(val id: String) : Route()
    data object DeleteAccount : Route()
}

/** Pedido para abrir a tela de envio (com o arquivo que veio do "Compartilhar", quando houver). */
data class NewEnvelopeRequest(val file: UploadFile? = null, val id: String = UUID.randomUUID().toString())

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

/** Estado do app: sessão, quem está logado, contadores, navegação entre abas e links que abrem uma tela. */
class AppModel(
    val api: ApiClient,
    val isMock: Boolean,
    private val scope: CoroutineScope,
    private val prefs: Preferences,
    private val tokens: TokenStore,
    private val platform: Platform,
    private val baseUrl: String,
    private val clock: () -> Long = System::currentTimeMillis,
) {
    var state by mutableStateOf<SessionState>(SessionState.Launching)
    var me by mutableStateOf<Me?>(null)
    var summary by mutableStateOf(NotificationSummary.ZERO)

    var selectedTab by mutableStateOf(AppTab.HOME)
    val stacks: Map<AppTab, SnapshotStateList<Route>> = AppTab.entries.associateWith { mutableStateListOf() }

    /** O filtro da lista de envelopes fica guardado ao trocar de aba ou voltar de um envelope. */
    var envelopesFilter by mutableStateOf(EnvelopeFilter.ALL)
    var newEnvelope by mutableStateOf<NewEnvelopeRequest?>(null)
    var preview by mutableStateOf<PreviewDocument?>(null)

    var signingIn by mutableStateOf(false)
    var loginError by mutableStateOf<String?>(null)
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

    /**
     * Começa o login: gera o PKCE, guarda o verificador (o Android pode fechar o app enquanto o navegador está aberto)
     * e devolve o endereço para abrir na guia do navegador (Custom Tab). A volta é por odsign://entrar.
     */
    fun beginSignIn(): String? {
        if (signingIn) return null
        val pkce = Pkce.random()
        prefs.set(VERIFIER_KEY, pkce.verifier)
        loginError = null
        signingIn = true
        return AppLogin.startUrl(baseUrl, pkce, platform.deviceName)
    }

    /** Voltou do navegador sem o odsign:// (a pessoa fechou a guia): o botão volta a ficar livre. */
    fun signInInterrupted() {
        signingIn = false
    }

    suspend fun completeSignIn(url: String) {
        val verifier = prefs.string(VERIFIER_KEY)
        signingIn = true
        loginError = null
        try {
            when (val callback = AppLogin.parse(url)) {
                is AppLogin.Callback.Code -> {
                    if (verifier == null) {
                        loginError = "Não foi possível concluir o login. Tente de novo."
                        return
                    }
                    val response = api.exchange(callback.code, verifier, platform.deviceUpdate)
                    prefs.set(VERIFIER_KEY, null)
                    tokens.save(response.token)
                    me = response.data
                    summary = response.data.notifications
                    state = SessionState.SignedIn
                    consumePendingLink()
                    requestPushPermission()
                }
                is AppLogin.Callback.Refused -> loginError = AppLogin.refusalMessage(callback.reason)
                AppLogin.Callback.Invalid -> loginError = "Não foi possível concluir o login. Tente de novo."
            }
        } catch (error: ApiError) {
            loginError = error.message
        } catch (_: Exception) {
            loginError = "Não foi possível entrar. Confira a conexão e tente de novo."
        } finally {
            signingIn = false
        }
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
        stacks.values.forEach { it.clear() }
        selectedTab = AppTab.HOME
        newEnvelope = null
        preview = null
        isLocked = false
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
                selectedTab = AppTab.ENVELOPES
                stacks.getValue(AppTab.ENVELOPES).apply {
                    clear()
                    add(Route.Envelope(link.id))
                }
            }
            DeepLink.Notifications -> {
                selectedTab = AppTab.NOTIFICATIONS
                stacks.getValue(AppTab.NOTIFICATIONS).clear()
            }
            DeepLink.Home -> selectedTab = AppTab.HOME
        }
    }

    private fun consumePendingLink() {
        pendingLink?.let {
            pendingLink = null
            open(it)
        }
    }

    /** Abre uma tela na aba atual. */
    fun push(route: Route) {
        stacks.getValue(selectedTab).add(route)
    }

    /** Volta uma tela (botão voltar do Android); falso quando não há o que voltar. */
    fun back(): Boolean {
        preview?.let {
            preview = null
            return true
        }
        val stack = stacks.getValue(selectedTab)
        if (stack.isNotEmpty()) {
            stack.removeAt(stack.lastIndex)
            return true
        }
        if (selectedTab != AppTab.HOME) {
            selectedTab = AppTab.HOME
            return true
        }
        return false
    }

    /** Toque na aba: troca de aba; tocar na aba atual volta ao começo dela (como no iPhone). */
    fun select(tab: AppTab) {
        if (tab == AppTab.SEND) {
            startNewEnvelope()
            return
        }
        if (tab == selectedTab) {
            stacks.getValue(tab).clear()
        }
        selectedTab = tab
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

    fun startNewEnvelope(file: UploadFile? = null) {
        if (me?.user?.canSend != true) {
            toast = Toast("O seu perfil não envia envelopes. Fale com o administrador da conta.", isError = true)
            return
        }
        newEnvelope = NewEnvelopeRequest(file)
    }

    fun showEnvelopes(filter: EnvelopeFilter) {
        envelopesFilter = filter
        stacks.getValue(AppTab.ENVELOPES).clear()
        selectedTab = AppTab.ENVELOPES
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
        const val VERIFIER_KEY = "pendingLoginVerifier"
        const val LOCK_AFTER_MILLIS = 30_000L
    }
}

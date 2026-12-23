package br.com.odsign.app

import android.app.Application
import androidx.lifecycle.DefaultLifecycleObserver
import androidx.lifecycle.LifecycleOwner
import androidx.lifecycle.ProcessLifecycleOwner
import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.mock.MockTransport
import kotlinx.coroutines.MainScope

/** Um estado do app por processo: sobrevive à Activity recriada e recebe o push e os links. */
class ODSignApplication : Application() {
    lateinit var model: AppModel
        private set

    override fun onCreate() {
        super.onCreate()
        AndroidPlatform.createChannels(this)
        model = create(mock = false)
        ProcessLifecycleOwner.get().lifecycle.addObserver(object : DefaultLifecycleObserver {
            override fun onStart(owner: LifecycleOwner) = model.onForeground()
            override fun onStop(owner: LifecycleOwner) = model.onBackground()
        })
    }

    /** Modo de demonstração (só no build de depuração, com o extra ODSignMock): dados de exemplo, sem rede nem login. */
    fun useMock() {
        if (!model.isMock) {
            model = create(mock = true)
        }
    }

    private fun create(mock: Boolean): AppModel {
        val tokens = KeystoreTokenStore(this)
        val api = if (mock) {
            ApiClient(AppConfig.baseUrl, MockTransport(latencyMillis = 250), "ODSign-Android/demo") { "ods_exemplo_do_app" }
        } else {
            ApiClient(AppConfig.baseUrl, userAgent = AppConfig.userAgent, firebase = tokens) { tokens.read() }
        }
        return AppModel(api, mock, MainScope(), SharedPreferencesStore(this), tokens, AndroidPlatform(this), AppConfig.baseUrl, ended = tokens)
    }
}

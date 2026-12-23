package br.com.odsign.app

import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.EndedSessionStore
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.api.MemoryEndedSessionStore
import br.com.odsign.core.mock.MockTransport
import br.com.odsign.core.models.DeviceUpdate
import kotlinx.coroutines.CoroutineScope

class MemoryPreferences : Preferences {
    val values = mutableMapOf<String, Any?>()
    override fun bool(key: String) = values[key] as? Boolean ?: false
    override fun int(key: String) = values[key] as? Int ?: 0
    override fun string(key: String) = values[key] as? String
    override fun set(key: String, value: Any?) {
        if (value == null) values.remove(key) else values[key] = value
    }
}

class MemoryTokens(var token: String? = null) : TokenStore {
    override fun read() = token
    override fun save(token: String) {
        this.token = token
    }
    override fun delete() {
        token = null
    }
}

class FakePlatform(var lockAvailable: Boolean = true, var permission: Boolean = true) : Platform {
    val pushTokens = mutableListOf<String>()
    var cleared = 0
    var stopped = 0
    var filesCleared = 0
    override val deviceName = "Pixel de Carla"
    override val deviceUpdate = DeviceUpdate(platform = "android", name = "Pixel de Carla", model = "Google Pixel 9", osVersion = "16", appVersion = "1.0.0 (1)")
    override val pushConfigured = true
    override fun pushPermissionGranted() = permission
    override fun requestPushToken(onToken: (String) -> Unit) {
        pushTokens += "token-fcm"
        onToken("token-fcm")
    }
    override fun stopPush() {
        stopped += 1
    }
    override fun clearNotifications() {
        cleared += 1
    }
    override fun clearFiles() {
        filesCleared += 1
    }
    override fun canUseDeviceLock() = lockAvailable
    override val biometryName = "a biometria"
}

fun model(
    scope: CoroutineScope,
    mock: Boolean = true,
    transport: HttpTransport = MockTransport(),
    tokens: MemoryTokens = MemoryTokens(if (mock) "ods_exemplo_do_app" else null),
    prefs: MemoryPreferences = MemoryPreferences(),
    platform: FakePlatform = FakePlatform(),
    clock: () -> Long = System::currentTimeMillis,
    ended: EndedSessionStore = MemoryEndedSessionStore(),
): AppModel = AppModel(
    ApiClient("https://app.odsign.com.br", transport, "ODSign-Android/teste") { tokens.read() },
    mock, scope, prefs, tokens, platform, "https://app.odsign.com.br", clock, ended,
)

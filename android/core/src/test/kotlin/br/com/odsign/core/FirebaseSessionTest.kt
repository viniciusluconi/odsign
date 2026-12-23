package br.com.odsign.core

import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.api.EndedSession
import br.com.odsign.core.api.FirebaseSession
import br.com.odsign.core.api.HttpRequest
import br.com.odsign.core.api.HttpResponse
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.api.MemoryFirebaseSessionStore
import br.com.odsign.core.api.NetworkException
import br.com.odsign.core.models.AuthResult
import br.com.odsign.core.models.DeviceUpdate
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Test
import java.io.File

/**
 * Sessão do Firebase do aparelho (Fase 3, docs/integracoes/firebase-auth.md), com as respostas reais do servidor
 * (fixtures do MobileAppFixturesTest): guarda a sessão do login, manda o ID token, renova antes de vencer e quando o
 * servidor pede, liga a sessão de um aparelho já conectado e esquece a sessão quando o servidor a desliga.
 */
class FirebaseSessionTest {
    private val base = "https://app.odsign.com.br"
    private var now = 1_000_000L

    private fun fixture(name: String): String = File(System.getProperty("odsign.fixtures"), "$name.json").readText()

    /** Responde por caminho, em ordem (o último se repete), e guarda as requisições. */
    private class ScriptedTransport(private val script: Map<String, List<Pair<Int, String>>>) : HttpTransport {
        val requests = mutableListOf<HttpRequest>()
        private val used = mutableMapOf<String, Int>()

        override suspend fun send(request: HttpRequest): HttpResponse {
            requests += request
            val path = request.path.removePrefix("/api/app/")
            val answers = script[path] ?: return HttpResponse(404, """{"message":"sem roteiro: $path"}""".toByteArray())
            val index = used.merge(path, 1, Int::plus)!! - 1
            val (status, body) = answers[minOf(index, answers.size - 1)]
            return HttpResponse(status, body.toByteArray())
        }

        fun to(path: String) = requests.filter { it.path == "/api/app/$path" }
    }

    private fun client(transport: HttpTransport, store: MemoryFirebaseSessionStore?, token: String? = "ods_token") =
        ApiClient(base, transport, "ODSign-Android/1.3.0", store, { now }) { token }

    private val required = 401 to """{"message":"Sua sessão precisa ser renovada.","code":"firebase_session"}"""

    /** Encerrar depois a sessão que já saiu do aparelho: com o token e a sessão do Firebase dela, sem mexer na de agora. */
    @Test
    fun endedSessionIsClosedWithItsOwnTokens() = runTest {
        val current = FirebaseSession("id-de-agora", "rt", now + 3_000_000)
        val left = EndedSession("ods_que_saiu", FirebaseSession("id-que-saiu", "rt-que-saiu", now + 3_000_000))
        val store = MemoryFirebaseSessionStore(current)
        for ((status, done) in listOf(204 to true, 401 to true, 404 to true, 403 to false, 429 to false, 503 to false)) {
            val transport = ScriptedTransport(mapOf("sessions/current" to listOf(status to "{}")))
            assertEquals("$status", done, client(transport, store).end(left))
            val request = transport.to("sessions/current").first()
            assertEquals("DELETE", request.method)
            assertEquals("Bearer ods_que_saiu", request.header("Authorization"))
            assertEquals("id-que-saiu", request.header(ApiClient.FIREBASE_TOKEN))
        }
        val offline = HttpTransport { throw NetworkException("sem rede", offline = true) }
        assertEquals("sem rede, tenta de novo depois", false, client(offline, store).end(left))
        assertEquals(current, store.session)
        assertEquals(EndedSession("ods_token", current), client(offline, store).currentSession())
        assertNull(client(offline, store, token = null).currentSession())
    }

    @Test
    fun withoutTheStoreTheAppIsTheOldOne() = runTest {
        val transport = ScriptedTransport(mapOf("notifications/summary" to listOf(200 to """{"data":{"unseen":0,"unread":0}}""")))
        client(transport, null).notificationSummary()
        assertNull(transport.requests.first().header(ApiClient.FIREBASE_CAPABLE))
        assertNull(transport.requests.first().header(ApiClient.FIREBASE_TOKEN))
    }

    @Test
    fun loginKeepsTheFirebaseSessionAndRequestsCarryTheIdToken() = runTest {
        val store = MemoryFirebaseSessionStore()
        val transport = ScriptedTransport(
            mapOf(
                "auth/login" to listOf(200 to fixture("auth-signed-in-firebase")),
                "notifications/summary" to listOf(200 to """{"data":{"unseen":0,"unread":1}}"""),
            ),
        )
        val result = client(transport, store, token = null).login("fabio@empresa.test", "password", DeviceUpdate())
        assertTrue(result is AuthResult.SignedIn)
        assertEquals("firebase", transport.requests.first().header(ApiClient.FIREBASE_CAPABLE))
        val session = assertNotNull(store.session).let { store.session!! }
        assertEquals(now + 3_600_000, session.expiresAtMillis)

        client(transport, store).notificationSummary()
        assertEquals(session.idToken, transport.to("notifications/summary").first().header(ApiClient.FIREBASE_TOKEN))
    }

    @Test
    fun serverAskingForARenewedSessionRefreshesAndRepeats() = runTest {
        val store = MemoryFirebaseSessionStore(FirebaseSession("id-velho", "rt-velho", now + 600_000))
        val transport = ScriptedTransport(
            mapOf(
                "notifications/summary" to listOf(required, 200 to """{"data":{"unseen":0,"unread":3}}"""),
                "auth/firebase/refresh" to listOf(200 to fixture("firebase-refreshed")),
            ),
        )
        assertEquals(3, client(transport, store).notificationSummary().unread)
        val refresh = transport.to("auth/firebase/refresh").single()
        assertEquals("Bearer ods_token", refresh.header("Authorization"))
        assertNull(refresh.header(ApiClient.FIREBASE_TOKEN))
        assertTrue(String(refresh.body!!).contains("\"refresh_token\":\"rt-velho\""))
        val retried = transport.to("notifications/summary").last()
        assertEquals(store.session!!.idToken, retried.header(ApiClient.FIREBASE_TOKEN))
        assertTrue(store.session!!.idToken != "id-velho")
    }

    @Test
    fun expiringSessionIsRenewedBeforeTheRequest() = runTest {
        val store = MemoryFirebaseSessionStore(FirebaseSession("id-velho", "rt-velho", now + 30_000))
        val transport = ScriptedTransport(
            mapOf(
                "notifications/summary" to listOf(200 to """{"data":{"unseen":0,"unread":0}}"""),
                "auth/firebase/refresh" to listOf(200 to fixture("firebase-refreshed")),
            ),
        )
        client(transport, store).notificationSummary()
        assertEquals("/api/app/auth/firebase/refresh", transport.requests.first().path)
        assertTrue(transport.to("notifications/summary").single().header(ApiClient.FIREBASE_TOKEN) != "id-velho")
    }

    @Test
    fun legacyAnswerForgetsTheSessionAndKeepsTheDeviceToken() = runTest {
        val store = MemoryFirebaseSessionStore(FirebaseSession("id-velho", "rt-velho", now + 600_000))
        val transport = ScriptedTransport(
            mapOf(
                "notifications/summary" to listOf(required, 200 to """{"data":{"unseen":0,"unread":0}}"""),
                "auth/firebase/refresh" to listOf(200 to fixture("firebase-legacy")),
            ),
        )
        client(transport, store).notificationSummary()
        assertNull(store.session)
        assertNull(transport.to("notifications/summary").last().header(ApiClient.FIREBASE_TOKEN))
    }

    /**
     * Muitos pedidos, o servidor fora ou uma resposta estranha na renovação passam: a sessão continua guardada, e a renovação
     * vale na tentativa seguinte.
     */
    @Test
    fun refreshThatFailsForAWhileKeepsTheSession() = runTest {
        val session = FirebaseSession("id-velho", "rt-velho", now + 600_000)
        val summary = 200 to """{"data":{"unseen":0,"unread":3}}"""
        val failures = listOf(
            (429 to """{"message":"Muitas tentativas. Aguarde um minuto."}""") to ApiError.RateLimited("Muitas tentativas. Aguarde um minuto."),
            (503 to """{"message":"Em manutenção."}""") to ApiError.Server(503, "O servidor não respondeu como esperado. Tente de novo em instantes."),
            (403 to """{"message":"Acesso suspenso.","code":"inactive"}""") to ApiError.Inactive("Acesso suspenso."),
            (200 to "<html></html>") to ApiError.Decoding("auth/firebase/refresh"),
        )
        for ((answer, expected) in failures) for (stored in listOf(session, session.copy(expiresAtMillis = now + 30_000))) {
            val store = MemoryFirebaseSessionStore(stored)
            val transport = ScriptedTransport(
                mapOf(
                    "notifications/summary" to listOf(if (stored == session) required else summary, summary),
                    "auth/firebase/refresh" to listOf(answer, 200 to fixture("firebase-refreshed")),
                ),
            )
            val api = client(transport, store)
            try {
                api.notificationSummary()
                fail("${answer.first}: devia mostrar o erro")
            } catch (error: ApiError) {
                assertEquals(expected, error)
            }
            assertEquals("${answer.first}", stored, store.session)
            assertEquals(3, api.notificationSummary().unread)
        }
    }

    @Test
    fun refusedRefreshEndsTheSession() = runTest {
        val store = MemoryFirebaseSessionStore(FirebaseSession("id-velho", "rt-velho", now + 600_000))
        val transport = ScriptedTransport(
            mapOf(
                "notifications/summary" to listOf(required),
                "auth/firebase/refresh" to listOf(401 to """{"message":"Sua sessão terminou. Entre de novo.","code":"firebase_session"}"""),
            ),
        )
        try {
            client(transport, store).notificationSummary()
            fail("devia pedir o login")
        } catch (error: ApiError) {
            assertEquals(ApiError.Unauthorized, error)
        }
        assertNull(store.session)
    }

    @Test
    fun connectedDeviceTurnsTheSessionOnAndOffFollowingTheServer() = runTest {
        val store = MemoryFirebaseSessionStore()
        val available = fixture("me-firebase").replace("\"active\"", "\"available\"")
        val transport = ScriptedTransport(
            mapOf(
                "me" to listOf(200 to available),
                "auth/firebase/session" to listOf(200 to fixture("firebase-session-active")),
            ),
        )
        val me = client(transport, store).me()
        assertEquals("available", me.firebaseSession)
        assertNotNull(store.session)

        val off = ScriptedTransport(mapOf("me" to listOf(200 to fixture("me-firebase").replace("\"active\"", "\"off\""))))
        client(off, store).me()
        assertNull(store.session)
    }

    @Test
    fun logoutForgetsTheSession() = runTest {
        val store = MemoryFirebaseSessionStore(FirebaseSession("id", "rt", now + 600_000))
        client(ScriptedTransport(mapOf("sessions/current" to listOf(204 to ""))), store).logout()
        assertNull(store.session)
    }
}

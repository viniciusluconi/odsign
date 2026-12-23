package br.com.odsign.app

import android.app.Application
import android.net.Uri
import androidx.activity.OnBackPressedDispatcher
import androidx.activity.compose.LocalActivityResultRegistryOwner
import androidx.activity.compose.LocalOnBackPressedDispatcherOwner
import androidx.activity.result.ActivityResultRegistry
import androidx.activity.result.ActivityResultRegistryOwner
import androidx.activity.result.contract.ActivityResultContract
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onAllNodesWithTag
import androidx.compose.ui.test.onAllNodesWithText
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextInput
import androidx.core.app.ActivityOptionsCompat
import br.com.odsign.app.ui.root.RootScreen
import br.com.odsign.app.ui.theme.OdsTheme
import br.com.odsign.core.api.HttpRequest
import br.com.odsign.core.api.HttpResponse
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.api.NetworkException
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.mock.MockTransport
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.UploadFile
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.MainScope
import kotlinx.coroutines.withContext
import org.junit.Before
import org.junit.Rule
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.Shadows.shadowOf
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode
import org.robolectric.shadows.ShadowLooper
import java.time.ZoneId
import java.util.Collections

/**
 * Servidor falso das telas: responde com os dados de exemplo (MockTransport), mas pagina, demora, cai e guarda os
 * pedidos. A espera ocupa uma thread de IO, como no HttpURLConnection, e a resposta volta na thread principal.
 */
class TestServer(@Volatile var latency: Long = 0, private val total: Int = 45) : HttpTransport {
    val requests: MutableList<HttpRequest> = Collections.synchronizedList(mutableListOf())

    @Volatile var offline = false

    /** Resposta própria para um pedido (o caminho sem /api/app/); nula segue para os dados de exemplo. */
    @Volatile var answer: (HttpRequest, String) -> HttpResponse? = { _, _ -> null }
    private val mock = MockTransport()

    override suspend fun send(request: HttpRequest): HttpResponse = withContext(Dispatchers.Main) {
        withContext(Dispatchers.IO) {
            requests += request
            if (offline) throw NetworkException("sem rede", offline = true)
            if (latency > 0) Thread.sleep(latency)
            val route = request.path.substringAfter("/api/app/")
            answer(request, route) ?: page(request, route) ?: mock.send(request)
        }
    }

    private fun page(request: HttpRequest, route: String): HttpResponse? {
        if (request.method != "GET") return null
        val row: (Int) -> String = when (route) {
            "envelopes" -> { i -> """{"id":"${envelopeId(i)}","subject":"Envelope $i","status":"completed","status_label":"Concluído","recipients":"Ana","progress":100}""" }
            "contacts" -> { i -> """{"id":$i,"name":"Contato ${"%03d".format(i)}","email":"c$i@x.test"}""" }
            "templates" -> { i -> """{"id":"modelo-$i","name":"Modelo ${"%03d".format(i)}","roles":["Cliente"],"documents":1}""" }
            else -> return null
        }
        val size = if (route == "contacts") 30 else 20
        val page = request.query["page"]?.toIntOrNull() ?: 1
        val rows = ((page - 1) * size + 1..minOf(page * size, total)).joinToString(",", transform = row)
        return json("""{"data":[$rows],"meta":{"page":$page,"per_page":$size,"total":$total,"last_page":${(total + size - 1) / size}}}""")
    }

    /** Os pedidos de um caminho, com o método: "GET contacts". */
    fun calls(route: String): List<HttpRequest> = requests.toList().filter { "${it.method} ${it.path.substringAfter("/api/app/")}" == route }

    fun body(route: String): String = calls(route).last().body!!.toString(Charsets.UTF_8)

    companion object {
        fun json(text: String, status: Int = 200) = HttpResponse(status, text.toByteArray(), mapOf("Content-Type" to "application/json"))
        fun envelopeId(number: Int) = "00000000-0000-0000-0000-${"%012d".format(number)}"
    }
}

/** Os campos de texto de um envio multipart, na ordem: "recipients[0][name]=Ana". */
fun formFields(body: String): List<String> =
    Regex("name=\"([^\"]+)\"\r\n\r\n([^\r]*)").findAll(body).map { "${it.groupValues[1]}=${it.groupValues[2]}" }.toList()

/** Base dos testes de tela com o servidor falso: abre o app já conectado e espera a tela, que roda na JVM (Robolectric). */
@RunWith(RobolectricTestRunner::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [35], qualifiers = "w412dp-h732dp-xxhdpi", application = Application::class)
abstract class ScreenTest {
    @get:Rule
    val compose = createComposeRule()

    protected val platform = FakePlatform()
    protected val tokens = MemoryTokens("ods_teste")
    private lateinit var back: OnBackPressedDispatcher

    @Before
    fun zone() {
        Formatting.zone = ZoneId.of("America/Sao_Paulo")
    }

    /** [picked]: o arquivo que a escolha de arquivos do sistema devolve. */
    protected fun launch(server: HttpTransport, picked: String? = null, before: (AppModel) -> Unit = {}): AppModel {
        val app = model(MainScope(), mock = false, transport = server, tokens = tokens, platform = platform)
        before(app)
        compose.setContent {
            back = LocalOnBackPressedDispatcherOwner.current!!.onBackPressedDispatcher
            val owner = remember { picked?.let(::FakePicker) } ?: LocalActivityResultRegistryOwner.current!!
            CompositionLocalProvider(LocalActivityResultRegistryOwner provides owner) {
                OdsTheme(darkTheme = false) { RootScreen(app, google = { GoogleSignInResult.Cancelled }, onUnlock = {}) }
            }
            LaunchedEffect(Unit) { app.start() }
        }
        return app
    }

    /** A escolha de arquivos do sistema: devolve um PDF com este nome, sem abrir nada. */
    private class FakePicker(name: String) : ActivityResultRegistryOwner {
        private val uri = Uri.parse("content://teste/${Uri.encode(name)}")

        init {
            shadowOf(RuntimeEnvironment.getApplication().contentResolver).registerInputStreamSupplier(uri) { SampleData.pdf.inputStream() }
        }

        override val activityResultRegistry = object : ActivityResultRegistry() {
            override fun <I, O> onLaunch(requestCode: Int, contract: ActivityResultContract<I, O>, input: I, options: ActivityOptionsCompat?) {
                @Suppress("UNCHECKED_CAST")
                dispatchResult(requestCode, listOf(uri) as O)
            }
        }
    }

    protected fun has(text: String) = compose.onAllNodesWithText(text, substring = true, ignoreCase = true).fetchSemanticsNodes().isNotEmpty()

    protected fun hasTag(tag: String) = compose.onAllNodesWithTag(tag).fetchSemanticsNodes().isNotEmpty()

    /** No Robolectric, a fila da thread principal só anda quando mandada. */
    protected fun waitUntil(timeout: Long = 15_000, condition: () -> Boolean) = compose.waitUntil(timeout) {
        ShadowLooper.idleMainLooper()
        condition()
    }

    protected fun waitFor(text: String) = waitUntil { has(text) }

    protected fun waitForTag(tag: String) = waitUntil { hasTag(tag) }

    /** Deixa o tempo de verdade correr, com a tela viva, para o que não deve acontecer ter a chance de acontecer. */
    protected fun live(millis: Long, each: () -> Unit = {}) {
        val end = System.currentTimeMillis() + millis
        waitUntil(millis + 10_000) {
            each()
            System.currentTimeMillis() >= end
        }
    }

    protected fun pdf(name: String) = UploadFile(filename = name, mimeType = "application/pdf", data = SampleData.pdf, pages = 1)

    protected fun tap(tag: String) {
        waitForTag(tag)
        compose.onNodeWithTag(tag).performClick()
    }

    /** O voltar do Android (o botão ou o gesto da borda). */
    protected fun pressBack() = compose.runOnIdle { back.onBackPressed() }

    /** Adicionar destinatário em Preparar: o nome e, conforme a forma de envio, o e-mail ou o celular. */
    protected fun addRecipient(name: String, email: String? = null, phone: String? = null, choose: () -> Unit = {}) {
        waitForTag("add-recipient")
        compose.onNodeWithTag("add-recipient").performScrollTo().performClick()
        waitForTag("recipient-name")
        compose.onNodeWithTag("recipient-name").performTextInput(name)
        if (email != null) {
            compose.onNodeWithText("E-mail").performClick()
            compose.onNodeWithTag("recipient-email").performTextInput(email)
        }
        if (phone != null) compose.onNodeWithTag("recipient-phone").performTextInput(phone)
        choose()
        compose.onNodeWithTag("save-recipient").performClick()
        waitUntil { !hasTag("recipient-name") }
    }
}

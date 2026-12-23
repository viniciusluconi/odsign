package br.com.odsign.core

import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.api.ApiError
import br.com.odsign.core.api.HttpTransport
import br.com.odsign.core.api.UrlConnectionTransport
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.EnvelopeDraft
import br.com.odsign.core.models.UploadFile
import com.sun.net.httpserver.HttpServer
import kotlinx.coroutines.runBlocking
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import java.net.InetSocketAddress
import java.net.ServerSocket
import java.util.concurrent.CountDownLatch
import java.util.concurrent.Executors
import java.util.concurrent.TimeUnit
import java.util.concurrent.atomic.AtomicInteger
import kotlin.concurrent.thread

/** O transporte do app contra um servidor local: sem rede é uma coisa; pedido entregue e resposta que não chega é outra. */
class UrlConnectionTransportTest {
    private val draft = EnvelopeDraft(
        subject = "Contrato", files = listOf(UploadFile(filename = "a.pdf", mimeType = "application/pdf", data = ByteArray(200_000))),
        recipients = listOf(DraftRecipient(name = "Ana", email = "ana@x.test")),
    )

    /** O mesmo transporte do app, com 300 ms no lugar dos minutos do envio. */
    private fun api(port: Int): ApiClient {
        val transport = UrlConnectionTransport()
        return ApiClient("http://127.0.0.1:$port", HttpTransport { transport.send(it.copy(timeoutMillis = 300)) }) { "ods_teste" }
    }

    private fun failure(port: Int) = runBlocking { runCatching { api(port).createEnvelope(draft) }.exceptionOrNull() as ApiError }

    @Test
    fun answerAfterTheLimitIsNotLackOfConnection() {
        val received = AtomicInteger()
        val done = CountDownLatch(1)
        val server = HttpServer.create(InetSocketAddress("127.0.0.1", 0), 0).apply {
            executor = Executors.newCachedThreadPool()
            createContext("/") { exchange ->
                received.set(exchange.requestBody.readBytes().size)
                done.countDown()
                Thread.sleep(900)
                runCatching { exchange.sendResponseHeaders(201, -1) }
            }
            start()
        }
        val error = failure(server.address.port)
        assertEquals(ApiError.NoAnswer, error)
        assertTrue("o servidor recebeu o envio inteiro", done.await(5, TimeUnit.SECONDS) && received.get() > 200_000)
        assertTrue(error.sendingMessage, error.sendingMessage.contains("o envelope pode ter saído. Confira em Envelopes"))
        assertTrue("o texto não fala em falta de internet", !error.message.contains("Sem conexão"))
        server.stop(0)
    }

    @Test
    fun connectionClosedWithoutAnAnswerIsNotLackOfConnection() {
        ServerSocket(0).use { socket ->
            thread(isDaemon = true) {
                socket.accept().use { client ->
                    val input = client.getInputStream()
                    val buffer = ByteArray(64_000)
                    var total = 0
                    while (total < 200_000) total += input.read(buffer).also { if (it < 0) return@use }
                }
            }
            assertEquals(ApiError.NoAnswer, failure(socket.localPort))
        }
    }

    @Test
    fun serverThatDoesNotAcceptTheConnectionIsOffline() {
        val port = ServerSocket(0).use { it.localPort }
        val error = failure(port)
        assertEquals(ApiError.Offline, error)
        assertEquals("nada saiu do aparelho: o texto do envio é o de sempre", ApiError.Offline.message, error.sendingMessage)
    }
}

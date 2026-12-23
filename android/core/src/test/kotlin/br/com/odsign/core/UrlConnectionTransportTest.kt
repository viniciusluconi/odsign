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

    /** O sinal some no meio da subida: a conexão fica aberta e nada anda. A pessoa não pode ficar presa na tela do envio. */
    @Test
    fun uploadThatStopsHalfwayEnds() {
        ServerSocket(0).use { socket ->
            val clients = mutableListOf<java.net.Socket>()
            thread(isDaemon = true) { runCatching { while (true) clients += socket.accept() } }
            val transport = UrlConnectionTransport(stallMillis = 1_000)
            val large = draft.copy(files = listOf(UploadFile(filename = "a.pdf", mimeType = "application/pdf", data = ByteArray(20 * 1024 * 1024))))
            var error: Throwable? = null
            val sending = thread(isDaemon = true) {
                error = runBlocking { runCatching { ApiClient("http://127.0.0.1:${socket.localPort}", transport) { "ods_teste" }.createEnvelope(large) }.exceptionOrNull() }
            }
            sending.join(10_000)
            assertEquals("o servidor não recebeu o envio inteiro: nada saiu", ApiError.Offline, error)
            clients.forEach { it.close() }
        }
    }

    /** Na rede móvel muito lenta, o sistema passa mais de um minuto sem aceitar dados com o envio andando. */
    @Test
    fun aVerySlowNetworkHasTimeToMove() = assertEquals(180_000L, UrlConnectionTransport().stallMillis)

    /** Uma rede lenta, que anda aos poucos, não é uma subida parada. */
    @Test
    fun slowUploadThatMovesIsNotCut() {
        val received = AtomicInteger()
        val server = HttpServer.create(InetSocketAddress("127.0.0.1", 0), 0).apply {
            executor = Executors.newCachedThreadPool()
            createContext("/") { exchange ->
                val buffer = ByteArray(1_000_000)
                while (true) {
                    val read = exchange.requestBody.read(buffer)
                    if (read < 0) break
                    received.addAndGet(read)
                    Thread.sleep(2)
                }
                exchange.sendResponseHeaders(422, -1)
                exchange.close()
            }
            start()
        }
        val large = draft.copy(files = listOf(UploadFile(filename = "a.pdf", mimeType = "application/pdf", data = ByteArray(20 * 1024 * 1024))))
        val started = System.nanoTime()
        val error = runBlocking {
            runCatching { ApiClient("http://127.0.0.1:${server.address.port}", UrlConnectionTransport(stallMillis = 500)) { "ods_teste" }.createEnvelope(large) }.exceptionOrNull()
        }
        val took = (System.nanoTime() - started) / 1_000_000
        assertTrue("levou $took ms, mais que o limite de uma parada", took > 500)
        assertTrue("$error", error is ApiError.Validation && received.get() > 20 * 1024 * 1024)
        server.stop(0)
    }

    @Test
    fun serverThatDoesNotAcceptTheConnectionIsOffline() {
        val port = ServerSocket(0).use { it.localPort }
        val error = failure(port)
        assertEquals(ApiError.Offline, error)
        assertEquals("nada saiu do aparelho: o texto do envio é o de sempre", ApiError.Offline.message, error.sendingMessage)
    }
}

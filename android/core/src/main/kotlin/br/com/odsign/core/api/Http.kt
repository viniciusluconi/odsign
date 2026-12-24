package br.com.odsign.core.api

import br.com.odsign.core.domain.PlainText
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.ByteArrayOutputStream
import java.io.IOException
import java.io.InterruptedIOException
import java.net.ConnectException
import java.net.HttpURLConnection
import java.net.NoRouteToHostException
import java.net.SocketTimeoutException
import java.net.URI
import java.net.UnknownHostException
import java.util.UUID
import java.util.concurrent.atomic.AtomicBoolean
import java.util.concurrent.atomic.AtomicLong

/** Requisição HTTP do cliente da API (o transporte decide como enviar). */
data class HttpRequest(
    val method: String,
    val url: String,
    val headers: Map<String, String>,
    val body: ByteArray? = null,
    val timeoutMillis: Int = 30_000,
) {
    fun header(name: String): String? = headers.entries.firstOrNull { it.key.equals(name, ignoreCase = true) }?.value
    val path: String get() = URI(url).rawPath
    val query: Map<String, String>
        get() = URI(url).rawQuery?.split("&")?.filter { it.isNotEmpty() }?.associate { pair ->
            val key = pair.substringBefore("=")
            val value = pair.substringAfter("=", "")
            java.net.URLDecoder.decode(key, "UTF-8") to java.net.URLDecoder.decode(value, "UTF-8")
        } ?: emptyMap()
}

data class HttpResponse(val status: Int, val body: ByteArray, val headers: Map<String, String> = emptyMap()) {
    fun header(name: String): String? = headers.entries.firstOrNull { it.key.equals(name, ignoreCase = true) }?.value
}

/** Quem faz a requisição HTTP: o HttpURLConnection no app; um falso nos testes, nas prévias e nas capturas da loja. */
fun interface HttpTransport {
    suspend fun send(request: HttpRequest): HttpResponse
}

/**
 * Falha de rede: o cliente da API traduz para [ApiError.Offline] (sem conexão, servidor fora) ou, quando o pedido chegou a
 * sair ([sent]), para [ApiError.NoAnswer].
 */
class NetworkException(message: String, val offline: Boolean, cause: Throwable? = null, val sent: Boolean = false) : IOException(message, cause)

/**
 * [stallMillis]: na rede móvel, o Android guarda até 2 MB antes de aceitar mais, e na rede muito lenta isso demora minutos com o
 * envio andando. Por isso, o mesmo tempo da espera pela resposta de um envio.
 */
class UrlConnectionTransport(internal val stallMillis: Long = ApiClient.SENDING_TIMEOUT.toLong()) : HttpTransport {
    override suspend fun send(request: HttpRequest): HttpResponse = withContext(Dispatchers.IO) {
        val connection = try {
            URI(request.url).toURL().openConnection() as HttpURLConnection
        } catch (error: Exception) {
            throw NetworkException("Endereço inválido", offline = false, cause = error)
        }
        // Daqui para a frente o servidor pode ter recebido o pedido inteiro.
        var sent = false
        val stalled = AtomicBoolean(false)
        try {
            connection.requestMethod = request.method
            connection.connectTimeout = minOf(15_000, request.timeoutMillis)
            connection.readTimeout = request.timeoutMillis
            connection.instanceFollowRedirects = true
            connection.useCaches = false
            request.headers.forEach { (name, value) -> connection.setRequestProperty(name, value) }
            val body = request.body
            if (body != null) {
                connection.doOutput = true
                connection.setFixedLengthStreamingMode(body.size)
            }
            connection.connect()
            if (body != null) upload(connection, body, stalled)
            sent = true
            val status = connection.responseCode
            val stream = if (status >= 400) connection.errorStream else connection.inputStream
            val bytes = stream?.use { it.readBytes() } ?: ByteArray(0)
            val headers = connection.headerFields.filterKeys { it != null }.mapValues { it.value.joinToString(", ") }
            HttpResponse(status, bytes, headers)
        } catch (error: IOException) {
            val offline = stalled.get() || error is UnknownHostException || error is ConnectException || error is SocketTimeoutException ||
                error is NoRouteToHostException || error is InterruptedIOException
            throw NetworkException(error.message ?: "Falha de rede", offline, error, sent)
        } finally {
            connection.disconnect()
        }
    }

    /**
     * Sobe o corpo aos pedaços. O sistema não tem limite para a subida: se o sinal some no meio, ela ficaria parada, e a pessoa,
     * presa na tela. Sem andar por [stallMillis], a conexão cai e o envio pode ser tentado de novo.
     */
    private suspend fun upload(connection: HttpURLConnection, body: ByteArray, stalled: AtomicBoolean) = coroutineScope {
        val moved = AtomicLong(System.nanoTime())
        val watch = launch {
            while (true) {
                delay(stallMillis / 10)
                if (System.nanoTime() - moved.get() > stallMillis * 1_000_000) {
                    stalled.set(true)
                    connection.disconnect()
                    break
                }
            }
        }
        try {
            connection.outputStream.use { out ->
                for (from in body.indices step CHUNK) {
                    out.write(body, from, minOf(CHUNK, body.size - from))
                    moved.set(System.nanoTime())
                }
            }
        } finally {
            watch.cancel()
        }
    }

    private companion object {
        const val CHUNK = 16 * 1024
    }
}

/** Erro da API do app, com o texto para a pessoa (as mensagens do servidor já vêm em português). */
sealed class ApiError(override val message: String) : Exception(message) {
    /** Token inválido ou revogado: o app volta para o login. */
    data object Unauthorized : ApiError("Sua sessão terminou. Entre de novo.")

    /** Conta ou usuário parado: o aparelho continua conectado e o app mostra o aviso. */
    data class Inactive(val text: String) : ApiError(text)

    /** O app está abaixo da versão mínima: só atualizando na loja (o servidor manda como conta parada, com `update: true`). */
    data class UpdateRequired(val text: String) : ApiError(text)

    /** Sem permissão; no login, a recusa da conta com o `code` (conta, bloqueado, suspensa, plano, celular, refused). */
    data class Forbidden(val text: String, val code: String? = null) : ApiError(text)
    data class NotFound(val text: String) : ApiError(text)

    /** 403 com `code: two_factor`: falta o código da verificação em duas etapas (as entradas viram [br.com.odsign.core.models.AuthResult.TwoFactor]). */
    data class TwoFactorRequired(val challenge: br.com.odsign.core.models.TwoFactorChallenge) :
        ApiError(challenge.message ?: "Digite o código da verificação em duas etapas.")

    /** 422: erros por campo e, às vezes, um `code` (no cadastro: exists, unavailable, expired, identity_expired). */
    data class Validation(val text: String, val errors: Map<String, List<String>>, val code: String? = null) :
        ApiError(errors.values.firstOrNull()?.firstOrNull() ?: text)
    data class RateLimited(val text: String) : ApiError(text)
    data class Server(val status: Int, val text: String) : ApiError(text)
    /** O pedido não saiu do aparelho. */
    data object Offline : ApiError("Sem conexão com a internet. Confira a rede e tente de novo.")

    /** O pedido saiu e a resposta não chegou (tempo esgotado, conexão que caiu): o servidor pode ter feito o que foi pedido. */
    data object NoAnswer : ApiError("Não recebemos a resposta do servidor. Confira a rede e tente de novo.")
    data class Decoding(val detail: String) :
        ApiError("Não foi possível ler a resposta do servidor. Atualize o app ou tente mais tarde.")

    /** O texto do erro ao enviar um envelope: sem a resposta, ele pode ter saído, e enviar de novo mandaria outro igual. */
    val sendingMessage: String
        get() = if (this == NoAnswer) "Não recebemos a resposta do servidor, e o envelope pode ter saído. Confira em Envelopes antes de enviar de novo." else message

    companion object {
        /** 413: a recusa vem do servidor web, antes do app, muitas vezes em HTML. */
        const val TOO_LARGE = "Os documentos passam do tamanho aceito num envio. Escolha arquivos menores ou envie menos arquivos por vez."
    }

    /** Erros de um campo do formulário (ex.: "recipients.0.phone"). */
    fun errors(field: String): List<String> = (this as? Validation)?.errors?.get(field).orEmpty()
}

/** Corpo multipart/form-data, como o formulário do site (arquivos e campos com colchetes, ex.: recipients[0][name]). */
class MultipartForm(val boundary: String = "ODSign-${UUID.randomUUID()}") {
    private val body = ByteArrayOutputStream()

    val contentType: String get() = "multipart/form-data; boundary=$boundary"

    fun add(name: String, value: String) {
        write("--$boundary\r\n")
        write("Content-Disposition: form-data; name=\"${escape(name)}\"\r\n\r\n")
        write(PlainText.composed(value))
        write("\r\n")
    }

    fun addFile(name: String, data: ByteArray, filename: String, mimeType: String) {
        write("--$boundary\r\n")
        write("Content-Disposition: form-data; name=\"${escape(name)}\"; filename=\"${escape(PlainText.composed(filename))}\"\r\n")
        write("Content-Type: $mimeType\r\n\r\n")
        body.write(data)
        write("\r\n")
    }

    fun finished(): ByteArray {
        val out = ByteArrayOutputStream()
        body.writeTo(out)
        out.write("--$boundary--\r\n".toByteArray(Charsets.UTF_8))
        return out.toByteArray()
    }

    private fun write(text: String) = body.write(text.toByteArray(Charsets.UTF_8))

    companion object {
        fun escape(text: String): String = text.replace("\"", "%22").replace("\r", "").replace("\n", "")
    }
}

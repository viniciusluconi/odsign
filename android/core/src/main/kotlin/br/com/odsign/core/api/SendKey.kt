package br.com.odsign.core.api

import java.util.UUID

/**
 * A chave de um envio (`Idempotency-Key`): a mesma enquanto a pessoa tenta enviar o mesmo envelope, para o servidor
 * reconhecer a nova tentativa em vez de mandar outro igual. Mudou qualquer coisa no envelope, é outro envio.
 */
class SendKey<T> {
    private var last: Pair<T, String>? = null

    fun of(content: T): String {
        last?.let { (sent, key) -> if (sent == content) return key }
        return UUID.randomUUID().toString().also { last = content to it }
    }
}

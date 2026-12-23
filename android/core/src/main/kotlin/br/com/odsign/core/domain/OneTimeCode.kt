package br.com.odsign.core.domain

/**
 * O código digitado nas caixas. O cursor não aparece nelas, então cada algarismo entra no fim e apagar tira o último, também
 * depois de um toque no meio; colar um código inteiro troca o que havia.
 */
object OneTimeCode {
    fun typed(input: String, previous: String, length: Int): String {
        val digits = input.filter { it in '0'..'9' }
        val start = digits.commonPrefixWith(previous).length
        val end = digits.drop(start).commonSuffixWith(previous.drop(start)).length
        val added = digits.substring(start, digits.length - end)
        val removed = previous.length - start - end
        return when {
            added.length >= length -> added.take(length)
            added.isEmpty() -> previous.dropLast(removed)
            removed > 0 -> digits.take(length)
            else -> (previous + added).take(length)
        }
    }
}

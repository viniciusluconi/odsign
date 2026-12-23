package br.com.odsign.core.domain

/**
 * Celular como o servidor guarda (`App\Support\Phone`): só dígitos com o código do país. Sem "+" na frente, o número é
 * tratado como brasileiro (DDD + 8 ou 9 dígitos ganham o 55).
 */
object PhoneNumber {
    /** Dígitos com DDI ou nulo quando o número não é válido. */
    fun normalize(input: String?): String? {
        val raw = input.orEmpty().trim()
        if (raw.isEmpty()) return null
        val international = raw.startsWith("+") || raw.startsWith("00")
        var digits = raw.filter { it in '0'..'9' }
        if (raw.startsWith("00")) {
            digits = digits.drop(2)
        }
        if (!international) {
            digits = digits.trimStart('0')
            if (digits.length == 10 || digits.length == 11) {
                digits = "55$digits"
            }
        }
        if (digits.startsWith("55") && digits.length >= 12) {
            return if (isBrazilian(digits.drop(2))) digits else null
        }
        val first = digits.firstOrNull()
        if (!international || first == null || first == '0' || digits.length !in 8..15) {
            return null
        }
        return digits
    }

    /** DDD de 11 a 99 + 8 dígitos (fixo ou celular antigo) ou 9 dígitos começando com 9 (celular). */
    internal fun isBrazilian(national: String): Boolean {
        if ((national.length != 10 && national.length != 11) || !national.all { it in '0'..'9' }) return false
        if (national[0] == '0' || national[1] == '0') return false
        return national.length == 10 || national[2] == '9'
    }

    /** +55 11 98765-4321 (outros países: +DDI e o restante). */
    fun format(digits: String?): String {
        val d = digits.orEmpty().filter { it in '0'..'9' }
        if (d.isEmpty()) return ""
        if (d.startsWith("55") && (d.length == 12 || d.length == 13)) {
            val ddd = d.substring(2, 4)
            val local = d.substring(4)
            return "+55 $ddd ${local.dropLast(4)}-${local.takeLast(4)}"
        }
        return "+$d"
    }

    /**
     * O número guardado (dígitos com o código do país) no campo: o brasileiro com a máscara e o de outro país com o "+",
     * senão ele seria lido como brasileiro ao salvar ou enviar (o phoneFieldValue do site).
     */
    fun editable(stored: String?): String {
        val d = stored.orEmpty().filter { it in '0'..'9' }
        return when {
            d.isEmpty() -> ""
            d.startsWith("55") && (d.length == 12 || d.length == 13) -> typing(d.drop(2))
            else -> "+$d"
        }
    }

    /** O que vai ao servidor, com o "+" e o código do país. O que não é válido vai como está: ele recusa, em vez de sumir. */
    fun sendable(typed: String): String? = normalize(typed)?.let { "+$it" } ?: typed.trim().ifEmpty { null }

    /** Máscara enquanto a pessoa digita: (11) 98765-4321; com "+" na frente (outro país), só os dígitos. */
    fun typing(input: String): String {
        val digits = input.filter { it in '0'..'9' }
        if (input.trimStart().startsWith("+")) return "+$digits"
        // Colou com o 55 na frente (5511987654321): fica no formato nacional, como no site. No campo já com a máscara,
        // "(55) 99123-4567" é o DDD 55: o dígito a mais é só ignorado, em vez de virar outro número. Tecla a tecla, 5511987654321
        // também passa por essa máscara, mas não como celular: "(55) 1198", ou "(55) 9198" nos DDDs de 91 a 99.
        val masked = Regex("^\\(55\\) 9\\d[0-8]\\d").containsMatchIn(input)
        val d = (if (digits.length > 11 && digits.startsWith("55") && !masked) digits.drop(2) else digits).take(11)
        return when (d.length) {
            0 -> ""
            in 1..2 -> "($d"
            in 3..6 -> "(${d.take(2)}) ${d.drop(2)}"
            in 7..10 -> "(${d.take(2)}) ${d.drop(2).take(4)}-${d.drop(6)}"
            else -> "(${d.take(2)}) ${d.drop(2).take(5)}-${d.drop(7)}"
        }
    }
}

/** Validação simples de e-mail (a definitiva é a do servidor). */
object EmailAddress {
    fun isValid(input: String?): Boolean {
        val text = input.orEmpty().trim()
        if (text.length > 190 || text.contains(" ")) return false
        val parts = text.split("@")
        if (parts.size != 2 || parts[0].isEmpty()) return false
        val domain = parts[1]
        val dot = domain.lastIndexOf('.')
        if (dot <= 0) return false
        return domain.length - dot - 1 >= 2
    }
}

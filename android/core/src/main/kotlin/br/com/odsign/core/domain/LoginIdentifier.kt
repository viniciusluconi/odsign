package br.com.odsign.core.domain

/**
 * Campo único da entrada: e-mail ou número de telefone (docs/modulos/login-telefone.md), com as regras do site
 * (`resources/js/lib/loginId.ts`).
 */
object LoginIdentifier {
    /** Telefone é o que só tem números e a pontuação deles; qualquer outra coisa (letra, "@", "_") é e-mail. */
    fun isPhone(value: String): Boolean = value.any { it in '0'..'9' } && value.all { it in '0'..'9' || it.isWhitespace() || it in "()+.-" }

    /** O que falta no campo, ou nulo. */
    fun problem(value: String, phones: Boolean): String? = when {
        phones && isPhone(value) -> if (PhoneNumber.normalize(value) == null) "Informe um número de telefone válido, com DDD." else null
        EmailAddress.isValid(value) -> null
        phones -> "Informe um e-mail ou um número de telefone com DDD."
        else -> "Informe um e-mail válido."
    }

    /**
     * Máscara de telefone enquanto só há números, sem atrapalhar o e-mail que começa com eles: na primeira letra (ou no ponto e
     * no hífen que a pessoa digita), a máscara sai e o texto fica como foi digitado ("(20) 24" + "-" vira "2024-"). O cursor
     * fica atrás dos mesmos caracteres.
     */
    fun typing(next: String, cursor: Int, previous: String): PhoneNumber.Typed {
        // Só a máscara abre parênteses no começo.
        val masked = previous.startsWith("(")
        if (!isPhone(next)) {
            if (!masked || '(' !in next) return PhoneNumber.Typed(next, cursor)
            val plain = next.filter { !it.isWhitespace() && it != '(' && it != ')' }
            return placed(if ('-' in previous) withoutMaskDash(plain) else plain, next, cursor)
        }
        if (next.trimStart().startsWith("+")) return PhoneNumber.typing(next, cursor, previous)
        if (next.length > previous.length && (next.last() == '.' || next.last() == '-')) {
            return placed((if (masked) next.filter { it in '0'..'9' } else next.dropLast(1)) + next.last(), next, cursor)
        }
        if (!masked && previous.any { it == '.' || it == '-' }) return PhoneNumber.Typed(next, cursor)
        // Mais de 11 números ficam como foram digitados, também com o 55 na frente (que vale como telefone): ainda pode ser o
        // começo de um e-mail, e a máscara tiraria o 55 dele.
        val digits = next.filter { it in '0'..'9' }
        return if (digits.length > 11) placed(digits, next, cursor) else PhoneNumber.typing(next, cursor, previous)
    }

    /** O cursor de [typed] no [text] sem a máscara: atrás dos mesmos caracteres, sem contar os que ela põe e tira. */
    private fun placed(text: String, typed: String, cursor: Int): PhoneNumber.Typed {
        if (cursor >= typed.length) return PhoneNumber.Typed(text, text.length)
        val count = typed.take(cursor).count(::kept)
        var seen = 0
        text.forEachIndexed { index, char -> if (seen == count) return PhoneNumber.Typed(text, index) else if (kept(char)) seen++ }
        return PhoneNumber.Typed(text, text.length)
    }

    private fun kept(char: Char) = !char.isWhitespace() && char !in "()-"

    /** Tira o traço que a máscara pôs entre dois números; o que a pessoa digitou depois dele fica. */
    private fun withoutMaskDash(text: String): String = Regex("(?<=[0-9])-(?=[0-9])").replaceFirst(text, "")
}

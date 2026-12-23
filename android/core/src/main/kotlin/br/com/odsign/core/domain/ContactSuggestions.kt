package br.com.odsign.core.domain

import br.com.odsign.core.models.Contact
import java.text.Normalizer

/**
 * Os contatos da conta sugeridos ao digitar o nome em Preparar, com as regras do site (docs/modulos/contacts.md): todas as
 * palavras digitadas no nome, em qualquer ordem e sem diferença de acentos, e antes os que começam com o texto.
 */
object ContactSuggestions {
    const val LIMIT = 5
    private val marks = Regex("\\p{Mn}+")
    private val spaces = Regex("\\s+")

    /**
     * Dos contatos que a busca trouxe, os que servem para este texto. Com número, @, ponto ou _, vale o que a busca achou pelo
     * e-mail ou pelo celular.
     */
    fun best(contacts: List<Contact>, text: String): List<Contact> {
        val typed = simple(text)
        if (typed.length < 2) return emptyList()
        val byName = typed.none { it.isDigit() || it in "@._" }
        val words = typed.split(' ')
        return contacts.map { it to simple(it.name) }
            .filter { (_, name) -> !byName || words.all { it in name } }
            .sortedBy { (_, name) -> if (name.startsWith(typed)) 0 else if (" $typed" in name) 1 else 2 }
            .take(LIMIT).map { it.first }
    }

    /** Em minúsculas, sem acentos e com um espaço só entre as palavras. */
    private fun simple(text: String): String =
        Normalizer.normalize(text, Normalizer.Form.NFD).replace(marks, "").lowercase().trim().replace(spaces, " ")
}

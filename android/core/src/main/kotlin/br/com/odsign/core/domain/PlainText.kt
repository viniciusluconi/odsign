package br.com.odsign.core.domain

import java.text.BreakIterator
import java.text.Normalizer

/**
 * O texto como o servidor guarda e conta: o acento junto da letra (o nome de um arquivo do iPhone ou do Mac vem com ele separado,
 * e a busca não o acharia) e o limite em caracteres Unicode, dos quais um emoji pode usar vários.
 */
object PlainText {
    /** O limite do assunto de um envelope. */
    const val SUBJECT = 100

    fun composed(text: String): String = Normalizer.normalize(text, Normalizer.Form.NFC)

    fun count(text: String): Int = composed(text).let { it.codePointCount(0, it.length) }

    /** O começo do texto que cabe no limite, sem partir uma letra nem um emoji. */
    fun limited(text: String, limit: Int): String {
        if (count(text) <= limit) return text
        val letters = BreakIterator.getCharacterInstance().apply { setText(text) }
        var end = 0
        var used = 0
        var next = letters.next()
        while (next != BreakIterator.DONE) {
            used += count(text.substring(end, next))
            if (used > limit) break
            end = next
            next = letters.next()
        }
        return text.substring(0, end)
    }
}

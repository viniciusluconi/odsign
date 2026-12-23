package br.com.odsign.core.domain

/** O nome do arquivo que a prévia e o compartilhar gravam no aparelho; na tela, o documento segue com o nome inteiro. */
object FileNames {
    /** O sistema aceita 255 bytes, e a letra com acento ocupa 2; a folga é do que outros apps acrescentam ao nome. */
    private const val LIMIT = 200

    /** Sem os sinais que o sistema não aceita e cortado para caber, sempre com a extensão. */
    fun onDisk(filename: String): String {
        val clean = filename.map { if (it in "/\\:" || it.isISOControl()) '-' else it }.joinToString("").trim()
        val dot = clean.lastIndexOf('.')
        val extension = if (dot >= 0 && clean.length - dot in 2..11) clean.substring(dot) else ""
        val name = clean.removeSuffix(extension)
        if (name.all { it == '.' }) return "documento" + extension.ifEmpty { ".pdf" }

        var room = LIMIT - extension.toByteArray().size
        val fits = StringBuilder()
        for (point in name.codePoints()) {
            val letter = String(Character.toChars(point))
            room -= letter.toByteArray().size
            if (room < 0) break
            fits.append(letter)
        }
        return fits.toString().trimEnd() + extension
    }
}

package br.com.odsign.core

import org.junit.Assert.assertTrue
import org.junit.Test
import java.io.File

/**
 * O núcleo roda os testes na JVM 21, mas o app vai para o Android 9 (minSdk 28), que não tem todo o Java novo. O lint
 * do Android não confere APIs em módulo JVM puro, então os casos que já quebraram o app ficam barrados aqui.
 * Ex.: URLEncoder.encode(String, Charset) só existe da API 33; no Android 9 a 12 o botão Entrar fechava o app.
 */
class AndroidCompatibilityTest {
    private val forbidden = mapOf(
        Regex("""URL(En|De)coder\.(en|de)code\([^\n]*,\s*(Charsets|StandardCharsets)\.""") to
            "URLEncoder/URLDecoder com Charset (API 33): use \"UTF-8\"",
        Regex("""\.readAllBytes\(\)""") to "InputStream.readAllBytes (API 33): use readBytes() do Kotlin",
        Regex("""\.transferTo\(""") to "InputStream.transferTo (API 33): use copyTo() do Kotlin",
    )

    @Test
    fun coreUsesOnlyJavaApisAvailableOnAndroid9() {
        val sources = File("src/main/kotlin").walkTopDown().filter { it.extension == "kt" }.toList()
        assertTrue("fontes do núcleo não encontradas", sources.isNotEmpty())
        val problems = sources.flatMap { file ->
            file.readLines().withIndex().flatMap { (index, line) ->
                forbidden.filterKeys { it.containsMatchIn(line) }.values.map { "${file.path}:${index + 1}: $it" }
            }
        }
        assertTrue(problems.joinToString("\n"), problems.isEmpty())
    }
}

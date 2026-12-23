package br.com.odsign.app

import android.app.Application
import android.content.ClipDescription
import android.content.ClipboardManager
import br.com.odsign.app.design.SecretClipboard
import br.com.odsign.app.design.TemporaryFiles
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.annotation.Config

/** O que o app deixa no aparelho: os documentos da prévia e do compartilhar e o que a pessoa copia. */
@RunWith(RobolectricTestRunner::class)
@Config(sdk = [35], application = Application::class)
class DeviceFilesTest {
    private val context = RuntimeEnvironment.getApplication()

    @Test
    fun documentsLeaveTheDevice() {
        val file = TemporaryFiles.write(context, "um".toByteArray(), "Contrato.pdf")
        assertEquals("um", file.readText())
        TemporaryFiles.clear(context)
        assertFalse(file.exists())
        TemporaryFiles.clear(context)
        assertTrue("a pasta volta com o próximo documento", TemporaryFiles.write(context, "dois".toByteArray(), "Contrato.pdf").exists())
    }

    @Test
    fun longNamesCanBeSaved() {
        for (name in listOf("a".repeat(300) + ".pdf", "Locação ".repeat(40) + ".pdf")) {
            assertEquals("um", TemporaryFiles.write(context, "um".toByteArray(), name).readText())
        }
    }

    @Test
    fun copiedSecretsAreMarkedAsSensitive() {
        SecretClipboard.copy(context, "Chave do ODSign", "JBSWY3DPEHPK3PXP")
        val clip = context.getSystemService(ClipboardManager::class.java).primaryClip!!
        assertEquals("JBSWY3DPEHPK3PXP", clip.getItemAt(0).text)
        assertTrue(clip.description.extras.getBoolean(ClipDescription.EXTRA_IS_SENSITIVE))
    }
}

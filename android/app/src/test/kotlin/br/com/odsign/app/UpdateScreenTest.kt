package br.com.odsign.app

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Test
import org.robolectric.RuntimeEnvironment
import org.robolectric.Shadows.shadowOf

/** App abaixo da versão mínima: a tela diz para atualizar e leva à loja, sem o Sair, que faria a pessoa perder a sessão. */
class UpdateScreenTest : ScreenTest() {
    @Test
    fun oldAppGoesToTheStoreAndKeepsTheAccount() {
        val server = TestServer()
        server.answer = { _, _ -> TestServer.json("""{"message":"Atualize o app no Google Play para continuar.","code":"inactive","update":true,"minimum":"9.0.0"}""", 403) }
        launch(server)
        waitFor("Atualize o ODSign")
        waitFor("Atualize o app no Google Play para continuar.")
        assertFalse(has("Acesso suspenso") || has("Sair desta conta"))
        tap("update-app")
        val store = shadowOf(RuntimeEnvironment.getApplication()).nextStartedActivity
        assertEquals("https://play.google.com/store/apps/details?id=br.com.odsign.app", store.dataString)
        assertEquals("com.android.vending", store.`package`)
        assertEquals("ods_teste", tokens.token)
    }
}

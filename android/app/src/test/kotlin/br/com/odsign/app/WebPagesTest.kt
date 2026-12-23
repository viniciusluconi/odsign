package br.com.odsign.app

import android.app.Activity
import android.app.Application
import android.content.ComponentName
import android.content.Intent
import android.content.IntentFilter
import androidx.browser.customtabs.CustomTabsService
import br.com.odsign.app.design.WebPages
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.Robolectric
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.Shadows.shadowOf
import org.robolectric.annotation.Config
import org.robolectric.shadows.ShadowToast

/** O endereço de download é do app.odsign.com.br, que o app também abre: ele tem de ir para o navegador, e não voltar ao app. */
@RunWith(RobolectricTestRunner::class)
@Config(sdk = [35], application = Application::class)
class WebPagesTest {
    private val url = "https://app.odsign.com.br/envelopes/0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01/baixar/combinado"
    private val app = RuntimeEnvironment.getApplication()

    private fun installBrowser(customTabs: Boolean) = shadowOf(app.packageManager).run {
        val activity = ComponentName("com.android.chrome", "Main")
        addActivityIfNotPresent(activity)
        addIntentFilterForActivity(activity, IntentFilter(Intent.ACTION_VIEW).apply {
            addCategory(Intent.CATEGORY_DEFAULT)
            addCategory(Intent.CATEGORY_BROWSABLE)
            addDataScheme("http")
            addDataScheme("https")
        })
        if (customTabs) {
            val service = ComponentName("com.android.chrome", "Tabs")
            addServiceIfNotPresent(service)
            addIntentFilterForService(service, IntentFilter(CustomTabsService.ACTION_CUSTOM_TABS_CONNECTION))
        }
    }

    private fun opened(url: String = this.url): Intent? {
        val activity = Robolectric.buildActivity(Activity::class.java).create().get()
        WebPages.open(activity, url)
        return shadowOf(activity).nextStartedActivity
    }

    @Test
    fun ownAddressOpensInTheBrowser() {
        installBrowser(customTabs = true)
        val intent = opened()!!
        assertEquals(url, intent.dataString)
        assertEquals("com.android.chrome", intent.`package`)
    }

    /** Navegador sem as guias dentro do app: só quem abre qualquer endereço da web serve, e o app abre só os dele. */
    @Test
    fun browserWithoutTabsAlsoWorks() {
        installBrowser(customTabs = false)
        val intent = opened()!!
        assertEquals(url, intent.dataString)
        assertNull(intent.`package`)
        val browsers = intent.selector!!
        assertEquals("https:", browsers.dataString)
        assertTrue(browsers.hasCategory(Intent.CATEGORY_BROWSABLE))
        assertEquals(listOf("com.android.chrome"), app.packageManager.queryIntentActivities(browsers, 0).map { it.activityInfo.packageName })
    }

    @Test
    fun withoutABrowserThePersonIsTold() {
        shadowOf(app).checkActivities(true)
        assertNull(opened("https://verificar.odsign.com.br"))
        assertEquals("Instale um navegador para abrir esta página.", ShadowToast.getTextOfLatestToast())
    }
}

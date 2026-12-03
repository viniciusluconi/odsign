package br.com.odsign.core

import br.com.odsign.core.api.ApiClient
import br.com.odsign.core.mock.MockTransport
import br.com.odsign.core.mock.SampleData
import br.com.odsign.core.models.JsonCoding
import br.com.odsign.core.models.NotificationAction
import br.com.odsign.core.models.NotificationFilter
import kotlinx.coroutines.test.runTest
import kotlinx.serialization.json.jsonArray
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** Central de notificações do app: lida, não lida e excluir (de vez), sem Arquivar nem a aba Arquivadas (02/12/2026). */
class NotificationsTest {
    private val base = "https://app.odsign.com.br"
    private val items = SampleData.notifications()

    @Test
    fun noArchiveInTheApp() {
        assertEquals(listOf("all", "unread"), NotificationFilter.entries.map { it.raw })
        assertEquals(listOf("read", "unread", "delete"), NotificationAction.entries.map { it.raw })
        assertNull("filtro antigo dos apps das lojas", NotificationFilter.from("archived"))
    }

    @Test
    fun deleteLeavesTheListAtOnce() {
        val after = NotificationAction.DELETE.applied(items, listOf(6), NotificationFilter.ALL)
        assertEquals(listOf(5, 4, 3, 2, 1), after.map { it.id })
        // Excluir lidas (sem ids): só as lidas saem, como no servidor.
        val read = NotificationAction.DELETE.applied(items, null, NotificationFilter.ALL)
        assertEquals(listOf(6, 5, 4), read.map { it.id })
        assertTrue(read.none { it.read })
    }

    @Test
    fun readAndUnreadMarkTheItems() {
        val read = NotificationAction.READ.applied(items, listOf(6), NotificationFilter.ALL)
        assertTrue(read.first { it.id == 6 }.read)
        assertEquals(6, read.size)
        val unreadTab = items.filterNot { it.read }
        assertEquals("lida sai da aba Não lidas", listOf(5, 4), NotificationAction.READ.applied(unreadTab, listOf(6), NotificationFilter.UNREAD).map { it.id })
        assertTrue("sem ids: todas lidas", NotificationAction.READ.applied(items, null, NotificationFilter.ALL).all { it.read })
        assertFalse(NotificationAction.UNREAD.applied(items, listOf(3), NotificationFilter.ALL).first { it.id == 3 }.read)
    }

    @Test
    fun deleteSendsTheIdsOrAll() = runTest {
        val transport = RecordingTransport(body = """{"ids":[3],"data":{"unseen":0,"unread":1}}""")
        val client = ApiClient(base, transport) { "t" }
        assertEquals(listOf(3), client.updateNotifications(NotificationAction.DELETE, listOf(3)).ids)
        client.updateNotifications(NotificationAction.DELETE)
        val (one, all) = transport.requests
        assertEquals("POST", one.method)
        assertEquals("https://app.odsign.com.br/api/app/notifications/update", one.url)
        val single = JsonCoding.json.parseToJsonElement(one.body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("delete", single["action"]!!.jsonPrimitive.content)
        assertEquals(listOf(3), single["ids"]!!.jsonArray.map { it.jsonPrimitive.content.toInt() })
        assertFalse(single.containsKey("all"))
        val readOnes = JsonCoding.json.parseToJsonElement(all.body!!.toString(Charsets.UTF_8)).jsonObject
        assertEquals("delete", readOnes["action"]!!.jsonPrimitive.content)
        assertEquals("true", readOnes["all"]!!.jsonPrimitive.content)
        assertFalse(readOnes.containsKey("ids"))
    }

    @Test
    fun mockServerDeletesForGood() = runTest {
        val client = ApiClient(base, MockTransport()) { "ods_exemplo_do_app" }
        val deleted = client.updateNotifications(NotificationAction.DELETE, listOf(6))
        assertEquals(listOf(6), deleted.ids)
        assertEquals(2, deleted.data.unread)
        assertFalse(client.notifications(NotificationFilter.ALL).data.any { it.id == 6 })

        val readOnes = client.updateNotifications(NotificationAction.DELETE)
        assertEquals(setOf(3, 2, 1), readOnes.ids.toSet())
        assertEquals(listOf(5, 4), client.notifications(NotificationFilter.ALL).data.map { it.id })
        assertEquals(2, readOnes.data.unread)
    }
}

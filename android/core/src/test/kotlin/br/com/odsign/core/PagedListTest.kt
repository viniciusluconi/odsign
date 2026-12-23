package br.com.odsign.core

import br.com.odsign.core.domain.PagedList
import br.com.odsign.core.domain.Slice
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** As listas com páginas (envelopes, contatos, modelos, notificações e a busca). */
class PagedListTest {
    private fun slice(range: IntRange, next: String?) = Slice(range.toList(), next)
    private fun PagedList<Int, String>.more(key: String, cursor: String, slice: Slice<Int>) = more(key, cursor, slice) { it }

    @Test
    fun pagesFollowOneAnotherAndAreAskedOnce() {
        var list = PagedList<Int, String>().wanting("todos")
        assertNull("nada chegou ainda", list.nextToAsk)
        list = list.first("todos", slice(1..20, "2"))
        assertEquals("2", list.nextToAsk)
        list = list.asking("2")
        assertTrue(list.loadingMore)
        assertNull("a página 2 já foi pedida", list.nextToAsk)
        list = list.more("todos", "2", slice(20..40, "3"))
        assertEquals("sem repetir o item que mudou de página", (1..40).toList(), list.items)
        list = list.asking("3").more("todos", "3", slice(41..45, null))
        assertNull("acabou", list.nextToAsk)
        assertFalse(list.loadingMore)
    }

    @Test
    fun answerFromAnotherListIsDiscarded() {
        val all = PagedList<Int, String>().wanting("todos").first("todos", slice(1..20, "2")).asking("2")
        val completed = all.wanting("concluídos")
        assertFalse("ainda são os itens da lista anterior", completed.answered)
        assertNull("não continua a lista anterior", completed.nextToAsk)
        assertEquals("a página 2 de Todos chegou tarde", completed, completed.more("todos", "2", slice(21..40, "3")))
        val loaded = completed.first("concluídos", slice(100..110, null))
        assertEquals((100..110).toList(), loaded.items)
        assertEquals("nem depois de a nova chegar", loaded, loaded.more("todos", "2", slice(21..40, "3")))
        assertEquals("a primeira página atrasada também não", loaded, loaded.first("todos", slice(1..20, "2")))
    }

    @Test
    fun failureKeepsOnlyTheListItBelongsTo() {
        val all = PagedList<Int, String>().wanting("todos").first("todos", slice(1..20, "2"))
        val failed = all.asking("2").failed("todos")
        assertEquals("atualizar ou continuar que falha não apaga a lista", all.items, failed.items)
        assertEquals("e a página pode ser pedida de novo", "2", failed.nextToAsk)
        val other = all.wanting("concluídos").failed("concluídos")
        assertTrue("os itens de Todos não ficam em Concluídos", other.items.isEmpty())
        assertFalse("nem parece que Concluídos está vazia", other.answered)
        assertEquals(all, all.failed("rascunhos"))
    }

    /** Voltar à lista: as páginas que já estavam nela vêm de novo, se a tela ainda quer a mesma. */
    @Test
    fun theSameListAskedAgainReplacesTheWholeOne() {
        val old = PagedList<Int, String>().wanting("todos").first("todos", slice(1..20, "2")).asking("2").more("todos", "2", slice(21..40, "3"))
        val fresh = PagedList<Int, String>().wanting("todos").first("todos", slice(0..19, "2")).asking("2").more("todos", "2", slice(19..39, "3"))
        assertEquals((0..39).toList(), old.replacedBy(fresh).items)
        assertEquals("e continua de onde parou", "3", old.replacedBy(fresh).nextToAsk)
        val completed = old.wanting("concluídos")
        assertEquals("a tela já quer outra", completed, completed.replacedBy(fresh))
    }

    /** Muito abaixo na lista, só as primeiras páginas vêm de novo: o resto continua, sem repetir o que mudou de lugar. */
    @Test
    fun theBeginningAskedAgainKeepsTheRest() {
        val old = PagedList<Int, String>().wanting("todos").first("todos", slice(1..60, "4"))
        val fresh = PagedList<Int, String>().wanting("todos").first("todos", slice(0..19, "2"))
        val list = old.startingWith(fresh) { it }
        assertEquals((0..60).toList(), list.items)
        assertEquals("e segue de onde tinha parado", "4", list.nextToAsk)
        val without3 = PagedList<Int, String>().wanting("todos").first("todos", Slice((1..21) - 3, "2"))
        assertEquals("o que saiu do começo não volta no meio", (1..60) - 3, old.startingWith(without3) { it }.items)
        val shorter = PagedList<Int, String>().wanting("todos").first("todos", slice(1..15, null))
        assertEquals("a lista encolheu: só o que existe", (1..15).toList(), old.startingWith(shorter) { it }.items)
        val completed = old.wanting("concluídos")
        assertEquals("a tela já quer outra", completed, completed.startingWith(fresh) { it })
    }

    /** Os envelopes de baixo que mudaram sobem para o topo, e um de cima pode ter saído: o resto da lista não some. */
    @Test
    fun anItemFromFarDownThatMovedUpTakesNothingWithIt() {
        val none = emptyList<Int>()
        for ((moved, gone) in listOf(listOf(120) to none, listOf(160) to none, listOf(250) to none, listOf(120, 145) to none, none to listOf(3), listOf(130) to listOf(3, 50))) {
            val there = moved + ((1..400) - moved.toSet() - gone.toSet())
            fun page(number: Int) = Slice(there.drop(number * 20 - 20).take(20), "${number + 1}".takeIf { number * 20 < there.size })
            val old = PagedList<Int, String>().wanting("todos").first("todos", slice(1..160, "9"))
            var fresh = PagedList<Int, String>().wanting("todos").first("todos", page(1))
            for (number in 2..5) fresh = fresh.more("todos", "$number", page(number))
            var list = old.startingWith(fresh) { it }
            assertEquals("subiram $moved, saíram $gone", there.take(list.items.size), list.items)
            assertTrue(list.items.size >= 158)
            while (true) {
                val cursor = list.nextToAsk ?: break
                list = list.asking(cursor).more("todos", cursor, page(cursor.toInt()))
            }
            assertEquals("rolando até o fim: subiram $moved, saíram $gone", there, list.items)
        }
    }

    /** O que a pessoa mudou e já não é desta lista sai do resto, em vez de ficar com a situação antiga. */
    @Test
    fun whatNoLongerBelongsLeavesTheRest() {
        val old = PagedList<Int, String>().wanting("em curso").first("em curso", slice(1..160, "9"))
        val fresh = PagedList<Int, String>().wanting("em curso").first("em curso", slice(1..100, "6"))
        val list = old.startingWith(fresh, stale = { it == 150 }) { it }
        assertEquals((1..160) - 150, list.items)
        assertEquals("a página anterior vem de novo", "8", list.nextToAsk)
    }

    /** Puxar para atualizar com a página seguinte a caminho: ela só entra se ainda continua a lista. */
    @Test
    fun refreshWhileTheNextPageLoads() {
        val list = PagedList<Int, String>().wanting("todos").first("todos", slice(1..20, "2")).asking("2").more("todos", "2", slice(21..40, "3")).asking("3")
        val refreshed = list.first("todos", slice(1..20, "2"))
        assertEquals(refreshed, refreshed.more("todos", "3", slice(41..45, null)))
        assertEquals((1..40).toList(), refreshed.more("todos", "2", slice(21..40, "3")).items)
    }
}

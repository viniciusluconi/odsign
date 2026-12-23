package br.com.odsign.core.domain

/** Um pedaço de uma lista e de onde ela continua; [next] nulo no fim. */
data class Slice<T>(val items: List<T>, val next: String?)

/**
 * Uma lista que chega em páginas: a que a tela quer ([wanted]: a situação, a pasta, a busca) e a que os itens são
 * ([loaded]). A resposta de outra lista é descartada, e cada página é pedida uma vez só.
 */
data class PagedList<T, K : Any>(
    val items: List<T> = emptyList(),
    val wanted: K? = null,
    val loaded: K? = null,
    private val next: String? = null,
    private val asked: String? = null,
) {
    /** Os itens são da lista que a tela quer: só então, sem nenhum, ela está mesmo vazia. */
    val answered: Boolean get() = wanted != null && loaded == wanted
    val loadingMore: Boolean get() = asked != null

    /** A página a pedir agora; nula no fim da lista, com uma já pedida ou com outra lista a caminho. */
    val nextToAsk: String? get() = next.takeIf { answered && asked == null }

    fun wanting(key: K): PagedList<T, K> = if (key == wanted) this else copy(wanted = key, asked = null)

    fun first(key: K, slice: Slice<T>): PagedList<T, K> =
        if (key == wanted) PagedList(slice.items, wanted, key, slice.next) else this

    /** A mesma lista pedida de novo, com as páginas que já tinha; se a tela já quer outra, não vale mais. */
    fun replacedBy(fresh: PagedList<T, K>): PagedList<T, K> = if (fresh.wanted == wanted) fresh else this

    /**
     * As primeiras páginas pedidas de novo: o resto da lista continua como estava, e ela segue de onde tinha parado. No resto,
     * [stale] diz o que já mudou: se ainda fosse desta lista, teria vindo no começo.
     */
    fun startingWith(fresh: PagedList<T, K>, stale: (T) -> Boolean = { false }, id: (T) -> Any): PagedList<T, K> {
        if (fresh.wanted != wanted || fresh.next == null) return replacedBy(fresh)
        // O resto começa depois do último do começo novo que já estava aqui, sem os que subiram de lá para o começo.
        val place = items.withIndex().associate { (index, item) -> id(item) to index }
        val last = fresh.items.asReversed().firstNotNullOfOrNull { place[id(it)] } ?: return fresh
        val known = fresh.items.mapTo(mutableSetOf(), id)
        val all = fresh.items + items.drop(last + 1).filterNot { id(it) in known || stale(it) }
        // Saiu gente do começo: o que vem depois subiu para a página anterior, e ela é pedida de novo.
        val page = next?.toIntOrNull()?.takeIf { all.size < items.size && it > 1 }
        return fresh.copy(items = all, next = page?.let { "${it - 1}" } ?: next, asked = null)
    }

    fun asking(cursor: String): PagedList<T, K> = copy(asked = cursor)

    fun more(key: K, cursor: String, slice: Slice<T>, id: (T) -> Any): PagedList<T, K> {
        if (key != wanted || key != loaded || cursor != next) return this
        val known = items.mapTo(mutableSetOf(), id)
        return copy(items = items + slice.items.filter { known.add(id(it)) }, next = slice.next, asked = null)
    }

    /** O pedido falhou: os itens da lista anterior não ficam no lugar da que não chegou. */
    fun failed(key: K): PagedList<T, K> = when {
        key != wanted -> this
        key == loaded -> copy(asked = null)
        else -> PagedList(wanted = wanted)
    }
}

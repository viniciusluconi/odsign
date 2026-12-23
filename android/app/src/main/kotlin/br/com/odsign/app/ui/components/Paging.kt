package br.com.odsign.app.ui.components

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.core.domain.PagedList
import br.com.odsign.core.domain.Slice
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

/**
 * Uma lista com páginas na tela (envelopes, contatos, modelos, notificações e a busca): a primeira página, o puxar para
 * atualizar e as seguintes ao chegar perto do fim, com as regras do [PagedList].
 */
class PagedModel<T, K : Any>(private val id: (T) -> Any, private val stale: (AppModel, T) -> Boolean = { _, _ -> false }, private val fetch: suspend (AppModel, K, String?) -> Slice<T>) {
    var list by mutableStateOf(PagedList<T, K>())
        private set
    var error by mutableStateOf<String?>(null)
        private set

    /** A falha da página seguinte aparece no fim da lista, onde a pessoa está. */
    var moreError by mutableStateOf<String?>(null)
        private set
    var loading by mutableStateOf(false)
        private set
    var refreshing by mutableStateOf(false)
        private set
    val scroll = LazyListState()

    val items: List<T> get() = list.items

    /** Só depois de uma resposta boa: com erro ou carregando, a lista vazia não quer dizer nada. */
    val isEmpty: Boolean get() = list.answered && items.isEmpty()

    /** Ao voltar para a mesma lista, ela vem de novo (até [RELOADED_PAGES] páginas), e a pessoa continua onde estava. */
    suspend fun reload(app: AppModel, key: K, fromTheTop: Boolean = false) {
        val another = list.loaded != key
        val shown = if (another || fromTheTop) 0 else items.size
        list = list.wanting(key)
        loading = another
        try {
            var fresh = PagedList<T, K>().wanting(key).first(key, fetch(app, key, null))
            var pages = 1
            // Muito abaixo na lista, só o começo vem de novo: cada página é um pedido, e o servidor aceita um tanto por minuto.
            while (fresh.items.size < shown && pages < RELOADED_PAGES) {
                val cursor = fresh.nextToAsk ?: break
                fresh = fresh.asking(cursor).more(key, cursor, fetch(app, key, cursor), id)
                pages += 1
            }
            list = if (fresh.items.size < shown) list.startingWith(fresh, { stale(app, it) }, id) else list.replacedBy(fresh)
            error = null
            moreError = null
            // Vale no próximo desenho: a carga não espera a lista aparecer nem o dedo que a arrasta.
            if (another) scroll.requestScrollToItem(0)
        } catch (failure: CancellationException) {
            throw failure
        } catch (failure: Exception) {
            list = list.failed(key)
            error = app.message(failure)
        } finally {
            loading = false
        }
    }

    /** Puxar para atualizar e Tentar de novo: a mesma lista, do começo. */
    suspend fun refresh(app: AppModel) {
        val key = list.wanted ?: return
        refreshing = true
        try {
            reload(app, key, fromTheTop = true)
        } finally {
            refreshing = false
        }
    }

    suspend fun loadMore(app: AppModel) {
        val key = list.wanted ?: return
        val cursor = list.nextToAsk ?: return
        list = list.asking(cursor)
        moreError = null
        try {
            list = list.more(key, cursor, fetch(app, key, cursor), id)
        } catch (failure: Exception) {
            list = list.failed(key)
            moreError = app.message(failure)
        }
    }

    /** Muda os itens na hora, antes de o servidor responder. */
    fun edit(change: (List<T>) -> List<T>) {
        list = list.copy(items = change(items))
    }

    fun clear() {
        list = PagedList()
        error = null
        moreError = null
    }
}

private const val RELOADED_PAGES = 5

/**
 * Pede a página seguinte quando o fim da lista se aproxima; o pedido não depende do que a lista desenha enquanto espera, e o
 * que falhou só sai de novo pelo Tentar de novo.
 */
@Composable
fun LoadMoreAtTheEnd(app: AppModel, model: PagedModel<*, *>) {
    LaunchedEffect(model) {
        snapshotFlow { model.scroll.layoutInfo.run { (visibleItemsInfo.lastOrNull()?.index ?: 0) to totalItemsCount } }
            .distinctUntilChanged()
            .collect { (last, total) -> if (total > 0 && last >= total - 3 && model.moreError == null) launch { model.loadMore(app) } }
    }
}

/** O fim da lista: a página seguinte carregando ou o erro dela, com o Tentar de novo. */
fun LazyListScope.pagedFooter(model: PagedModel<*, *>, onRetry: () -> Unit) {
    val error = model.moreError
    when {
        model.list.loadingMore -> item { Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) { Spinner() } }
        error != null -> item { Callout(error, Modifier.padding(top = 16.dp), actionTitle = "Tentar de novo", action = onRetry) }
    }
}

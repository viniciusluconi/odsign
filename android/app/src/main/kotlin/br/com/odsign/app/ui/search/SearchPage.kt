package br.com.odsign.app.ui.search

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.EmptyState
import br.com.odsign.app.ui.components.LoadMoreAtTheEnd
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PagedModel
import br.com.odsign.app.ui.components.SearchPill
import br.com.odsign.app.ui.components.Spinner
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.pagedFooter
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.envelopes.EnvelopeListCell
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.models.EnvelopeRow
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

/** O que foi digitado e o que apareceu, enquanto a busca está aberta: ao voltar de um envelope, a pessoa continua onde estava. */
class SearchModel {
    var query by mutableStateOf("")
    val pages = PagedModel<EnvelopeRow, String>({ it.id }, AppModel::isStale) { app, text, cursor ->
        app.api.envelopes(EnvelopeFilter.ALL, text, cursor?.toInt() ?: 1).slice
    }
}

/**
 * Pesquisar (a busca da barra superior do web, que no celular abre pelo ícone): a pílula com o foco já nela e os
 * envelopes encontrados em qualquer situação e data, pelo assunto ou pelo nome ou e-mail de um destinatário.
 */
@Composable
fun SearchPage(app: AppModel, model: SearchModel) {
    val query = model.query
    val pages = model.pages
    val scope = rememberCoroutineScope()
    val focus = remember { FocusRequester() }
    LaunchedEffect(Unit) { if (model.query.isEmpty()) runCatching { focus.requestFocus() } }
    LaunchedEffect(Unit) {
        snapshotFlow { model.query.trim() }.distinctUntilChanged().collectLatest { text ->
            if (text.length < 2) {
                pages.clear()
                return@collectLatest
            }
            delay(300)
            pages.reload(app, text)
        }
    }
    LoadMoreAtTheEnd(app, pages)
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
        Column(Modifier.contentWidth().fillMaxSize().imePadding()) {
            SearchPill(
                query, { model.query = it }, "Pesquisar envelopes",
                Modifier.padding(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 16.dp).focusRequester(focus),
                testTag = "search-field", onClear = { model.query = "" },
            )
            LazyColumn(
                Modifier.fillMaxWidth().weight(1f).testTagged("search-results"), state = pages.scroll,
                contentPadding = PaddingValues(start = PageGutter, end = PageGutter, bottom = 24.dp),
            ) {
                pages.error?.let { error ->
                    item { Callout(error, Modifier.padding(bottom = 16.dp), actionTitle = "Tentar de novo", action = { scope.launch { pages.refresh(app) } }) }
                }
                val found = pages.items
                when {
                    pages.loading && found.isEmpty() -> item { Box(Modifier.fillMaxWidth().padding(32.dp), contentAlignment = Alignment.Center) { Spinner(size = 32.dp) } }
                    pages.isEmpty -> item {
                        ContentCard { EmptyState("Search", "Nada encontrado para “${query.trim()}”.", "Confira a grafia ou pesquise por outra palavra.") }
                    }
                    found.isEmpty() -> if (pages.error == null) {
                        item { EmptyState("Search", "Pesquise os seus envelopes", "Digite o assunto ou o nome ou e-mail de quem recebeu.") }
                    }
                    else -> itemsIndexed(found, key = { _, row -> row.id }) { index, row ->
                        EnvelopeListCell(row, index == 0, index == found.lastIndex) { app.push(Route.Envelope(row.id)) }
                    }
                }
                pagedFooter(pages) { scope.launch { pages.loadMore(app) } }
            }
        }
    }
}

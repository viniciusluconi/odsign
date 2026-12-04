package br.com.odsign.app.features.home

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.ListItem
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.role
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.design.EmptyState
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.ListDivider
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.OdsCard
import br.com.odsign.app.design.OdsScreen
import br.com.odsign.app.design.ProgressBar
import br.com.odsign.app.design.Refreshable
import br.com.odsign.app.design.SectionTitle
import br.com.odsign.app.design.Spinner
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.cardColors
import br.com.odsign.app.design.listColors
import br.com.odsign.app.design.tabular
import br.com.odsign.app.design.testTagged
import br.com.odsign.app.features.envelopes.EnvelopeRowView
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.HomeData
import br.com.odsign.core.models.HomeOverview
import br.com.odsign.core.models.HomeUsage
import kotlinx.coroutines.launch

class HomeModel {
    var data by mutableStateOf<HomeData?>(null)
    var error by mutableStateOf<String?>(null)
    var loading by mutableStateOf(false)
    var refreshing by mutableStateOf(false)
    val list = LazyListState()

    suspend fun load(app: AppModel) {
        loading = data == null
        try {
            data = app.api.home()
            error = null
            app.refreshSummary()
        } catch (error: Exception) {
            this.error = app.message(error)
        } finally {
            loading = false
        }
    }
}

/** Início: o uso do mês, o que aguarda a assinatura da pessoa, os últimos envelopes e os números do momento. */
@Composable
fun HomeScreen(app: AppModel, model: HomeModel) {
    val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) {
        if (model.data == null) model.load(app)
    }
    OdsScreen("Início") { padding ->
        Refreshable(model.refreshing, onRefresh = {
            scope.launch {
                model.refreshing = true
                model.load(app)
                model.refreshing = false
            }
        }, Modifier.padding(padding)) {
            LazyColumn(Modifier.fillMaxSize(), state = model.list, contentPadding = PaddingValues(16.dp)) {
                item {
                    Column(verticalArrangement = Arrangement.spacedBy(24.dp)) {
                        Greeting(app)
                        model.data?.usage?.let { UsageCard(it) }
                        model.error?.let { error ->
                            NoticeBanner(error, actionTitle = "Tentar de novo") { scope.launch { model.load(app) } }
                        }
                        if (app.me?.user?.canSend == true) {
                            ActionTile("Enviar documento", "Envie um PDF para assinatura", "Send", testTag = "home-send") { app.startNewEnvelope() }
                        }
                        val data = model.data
                        if (data != null) {
                            if (data.tasks.isNotEmpty()) {
                                RowsCard("Aguardando a sua assinatura", data.tasks) { app.push(Route.Envelope(it)) }
                            }
                            Recent(data.recent, onAll = { app.showEnvelopes(EnvelopeFilter.ALL) }) { app.push(Route.Envelope(it)) }
                            Overview(data.overview) { app.showEnvelopes(it) }
                        } else if (model.loading) {
                            Box(Modifier.fillMaxWidth().height(200.dp), contentAlignment = Alignment.Center) { Spinner(size = 40.dp) }
                        }
                    }
                }
            }
        }
    }
}

/**
 * Uso do mês no topo do Início (02/12/2026, como a faixa do plano do site, mas sem plano, data, preço nem botão de
 * contratar, pela regra das lojas): cartão com o ícone no primary-container, a contagem e o indicador linear (primary;
 * âmbar a partir de 80%; vermelho e o cartão em âmbar no limite).
 */
@Composable
private fun UsageCard(usage: HomeUsage) {
    val meter = when {
        usage.full -> Theme.danger600
        usage.near -> Theme.warning600
        else -> MaterialTheme.colorScheme.primary
    }
    OdsCard(
        Modifier.clearAndSetSemantics { contentDescription = "${usage.used} de ${usage.limit} envelopes usados neste mês" },
        colors = if (usage.full) cardColors(Theme.warning100) else cardColors(),
    ) {
        Row(Modifier.padding(16.dp), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(
                Modifier.size(40.dp).clip(CircleShape).background(if (usage.full) Theme.warning600 else MaterialTheme.colorScheme.primaryContainer),
                contentAlignment = Alignment.Center,
            ) {
                Icon(
                    if (usage.full) "TriangleAlert" else "Send", size = 20.dp,
                    tint = if (usage.full) Theme.branco else MaterialTheme.colorScheme.onPrimaryContainer,
                )
            }
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(
                    buildAnnotatedString {
                        withStyle(MaterialTheme.typography.titleLarge.toSpanStyle().copy(color = meter, fontWeight = FontWeight.W600)) { append("${usage.used}") }
                        append(" de ${usage.limit} envelopes usados neste mês")
                    },
                    style = MaterialTheme.typography.bodyMedium.tabular(),
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                ProgressBar(if (usage.used > 0) maxOf(usage.ratio.toDouble(), 0.04) else 0.0, color = meter)
            }
        }
    }
}

@Composable
private fun Greeting(app: AppModel) {
    val first = app.me?.user?.name?.split(" ")?.firstOrNull().orEmpty()
    Column(Modifier.padding(horizontal = 4.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Text(if (first.isEmpty()) "Olá" else "Olá, $first", style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.onSurface)
        app.me?.account?.name?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
    }
}

/** Atalho do Início: cartão no primary-container com a linha do M3 (ícone, título, apoio e o chevron). */
@Composable
private fun ActionTile(title: String, subtitle: String, icon: String, testTag: String? = null, onClick: () -> Unit) {
    OdsCard(
        if (testTag != null) Modifier.testTagged(testTag) else Modifier,
        onClick = onClick,
        colors = cardColors(MaterialTheme.colorScheme.primaryContainer),
    ) {
        ListItem(
            headlineContent = { Text(title, style = MaterialTheme.typography.titleMedium) },
            supportingContent = { Text(subtitle) },
            leadingContent = { Icon(icon, size = 24.dp, tint = MaterialTheme.colorScheme.onPrimaryContainer) },
            trailingContent = { Icon("ChevronRight", size = 20.dp, tint = MaterialTheme.colorScheme.onPrimaryContainer) },
            colors = listColors(),
        )
    }
}

/** Visão geral: linhas do M3 com o ícone, o rótulo, o número e o chevron; cada uma abre a lista filtrada. */
@Composable
private fun Overview(overview: HomeOverview, show: (EnvelopeFilter) -> Unit) {
    val rows = listOf(
        Triple("Para você assinar", overview.action, "FilePen") to EnvelopeFilter.ACTION,
        Triple("Aguardando outras pessoas", overview.waiting, "Hourglass") to EnvelopeFilter.WAITING,
        Triple("Expiram em 7 dias", overview.expiring, "AlarmClock") to EnvelopeFilter.WAITING,
        Triple("Concluídos (6 meses)", overview.completed, "CircleCheck") to EnvelopeFilter.COMPLETED,
    )
    Column {
        SectionTitle("Visão geral")
        OdsCard {
            rows.forEachIndexed { index, (row, filter) ->
                val (label, value, icon) = row
                ListItem(
                    headlineContent = { Text(label) },
                    leadingContent = { Icon(icon, size = 24.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant) },
                    trailingContent = {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text("$value", style = MaterialTheme.typography.titleMedium.tabular(), color = MaterialTheme.colorScheme.onSurface)
                            Icon("ChevronRight", size = 20.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(start = 8.dp))
                        }
                    },
                    colors = listColors(),
                    modifier = Modifier.clickable { show(filter) }.clearAndSetSemantics {
                        contentDescription = "$label: $value"
                        role = Role.Button
                    },
                )
                if (index < rows.lastIndex) ListDivider(inset = 56.dp)
            }
        }
    }
}

@Composable
private fun RowsCard(title: String, rows: List<EnvelopeRow>, open: (String) -> Unit) {
    Column {
        SectionTitle(title)
        EnvelopeRowsCard(rows, open)
    }
}

@Composable
private fun Recent(rows: List<EnvelopeRow>, onAll: () -> Unit, open: (String) -> Unit) {
    Column {
        SectionTitle("Últimos envelopes", trailing = if (rows.isEmpty()) null else "Ver todos", action = onAll)
        if (rows.isEmpty()) {
            OdsCard {
                EmptyState("FileText", "Nenhum envelope ainda", "Os envelopes que você enviar ou assinar aparecem aqui.")
            }
        } else {
            EnvelopeRowsCard(rows, open)
        }
    }
}

@Composable
private fun EnvelopeRowsCard(rows: List<EnvelopeRow>, open: (String) -> Unit) {
    OdsCard {
        rows.forEachIndexed { index, row ->
            Box(Modifier.fillMaxWidth().clickable { open(row.id) }.testTagged("row-${row.id}")) {
                EnvelopeRowView(row)
            }
            if (index < rows.lastIndex) ListDivider()
        }
    }
}

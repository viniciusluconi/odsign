package br.com.odsign.app.features.home

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.role
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.design.EmptyState
import br.com.odsign.app.design.FormRow
import br.com.odsign.app.design.LargeTitle
import br.com.odsign.app.design.ListDivider
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.PrimaryButton
import br.com.odsign.app.design.Refreshable
import br.com.odsign.app.design.SectionTitle
import br.com.odsign.app.design.Spinner
import br.com.odsign.app.design.StatusBarSpacer
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.ToneCircle
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.card
import br.com.odsign.app.design.medium
import br.com.odsign.app.design.testTagged
import br.com.odsign.app.features.envelopes.EnvelopeRowView
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.HomeData
import br.com.odsign.core.models.HomeOverview
import kotlinx.coroutines.launch
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.runtime.remember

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

/** Início: o que aguarda a assinatura da pessoa, os números do momento (cada um abre a lista filtrada) e o que mudou. */
@Composable
fun HomeScreen(app: AppModel, model: HomeModel) {
    val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) {
        if (model.data == null) model.load(app)
    }
    Column(Modifier.fillMaxSize().background(Theme.background)) {
        StatusBarSpacer()
        Refreshable(model.refreshing, onRefresh = {
            scope.launch {
                model.refreshing = true
                model.load(app)
                model.refreshing = false
            }
        }) {
            LazyColumn(Modifier.fillMaxSize(), state = model.list) {
                item { LargeTitle("Início") }
                item {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(24.dp)) {
                        Greeting(app)
                        model.error?.let { error ->
                            NoticeBanner(error, actionTitle = "Tentar de novo") { scope.launch { model.load(app) } }
                        }
                        val data = model.data
                        if (data != null) {
                            Stats(data.overview) { app.showEnvelopes(it) }
                            if (data.tasks.isNotEmpty()) {
                                RowsCard("Aguardando a sua assinatura", data.tasks) { app.push(Route.Envelope(it)) }
                            }
                            Recent(data.recent, onAll = { app.showEnvelopes(EnvelopeFilter.ALL) }) { app.push(Route.Envelope(it)) }
                        } else if (model.loading) {
                            Box(Modifier.fillMaxWidth().height(200.dp), contentAlignment = Alignment.Center) { Spinner(size = 28.dp) }
                        }
                        if (app.me?.user?.canSend == true) {
                            PrimaryButton("Enviar documento para assinatura", { app.startNewEnvelope() }, icon = "Send", testTag = "home-send")
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun Greeting(app: AppModel) {
    val first = app.me?.user?.name?.split(" ")?.firstOrNull().orEmpty()
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Text(if (first.isEmpty()) "Olá" else "Olá, $first", style = Type.title, color = Theme.ink900)
        app.me?.account?.name?.let { Text(it, style = Type.subheadline, color = Theme.ink700) }
    }
}

@Composable
private fun Stats(overview: HomeOverview, show: (EnvelopeFilter) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Row(Modifier.height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            StatCard("Para você assinar", overview.action, "FilePen", if (overview.action > 0) Tone.ACCENT else Tone.NEUTRAL, Modifier.weight(1f).fillMaxHeight()) { show(EnvelopeFilter.ACTION) }
            StatCard("Em curso", overview.waiting, "Hourglass", Tone.ACCENT, Modifier.weight(1f).fillMaxHeight()) { show(EnvelopeFilter.WAITING) }
        }
        Row(Modifier.height(IntrinsicSize.Min), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            StatCard("Expiram em 7 dias", overview.expiring, "AlarmClock", if (overview.expiring > 0) Tone.WARNING else Tone.NEUTRAL, Modifier.weight(1f).fillMaxHeight()) { show(EnvelopeFilter.WAITING) }
            StatCard("Concluídos (6 meses)", overview.completed, "CircleCheck", Tone.SUCCESS, Modifier.weight(1f).fillMaxHeight()) { show(EnvelopeFilter.COMPLETED) }
        }
    }
}

/** Indicador do Início (2 colunas), com o número grande em semibold. */
@Composable
fun StatCard(title: String, value: Int, icon: String, tone: Tone, modifier: Modifier = Modifier, onClick: () -> Unit) {
    Column(
        modifier
            .clickable(remember { MutableInteractionSource() }, null, onClick = onClick)
            .card(padding = 14.dp)
            .clearAndSetSemantics {
                contentDescription = "$title: $value"
                role = Role.Button
            },
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        ToneCircle(icon, tone)
        Text("$value", style = Type.title, color = Theme.ink900)
        Text(title, style = Type.footnote.medium(), color = Theme.ink700, maxLines = 2)
    }
}

@Composable
private fun RowsCard(title: String, rows: List<EnvelopeRow>, open: (String) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        SectionTitle(title)
        EnvelopeRowsCard(rows, open)
    }
}

@Composable
private fun Recent(rows: List<EnvelopeRow>, onAll: () -> Unit, open: (String) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        SectionTitle("Atividade recente", trailing = if (rows.isEmpty()) null else "Ver todos", action = onAll)
        if (rows.isEmpty()) {
            Box(Modifier.card()) {
                EmptyState("FileText", "Nenhum envelope ainda", "Os envelopes que você enviar ou receber aparecem aqui.")
            }
        } else {
            EnvelopeRowsCard(rows, open)
        }
    }
}

@Composable
private fun EnvelopeRowsCard(rows: List<EnvelopeRow>, open: (String) -> Unit) {
    Column(Modifier.card(padding = 0.dp)) {
        rows.forEachIndexed { index, row ->
            FormRow(onClick = { open(row.id) }, vertical = 6.dp, modifier = Modifier.testTagged("row-${row.id}")) {
                EnvelopeRowView(row)
            }
            if (index < rows.lastIndex) ListDivider()
        }
    }
}

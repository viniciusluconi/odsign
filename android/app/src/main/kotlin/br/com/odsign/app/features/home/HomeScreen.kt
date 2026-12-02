package br.com.odsign.app.features.home

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.withStyle
import br.com.odsign.app.design.Icon
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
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
import br.com.odsign.app.design.Refreshable
import br.com.odsign.app.design.SectionTitle
import br.com.odsign.app.design.Spinner
import br.com.odsign.app.design.StatusBarSpacer
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.card
import br.com.odsign.app.design.medium
import br.com.odsign.app.design.testTagged
import br.com.odsign.app.features.envelopes.EnvelopeRowView
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.HomeData
import br.com.odsign.core.models.HomeOverview
import br.com.odsign.core.models.HomeUsage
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
                        model.data?.usage?.let { UsageCard(it) }
                        Greeting(app)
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
                            Box(Modifier.fillMaxWidth().height(200.dp), contentAlignment = Alignment.Center) { Spinner(size = 28.dp) }
                        }
                    }
                }
            }
        }
    }
}

/**
 * Uso do mês no topo do Início (02/12/2026, como a faixa do plano do site, mas sem plano, data, preço nem botão de
 * contratar, pela regra das lojas): ícone num quadrado primary, a contagem em destaque e a barra (primary; âmbar a partir
 * de 80%; vermelho e o cartão em âmbar no limite).
 */
@Composable
private fun UsageCard(usage: HomeUsage) {
    val tone = if (usage.full) Theme.warning600 else Theme.accent
    val meter = when {
        usage.full -> Theme.danger600
        usage.near -> Theme.warning600
        else -> Theme.accent
    }
    val shape = RoundedCornerShape(Theme.radiusCard)
    Row(
        Modifier
            .fillMaxWidth()
            .clip(shape)
            .background(if (usage.full) Theme.warning100 else Theme.nevoa)
            .border(1.dp, tone.copy(alpha = 0.22f), shape)
            .padding(14.dp)
            .clearAndSetSemantics { contentDescription = "${usage.used} de ${usage.limit} envelopes usados neste mês" },
        horizontalArrangement = Arrangement.spacedBy(14.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            Modifier.size(48.dp).clip(RoundedCornerShape(Theme.radiusCard)).background(tone),
            contentAlignment = Alignment.Center,
        ) {
            Icon(if (usage.full) "TriangleAlert" else "Send", size = 24.dp, tint = Color.White)
        }
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(
                buildAnnotatedString {
                    withStyle(SpanStyle(color = meter, fontWeight = FontWeight.Bold, fontSize = Type.title3.fontSize)) { append("${usage.used}") }
                    append(" de ${usage.limit} envelopes usados neste mês")
                },
                style = Type.subheadline,
                color = Theme.ink700,
            )
            Box(Modifier.fillMaxWidth().height(8.dp).clip(RoundedCornerShape(50)).background(meter.copy(alpha = 0.14f))) {
                Box(Modifier.fillMaxWidth(if (usage.used > 0) maxOf(usage.ratio, 0.04f) else 0f).height(8.dp).clip(RoundedCornerShape(50)).background(meter))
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

/** Atalho do Início como os do web: bloco na primária bem clara (8%; 14% ao tocar), ícone na primária. */
@Composable
private fun ActionTile(title: String, subtitle: String, icon: String, testTag: String? = null, onClick: () -> Unit) {
    val interaction = remember { MutableInteractionSource() }
    val pressed by interaction.collectIsPressedAsState()
    Row(
        Modifier
            .fillMaxWidth()
            .heightIn(min = 72.dp)
            .clip(RoundedCornerShape(Theme.radiusCard))
            .background(if (pressed) Theme.primaryTintPressed else Theme.primaryTint)
            .clickable(interaction, null, role = Role.Button, onClick = onClick)
            .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier)
            .padding(horizontal = 16.dp, vertical = 14.dp),
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(icon, size = 24.dp, tint = Theme.accent)
        Column(Modifier.weight(1f)) {
            Text(title, style = Type.callout.medium(), color = Theme.ink900)
            Text(subtitle, style = Type.footnote, color = Theme.ink700)
        }
        Icon("ChevronRight", size = 16.dp, tint = Theme.ink500)
    }
}

/** Visão geral como no web: linhas com o ícone em muted-foreground, o rótulo, o número e o chevron; cada uma abre a lista. */
@Composable
private fun Overview(overview: HomeOverview, show: (EnvelopeFilter) -> Unit) {
    val rows = listOf(
        Triple("Para você assinar", overview.action, "FilePen") to EnvelopeFilter.ACTION,
        Triple("Aguardando outras pessoas", overview.waiting, "Hourglass") to EnvelopeFilter.WAITING,
        Triple("Expiram em 7 dias", overview.expiring, "AlarmClock") to EnvelopeFilter.WAITING,
        Triple("Concluídos (6 meses)", overview.completed, "CircleCheck") to EnvelopeFilter.COMPLETED,
    )
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        SectionTitle("Visão geral")
        Column(Modifier.card(padding = 0.dp)) {
            rows.forEachIndexed { index, (row, filter) ->
                val (label, value, icon) = row
                FormRow(
                    onClick = { show(filter) },
                    modifier = Modifier.clearAndSetSemantics {
                        contentDescription = "$label: $value"
                        role = Role.Button
                    },
                ) {
                    Icon(icon, size = 20.dp, tint = Theme.ink700)
                    Text(label, style = Type.subheadline, color = Theme.ink900, modifier = Modifier.weight(1f).padding(start = 12.dp))
                    Text("$value", style = Type.headline, color = Theme.ink900)
                    Icon("ChevronRight", size = 16.dp, tint = Theme.ink500, modifier = Modifier.padding(start = 8.dp))
                }
                if (index < rows.lastIndex) ListDivider()
            }
        }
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
        SectionTitle("Últimos envelopes", trailing = if (rows.isEmpty()) null else "Ver todos", action = onAll)
        if (rows.isEmpty()) {
            Box(Modifier.card()) {
                EmptyState("FileText", "Nenhum envelope ainda", "Os envelopes que você enviar ou assinar aparecem aqui.")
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

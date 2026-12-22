package br.com.odsign.app.ui.reports

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.background
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.FeatureCard
import br.com.odsign.app.ui.components.LoadingView
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.PageTabs
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.models.Report
import java.util.Locale

private val PERIODS = listOf(7, 30, 90, 365)

/** Relatórios (Reports/Index.vue): as abas do período, os números em cartões de destaque e o gráfico de enviados e concluídos. */
@Composable
fun ReportsPage(app: AppModel) {
    var period by remember { mutableIntStateOf(30) }
    var report by remember { mutableStateOf<Report?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var attempt by remember { mutableIntStateOf(0) }
    LaunchedEffect(period, attempt) {
        try {
            report = app.api.reports(period)
            error = null
        } catch (failure: Exception) {
            error = app.message(failure)
        }
    }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
            Column(Modifier.contentWidth().fillMaxWidth()) {
                PageHeader(
                    "Relatórios", Modifier.padding(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 8.dp),
                    description = if (app.me?.user?.isAdmin == true) "Os envelopes da conta criados no período." else "Os envelopes que você criou no período.",
                )
                PageTabs(PERIODS.map { if (it == 365) "12 meses" else "$it dias" }, PERIODS.indexOf(period), { period = PERIODS[it] }, tags = PERIODS.map { "report-$it" })
            }
        }
        Box(Modifier.weight(1f).fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
            val data = report
            when {
                error != null -> Callout(error!!, Modifier.padding(PageGutter), actionTitle = "Tentar de novo", action = {
                    error = null
                    attempt += 1
                })
                data == null -> LoadingView()
                else -> Column(
                    // Esmaecidos enquanto os do período escolhido não chegam.
                    Modifier.contentWidth().fillMaxSize().alpha(if (data.days == period) 1f else 0.6f).verticalScroll(rememberScrollState()).testTagged("reports")
                        .padding(start = PageGutter, end = PageGutter, top = 16.dp, bottom = 24.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    val t = data.totals
                    FeatureCard("Enviados", "SendFilled", value = "${t.sent}")
                    FeatureCard("Concluídos", "CircleCheck", value = "${t.completed}", text = t.completionRate?.let { "${it.toInt()}% dos enviados" })
                    FeatureCard("Em curso", "Hourglass", value = "${t.inProgress}")
                    FeatureCard("Recusados, anulados ou expirados", "CircleX", value = "${t.declined + t.voided + t.expired}")
                    FeatureCard("Rascunhos", "FilePen", value = "${t.drafts}")
                    t.avgHours?.let { hours ->
                        FeatureCard("Tempo médio até concluir", "Clock", value = if (hours < 48) String.format(Locale("pt", "BR"), "%.1f h", hours) else "${(hours / 24).toInt()} dias")
                    }
                    ContentCard(title = "Enviados e concluídos") {
                        Chart(data, Modifier.padding(horizontal = 16.dp).padding(bottom = 8.dp))
                        Row(Modifier.padding(start = 16.dp, bottom = 16.dp), horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
                            Legend("Enviados", Ods.colors.accent)
                            Legend("Concluídos", Ods.colors.success)
                        }
                    }
                    Box(Modifier.navigationBarsPadding())
                }
            }
        }
    }
}

@Composable
private fun Legend(label: String, color: Color) {
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
        Box(Modifier.size(10.dp).clip(CircleShape).background(color))
        Text(label, style = MaterialTheme.typography.bodySmall, color = Ods.colors.onSurfaceVariant)
    }
}

/** Barras por dia (ou por semana nos períodos longos): enviados no primary e concluídos no verde, lado a lado. */
@Composable
private fun Chart(report: Report, modifier: Modifier = Modifier) {
    val c = Ods.colors
    val buckets = report.series.chunked(when {
        report.days > 90 -> 30
        report.days > 30 -> 7
        else -> 1
    }).map { days -> days.sumOf { it.sent } to days.sumOf { it.completed } }
    val max = (buckets.maxOfOrNull { maxOf(it.first, it.second) } ?: 0).coerceAtLeast(1)
    val sent = c.accent
    val done = c.success
    val grid = c.outlineVariant
    Canvas(
        modifier.fillMaxWidth().height(160.dp).semantics {
            contentDescription = "Gráfico: ${report.totals.sent} enviados e ${report.totals.completed} concluídos no período."
        },
    ) {
        for (i in 0..3) {
            val y = size.height * i / 3f
            drawLine(grid, Offset(0f, y), Offset(size.width, y), strokeWidth = 1.dp.toPx())
        }
        if (buckets.isEmpty()) return@Canvas
        val slot = size.width / buckets.size
        val bar = (slot * 0.36f).coerceAtMost(14.dp.toPx())
        buckets.forEachIndexed { index, (s, d) ->
            val x = slot * index + (slot - bar * 2) / 2f
            val hs = size.height * s / max
            val hd = size.height * d / max
            if (hs > 0) drawRoundRect(sent, Offset(x, size.height - hs), Size(bar, hs), CornerRadius(3.dp.toPx()))
            if (hd > 0) drawRoundRect(done, Offset(x + bar, size.height - hd), Size(bar, hd), CornerRadius(3.dp.toPx()))
        }
    }
}

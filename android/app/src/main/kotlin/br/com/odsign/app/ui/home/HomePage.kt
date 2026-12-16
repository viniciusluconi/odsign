package br.com.odsign.app.ui.home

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
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import br.com.odsign.app.AppModel
import br.com.odsign.app.Route
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.ui.components.Avatar
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.Dropzone
import br.com.odsign.app.ui.components.EmptyState
import br.com.odsign.app.ui.components.FeatureCard
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.ProgressBar
import br.com.odsign.app.ui.components.Refreshable
import br.com.odsign.app.ui.components.SectionHeading
import br.com.odsign.app.ui.components.Spinner
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.envelopes.EnvelopeRowView
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.app.ui.theme.tabular
import br.com.odsign.core.domain.EnvelopeFilter
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.models.EnvelopeRow
import br.com.odsign.core.models.HomeData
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

/** Endereço da verificação pública (verificar.odsign.com.br), a partir do endereço do app. */
fun verifyUrl(web: String?): String {
    val match = web?.let { Regex("^(https?://)app\\.([^/]+)").find(it) } ?: return "https://verificar.odsign.com.br"
    return "${match.groupValues[1]}verificar.${match.groupValues[2]}"
}

/**
 * Início (Home.vue): "Boas-vindas", o uso do mês do administrador (sem plano nem botão, pela regra das lojas), a área
 * de envio, a Visão geral e o Acesso rápido em cartões de destaque, Aguardando você e, só nos apps, os Últimos envelopes.
 */
@Composable
fun HomePage(app: AppModel, model: HomeModel) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    LaunchedEffect(Unit) {
        if (model.data == null) model.load(app)
    }
    var signing by remember { mutableStateOf<String?>(null) }
    var returning by remember { mutableStateOf(false) }
    // Voltou da página de assinatura: os números e o que aguarda a pessoa mudam.
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) {
        if (returning) {
            returning = false
            scope.launch { model.load(app) }
        }
    }
    fun sign(id: String) = scope.launch {
        signing = id
        try {
            val url = app.api.signingUrl(id)
            returning = true
            WebPages.open(context, url)
        } catch (error: Exception) {
            app.show(error)
        } finally {
            signing = null
        }
    }
    val first = app.me?.user?.name?.split(" ")?.firstOrNull().orEmpty()
    val canSend = app.me?.user?.canSend == true
    Refreshable(model.refreshing, onRefresh = {
        scope.launch {
            model.refreshing = true
            model.load(app)
            model.refreshing = false
        }
    }) {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
            LazyColumn(
                Modifier.contentWidth().fillMaxSize().testTagged("home"),
                state = model.list,
                contentPadding = PaddingValues(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 24.dp),
                verticalArrangement = Arrangement.spacedBy(24.dp),
            ) {
                item { PageHeader(if (first.isEmpty()) "Boas-vindas" else "Boas-vindas, $first") }
                model.data?.usage?.let { usage -> item { UsageBanner(usage) } }
                model.error?.let { error ->
                    item { Callout(error, actionTitle = "Tentar de novo", action = { scope.launch { model.load(app) } }) }
                }
                if (canSend) {
                    item {
                        Dropzone(
                            "Enviar documentos", "Toque para escolher os documentos", { app.startNewEnvelope(pick = true) },
                            testTag = "home-send",
                        )
                    }
                }
                val data = model.data
                if (data == null) {
                    if (model.loading) item { Box(Modifier.fillMaxWidth().height(160.dp), contentAlignment = Alignment.Center) { Spinner(size = 40.dp) } }
                } else {
                    item {
                        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                            SectionHeading("Visão geral", "BarChart3")
                            FeatureCard("Aguardando outras pessoas", "Clock", value = "${data.overview.waiting}", onClick = { app.showEnvelopes(EnvelopeFilter.WAITING) }, testTag = "overview-waiting")
                            FeatureCard("Rascunhos", "FilePen", value = "${data.overview.drafts}", onClick = { app.showEnvelopes(EnvelopeFilter.DRAFTS) }, testTag = "overview-drafts")
                            FeatureCard("Concluídos (6 meses)", "FileCheck", value = "${data.overview.completed}", onClick = { app.showEnvelopes(EnvelopeFilter.COMPLETED) }, testTag = "overview-completed")
                        }
                    }
                    item {
                        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                            SectionHeading("Acesso rápido", "LayoutGrid")
                            FeatureCard("Notificações", "Bell", onClick = { app.push(Route.Notifications) }, testTag = "quick-notifications")
                            FeatureCard("Verificar autenticidade", "ShieldCheck", onClick = { WebPages.open(context, verifyUrl(app.me?.links?.web)) })
                        }
                    }
                    if (data.tasks.isNotEmpty()) {
                        item {
                            ContentCard(
                                title = "Aguardando você",
                                actions = if (data.tasks.size >= 5) {
                                    { OdsButton("Ver todos", { app.showEnvelopes(EnvelopeFilter.ACTION) }, kind = ButtonKind.GHOST) }
                                } else {
                                    null
                                },
                            ) {
                                data.tasks.forEachIndexed { index, task ->
                                    if (index > 0) ListDivider()
                                    TaskRow(task, signing == task.id, onOpen = { app.push(Route.Envelope(task.id)) }, onSign = { sign(task.id) })
                                }
                            }
                        }
                    }
                    item {
                        ContentCard(
                            title = "Últimos envelopes",
                            actions = if (data.recent.isEmpty()) null else {
                                { OdsButton("Ver todos", { app.showEnvelopes(EnvelopeFilter.ALL) }, kind = ButtonKind.GHOST, testTag = "recent-all") }
                            },
                        ) {
                            if (data.recent.isEmpty()) {
                                EmptyState("FileText", "Nenhum envelope ainda", "Os envelopes que você enviar ou assinar aparecem aqui.")
                            } else {
                                data.recent.forEachIndexed { index, row ->
                                    if (index > 0) ListDivider()
                                    Box(Modifier.fillMaxWidth().clickable { app.push(Route.Envelope(row.id)) }.testTagged("row-${row.id}")) {
                                        EnvelopeRowView(row)
                                    }
                                }
                            }
                        }
                    }
                }
                item { Box(Modifier.navigationBarsPadding()) }
            }
        }
    }
}

/**
 * Uso do mês (o callout .ods-plan-banner do web, sem plano, data nem botão): contêiner do primary, o ícone num círculo
 * cheio, a contagem e o indicador; âmbar a partir de 80% e o callout em âmbar no limite.
 */
@Composable
private fun UsageBanner(usage: HomeUsage) {
    val c = Ods.colors
    val warning = usage.full || usage.near
    val container = if (warning) c.warningContainer else c.primaryContainer
    val ink = if (warning) c.warningInk else c.onPrimaryContainer
    val meter = when {
        usage.full -> c.danger
        usage.near -> c.warning
        else -> c.accent
    }
    Row(
        Modifier.fillMaxWidth().clip(MaterialTheme.shapes.medium).background(container).padding(16.dp)
            .clearAndSetSemantics { contentDescription = "${usage.used} de ${usage.limit} envelopes usados neste mês" },
        horizontalArrangement = Arrangement.spacedBy(16.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.clip(CircleShape).background(if (warning) c.warning else c.primary).padding(10.dp)) {
            Icon(if (usage.full) "TriangleAlert" else "SendFilled", size = 20.dp, tint = if (warning) c.onWarning else c.onPrimary)
        }
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(
                buildAnnotatedString {
                    withStyle(MaterialTheme.typography.titleMedium.toSpanStyle().copy(fontWeight = FontWeight.W600)) { append("${usage.used}") }
                    append(" de ${usage.limit} envelopes usados neste mês")
                },
                style = MaterialTheme.typography.bodyMedium.tabular(),
                color = ink,
            )
            ProgressBar(if (usage.used > 0) maxOf(usage.ratio.toDouble(), 0.04) else 0.0, color = meter)
        }
    }
}

/** Aguardando você: avatar de quem enviou, o assunto, "De Fulano · há 2 h" e Assinar (a página de assinatura, como no web). */
@Composable
private fun TaskRow(task: EnvelopeRow, busy: Boolean, onOpen: () -> Unit, onSign: () -> Unit) {
    val c = Ods.colors
    Row(
        Modifier.fillMaxWidth().clickable(onClick = onOpen).testTagged("task-${task.id}").padding(horizontal = 16.dp, vertical = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        Avatar(task.sender ?: task.subject, task.senderId ?: 0)
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(task.subject, style = MaterialTheme.typography.titleSmall, color = c.onSurface, maxLines = 2, overflow = TextOverflow.Ellipsis)
            Text(
                listOfNotNull(task.sender?.let { "De $it" }, Formatting.relative(task.updatedAt).takeIf { it.isNotEmpty() }).joinToString(" · "),
                style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
        }
        OdsButton("Assinar", onSign, kind = ButtonKind.PRIMARY, loading = busy, testTag = "task-sign-${task.id}")
    }
}

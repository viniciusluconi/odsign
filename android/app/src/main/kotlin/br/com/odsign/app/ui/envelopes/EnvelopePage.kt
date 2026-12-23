package br.com.odsign.app.ui.envelopes

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import br.com.odsign.app.AppModel
import br.com.odsign.app.PreviewDocument
import br.com.odsign.app.Route
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.StoreReview
import br.com.odsign.app.design.TemporaryFiles
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.ui.components.Avatar
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.ConfirmDialog
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.EmptyState
import br.com.odsign.app.ui.components.FullScreenDialog
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.ListRow
import br.com.odsign.app.ui.components.LoadingView
import br.com.odsign.app.ui.components.MenuItem
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsIconButton
import br.com.odsign.app.ui.components.OdsMenu
import br.com.odsign.app.ui.components.OdsTextField
import br.com.odsign.app.ui.components.OrderBadge
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.ProgressBar
import br.com.odsign.app.ui.components.RecipientStatusChip
import br.com.odsign.app.ui.components.Refreshable
import br.com.odsign.app.ui.components.Spinner
import br.com.odsign.app.ui.components.StatusChip
import br.com.odsign.app.ui.components.cardSegment
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.shell.FocusBar
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.app.ui.theme.tabular
import br.com.odsign.core.domain.EnvelopeFile
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.domain.PlainText
import br.com.odsign.core.domain.RecipientKind
import br.com.odsign.core.domain.RecipientStatus
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.AuditEvent
import br.com.odsign.core.models.DocumentInfo
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.Recipient
import kotlinx.coroutines.launch

class EnvelopeDetailModel(val id: String) {
    var detail by mutableStateOf<EnvelopeDetail?>(null)
    var error by mutableStateOf<String?>(null)
    var busy by mutableStateOf<String?>(null)
    var refreshing by mutableStateOf(false)

    suspend fun load(app: AppModel) {
        try {
            detail = app.api.envelope(id).also(app::saw)
            error = null
        } catch (error: Exception) {
            this.error = app.message(error)
        }
    }

    suspend fun perform(label: String, app: AppModel, success: String, action: suspend () -> EnvelopeDetail) {
        busy = label
        try {
            detail = action().also(app::saw)
            app.show(success)
        } catch (error: Exception) {
            app.show(error)
        } finally {
            busy = null
        }
    }
}

tailrec fun Context.findActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.findActivity()
    else -> null
}

/**
 * Envelope (Show.vue): o assunto no título, o chip da situação e quem enviou; a ação principal no topo (Assinar,
 * Reenviar ou Baixar) e, no menu ⋮, Histórico e Anular; os avisos de anulado, recusado e expirado; os cartões
 * Documentos, Destinatários, Mensagem, Documentos assinados e Provas do envelope.
 */
@Composable
fun EnvelopePage(app: AppModel, id: String) {
    val model = remember(id) { EnvelopeDetailModel(id) }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var confirmResend by remember { mutableStateOf(false) }
    var showVoid by remember { mutableStateOf(false) }
    var away by remember { mutableStateOf(false) }

    LaunchedEffect(id) { model.load(app) }
    // Voltou da página de assinatura ou do rascunho no site: o envelope e os contadores mudam.
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) {
        if (away) {
            away = false
            scope.launch {
                model.load(app)
                app.refreshSummary()
            }
        }
    }

    fun preview(document: DocumentInfo) = scope.launch {
        model.busy = "doc-${document.id}"
        try {
            val data = app.api.document(id, document.id)
            val name = if (document.name.lowercase().endsWith(".pdf")) document.name else "${document.name}.pdf"
            app.preview = PreviewDocument(document.name, TemporaryFiles.write(context, data, name))
        } catch (error: Exception) {
            app.show(error)
        } finally {
            model.busy = null
        }
    }

    fun share(file: EnvelopeFile) = scope.launch {
        model.busy = "file-${file.raw}"
        try {
            val result = app.api.file(id, file)
            TemporaryFiles.share(context, TemporaryFiles.write(context, result.data, result.filename))
            if (file == EnvelopeFile.SIGNED && app.sentCount >= 2) {
                context.findActivity()?.let { StoreReview.request(it) }
            }
        } catch (error: Exception) {
            app.show(error)
        } finally {
            model.busy = null
        }
    }

    fun sign() = scope.launch {
        model.busy = "sign"
        try {
            val url = app.api.signingUrl(id)
            away = true
            WebPages.open(context, url)
        } catch (error: Exception) {
            app.show(error)
        } finally {
            model.busy = null
        }
    }

    val detail = model.detail
    when {
        detail != null -> Refreshable(model.refreshing, onRefresh = {
            scope.launch {
                model.refreshing = true
                try {
                    model.load(app)
                } finally {
                    // Também quando a pessoa sai da tela antes da resposta.
                    model.refreshing = false
                }
            }
        }) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
                Column(
                    Modifier.contentWidth().fillMaxSize().verticalScroll(rememberScrollState()).testTagged("envelope")
                        .padding(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 24.dp),
                    verticalArrangement = Arrangement.spacedBy(16.dp),
                ) {
                    // A atualização falhou: o que está embaixo é de antes.
                    model.error?.let { error -> Callout(error, actionTitle = "Tentar de novo", action = { scope.launch { model.load(app) } }) }
                    Header(
                        detail, model.busy,
                        onSign = ::sign, onResend = { confirmResend = true }, onDownload = { share(EnvelopeFile.SIGNED) },
                        onHistory = { app.push(Route.Audit(detail.id)) }, onVoid = { showVoid = true },
                    )
                    app.me?.links?.web?.let(detail::draftAddress)?.let { address ->
                        Callout("Continue este rascunho no site.", tone = Tone.ACCENT, actionTitle = "Abrir no site", action = {
                            away = true
                            WebPages.open(context, address)
                        })
                    }
                    Notices(detail)
                    Documents(detail, model.busy) { preview(it) }
                    Recipients(detail)
                    detail.message?.takeIf { it.isNotEmpty() }?.let { message ->
                        ContentCard(title = "Mensagem") {
                            Text(message, style = MaterialTheme.typography.bodyMedium, color = Ods.colors.onSurface, modifier = Modifier.padding(start = 16.dp, end = 16.dp, bottom = 16.dp))
                        }
                    }
                    if (detail.hasFinal) Files(detail, model.busy) { share(it) }
                    Proofs(detail)
                    Box(Modifier.navigationBarsPadding())
                }
            }
        }
        model.error != null -> EmptyState("CircleAlert", "Não foi possível abrir o envelope", model.error, "Tentar de novo", { scope.launch { model.load(app) } }, Modifier.padding(top = 40.dp))
        else -> LoadingView()
    }

    if (confirmResend) {
        ConfirmDialog(
            title = "Reenviar o convite?",
            message = "Quem ainda não assinou recebe o convite de novo, pela mesma forma de envio.",
            confirm = "Reenviar",
            onConfirm = { scope.launch { model.perform("resend", app, "Convite reenviado.") { app.api.resend(id) } } },
            onDismiss = { confirmResend = false },
        )
    }
    if (showVoid) {
        VoidDialog(onCancel = { showVoid = false }) { reason ->
            model.perform("void", app, "Envelope anulado. Os destinatários serão avisados.") { app.api.void(id, reason) }
            showVoid = false
        }
    }
}

fun sentLine(detail: EnvelopeDetail): String? {
    val sender = detail.sender?.name ?: return null
    val sent = detail.sentAt ?: return "Criado por $sender"
    return "Enviado por $sender em ${Formatting.dateTime(sent)}"
}

fun endedLine(detail: EnvelopeDetail): String {
    if (detail.envelopeStatus == EnvelopeStatus.VOIDED) {
        var text = detail.voidedAt?.let { "Anulado em ${Formatting.dateTime(it)}." } ?: "Envelope anulado."
        detail.voidReason?.let { text += " Motivo: $it" }
        return text
    }
    val declined = detail.recipients.firstOrNull { it.recipientStatus == RecipientStatus.DECLINED }
    var text = "${declined?.displayName ?: "Um destinatário"} recusou"
    declined?.declinedAt?.let { text += " em ${Formatting.dateTime(it)}" }
    text += "."
    declined?.declineReason?.let { text += " Motivo: $it" }
    return text
}

@Composable
private fun Header(
    detail: EnvelopeDetail,
    busy: String?,
    onSign: () -> Unit,
    onResend: () -> Unit,
    onDownload: () -> Unit,
    onHistory: () -> Unit,
    onVoid: () -> Unit,
) {
    val c = Ods.colors
    val p = detail.permissions
    val status = detail.envelopeStatus
    var menu by remember { mutableStateOf(false) }
    // A ação principal no topo, como no web: Assinar na vez da pessoa; Reenviar em curso; Baixar concluído.
    val primary: (@Composable () -> Unit)? = when {
        p.sign -> { { OdsButton("Assinar", onSign, enabled = busy == null, loading = busy == "sign", icon = "PenLine", testTag = "sign-now") } }
        status.isInProgress && p.resend -> {
            { OdsButton("Reenviar", onResend, kind = ButtonKind.SECONDARY, enabled = busy == null, loading = busy == "resend", icon = "MailForward", testTag = "resend") }
        }
        status == EnvelopeStatus.COMPLETED && detail.hasFinal && EnvelopeFile.SIGNED.raw in detail.files -> {
            { OdsButton("Baixar", onDownload, kind = ButtonKind.SECONDARY, enabled = busy == null, loading = busy == "file-signed", icon = "Download", testTag = "download") }
        }
        else -> null
    }
    val menuItems = listOfNotNull(
        if (p.audit) MenuItem("Histórico", "History", onHistory, tag = "history") else null,
        if (p.resend && !(status.isInProgress && !p.sign)) MenuItem("Reenviar convite", "MailForward", onResend, tag = "menu-resend") else null,
        if (p.void) MenuItem("Anular envelope", "Ban", onVoid, tag = "void", danger = true, divider = p.audit) else null,
    )
    PageHeader(
        detail.displaySubject,
        description = sentLine(detail),
        leading = { StatusChip(status, detail.statusLabel) },
        trailing = if (menuItems.isEmpty()) null else {
            {
                Box {
                    OdsIconButton("MoreVertical", "Mais ações", { menu = true }, Modifier.offset(x = 8.dp, y = (-4).dp).testTagged("envelope-more"))
                    OdsMenu(menu, { menu = false }, menuItems)
                }
            }
        },
        actions = primary?.let { { it() } },
    )
    val expiry = Formatting.expiry(detail.expiresAt)
    if (status == EnvelopeStatus.COMPLETED && detail.completedAt != null) {
        Text("Concluído em ${Formatting.dateTime(detail.completedAt)}", style = MaterialTheme.typography.labelLarge, color = c.success)
    } else if (status.isInProgress) {
        val done = detail.actionableRecipients.count { it.recipientStatus.isDone }
        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
            ProgressBar(detail.progress / 100)
            Row {
                Text("$done de ${detail.actionableRecipients.size} concluíram", style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant, modifier = Modifier.weight(1f))
                if (expiry != null) {
                    Text(expiry, style = MaterialTheme.typography.bodySmall, color = if (Formatting.isExpiringSoon(detail.expiresAt)) c.warning else c.onSurfaceVariant)
                }
            }
        }
    }
    if (p.sign) {
        Callout(
            "A assinatura abre na página segura do ODSign, com a forma de autenticação escolhida pelo remetente.",
            tone = Tone.ACCENT, title = "Chegou a sua vez de assinar",
        )
    }
}

@Composable
private fun Notices(detail: EnvelopeDetail) {
    when (detail.envelopeStatus) {
        EnvelopeStatus.VOIDED -> Callout(endedLine(detail), tone = Tone.WARNING, title = "Envelope anulado")
        EnvelopeStatus.DECLINED -> Callout(endedLine(detail), tone = Tone.DANGER, title = "Envelope recusado")
        EnvelopeStatus.EXPIRED -> Callout("Ninguém mais consegue assinar este envelope. Envie de novo para recomeçar.", tone = Tone.WARNING, title = "O prazo para assinar terminou")
        else -> Unit
    }
}

@Composable
private fun Documents(detail: EnvelopeDetail, busy: String?, onPreview: (DocumentInfo) -> Unit) {
    val c = Ods.colors
    ContentCard(title = if (detail.documents.size == 1) "Documento" else "Documentos") {
        detail.documents.forEachIndexed { index, document ->
            if (index > 0) ListDivider(inset = 56.dp)
            ListRow(
                document.name,
                supporting = listOf(Formatting.pages(document.pages), Formatting.fileSize(document.size)).filter { it.isNotEmpty() }.joinToString(" · "),
                icon = "FilePdf", iconTint = c.accent,
                trailing = { if (busy == "doc-${document.id}") Spinner() else Icon("Eye", size = 20.dp, tint = c.onSurfaceVariant) },
                onClick = { onPreview(document) },
                modifier = Modifier.semantics { contentDescription = "Ver ${document.name}" },
                testTag = "document-${document.id}",
            )
        }
    }
}

@Composable
private fun Recipients(detail: EnvelopeDetail) {
    ContentCard(
        title = "Destinatários",
        description = if (detail.signingOrderEnabled) "Na ordem da lista: cada pessoa recebe o convite depois da anterior." else null,
    ) {
        detail.recipients.forEachIndexed { index, recipient ->
            if (index > 0) ListDivider(inset = 72.dp)
            RecipientRow(recipient, if (detail.signingOrderEnabled) index + 1 else null, index)
        }
    }
}

/** Destinatário: avatar (com a ordem), nome, contato, forma de envio e autenticação, a etapa e o chip. */
@Composable
fun RecipientRow(recipient: Recipient, order: Int?, colorIndex: Int) {
    val c = Ods.colors
    Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp), horizontalArrangement = Arrangement.spacedBy(16.dp)) {
        Box {
            Avatar(recipient.displayName, colorIndex, 40.dp)
            if (order != null) Box(Modifier.align(Alignment.BottomEnd).offset(x = 6.dp, y = 6.dp)) { OrderBadge(order, 20.dp) }
        }
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text(recipient.displayName, style = MaterialTheme.typography.titleSmall, color = c.onSurface)
            if (recipient.contact.isNotEmpty()) {
                Text(recipient.contact, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant)
            }
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(recipient.deliveryChannel.icon, size = 16.dp, tint = c.onSurfaceVariant)
                Spacer(Modifier.width(6.dp))
                val parts = buildList {
                    add(recipient.deliveryChannel.label)
                    if (recipient.kind != RecipientKind.CC) (recipient.authLabel ?: recipient.authentication?.label)?.let { add(it) }
                    if (recipient.kind == RecipientKind.CC) add("Recebe uma cópia")
                }
                Text(parts.joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant)
            }
            timeline(recipient)?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant) }
            if (recipient.recipientStatus == RecipientStatus.DECLINED) {
                recipient.declineReason?.let { Text("Motivo: $it", style = MaterialTheme.typography.bodySmall, color = c.danger) }
            }
            if (recipient.kind != RecipientKind.CC) Box(Modifier.padding(top = 2.dp)) { RecipientStatusChip(recipient.recipientStatus) }
        }
    }
}

private fun timeline(recipient: Recipient): String? {
    recipient.signedAt?.let { return "${if (recipient.kind == RecipientKind.VIEWER) "Visualizou" else "Assinou"} em ${Formatting.dateTime(it)}" }
    recipient.declinedAt?.let { return "Recusou em ${Formatting.dateTime(it)}" }
    recipient.deliveredAt?.let { return "Abriu em ${Formatting.dateTime(it)}" }
    recipient.sentAt?.let { return "Convite enviado em ${Formatting.dateTime(it)}" }
    return null
}

@Composable
private fun Files(detail: EnvelopeDetail, busy: String?, onShare: (EnvelopeFile) -> Unit) {
    val c = Ods.colors
    val files = EnvelopeFile.entries.filter { it.raw in detail.files }
    if (files.isEmpty()) return
    ContentCard(title = "Documentos assinados", description = "Baixe ou compartilhe pelo app que preferir.") {
        files.forEachIndexed { index, file ->
            if (index > 0) ListDivider(inset = 56.dp)
            ListRow(
                file.label, supporting = file.detail, icon = file.icon,
                iconTint = if (file == EnvelopeFile.SIGNED) c.success else c.accent,
                trailing = { if (busy == "file-${file.raw}") Spinner() else Icon("Share", size = 20.dp, tint = c.onSurfaceVariant) },
                onClick = if (busy == null) ({ onShare(file) }) else null,
                testTag = "file-${file.raw}",
            )
        }
    }
}

@Composable
private fun Proofs(detail: EnvelopeDetail) {
    val hash = detail.finalSha256 ?: detail.originalSha256 ?: return
    val c = Ods.colors
    ContentCard(title = "Provas do envelope") {
        Column(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text(
                if (detail.finalSha256 != null) "SHA-256 do documento assinado" else "SHA-256 do documento original",
                style = MaterialTheme.typography.labelMedium, color = c.onSurfaceVariant,
            )
            SelectionContainer { Text(hash, style = MaterialTheme.typography.bodySmall.tabular(), color = c.onSurface) }
            val timestamp = detail.proofs?.timestamp
            if (timestamp != null && timestamp.issued) {
                Text(
                    listOfNotNull("Carimbo do tempo emitido em ${Formatting.dateTime(timestamp.issuedAt)}", timestamp.authority?.let { "por $it" }).joinToString(" "),
                    style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant, modifier = Modifier.padding(top = 8.dp),
                )
            }
        }
    }
}

/** Anular (a janela do web em tela cheia no celular): o motivo vai para a trilha e para o aviso aos destinatários. */
@Composable
fun VoidDialog(onCancel: () -> Unit, onConfirm: suspend (String) -> Unit) {
    var reason by remember { mutableStateOf("") }
    var sending by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    FullScreenDialog(onCancel) {
        Column(Modifier.fillMaxSize().background(Ods.colors.card)) {
            FocusBar("Anular envelope", onCancel, closeLabel = "Cancelar") {
                OdsButton(
                    "Anular", {
                        sending = true
                        scope.launch {
                            onConfirm(reason.trim())
                            sending = false
                        }
                    },
                    Modifier.padding(end = 12.dp), danger = true, enabled = reason.isNotBlank() && !sending, loading = sending, testTag = "confirm-void",
                )
            }
            Column(Modifier.fillMaxWidth().imePadding().navigationBarsPadding().padding(16.dp)) {
                OdsTextField(
                    reason, { reason = PlainText.limited(it, 200) }, "Motivo", singleLine = false, minLines = 3,
                    help = "Ninguém mais consegue assinar este envelope. Os destinatários são avisados e o motivo fica na trilha.",
                    testTag = "void-reason",
                )
            }
        }
    }
}

/** Histórico do envelope (a trilha): a data, a ação, a descrição, quem fez e o IP, num cartão. */
@Composable
fun AuditPage(app: AppModel, id: String) {
    var events by remember(id) { mutableStateOf<List<AuditEvent>>(emptyList()) }
    var error by remember(id) { mutableStateOf<String?>(null) }
    var loading by remember(id) { mutableStateOf(true) }
    var attempt by remember(id) { mutableIntStateOf(0) }
    val c = Ods.colors
    LaunchedEffect(id, attempt) {
        loading = true
        try {
            events = app.api.auditEvents(id)
            error = null
        } catch (failure: Exception) {
            error = app.message(failure)
        } finally {
            loading = false
        }
    }
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
        LazyColumn(
            Modifier.contentWidth().fillMaxSize().testTagged("audit"),
            contentPadding = PaddingValues(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 24.dp),
        ) {
            item { PageHeader("Histórico do envelope", Modifier.padding(bottom = 16.dp)) }
            error?.let { item { Callout(it, actionTitle = "Tentar de novo", action = { attempt += 1 }) } }
            if (loading && events.isEmpty()) item { LoadingView(Modifier.padding(top = 48.dp)) }
            itemsIndexed(events, key = { _, event -> event.id }) { index, event ->
                Column(Modifier.fillMaxWidth().cardSegmentFor(index, events.size)) {
                    Column(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Text(Formatting.dateTime(event.createdAt), style = MaterialTheme.typography.labelMedium.tabular(), color = c.onSurfaceVariant)
                        Text(event.actionLabel, style = MaterialTheme.typography.titleSmall, color = c.onSurface)
                        event.description?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant) }
                        val meta = listOfNotNull(event.actorName, event.ip?.let { "IP $it" })
                        if (meta.isNotEmpty()) Text(meta.joinToString("   "), style = MaterialTheme.typography.bodySmall.tabular(), color = c.onSurfaceVariant)
                    }
                    if (index < events.lastIndex) ListDivider()
                }
            }
            item { Box(Modifier.navigationBarsPadding()) }
        }
    }
}

@Composable
private fun Modifier.cardSegmentFor(index: Int, count: Int): Modifier {
    val c = Ods.colors
    return cardSegment(index == 0, index == count - 1, c.card, c.outlineVariant)
}

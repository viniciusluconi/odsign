package br.com.odsign.app.features.envelopes

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.foundation.verticalScroll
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
import androidx.compose.ui.graphics.Color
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
import br.com.odsign.app.design.Avatar
import br.com.odsign.app.design.ConfirmDialog
import br.com.odsign.app.design.EmptyState
import br.com.odsign.app.design.FormRow
import br.com.odsign.app.design.FormSection
import br.com.odsign.app.design.FormTextField
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.InlineTopBar
import br.com.odsign.app.design.ListDivider
import br.com.odsign.app.design.LoadingView
import br.com.odsign.app.design.ModalTopBar
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.OrderBadge
import br.com.odsign.app.design.PrimaryButton
import br.com.odsign.app.design.ProgressBar
import br.com.odsign.app.design.RecipientStatusBadge
import br.com.odsign.app.design.Refreshable
import br.com.odsign.app.design.SecondaryButton
import br.com.odsign.app.design.SectionTitle
import br.com.odsign.app.design.Spinner
import br.com.odsign.app.design.StatusPill
import br.com.odsign.app.design.StoreReview
import br.com.odsign.app.design.TemporaryFiles
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.design.card
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.design.medium
import br.com.odsign.app.design.semibold
import br.com.odsign.app.design.tabular
import br.com.odsign.app.design.testTagged
import br.com.odsign.core.domain.EnvelopeFile
import br.com.odsign.core.domain.EnvelopeStatus
import br.com.odsign.core.domain.Formatting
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
            detail = app.api.envelope(id)
            error = null
        } catch (error: Exception) {
            this.error = app.message(error)
        }
    }

    suspend fun perform(label: String, app: AppModel, success: String, action: suspend () -> EnvelopeDetail) {
        busy = label
        try {
            detail = action()
            app.show(success)
        } catch (error: Exception) {
            app.show(error)
        } finally {
            busy = null
        }
    }
}

fun Context.findActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.findActivity()
    else -> null
}

/**
 * Envelope: situação, sua vez de assinar, documentos, destinatários (forma de envio, autenticação e cada etapa),
 * ações de quem gerencia (reenviar, anular), arquivos da conclusão e o histórico.
 */
@Composable
fun EnvelopeDetailScreen(app: AppModel, id: String, onBack: () -> Unit) {
    val model = remember(id) { EnvelopeDetailModel(id) }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var confirmResend by remember { mutableStateOf(false) }
    var showVoid by remember { mutableStateOf(false) }
    var signing by remember { mutableStateOf(false) }

    LaunchedEffect(id) { model.load(app) }
    // Voltou da página de assinatura: o envelope e os contadores mudam.
    LifecycleEventEffect(Lifecycle.Event.ON_RESUME) {
        if (signing) {
            signing = false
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
            signing = true
            WebPages.open(context, url)
        } catch (error: Exception) {
            app.show(error)
        } finally {
            model.busy = null
        }
    }

    Column(Modifier.fillMaxSize().background(Theme.background)) {
        InlineTopBar("Envelope", onBack)
        val detail = model.detail
        when {
            detail != null -> Refreshable(model.refreshing, onRefresh = {
                scope.launch {
                    model.refreshing = true
                    model.load(app)
                    model.refreshing = false
                }
            }) {
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp).navigationBarsPadding(),
                    verticalArrangement = Arrangement.spacedBy(20.dp),
                ) {
                    Header(detail)
                    if (detail.permissions.sign) {
                        SignBanner(model.busy == "sign", model.busy != null, ::sign)
                    }
                    if (detail.envelopeStatus == EnvelopeStatus.VOIDED || detail.envelopeStatus == EnvelopeStatus.DECLINED) {
                        NoticeBanner(endedLine(detail), tone = if (detail.envelopeStatus == EnvelopeStatus.VOIDED) Tone.NEUTRAL else Tone.DANGER)
                    }
                    Documents(detail, model.busy) { preview(it) }
                    Recipients(detail)
                    detail.message?.takeIf { it.isNotEmpty() }?.let { message ->
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            SectionTitle("Mensagem")
                            Text(message, style = Type.subheadline, color = Theme.ink900, modifier = Modifier.card())
                        }
                    }
                    if (detail.hasFinal) {
                        Files(detail, model.busy) { share(it) }
                    }
                    Actions(detail, model.busy, onResend = { confirmResend = true }, onHistory = { app.push(Route.Audit(detail.id)) }, onVoid = { showVoid = true })
                    Integrity(detail)
                }
            }
            model.error != null -> EmptyState("CircleAlert", "Não foi possível abrir o envelope", model.error, "Tentar de novo", { scope.launch { model.load(app) } }, Modifier.padding(top = 40.dp))
            else -> LoadingView()
        }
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
        VoidScreen(onCancel = { showVoid = false }) { reason ->
            model.perform("void", app, "Envelope anulado. Os destinatários serão avisados.") { app.api.void(id, reason) }
            showVoid = false
        }
    }
}

@Composable
private fun Header(detail: EnvelopeDetail) {
    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        StatusPill(detail.envelopeStatus, detail.statusLabel)
        Text(detail.displaySubject, style = Type.title, color = Theme.ink900)
        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
            sentLine(detail)?.let { Text(it, style = Type.subheadline, color = Theme.ink700) }
            val expiry = Formatting.expiry(detail.expiresAt)
            if (detail.envelopeStatus == EnvelopeStatus.COMPLETED && detail.completedAt != null) {
                Text("Concluído em ${Formatting.dateTime(detail.completedAt)}", style = Type.subheadline.medium(), color = Theme.selo)
            } else if (detail.envelopeStatus.isInProgress && expiry != null) {
                Text(expiry, style = Type.subheadline.medium(), color = if (Formatting.isExpiringSoon(detail.expiresAt)) Theme.warning600 else Theme.ink700)
            }
        }
        if (detail.envelopeStatus.isInProgress) {
            val done = detail.actionableRecipients.count { it.recipientStatus.isDone }
            Column(Modifier.padding(top = 4.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                ProgressBar(detail.progress / 100)
                Text("$done de ${detail.actionableRecipients.size} concluíram", style = Type.footnote.medium(), color = Theme.ink700)
            }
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
        var text = "Envelope anulado"
        detail.voidedAt?.let { text += " em ${Formatting.dateTime(it)}" }
        text += "."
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
private fun SignBanner(loading: Boolean, busy: Boolean, onSign: () -> Unit) {
    Column(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(Theme.radiusCard)).background(Theme.nevoa).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon("FilePen", size = 24.dp, tint = Theme.accent)
            Spacer(Modifier.width(10.dp))
            Text("Chegou a sua vez de assinar", style = Type.headline.medium(), color = Theme.ink900)
        }
        Text("A assinatura abre na página segura do ODSign, com a forma de autenticação escolhida pelo remetente.", style = Type.subheadline, color = Theme.ink700)
        PrimaryButton("Assinar agora", onSign, enabled = !busy, loading = loading, testTag = "sign-now")
    }
}

@Composable
private fun Documents(detail: EnvelopeDetail, busy: String?, onPreview: (DocumentInfo) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        SectionTitle(if (detail.documents.size == 1) "Documento" else "Documentos")
        Column(Modifier.card(padding = 0.dp)) {
            detail.documents.forEachIndexed { index, document ->
                FormRow(onClick = { onPreview(document) }, padding = 14.dp, vertical = 14.dp, modifier = Modifier.semantics { contentDescription = "Ver ${document.name}" }) {
                    Icon("FilePdf", size = 24.dp, tint = Theme.accent)
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Text(document.name, style = Type.subheadline.medium(), color = Theme.ink900, maxLines = 2, overflow = TextOverflow.Ellipsis)
                        Text(listOf(Formatting.pages(document.pages), Formatting.fileSize(document.size)).filter { it.isNotEmpty() }.joinToString(" · "), style = Type.footnote, color = Theme.ink700)
                    }
                    if (busy == "doc-${document.id}") Spinner() else Icon("Eye", size = 20.dp, tint = Theme.ink500)
                }
                if (index < detail.documents.lastIndex) ListDivider()
            }
        }
    }
}

@Composable
private fun Recipients(detail: EnvelopeDetail) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        SectionTitle("Destinatários")
        if (detail.signingOrderEnabled) {
            Text("Na ordem da lista: cada pessoa recebe o convite depois da anterior.", style = Type.footnote, color = Theme.ink700)
        }
        Column(Modifier.card(padding = 0.dp)) {
            detail.recipients.forEachIndexed { index, recipient ->
                RecipientRow(recipient, if (detail.signingOrderEnabled) index + 1 else null, index)
                if (index < detail.recipients.lastIndex) ListDivider()
            }
        }
    }
}

/** Destinatário com a forma de envio, a autenticação e a etapa em que está. */
@Composable
fun RecipientRow(recipient: Recipient, order: Int?, colorIndex: Int) {
    Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.Top) {
        Box {
            Avatar(recipient.displayName, colorIndex, 40.dp)
            if (order != null) {
                Box(Modifier.align(Alignment.BottomEnd).offset(x = 4.dp, y = 4.dp)) { OrderBadge(order) }
            }
        }
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text(recipient.displayName, style = Type.subheadline.semibold(), color = Theme.ink900)
            if (recipient.contact.isNotEmpty()) {
                Text(recipient.contact, style = Type.footnote, color = Theme.ink700, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(recipient.deliveryChannel.icon, size = 16.dp, tint = Theme.ink500)
                Spacer(Modifier.width(6.dp))
                val parts = buildList {
                    add(recipient.deliveryChannel.label)
                    if (recipient.kind != RecipientKind.CC) (recipient.authLabel ?: recipient.authentication?.label)?.let { add(it) }
                    if (recipient.kind == RecipientKind.CC) add("Recebe uma cópia")
                }
                Text(parts.joinToString(" · "), style = Type.caption.medium(), color = Theme.ink500, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            timeline(recipient)?.let { Text(it, style = Type.caption, color = Theme.ink700) }
            if (recipient.recipientStatus == RecipientStatus.DECLINED) {
                recipient.declineReason?.let { Text("Motivo: $it", style = Type.caption, color = Theme.danger600) }
            }
        }
        if (recipient.kind != RecipientKind.CC) {
            Spacer(Modifier.width(8.dp))
            RecipientStatusBadge(recipient.recipientStatus)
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
    val files = EnvelopeFile.entries.filter { it.raw in detail.files }
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        SectionTitle("Baixar e compartilhar")
        Column(Modifier.card(padding = 0.dp)) {
            files.forEachIndexed { index, file ->
                FormRow(onClick = { onShare(file) }, enabled = busy == null, padding = 14.dp, vertical = 14.dp, modifier = Modifier.testTagged("file-${file.raw}")) {
                    Icon(file.icon, size = 24.dp, tint = if (file == EnvelopeFile.SIGNED) Theme.selo else Theme.accent)
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Text(file.label, style = Type.subheadline.medium(), color = Theme.ink900)
                        Text(file.detail, style = Type.footnote, color = Theme.ink700)
                    }
                    if (busy == "file-${file.raw}") Spinner() else Icon("Share", size = 20.dp, tint = Theme.ink500)
                }
                if (index < files.lastIndex) ListDivider()
            }
        }
    }
}

@Composable
private fun Actions(detail: EnvelopeDetail, busy: String?, onResend: () -> Unit, onHistory: () -> Unit, onVoid: () -> Unit) {
    val p = detail.permissions
    if (!(p.resend || p.void || p.audit)) return
    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        if (p.resend) SecondaryButton("Reenviar convite", onResend, enabled = busy == null, loading = busy == "resend", icon = "MailForward", testTag = "resend")
        if (p.audit) SecondaryButton("Ver histórico", onHistory, icon = "History", testTag = "history")
        if (p.void) SecondaryButton("Anular envelope", onVoid, enabled = busy == null, loading = busy == "void", icon = "Ban", tone = Theme.danger600, testTag = "void")
    }
}

@Composable
private fun Integrity(detail: EnvelopeDetail) {
    val hash = detail.finalSha256 ?: detail.originalSha256 ?: return
    Column(Modifier.fillMaxWidth().padding(top = 4.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Text(if (detail.finalSha256 != null) "SHA-256 do documento assinado" else "SHA-256 do documento original", style = Type.caption.medium(), color = Theme.ink700)
        SelectionContainer { Text(hash, style = Type.caption.medium().tabular(), color = Theme.ink900) }
        val timestamp = detail.proofs?.timestamp
        if (timestamp != null && timestamp.issued) {
            Text("Carimbo do tempo emitido em ${Formatting.dateTime(timestamp.issuedAt)}", style = Type.caption, color = Theme.ink700)
        }
    }
}

/** Anular: o motivo vai para a trilha e para o aviso aos destinatários. */
@Composable
fun VoidScreen(onCancel: () -> Unit, onConfirm: suspend (String) -> Unit) {
    var reason by remember { mutableStateOf("") }
    var sending by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    Column(Modifier.fillMaxSize().background(Theme.background).consumeTouches()) {
        ModalTopBar(
            "Anular envelope", onCancel,
            confirm = "Anular",
            onConfirm = {
                sending = true
                scope.launch {
                    onConfirm(reason.trim())
                    sending = false
                }
            },
            confirmEnabled = reason.isNotBlank() && !sending,
            confirmLoading = sending,
            confirmColor = Theme.danger600,
            confirmTag = "confirm-void",
        )
        Column(Modifier.padding(16.dp)) {
            FormSection(footer = "Ninguém mais consegue assinar este envelope. Os destinatários são avisados por e-mail e o motivo fica na trilha.") {
                FormTextField(reason, { reason = it.take(200) }, "Motivo", singleLine = false, minLines = 3, testTag = "void-reason")
            }
        }
    }
}

/** Histórico (trilha de auditoria) do envelope. */
@Composable
fun AuditScreen(app: AppModel, id: String, onBack: () -> Unit) {
    var events by remember(id) { mutableStateOf<List<AuditEvent>>(emptyList()) }
    var error by remember(id) { mutableStateOf<String?>(null) }
    var loading by remember(id) { mutableStateOf(true) }
    LaunchedEffect(id) {
        try {
            events = app.api.auditEvents(id)
        } catch (failure: Exception) {
            error = app.message(failure)
        } finally {
            loading = false
        }
    }
    Column(Modifier.fillMaxSize().background(Color.White)) {
        InlineTopBar("Histórico", onBack)
        Box(Modifier.fillMaxSize()) {
            LazyColumn(Modifier.fillMaxSize()) {
                error?.let { item { Box(Modifier.padding(16.dp)) { NoticeBanner(it) } } }
                items(events, key = { it.id }) { event ->
                    Column(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(event.actionLabel, style = Type.subheadline.semibold(), color = Theme.ink900, modifier = Modifier.weight(1f))
                            Text(Formatting.dateTime(event.createdAt), style = Type.caption.medium().tabular(), color = Theme.ink500)
                        }
                        event.description?.let { Text(it, style = Type.subheadline, color = Theme.ink700) }
                        val meta = listOfNotNull(event.actorName, event.ip?.let { "IP $it" })
                        if (meta.isNotEmpty()) {
                            Text(meta.joinToString("   "), style = Type.caption.medium().tabular(), color = Theme.ink500)
                        }
                    }
                    ListDivider()
                }
            }
            if (loading && events.isEmpty()) LoadingView()
        }
    }
}

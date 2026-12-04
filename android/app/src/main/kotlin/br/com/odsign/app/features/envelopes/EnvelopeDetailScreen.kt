package br.com.odsign.app.features.envelopes

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.ListItem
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
import br.com.odsign.app.design.ButtonKind
import br.com.odsign.app.design.ConfirmDialog
import br.com.odsign.app.design.EmptyState
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.ListDivider
import br.com.odsign.app.design.LoadingView
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.OdsButton
import br.com.odsign.app.design.OdsCard
import br.com.odsign.app.design.OdsScreen
import br.com.odsign.app.design.OdsTextField
import br.com.odsign.app.design.OrderBadge
import br.com.odsign.app.design.ProgressBar
import br.com.odsign.app.design.RecipientStatusBadge
import br.com.odsign.app.design.Refreshable
import br.com.odsign.app.design.SectionTitle
import br.com.odsign.app.design.Spinner
import br.com.odsign.app.design.StatusPill
import br.com.odsign.app.design.StoreReview
import br.com.odsign.app.design.TemporaryFiles
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.TopBarAction
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.design.cardColors
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.design.listColors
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
 * ações de quem gerencia (reenviar, anular), arquivos da conclusão e o histórico, em cartões e linhas do M3.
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

    OdsScreen("Envelope", onBack = onBack) { padding ->
        val detail = model.detail
        Box(Modifier.fillMaxSize().padding(padding)) {
            when {
                detail != null -> Refreshable(model.refreshing, onRefresh = {
                    scope.launch {
                        model.refreshing = true
                        model.load(app)
                        model.refreshing = false
                    }
                }) {
                    Column(
                        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                        verticalArrangement = Arrangement.spacedBy(16.dp),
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
                            Column {
                                SectionTitle("Mensagem")
                                OdsCard {
                                    Text(message, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurface, modifier = Modifier.padding(16.dp))
                                }
                            }
                        }
                        if (detail.hasFinal) {
                            Files(detail, model.busy) { share(it) }
                        }
                        Actions(detail, model.busy, onResend = { confirmResend = true }, onHistory = { app.push(Route.Audit(detail.id)) }, onVoid = { showVoid = true })
                        Integrity(detail)
                        Spacer(Modifier.navigationBarsPadding())
                    }
                }
                model.error != null -> EmptyState("CircleAlert", "Não foi possível abrir o envelope", model.error, "Tentar de novo", { scope.launch { model.load(app) } }, Modifier.padding(top = 40.dp))
                else -> LoadingView()
            }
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
private fun Header(detail: EnvelopeDetail) {
    val scheme = MaterialTheme.colorScheme
    Column(Modifier.padding(horizontal = 4.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        StatusPill(detail.envelopeStatus, detail.statusLabel)
        Text(detail.displaySubject, style = MaterialTheme.typography.headlineSmall, color = scheme.onSurface)
        Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
            sentLine(detail)?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = scheme.onSurfaceVariant) }
            val expiry = Formatting.expiry(detail.expiresAt)
            if (detail.envelopeStatus == EnvelopeStatus.COMPLETED && detail.completedAt != null) {
                Text("Concluído em ${Formatting.dateTime(detail.completedAt)}", style = MaterialTheme.typography.labelLarge, color = Theme.selo)
            } else if (detail.envelopeStatus.isInProgress && expiry != null) {
                Text(
                    expiry, style = MaterialTheme.typography.labelLarge,
                    color = if (Formatting.isExpiringSoon(detail.expiresAt)) Theme.warning600 else scheme.onSurfaceVariant,
                )
            }
        }
        if (detail.envelopeStatus.isInProgress) {
            val done = detail.actionableRecipients.count { it.recipientStatus.isDone }
            Column(Modifier.padding(top = 4.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                ProgressBar(detail.progress / 100)
                Text("$done de ${detail.actionableRecipients.size} concluíram", style = MaterialTheme.typography.bodySmall, color = scheme.onSurfaceVariant)
            }
        }
    }
}

@Composable
private fun SignBanner(loading: Boolean, busy: Boolean, onSign: () -> Unit) {
    OdsCard(colors = cardColors(MaterialTheme.colorScheme.primaryContainer)) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon("FilePen", size = 24.dp, tint = MaterialTheme.colorScheme.onPrimaryContainer)
                Spacer(Modifier.width(12.dp))
                Text("Chegou a sua vez de assinar", style = MaterialTheme.typography.titleMedium, color = MaterialTheme.colorScheme.onSurface)
            }
            Text(
                "A assinatura abre na página segura do ODSign, com a forma de autenticação escolhida pelo remetente.",
                style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
                OdsButton("Assinar agora", onSign, enabled = !busy, loading = loading, icon = "PenLine", testTag = "sign-now")
            }
        }
    }
}

@Composable
private fun Documents(detail: EnvelopeDetail, busy: String?, onPreview: (DocumentInfo) -> Unit) {
    Column {
        SectionTitle(if (detail.documents.size == 1) "Documento" else "Documentos")
        OdsCard {
            detail.documents.forEachIndexed { index, document ->
                ListItem(
                    headlineContent = { Text(document.name, maxLines = 2, overflow = TextOverflow.Ellipsis) },
                    supportingContent = {
                        Text(listOf(Formatting.pages(document.pages), Formatting.fileSize(document.size)).filter { it.isNotEmpty() }.joinToString(" · "))
                    },
                    leadingContent = { Icon("FilePdf", size = 24.dp, tint = MaterialTheme.colorScheme.primary) },
                    trailingContent = {
                        if (busy == "doc-${document.id}") Spinner() else Icon("Eye", size = 20.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant)
                    },
                    colors = listColors(),
                    modifier = Modifier.clickable { onPreview(document) }.semantics { contentDescription = "Ver ${document.name}" },
                )
                if (index < detail.documents.lastIndex) ListDivider(inset = 56.dp)
            }
        }
    }
}

@Composable
private fun Recipients(detail: EnvelopeDetail) {
    Column {
        SectionTitle("Destinatários")
        if (detail.signingOrderEnabled) {
            Text(
                "Na ordem da lista: cada pessoa recebe o convite depois da anterior.", style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(start = 4.dp, bottom = 8.dp),
            )
        }
        OdsCard {
            detail.recipients.forEachIndexed { index, recipient ->
                RecipientRow(recipient, if (detail.signingOrderEnabled) index + 1 else null, index)
                if (index < detail.recipients.lastIndex) ListDivider(inset = 72.dp)
            }
        }
    }
}

/** Destinatário (linha do M3 de três linhas): avatar, nome, contato, forma de envio e autenticação, etapa e o selo. */
@Composable
fun RecipientRow(recipient: Recipient, order: Int?, colorIndex: Int) {
    val scheme = MaterialTheme.colorScheme
    ListItem(
        headlineContent = { Text(recipient.displayName, style = MaterialTheme.typography.titleMedium) },
        supportingContent = {
            Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                if (recipient.contact.isNotEmpty()) {
                    Text(recipient.contact, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(recipient.deliveryChannel.icon, size = 16.dp, tint = scheme.onSurfaceVariant)
                    Spacer(Modifier.width(6.dp))
                    val parts = buildList {
                        add(recipient.deliveryChannel.label)
                        if (recipient.kind != RecipientKind.CC) (recipient.authLabel ?: recipient.authentication?.label)?.let { add(it) }
                        if (recipient.kind == RecipientKind.CC) add("Recebe uma cópia")
                    }
                    Text(parts.joinToString(" · "), style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
                timeline(recipient)?.let { Text(it, style = MaterialTheme.typography.bodySmall) }
                if (recipient.recipientStatus == RecipientStatus.DECLINED) {
                    recipient.declineReason?.let { Text("Motivo: $it", style = MaterialTheme.typography.bodySmall, color = scheme.error) }
                }
                if (recipient.kind != RecipientKind.CC) {
                    Box(Modifier.padding(top = 4.dp)) { RecipientStatusBadge(recipient.recipientStatus) }
                }
            }
        },
        leadingContent = {
            Box {
                Avatar(recipient.displayName, colorIndex, 40.dp)
                if (order != null) {
                    Box(Modifier.align(Alignment.BottomEnd).offset(x = 4.dp, y = 4.dp)) { OrderBadge(order) }
                }
            }
        },
        colors = listColors(),
    )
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
    Column {
        SectionTitle("Baixar e compartilhar")
        OdsCard {
            files.forEachIndexed { index, file ->
                ListItem(
                    headlineContent = { Text(file.label) },
                    supportingContent = { Text(file.detail) },
                    leadingContent = { Icon(file.icon, size = 24.dp, tint = if (file == EnvelopeFile.SIGNED) Theme.selo else MaterialTheme.colorScheme.primary) },
                    trailingContent = {
                        if (busy == "file-${file.raw}") Spinner() else Icon("Share", size = 20.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant)
                    },
                    colors = listColors(),
                    modifier = Modifier.clickable(enabled = busy == null) { onShare(file) }.testTagged("file-${file.raw}"),
                )
                if (index < files.lastIndex) ListDivider(inset = 56.dp)
            }
        }
    }
}

@Composable
private fun Actions(detail: EnvelopeDetail, busy: String?, onResend: () -> Unit, onHistory: () -> Unit, onVoid: () -> Unit) {
    val p = detail.permissions
    if (!(p.resend || p.void || p.audit)) return
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        if (p.resend) {
            OdsButton(
                "Reenviar convite", onResend, Modifier.fillMaxWidth(), kind = ButtonKind.OUTLINED,
                enabled = busy == null, loading = busy == "resend", icon = "MailForward", testTag = "resend",
            )
        }
        if (p.audit) OdsButton("Ver histórico", onHistory, Modifier.fillMaxWidth(), kind = ButtonKind.OUTLINED, icon = "History", testTag = "history")
        if (p.void) {
            OdsButton(
                "Anular envelope", onVoid, Modifier.fillMaxWidth(), kind = ButtonKind.OUTLINED, danger = true,
                enabled = busy == null, loading = busy == "void", icon = "Ban", testTag = "void",
            )
        }
    }
}

@Composable
private fun Integrity(detail: EnvelopeDetail) {
    val hash = detail.finalSha256 ?: detail.originalSha256 ?: return
    val scheme = MaterialTheme.colorScheme
    Column(Modifier.fillMaxWidth().padding(horizontal = 4.dp, vertical = 4.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Text(
            if (detail.finalSha256 != null) "SHA-256 do documento assinado" else "SHA-256 do documento original",
            style = MaterialTheme.typography.labelMedium, color = scheme.onSurfaceVariant,
        )
        SelectionContainer { Text(hash, style = MaterialTheme.typography.bodySmall.tabular(), color = scheme.onSurface) }
        val timestamp = detail.proofs?.timestamp
        if (timestamp != null && timestamp.issued) {
            Text("Carimbo do tempo emitido em ${Formatting.dateTime(timestamp.issuedAt)}", style = MaterialTheme.typography.bodySmall, color = scheme.onSurfaceVariant)
        }
    }
}

/** Anular (tela cheia do M3): o motivo vai para a trilha e para o aviso aos destinatários. */
@Composable
fun VoidScreen(onCancel: () -> Unit, onConfirm: suspend (String) -> Unit) {
    var reason by remember { mutableStateOf("") }
    var sending by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    OdsScreen(
        "Anular envelope", Modifier.consumeTouches(), onBack = onCancel, navigationIcon = "X", navigationLabel = "Cancelar",
        containerColor = MaterialTheme.colorScheme.surface,
        actions = {
            TopBarAction(
                "Anular",
                {
                    sending = true
                    scope.launch {
                        onConfirm(reason.trim())
                        sending = false
                    }
                },
                enabled = reason.isNotBlank() && !sending, loading = sending, danger = true, testTag = "confirm-void",
            )
        },
    ) { padding ->
        Column(Modifier.padding(padding).imePadding().navigationBarsPadding().padding(16.dp)) {
            OdsTextField(
                reason, { reason = it.take(200) }, "Motivo", singleLine = false, minLines = 3,
                help = "Ninguém mais consegue assinar este envelope. Os destinatários são avisados por e-mail e o motivo fica na trilha.",
                testTag = "void-reason",
            )
        }
    }
}

/** Histórico (trilha de auditoria) do envelope: linhas do M3 com a data em cima, a ação, a descrição e quem fez. */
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
    OdsScreen("Histórico", onBack = onBack) { padding ->
        Box(Modifier.fillMaxSize().padding(padding)) {
            LazyColumn(Modifier.fillMaxSize()) {
                error?.let { item { Box(Modifier.padding(16.dp)) { NoticeBanner(it) } } }
                items(events, key = { it.id }) { event ->
                    ListItem(
                        overlineContent = { Text(Formatting.dateTime(event.createdAt), style = MaterialTheme.typography.labelMedium.tabular()) },
                        headlineContent = { Text(event.actionLabel, style = MaterialTheme.typography.titleMedium) },
                        supportingContent = {
                            val meta = listOfNotNull(event.actorName, event.ip?.let { "IP $it" })
                            if (event.description != null || meta.isNotEmpty()) {
                                Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                                    event.description?.let { Text(it) }
                                    if (meta.isNotEmpty()) Text(meta.joinToString("   "), style = MaterialTheme.typography.bodySmall.tabular())
                                }
                            }
                        },
                        colors = listColors(),
                    )
                    ListDivider()
                }
                item { Spacer(Modifier.height(16.dp).navigationBarsPadding()) }
            }
            if (loading && events.isEmpty()) LoadingView()
        }
    }
}


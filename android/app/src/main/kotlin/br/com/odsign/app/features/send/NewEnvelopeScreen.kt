package br.com.odsign.app.features.send

import android.app.Activity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.IntentSenderRequest
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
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
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.design.ButtonKind
import br.com.odsign.app.design.ConfirmDialog
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.IncomingFiles
import br.com.odsign.app.design.ListDivider
import br.com.odsign.app.design.ListSection
import br.com.odsign.app.design.MenuItem
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.OdsButton
import br.com.odsign.app.design.OdsIconButton
import br.com.odsign.app.design.OdsListItem
import br.com.odsign.app.design.OdsMenu
import br.com.odsign.app.design.OdsScreen
import br.com.odsign.app.design.OdsTextField
import br.com.odsign.app.design.OrderBadge
import br.com.odsign.app.design.PdfPages
import br.com.odsign.app.design.SectionTitle
import br.com.odsign.app.design.SwitchRow
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.TopBarAction
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.design.listColors
import br.com.odsign.app.design.testTagged
import br.com.odsign.app.features.envelopes.findActivity
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.EnvelopeDraft
import br.com.odsign.core.models.RecentRecipient
import br.com.odsign.core.models.UploadFile
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.domain.RecipientKind
import com.google.mlkit.vision.documentscanner.GmsDocumentScannerOptions
import com.google.mlkit.vision.documentscanner.GmsDocumentScanning
import com.google.mlkit.vision.documentscanner.GmsDocumentScanningResult
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

class NewEnvelopeModel {
    var draft by mutableStateOf(EnvelopeDraft())
    var recent by mutableStateOf<List<RecentRecipient>>(emptyList())
    var sending by mutableStateOf(false)
    var attempted by mutableStateOf(false)
    var error by mutableStateOf<String?>(null)
    var created by mutableStateOf<EnvelopeDetail?>(null)
    var subjectEdited = false

    val isDirty: Boolean get() = draft.files.isNotEmpty() || draft.recipients.isNotEmpty() || draft.subject.isNotEmpty()

    fun add(file: UploadFile) {
        draft = draft.copy(files = draft.files + file)
        if (!subjectEdited && draft.subject.isEmpty()) {
            draft = draft.copy(subject = file.baseName.take(100))
        }
    }

    fun upsert(recipient: DraftRecipient) {
        val index = draft.recipients.indexOfFirst { it.id == recipient.id }
        draft = draft.copy(recipients = if (index >= 0) draft.recipients.toMutableList().also { it[index] = recipient } else draft.recipients + recipient)
    }

    fun remove(id: String) {
        draft = draft.copy(recipients = draft.recipients.filterNot { it.id == id })
    }

    fun move(from: Int, to: Int) {
        if (to !in draft.recipients.indices) return
        draft = draft.copy(recipients = draft.recipients.toMutableList().also { it.add(to, it.removeAt(from)) })
    }

    suspend fun loadRecent(app: AppModel) {
        recent = runCatching { app.api.recentRecipients() }.getOrDefault(emptyList())
    }

    suspend fun send(app: AppModel) {
        attempted = true
        error = null
        if (draft.problems(app.me?.capabilities).isNotEmpty()) return
        sending = true
        try {
            created = app.api.createEnvelope(draft)
            app.incrementSent()
            app.refreshSummary()
        } catch (failure: Exception) {
            error = app.message(failure)
        } finally {
            sending = false
        }
    }
}

private data class Editing(val recipient: DraftRecipient, val isNew: Boolean)

/**
 * Enviar documento: arquivos (Arquivos, câmera ou Fotos), assunto e mensagem, destinatários com a forma de envio e a
 * de autenticação de cada um (como a tela Preparar do site, sem campos) e a ordem de assinatura.
 */
@Composable
fun NewEnvelopeScreen(app: AppModel, initialFile: UploadFile?, onClose: () -> Unit) {
    var model by remember { mutableStateOf(NewEnvelopeModel()) }
    var editing by remember { mutableStateOf<Editing?>(null) }
    var confirmDiscard by remember { mutableStateOf(false) }
    var menu by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    val capabilities = app.me?.capabilities

    LaunchedEffect(Unit) {
        if (initialFile != null && model.draft.files.isEmpty()) model.add(initialFile)
        model.loadRecent(app)
    }

    val files = rememberLauncherForActivityResult(ActivityResultContracts.OpenMultipleDocuments()) { uris ->
        scope.launch {
            for (uri in uris) {
                val file = withContext(Dispatchers.IO) { IncomingFiles.read(context, uri) }
                if (file != null) model.add(file) else app.show("Não foi possível ler ${uri.lastPathSegment ?: "o arquivo"}.")
            }
        }
    }
    val photos = rememberLauncherForActivityResult(ActivityResultContracts.PickMultipleVisualMedia(10)) { uris ->
        scope.launch {
            var number = model.draft.files.count { it.mimeType == "image/jpeg" }
            for (uri in uris) {
                number += 1
                val file = withContext(Dispatchers.IO) { IncomingFiles.photo(context, uri, "Foto $number.jpg") }
                if (file != null) model.add(file) else number -= 1
            }
        }
    }
    val scanner = rememberLauncherForActivityResult(ActivityResultContracts.StartIntentSenderForResult()) { result ->
        if (result.resultCode != Activity.RESULT_OK) return@rememberLauncherForActivityResult
        val uri = GmsDocumentScanningResult.fromActivityResultIntent(result.data)?.pdf?.uri ?: return@rememberLauncherForActivityResult
        scope.launch {
            val number = model.draft.files.size + 1
            val name = if (number == 1) "Documento digitalizado.pdf" else "Documento digitalizado $number.pdf"
            val file = withContext(Dispatchers.IO) {
                runCatching { context.contentResolver.openInputStream(uri)?.use { it.readBytes() } }.getOrNull()?.let { data ->
                    UploadFile(filename = name, mimeType = "application/pdf", data = data, pages = PdfPages.count(context, data))
                }
            }
            if (file != null) model.add(file) else app.show("Não foi possível ler o documento digitalizado.", isError = true)
        }
    }

    fun scan() {
        val activity = context.findActivity() ?: return
        val options = GmsDocumentScannerOptions.Builder()
            .setGalleryImportAllowed(false)
            .setResultFormats(GmsDocumentScannerOptions.RESULT_FORMAT_PDF)
            .setScannerMode(GmsDocumentScannerOptions.SCANNER_MODE_FULL)
            .build()
        GmsDocumentScanning.getClient(options).getStartScanIntent(activity)
            .addOnSuccessListener { sender -> scanner.launch(IntentSenderRequest.Builder(sender).build()) }
            .addOnFailureListener { app.show("A digitalização não está disponível neste aparelho.", isError = true) }
    }

    fun close() {
        if (model.isDirty && model.created == null) confirmDiscard = true else onClose()
    }

    BackHandler(enabled = editing == null) { close() }

    Box(Modifier.fillMaxSize().consumeTouches()) {
        val created = model.created
        if (created != null) {
            OdsScreen("Enviado", onBack = onClose, navigationIcon = "X", navigationLabel = "Fechar", containerColor = MaterialTheme.colorScheme.surface) { padding ->
                SentView(created, Modifier.padding(padding), onOpen = {
                    onClose()
                    app.open(br.com.odsign.core.auth.DeepLink.Envelope(created.id))
                }, onNew = {
                    model = NewEnvelopeModel()
                    scope.launch { model.loadRecent(app) }
                })
            }
        } else {
            OdsScreen(
                "Enviar documento", onBack = ::close, navigationIcon = "X", navigationLabel = "Cancelar",
                actions = {
                    TopBarAction("Enviar", { scope.launch { model.send(app) } }, enabled = !model.sending, loading = model.sending, testTag = "send-envelope")
                },
            ) { padding ->
                val problems = if (model.attempted) model.draft.problems(capabilities) else emptyList()
                Column(
                    Modifier.fillMaxSize().padding(padding).verticalScroll(rememberScrollState()).imePadding().navigationBarsPadding()
                        .padding(16.dp).testTagged("send-form"),
                    verticalArrangement = Arrangement.spacedBy(24.dp),
                ) {
                    val types = (capabilities?.fileTypes ?: listOf("pdf", "jpg", "jpeg", "png")).filter { it != "jpeg" }.map { it.uppercase() }
                    ListSection("Documentos", footer = "${types.joinToString(", ")}, até ${capabilities?.maxFileMb ?: 25} MB cada.") {
                        model.draft.files.forEach { file ->
                            ListItem(
                                headlineContent = { Text(file.filename, maxLines = 2, overflow = TextOverflow.Ellipsis) },
                                supportingContent = {
                                    Text(listOf(Formatting.pages(file.pages), Formatting.fileSize(file.data.size.toLong())).filter { it.isNotEmpty() }.joinToString(" · "))
                                },
                                leadingContent = {
                                    Icon(
                                        if (file.fileExtension == "pdf") "FilePdf" else if (file.fileExtension in setOf("jpg", "jpeg", "png")) "Camera" else "FileText",
                                        size = 24.dp, tint = MaterialTheme.colorScheme.primary,
                                    )
                                },
                                trailingContent = {
                                    OdsIconButton("Trash", "Tirar ${file.filename}", { model.draft = model.draft.copy(files = model.draft.files - file) })
                                },
                                colors = listColors(),
                            )
                            ListDivider(inset = 56.dp)
                        }
                        Box {
                            OdsListItem(
                                if (model.draft.files.isEmpty()) "Adicionar documento" else "Adicionar outro documento",
                                Modifier.testTagged("add-document"), icon = "FileUp", iconTint = MaterialTheme.colorScheme.primary,
                                headlineColor = MaterialTheme.colorScheme.primary, onClick = { menu = true },
                            )
                            OdsMenu(menu, { menu = false }, listOf(
                                MenuItem("Escolher arquivo", "FolderOpen", {
                                    val mimes = mutableListOf("application/pdf", "image/jpeg", "image/png")
                                    if (capabilities?.fileTypes?.contains("docx") == true) {
                                        mimes += listOf("application/msword", "application/vnd.openxmlformats-officedocument.wordprocessingml.document")
                                    }
                                    files.launch(mimes.toTypedArray())
                                }, "pick-file"),
                                MenuItem("Digitalizar com a câmera", "ScanLine", ::scan, "scan"),
                                MenuItem("Escolher fotos", "Camera", { photos.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) }, "pick-photos"),
                            ))
                        }
                    }

                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        SectionTitle("Assunto e mensagem")
                        OdsTextField(model.draft.subject, {
                            model.draft = model.draft.copy(subject = it.take(100))
                            model.subjectEdited = true
                        }, "Assunto", testTag = "subject")
                        OdsTextField(
                            model.draft.message, { model.draft = model.draft.copy(message = it) }, "Mensagem para os destinatários (opcional)",
                            singleLine = false, minLines = 3,
                        )
                    }

                    ListSection(
                        "Destinatários",
                        footer = if (model.draft.recipients.size > 1 && model.draft.signingOrder) "Para mudar a ordem, use as setas ao lado de cada destinatário." else null,
                    ) {
                        model.draft.recipients.forEachIndexed { index, recipient ->
                            DraftRecipientRow(
                                recipient,
                                order = if (model.draft.signingOrder) index + 1 else null,
                                problem = if (model.attempted) recipient.problems(capabilities).firstOrNull() else null,
                                canMoveUp = model.draft.signingOrder && index > 0,
                                canMoveDown = model.draft.signingOrder && index < model.draft.recipients.lastIndex,
                                onMoveUp = { model.move(index, index - 1) },
                                onMoveDown = { model.move(index, index + 1) },
                            ) { editing = Editing(recipient, isNew = false) }
                            ListDivider(inset = 16.dp)
                        }
                        OdsListItem(
                            "Adicionar destinatário", Modifier.testTagged("add-recipient"), icon = "UserPlus",
                            iconTint = MaterialTheme.colorScheme.primary, headlineColor = MaterialTheme.colorScheme.primary,
                            onClick = { editing = Editing(DraftRecipient(channel = capabilities?.defaultChannel ?: Channel.EMAIL), isNew = true) },
                        )
                    }

                    ListSection(footer = if (model.draft.signingOrder) "Cada pessoa recebe o convite depois que a anterior concluir." else "Todos recebem o convite ao mesmo tempo.") {
                        SwitchRow("Seguir a ordem da lista", model.draft.signingOrder, { model.draft = model.draft.copy(signingOrder = it) }, icon = "ListOrdered")
                    }

                    if (problems.isNotEmpty()) {
                        Column {
                            SectionTitle("Antes de enviar")
                            Column(
                                Modifier.fillMaxWidth().clip(MaterialTheme.shapes.small).background(MaterialTheme.colorScheme.errorContainer).padding(vertical = 8.dp),
                            ) {
                                problems.forEach { problem ->
                                    Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 6.dp), verticalAlignment = Alignment.Top) {
                                        Icon("CircleAlert", size = 20.dp, tint = MaterialTheme.colorScheme.error)
                                        Spacer(Modifier.width(12.dp))
                                        Text(problem, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurface)
                                    }
                                }
                            }
                        }
                    }
                    model.error?.let { NoticeBanner(it) }
                }
            }
        }

        editing?.let { item ->
            RecipientEditorScreen(
                recipient = item.recipient,
                isNew = item.isNew,
                capabilities = capabilities,
                recent = model.recent,
                onSave = { model.upsert(it) },
                onDelete = { model.remove(item.recipient.id) },
                onClose = { editing = null },
            )
        }
    }

    if (confirmDiscard) {
        ConfirmDialog(
            title = "Descartar este envelope?",
            message = "Os documentos e destinatários escolhidos não serão enviados.",
            confirm = "Descartar",
            destructive = true,
            onConfirm = onClose,
            onDismiss = { confirmDiscard = false },
        )
    }
}

/** Destinatário na lista do envio (linha do M3): ordem, nome, contato, forma de envio e autenticação. */
@Composable
private fun DraftRecipientRow(
    recipient: DraftRecipient,
    order: Int?,
    problem: String?,
    canMoveUp: Boolean,
    canMoveDown: Boolean,
    onMoveUp: () -> Unit,
    onMoveDown: () -> Unit,
    onClick: () -> Unit,
) {
    val scheme = MaterialTheme.colorScheme
    ListItem(
        headlineContent = { Text(recipient.name.ifEmpty { "Sem nome" }, style = MaterialTheme.typography.titleMedium) },
        supportingContent = {
            Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Text(contact(recipient), maxLines = 1, overflow = TextOverflow.Ellipsis)
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(recipient.channel.icon, size = 16.dp, tint = scheme.onSurfaceVariant)
                    Spacer(Modifier.width(6.dp))
                    Text(
                        "${recipient.channel.label} · ${if (recipient.kind.signs) recipient.authMethod.label else recipient.kind.label}",
                        style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis,
                    )
                }
                problem?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = scheme.error) }
            }
        },
        leadingContent = order?.let { { OrderBadge(it, size = 24.dp) } },
        trailingContent = {
            if (canMoveUp || canMoveDown) {
                Row {
                    OdsIconButton("ArrowUp", "Subir ${recipient.name}", onMoveUp, enabled = canMoveUp, size = 20.dp)
                    OdsIconButton("ArrowDown", "Descer ${recipient.name}", onMoveDown, enabled = canMoveDown, size = 20.dp)
                }
            } else {
                Icon("ChevronRight", size = 20.dp, tint = scheme.onSurfaceVariant)
            }
        },
        colors = listColors(),
        modifier = Modifier.clickable(onClick = onClick),
    )
}

private fun contact(recipient: DraftRecipient): String {
    if (recipient.channel == Channel.EMAIL || recipient.normalizedPhone == null) {
        return recipient.email.ifEmpty { PhoneNumber.format(recipient.normalizedPhone) }
    }
    return PhoneNumber.format(recipient.normalizedPhone)
}

/** Confirmação do envio. */
@Composable
private fun SentView(detail: EnvelopeDetail, modifier: Modifier = Modifier, onOpen: () -> Unit, onNew: () -> Unit) {
    Column(
        modifier.fillMaxSize().navigationBarsPadding().padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        Spacer(Modifier.weight(1f))
        Icon("CircleCheck", size = 48.dp, tint = Theme.selo)
        Text("Envelope enviado", style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.onSurface)
        val text = if (detail.recipients.size == 1) {
            "${detail.recipients[0].displayName} vai receber o convite para ${if (detail.recipients[0].kind == RecipientKind.CC) "a cópia" else "assinar"}."
        } else {
            "Os destinatários vão receber o convite${if (detail.signingOrderEnabled) ", um de cada vez, na ordem da lista" else ""}."
        }
        Text(text, style = MaterialTheme.typography.bodyLarge, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
        Text("Você recebe um aviso a cada assinatura.", style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
        Spacer(Modifier.weight(1f))
        OdsButton("Ver envelope", onOpen, Modifier.fillMaxWidth(), testTag = "open-sent")
        OdsButton("Enviar outro documento", onNew, Modifier.fillMaxWidth(), kind = ButtonKind.OUTLINED)
    }
}

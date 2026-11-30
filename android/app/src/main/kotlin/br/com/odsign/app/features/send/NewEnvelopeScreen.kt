package br.com.odsign.app.features.send

import android.app.Activity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.IntentSenderRequest
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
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
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.design.ConfirmDialog
import br.com.odsign.app.design.FormRow
import br.com.odsign.app.design.FormSection
import br.com.odsign.app.design.FormTextField
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.IconButton
import br.com.odsign.app.design.IncomingFiles
import br.com.odsign.app.design.MenuItem
import br.com.odsign.app.design.ModalTopBar
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.OdsMenu
import br.com.odsign.app.design.OrderBadge
import br.com.odsign.app.design.PdfPages
import br.com.odsign.app.design.PrimaryButton
import br.com.odsign.app.design.RowDivider
import br.com.odsign.app.design.SecondaryButton
import br.com.odsign.app.design.SwitchRow
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.design.medium
import br.com.odsign.app.design.semibold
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

    Box(Modifier.fillMaxSize().background(Theme.background).consumeTouches()) {
        Column(Modifier.fillMaxSize()) {
            val created = model.created
            if (created != null) {
                ModalTopBar("Enviado", onClose, closeLabel = "Fechar")
                SentView(created, onOpen = {
                    onClose()
                    app.open(br.com.odsign.core.auth.DeepLink.Envelope(created.id))
                }, onNew = {
                    model = NewEnvelopeModel()
                    scope.launch { model.loadRecent(app) }
                })
            } else {
                ModalTopBar(
                    "Enviar documento", ::close,
                    confirm = "Enviar", onConfirm = { scope.launch { model.send(app) } },
                    confirmEnabled = !model.sending, confirmLoading = model.sending, confirmTag = "send-envelope",
                )
                val problems = if (model.attempted) model.draft.problems(capabilities) else emptyList()
                Column(
                    Modifier.fillMaxSize().verticalScroll(rememberScrollState()).imePadding().navigationBarsPadding().padding(16.dp).testTagged("send-form"),
                    verticalArrangement = Arrangement.spacedBy(24.dp),
                ) {
                    val types = (capabilities?.fileTypes ?: listOf("pdf", "jpg", "jpeg", "png")).filter { it != "jpeg" }.map { it.uppercase() }
                    FormSection("Documentos", footer = "${types.joinToString(", ")}, até ${capabilities?.maxFileMb ?: 25} MB cada.") {
                        model.draft.files.forEach { file ->
                            FormRow {
                                Icon(if (file.fileExtension == "pdf") "FilePdf" else if (file.fileExtension in setOf("jpg", "jpeg", "png")) "Camera" else "FileText", size = 24.dp, tint = Theme.accent)
                                Spacer(Modifier.width(12.dp))
                                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                                    Text(file.filename, style = Type.subheadline.medium(), color = Theme.ink900, maxLines = 2, overflow = TextOverflow.Ellipsis)
                                    Text(listOf(Formatting.pages(file.pages), Formatting.fileSize(file.data.size.toLong())).filter { it.isNotEmpty() }.joinToString(" · "), style = Type.footnote, color = Theme.ink700)
                                }
                                IconButton("Trash", "Tirar ${file.filename}", { model.draft = model.draft.copy(files = model.draft.files - file) }, tint = Theme.ink500, size = 20.dp)
                            }
                            RowDivider()
                        }
                        Box {
                            FormRow(onClick = { menu = true }, modifier = Modifier.testTagged("add-document")) {
                                Icon("FileUp", size = 20.dp, tint = Theme.accent)
                                Spacer(Modifier.width(14.dp))
                                Text(if (model.draft.files.isEmpty()) "Adicionar documento" else "Adicionar outro documento", style = Type.body.semibold(), color = Theme.accent)
                            }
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

                    FormSection("Assunto e mensagem") {
                        FormTextField(model.draft.subject, {
                            model.draft = model.draft.copy(subject = it.take(100))
                            model.subjectEdited = true
                        }, "Assunto", testTag = "subject")
                        RowDivider()
                        FormTextField(model.draft.message, { model.draft = model.draft.copy(message = it) }, "Mensagem para os destinatários (opcional)", singleLine = false, minLines = 3)
                    }

                    FormSection(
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
                            RowDivider()
                        }
                        FormRow(onClick = { editing = Editing(DraftRecipient(), isNew = true) }, modifier = Modifier.testTagged("add-recipient")) {
                            Icon("UserPlus", size = 20.dp, tint = Theme.accent)
                            Spacer(Modifier.width(14.dp))
                            Text("Adicionar destinatário", style = Type.body.semibold(), color = Theme.accent)
                        }
                    }

                    FormSection(footer = if (model.draft.signingOrder) "Cada pessoa recebe o convite depois que a anterior concluir." else "Todos recebem o convite ao mesmo tempo.") {
                        SwitchRow("Seguir a ordem da lista", model.draft.signingOrder, { model.draft = model.draft.copy(signingOrder = it) }, icon = "ListOrdered")
                    }

                    if (problems.isNotEmpty()) {
                        FormSection("Antes de enviar") {
                            problems.forEach { problem ->
                                Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp), verticalAlignment = Alignment.Top) {
                                    Icon("CircleAlert", size = 18.dp, tint = Theme.danger600, modifier = Modifier.padding(top = 1.dp))
                                    Spacer(Modifier.width(10.dp))
                                    Text(problem, style = Type.subheadline, color = Theme.danger600)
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

/** Destinatário na lista do envio: nome, contato, forma de envio e autenticação. */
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
    FormRow(onClick = onClick, padding = 16.dp, vertical = 10.dp) {
        if (order != null) {
            OrderBadge(order, size = 22.dp)
            Spacer(Modifier.width(12.dp))
        }
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(3.dp)) {
            Text(recipient.name.ifEmpty { "Sem nome" }, style = Type.subheadline.semibold(), color = Theme.ink900)
            Text(contact(recipient), style = Type.footnote, color = Theme.ink700, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(recipient.channel.icon, size = 16.dp, tint = Theme.ink500)
                Spacer(Modifier.width(6.dp))
                Text(
                    "${recipient.channel.label} · ${if (recipient.kind.signs) recipient.authMethod.label else recipient.kind.label}",
                    style = Type.caption.medium(), color = Theme.ink500, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
            }
            problem?.let { Text(it, style = Type.caption, color = Theme.danger600) }
        }
        if (canMoveUp || canMoveDown) {
            IconButton("ArrowUp", "Subir ${recipient.name}", onMoveUp, tint = if (canMoveUp) Theme.ink700 else Theme.ink300, size = 18.dp)
            IconButton("ArrowDown", "Descer ${recipient.name}", onMoveDown, tint = if (canMoveDown) Theme.ink700 else Theme.ink300, size = 18.dp)
        } else {
            Icon("ChevronRight", size = 18.dp, tint = Theme.ink500)
        }
    }
}

private fun contact(recipient: DraftRecipient): String {
    if (recipient.channel == Channel.EMAIL || recipient.normalizedPhone == null) {
        return recipient.email.ifEmpty { PhoneNumber.format(recipient.normalizedPhone) }
    }
    return PhoneNumber.format(recipient.normalizedPhone)
}

/** Confirmação do envio. */
@Composable
private fun SentView(detail: EnvelopeDetail, onOpen: () -> Unit, onNew: () -> Unit) {
    Column(
        Modifier.fillMaxSize().background(androidx.compose.ui.graphics.Color.White).navigationBarsPadding().padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        Spacer(Modifier.weight(1f))
        Icon("CircleCheck", size = 48.dp, tint = Theme.selo)
        Text("Envelope enviado", style = Type.title, color = Theme.ink900)
        val text = if (detail.recipients.size == 1) {
            "${detail.recipients[0].displayName} vai receber o convite para ${if (detail.recipients[0].kind == RecipientKind.CC) "a cópia" else "assinar"}."
        } else {
            "Os destinatários vão receber o convite${if (detail.signingOrderEnabled) ", um de cada vez, na ordem da lista" else ""}."
        }
        Text(text, style = Type.body, color = Theme.ink700, textAlign = TextAlign.Center)
        Text("Você recebe um aviso a cada assinatura.", style = Type.subheadline, color = Theme.ink500, textAlign = TextAlign.Center)
        Spacer(Modifier.weight(1f))
        PrimaryButton("Ver envelope", onOpen, testTag = "open-sent")
        SecondaryButton("Enviar outro documento", onNew)
    }
}

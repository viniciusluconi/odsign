package br.com.odsign.app.ui.send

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
import androidx.compose.foundation.relocation.BringIntoViewRequester
import androidx.compose.foundation.relocation.bringIntoViewRequester
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.HorizontalDivider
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
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AiFillModel
import br.com.odsign.app.AppModel
import br.com.odsign.app.NewEnvelopeRequest
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.IncomingFiles
import br.com.odsign.app.design.PdfPages
import br.com.odsign.app.ui.components.ActionPair
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.ConfirmDialog
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.Dropzone
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.ListRow
import br.com.odsign.app.ui.components.MenuItem
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsIconButton
import br.com.odsign.app.ui.components.OdsMenu
import br.com.odsign.app.ui.components.OdsTextField
import br.com.odsign.app.ui.components.OrderBadge
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.ProblemList
import br.com.odsign.app.ui.components.SwitchRow
import br.com.odsign.app.ui.components.consumeTouches
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.isTight
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.envelopes.findActivity
import br.com.odsign.app.ui.shell.FocusBar
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.auth.DeepLink
import br.com.odsign.core.domain.Channel
import br.com.odsign.core.domain.Formatting
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.PlainText
import br.com.odsign.core.domain.RecipientKind
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.EnvelopeDetail
import br.com.odsign.core.models.SignRole
import br.com.odsign.core.models.UploadFile
import com.google.mlkit.vision.documentscanner.GmsDocumentScannerOptions
import com.google.mlkit.vision.documentscanner.GmsDocumentScanning
import com.google.mlkit.vision.documentscanner.GmsDocumentScanningResult
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

private data class Editing(val recipient: DraftRecipient, val isNew: Boolean)

/**
 * Enviar documento (Preparar, FocusLayout do web): a barra de 64 com o X que pede para descartar, os cartões
 * Documentos (a área de envio; depois a lista e a faixa Adicionar mais documentos), Destinatários e Mensagem, e a barra
 * fixa embaixo com Descartar e Enviar para assinatura. Sem campos no documento, como Preparar no celular.
 */
@Composable
fun PreparePage(app: AppModel, request: NewEnvelopeRequest, onClose: () -> Unit) {
    val model = request.model
    val whatsapp = model.draft.whatsapp
    var editing by remember { mutableStateOf<Editing?>(null) }
    var confirmDiscard by remember { mutableStateOf(false) }
    var menu by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    val capabilities = app.me?.capabilities
    val c = Ods.colors
    val scroll = rememberScrollState()
    val people = remember { BringIntoViewRequester() }
    val reading = model.ai.status == AiFillModel.Status.READING
    // Com o destinatário ou uma confirmação aberta, a pergunta espera.
    val asking = model.ai.isAsking(app) && editing == null && !confirmDiscard && app.linkToConfirm == null

    val files = rememberLauncherForActivityResult(ActivityResultContracts.OpenMultipleDocuments()) { uris ->
        scope.launch {
            model.addAll {
                for (uri in uris) {
                    val file = withContext(Dispatchers.IO) { IncomingFiles.read(context, uri) }
                    if (file != null) model.add(file) else app.show("Não foi possível ler ${uri.lastPathSegment ?: "o arquivo"}.", isError = true)
                }
            }
        }
    }
    val photos = rememberLauncherForActivityResult(ActivityResultContracts.PickMultipleVisualMedia(10)) { uris ->
        scope.launch {
            model.addAll {
                var number = model.draft.files.count { it.mimeType == "image/jpeg" }
                for (uri in uris) {
                    number += 1
                    val file = withContext(Dispatchers.IO) { IncomingFiles.photo(context, uri, "Foto $number.jpg") }
                    if (file != null) model.add(file) else number -= 1
                }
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

    fun pickFiles() {
        val mimes = mutableListOf("application/pdf", "image/jpeg", "image/png")
        if (capabilities?.fileTypes?.contains("docx") == true) {
            mimes += listOf("application/msword", "application/vnd.openxmlformats-officedocument.wordprocessingml.document")
        }
        runCatching { files.launch(mimes.toTypedArray()) }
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

    LaunchedEffect(Unit) {
        if (request.takePick()) pickFiles()
        model.loadRecent(app)
    }

    fun close() {
        // Com o envio em curso, descartar prometeria que nada sai; a pergunta da IA só fecha com a resposta.
        if (model.sending || asking) return
        if (model.isDirty && model.created == null) confirmDiscard = true else onClose()
    }

    BackHandler(enabled = editing == null) { close() }

    Box(Modifier.fillMaxSize().background(c.canvas).consumeTouches()) {
        val created = model.created
        if (created != null) {
            Column(Modifier.fillMaxSize()) {
                FocusBar("Enviado", onClose)
                SentView(created, onOpen = { app.discardAndOpen(DeepLink.Envelope(created.id)) }, onNew = { app.startNewEnvelope(whatsapp = whatsapp) })
            }
        } else {
            Column(Modifier.fillMaxSize()) {
                FocusBar(if (whatsapp) "Aceite via WhatsApp" else "Enviar documento", ::close, closeLabel = "Descartar", closeEnabled = !model.sending)
                val problems = if (model.attempted) model.draft.problems(capabilities) else emptyList()
                Box(Modifier.weight(1f).fillMaxWidth(), contentAlignment = Alignment.TopCenter) {
                    Column(
                        Modifier.contentWidth().fillMaxSize().verticalScroll(scroll).imePadding()
                            .padding(horizontal = PageGutter, vertical = 16.dp).testTagged("send-form"),
                        verticalArrangement = Arrangement.spacedBy(16.dp),
                    ) {
                        if (whatsapp) {
                            Callout(
                                "Cada pessoa recebe o documento no WhatsApp do ODSign e aceita ali mesmo, com o CPF. Um documento por envio.",
                                tone = Tone.ACCENT, title = "Aceite via WhatsApp",
                            )
                        }
                        app.waitingNotice?.let { Callout(it, tone = Tone.ACCENT) }
                        // As conferências antes de enviar ficam no topo, onde a tela volta ao tocar em Enviar.
                        if (problems.isNotEmpty()) ProblemList(problems, title = "Antes de enviar")
                        model.error?.let { Callout(it) }
                        // Documentos: a área de envio enquanto vazia; depois, a lista e a faixa para adicionar mais.
                        ContentCard(title = "Documentos") {
                            Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                                if (model.draft.files.isNotEmpty()) {
                                    Column(Modifier.fillMaxWidth()) {
                                        model.draft.files.forEachIndexed { index, file ->
                                            if (index > 0) ListDivider(inset = 40.dp)
                                            Row(Modifier.fillMaxWidth().padding(vertical = 8.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                                                Icon(
                                                    if (file.fileExtension == "pdf") "FilePdf" else if (file.fileExtension in setOf("jpg", "jpeg", "png")) "Camera" else "FileText",
                                                    size = 24.dp, tint = c.accent,
                                                )
                                                Column(Modifier.weight(1f)) {
                                                    Text(file.filename, style = MaterialTheme.typography.bodyLarge, color = c.onSurface, maxLines = 2, overflow = TextOverflow.Ellipsis)
                                                    Text(
                                                        listOf(Formatting.pages(file.pages), Formatting.fileSize(file.data.size.toLong())).filter { it.isNotEmpty() }.joinToString(" · "),
                                                        style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant,
                                                    )
                                                }
                                                OdsIconButton("Trash", "Tirar ${file.filename}", { model.edit { it.copy(files = it.files - file) } })
                                            }
                                        }
                                    }
                                }
                                if (!whatsapp || model.draft.files.isEmpty()) Box {
                                    Dropzone(
                                        if (model.draft.files.isEmpty()) "Enviar documentos" else "Adicionar mais documentos",
                                        if (model.draft.files.isEmpty()) "Toque para escolher os documentos" else null,
                                        { menu = true }, compact = model.draft.files.isNotEmpty(), testTag = "add-document",
                                    )
                                    OdsMenu(menu, { menu = false }, listOf(
                                        MenuItem("Escolher arquivo", "FolderOpen", ::pickFiles, "pick-file"),
                                        MenuItem("Digitalizar com a câmera", "ScanLine", ::scan, "scan"),
                                        MenuItem("Escolher fotos", "Camera", { photos.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) }, "pick-photos"),
                                    ))
                                }
                                val types = (capabilities?.fileTypes ?: listOf("pdf", "jpg", "jpeg", "png")).filter { it != "jpeg" }.map { it.uppercase() }
                                Text("${types.joinToString(", ")}, até ${capabilities?.maxFileMb ?: 25} MB cada e ${capabilities?.maxTotalMb ?: 30} MB no total.", style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant)
                            }
                        }

                        // Destinatários: um cartão só com a lista (08/12/2026), o Adicionar e a ordem.
                        ContentCard(Modifier.bringIntoViewRequester(people), title = "Destinatários") {
                            AiResult(model.ai, app.me?.features?.aiRecipients?.reason?.takeIf { model.draft.files.isNotEmpty() })
                            if (reading) {
                                AiReadingPanel(model.ai.step, model.ai::cancel)
                            } else model.draft.recipients.forEachIndexed { index, recipient ->
                                DraftRecipientRow(
                                    recipient,
                                    order = if (model.draft.signingOrder) index + 1 else null,
                                    roles = app.me?.signRoles.orEmpty(),
                                    problem = if (model.attempted) (if (whatsapp) recipient.whatsappProblems() else recipient.problems(capabilities)).firstOrNull() else null,
                                    whatsapp = whatsapp,
                                    canMoveUp = model.draft.signingOrder && index > 0,
                                    canMoveDown = model.draft.signingOrder && index < model.draft.recipients.lastIndex,
                                    onMoveUp = { model.move(index, index - 1) },
                                    onMoveDown = { model.move(index, index + 1) },
                                ) { editing = Editing(recipient, isNew = false) }
                                ListDivider()
                            }
                            if (!reading) ListRow(
                                "Adicionar destinatário", icon = "UserPlus", iconTint = c.accent, titleColor = c.accent,
                                onClick = {
                                    editing = Editing(DraftRecipient(channel = if (whatsapp) Channel.WHATSAPP else capabilities?.defaultChannel ?: Channel.EMAIL), isNew = true)
                                },
                                testTag = "add-recipient",
                            )
                            ListDivider()
                            SwitchRow(
                                "Seguir a ordem da lista", model.draft.signingOrder, { inOrder -> model.edit { it.copy(signingOrder = inOrder) } }, icon = "ListOrdered",
                                supporting = if (model.draft.signingOrder) "Cada pessoa recebe o convite depois que a anterior concluir." else "Todos recebem o convite ao mesmo tempo.",
                            )
                        }

                        if (model.ai.status == AiFillModel.Status.DONE && model.ai.mentioned.isNotEmpty()) {
                            AiMentionedCard(model.ai.mentioned) { model.ai.add(it, app) }
                        }

                        ContentCard(title = "Mensagem") {
                            Column(Modifier.padding(start = 16.dp, end = 16.dp, bottom = 16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                OdsTextField(model.draft.subject, { text ->
                                    model.edit { it.copy(subject = PlainText.limited(text, PlainText.SUBJECT)) }
                                    model.subjectEdited = true
                                }, "Assunto", testTag = "subject")
                                OdsTextField(
                                    model.draft.message, { text -> model.edit { it.copy(message = text) } }, "Mensagem para os destinatários (opcional)",
                                    singleLine = false, minLines = 3,
                                )
                            }
                        }

                    }
                    // Enquanto envia, a tela não recebe toque: o que está nela é o que está saindo.
                    if (model.sending) Box(Modifier.matchParentSize().consumeTouches())
                }
                // Barra fixa embaixo (o celular do web): Descartar e a ação principal por último, na largura que sobra.
                HorizontalDivider(color = c.outlineVariant)
                val compact = isTight()
                ActionPair(Modifier.background(c.card).navigationBarsPadding().imePadding().padding(horizontal = PageGutter, vertical = 12.dp)) {
                    OdsButton("Descartar", ::close, kind = ButtonKind.SECONDARY, enabled = !model.sending, compact = compact, testTag = "discard-envelope")
                    OdsButton(
                        "Enviar para assinatura", {
                            val sending = app.launch { model.send(app) }
                            scope.launch {
                                sending.join()
                                if (model.created == null) scroll.animateScrollTo(0)
                            }
                        },
                        icon = "SendFilled", enabled = !model.sending && !model.ai.applying, loading = model.sending, compact = compact, testTag = "send-envelope",
                    )
                }
            }
        }

        editing?.let { item ->
            RecipientEditor(
                recipient = item.recipient,
                isNew = item.isNew,
                capabilities = capabilities,
                whatsapp = whatsapp,
                recent = model.recent,
                roles = app.me?.signRoles.orEmpty(),
                suggest = { model.suggestContacts(app, it) },
                onSave = { model.upsert(it) },
                onDelete = { model.remove(item.recipient.id) },
                onClose = { editing = null },
            )
        }
    }

    if (asking) {
        AiOfferDialog(
            model.draft.files.size,
            onAccept = {
                model.ai.accept(app)
                scope.launch { people.bringIntoView() }
            },
            onDecline = model.ai::decline,
        )
    }
    if (confirmDiscard) {
        ConfirmDialog(
            title = "Descartar este envelope?",
            message = model.discardMessage,
            confirm = "Descartar",
            destructive = true,
            onConfirm = onClose,
            onDismiss = { confirmDiscard = false },
        )
    }
    // Um aviso ou um link tocado com o envelope em montagem.
    app.linkToConfirm?.let { link ->
        ConfirmDialog(
            title = "Descartar este envelope?",
            message = model.discardMessage,
            confirm = "Descartar e abrir",
            destructive = true,
            onConfirm = { app.discardAndOpen(link) },
            onDismiss = { app.linkToConfirm = null },
        )
    }
}

/** Destinatário na lista de Preparar: a ordem, o nome, o contato, a forma de envio com o papel ou a autenticação. */
@Composable
private fun DraftRecipientRow(
    recipient: DraftRecipient,
    order: Int?,
    roles: List<SignRole>,
    problem: String?,
    canMoveUp: Boolean,
    canMoveDown: Boolean,
    onMoveUp: () -> Unit,
    onMoveDown: () -> Unit,
    whatsapp: Boolean = false,
    onClick: () -> Unit,
) {
    val c = Ods.colors
    Row(
        Modifier.fillMaxWidth().clickable(onClick = onClick).testTagged("recipient-${recipient.id}").padding(start = 16.dp, end = 4.dp, top = 12.dp, bottom = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        if (order != null) OrderBadge(order)
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(recipient.name.ifEmpty { "Sem nome" }, style = MaterialTheme.typography.titleSmall, color = c.onSurface)
            contact(recipient).takeIf { it.isNotEmpty() }?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis) }
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(recipient.channel.icon, size = 16.dp, tint = c.onSurfaceVariant)
                Spacer(Modifier.width(6.dp))
                Text(
                    if (whatsapp) {
                        "WhatsApp · ${if (recipient.whatsappDocument) "CPF e foto do documento" else "Só o CPF"}"
                    } else {
                        "${recipient.channel.label} · ${if (recipient.kind.signs) recipient.authMethod.label else recipient.kind.label}"
                    },
                    style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis,
                )
            }
            recipient.roleText(roles)?.let { Text("Assina como $it", style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant) }
            AiRowNote(recipient)
            problem?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = c.danger) }
        }
        if (canMoveUp || canMoveDown) {
            Row {
                OdsIconButton("ArrowUp", "Subir ${recipient.name}", onMoveUp, enabled = canMoveUp, size = 20.dp)
                OdsIconButton("ArrowDown", "Descer ${recipient.name}", onMoveDown, enabled = canMoveDown, size = 20.dp)
            }
        } else {
            Box(Modifier.padding(end = 12.dp)) { Icon("ChevronRight", size = 20.dp, tint = c.onSurfaceVariant) }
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
    val c = Ods.colors
    Column(
        Modifier.fillMaxSize().navigationBarsPadding().padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        Spacer(Modifier.weight(1f))
        br.com.odsign.app.ui.components.IconCircle("CircleCheck", size = 72.dp, iconSize = 40.dp, background = c.successContainer, tint = c.successInk)
        Text("Envelope enviado", style = MaterialTheme.typography.headlineSmall, color = c.onSurface)
        val text = if (detail.recipients.size == 1) {
            "${detail.recipients[0].displayName} vai receber o convite para ${if (detail.recipients[0].kind == RecipientKind.CC) "a cópia" else "assinar"}."
        } else {
            "Os destinatários vão receber o convite${if (detail.signingOrderEnabled) ", um de cada vez, na ordem da lista" else ""}."
        }
        Text(text, style = MaterialTheme.typography.bodyLarge, color = c.onSurfaceVariant, textAlign = TextAlign.Center)
        Text("Você recebe um aviso a cada assinatura.", style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant, textAlign = TextAlign.Center)
        Spacer(Modifier.weight(1f))
        OdsButton("Ver envelope", onOpen, Modifier.fillMaxWidth(), testTag = "open-sent")
        OdsButton("Enviar outro documento", onNew, Modifier.fillMaxWidth(), kind = ButtonKind.SECONDARY)
    }
}

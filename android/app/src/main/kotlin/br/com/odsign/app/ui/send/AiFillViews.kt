package br.com.odsign.app.ui.send

import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.scale
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.DialogProperties
import br.com.odsign.app.AiFillModel
import br.com.odsign.app.design.Icon
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.ContentCard
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.LocalAppLocked
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsTextField
import br.com.odsign.app.ui.components.SelectField
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.domain.AiFill
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.AiMention
import br.com.odsign.core.models.AiNote
import br.com.odsign.core.models.DraftRecipient
import br.com.odsign.core.models.SignRole

/**
 * Preencher os destinatários com IA? (AiOfferDialog do web): a pergunta a cada documento adicionado, o único caminho para a IA. Os
 * documentos só vão para ela com a resposta, e por isso só as duas respostas fecham a janela.
 */
@Composable
fun AiOfferDialog(documents: Int, onAccept: () -> Unit, onDecline: () -> Unit) {
    if (LocalAppLocked.current) return
    val c = Ods.colors
    val what = if (documents > 1) "os documentos" else "o documento"
    AlertDialog(
        onDismissRequest = {},
        properties = DialogProperties(dismissOnBackPress = false, dismissOnClickOutside = false),
        title = { Text("Preencher os destinatários com IA?") },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()).testTagged("ai-offer"), verticalArrangement = Arrangement.spacedBy(16.dp)) {
                Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                    AiSpark(48.dp)
                    Text(
                        "A IA pode ler $what, identificar quem assina e preencher os dados de cada pessoa para você.",
                        style = MaterialTheme.typography.bodyMedium, modifier = Modifier.weight(1f),
                    )
                }
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    listOf("A análise é gratuita.", "Você confere tudo antes de enviar.", "A IA só lê $what se você permitir.").forEach { line ->
                        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                            Icon("CircleCheck", size = 20.dp, tint = c.accent)
                            Text(line, style = MaterialTheme.typography.bodyMedium, modifier = Modifier.weight(1f))
                        }
                    }
                }
            }
        },
        containerColor = c.floating,
        titleContentColor = c.onSurface,
        textContentColor = c.onSurfaceVariant,
        confirmButton = { OdsButton("Preencher com IA", onAccept, testTag = "ai-accept") },
        dismissButton = { OdsButton("Preencher manualmente", onDecline, kind = ButtonKind.GHOST, testTag = "ai-decline") },
    )
}

/** Faísca de quatro pontas com os lados curvos para dentro (AiSparkIcon do web), no quadro de 24. */
private fun star(cx: Float, cy: Float, r: Float) = Path().apply {
    val k = r * 0.16f
    moveTo(cx, cy - r)
    quadraticTo(cx + k, cy - k, cx + r, cy)
    quadraticTo(cx + k, cy + k, cx, cy + r)
    quadraticTo(cx - k, cy + k, cx - r, cy)
    quadraticTo(cx - k, cy - k, cx, cy - r)
    close()
}

/**
 * Ícone da IA (AiSparkIcon do web): as faíscas em branco num quadrado arredondado em degradê do ultramar ao azul da informação, a
 * grande pulsando e as pequenas piscando. Com as animações do sistema desligadas, fica parado.
 */
@Composable
fun AiSpark(size: Dp) {
    val c = Ods.colors
    val motion = rememberInfiniteTransition(label = "faísca")
    val pulse by motion.animateFloat(1f, 1.1f, infiniteRepeatable(tween(1_200, easing = FastOutSlowInEasing), RepeatMode.Reverse), label = "pulso")
    val twinkle by motion.animateFloat(0.35f, 1f, infiniteRepeatable(tween(900, easing = FastOutSlowInEasing), RepeatMode.Reverse), label = "piscar")
    val main = remember { star(10.5f, 13.5f, 7.5f) }
    val small = remember { star(18f, 5.8f, 3f) }
    val tiny = remember { star(18.6f, 18.6f, 1.8f) }
    Canvas(
        Modifier.size(size).clip(androidx.compose.foundation.shape.RoundedCornerShape(percent = 30))
            .background(Brush.linearGradient(listOf(c.primary, c.info))).clearAndSetSemantics {},
    ) {
        val unit = this.size.width * 0.72f / 24f
        val margin = this.size.width * 0.14f
        drawContext.transform.translate(margin, margin)
        scale(unit, unit, Offset.Zero) {
            scale(pulse, pulse, Offset(10.5f, 13.5f)) { drawPath(main, Color.White) }
            scale(0.55f + 0.55f * twinkle, 0.55f + 0.55f * twinkle, Offset(18f, 5.8f)) { drawPath(small, Color.White, alpha = twinkle) }
            scale(1.45f - 0.55f * twinkle, 1.45f - 0.55f * twinkle, Offset(18.6f, 18.6f)) { drawPath(tiny, Color.White, alpha = 1.35f - twinkle) }
        }
    }
}

/** A IA lendo, no lugar da lista: a etapa, o indicador contínuo, os esqueletos e o caminho manual. */
@Composable
fun AiReadingPanel(step: Int, onCancel: () -> Unit) {
    val c = Ods.colors
    Column(Modifier.fillMaxWidth().testTagged("ai-reading").padding(16.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
        Row(Modifier.semantics(mergeDescendants = true) { liveRegion = LiveRegionMode.Polite }, horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(40.dp).background(c.primaryContainer, CircleShape), contentAlignment = Alignment.Center) { Icon("Sparkles", size = 24.dp, tint = c.accent) }
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("${AiFill.steps[step]}…", style = MaterialTheme.typography.titleSmall, color = c.onSurface)
                LinearProgressIndicator(Modifier.fillMaxWidth().height(4.dp), color = c.accent, trackColor = c.surfaceContainerHighest)
            }
        }
        repeat(2) { Skeleton() }
        OdsButton("Preencher manualmente", onCancel, kind = ButtonKind.GHOST, testTag = "ai-cancel")
    }
}

/** Um destinatário por vir, no formato da linha da lista. */
@Composable
private fun Skeleton() {
    val c = Ods.colors
    val alpha by rememberInfiniteTransition(label = "esqueleto").animateFloat(0.5f, 1f, infiniteRepeatable(tween(800, easing = LinearEasing), RepeatMode.Reverse), label = "brilho")
    Column(
        Modifier.fillMaxWidth().border(1.dp, c.outlineVariant, MaterialTheme.shapes.medium).padding(16.dp).clearAndSetSemantics {},
        verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
        listOf(0.35f, 0.8f, 0.55f).forEach { width ->
            Box(Modifier.fillMaxWidth(width).height(14.dp).clip(MaterialTheme.shapes.extraSmall).background(c.surfaceContainerHigh.copy(alpha = alpha)))
        }
    }
}

/** O que a leitura deu, acima da lista: preenchido para conferir, quem ficou de fora ou por que é preciso preencher. */
@Composable
fun AiResult(ai: AiFillModel, unavailable: String?) {
    Column(Modifier.fillMaxWidth().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        val error = ai.error
        when {
            error != null -> Callout(error, Modifier.testTagged("ai-error").padding(bottom = 8.dp), tone = Tone.WARNING)
            ai.status == AiFillModel.Status.DONE -> Callout(
                (ai.documentType?.let { "$it. " } ?: "") + "Confira nome, contato e papel de cada pessoa antes de enviar.",
                Modifier.testTagged("ai-done").padding(bottom = 8.dp), tone = Tone.ACCENT, title = "Preenchido pela IA a partir do documento", icon = "Sparkles",
            )
            ai.status == AiFillModel.Status.IDLE && unavailable != null ->
                Text(unavailable, Modifier.padding(bottom = 8.dp), style = MaterialTheme.typography.bodySmall, color = Ods.colors.onSurfaceVariant)
        }
        if (ai.status == AiFillModel.Status.DONE && ai.omitted > 0) {
            Callout("O envelope vai até ${AiFill.MAX_RECIPIENTS} pessoas. Inclua quem falta em outro envelope.", Modifier.padding(bottom = 8.dp), tone = Tone.WARNING, title = AiFill.omittedTitle(ai.omitted))
        }
    }
}

/** Também citados no documento (não incluídos): fechado, com o motivo de cada um e Adicionar. */
@Composable
fun AiMentionedCard(mentioned: List<AiMention>, onAdd: (AiMention) -> Unit) {
    val c = Ods.colors
    var open by remember { mutableStateOf(false) }
    ContentCard {
        Row(
            Modifier.fillMaxWidth().clickable { open = !open }.semantics { stateDescription = if (open) "Aberto" else "Fechado" }.testTagged("ai-mentioned").padding(16.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Text("Também citados no documento (não incluídos)", style = MaterialTheme.typography.titleSmall, color = c.onSurface, modifier = Modifier.weight(1f))
            Icon(if (open) "ArrowUp" else "ChevronDown", size = 20.dp, tint = c.onSurfaceVariant)
        }
        if (open) mentioned.forEach { person ->
            ListDivider()
            Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 4.dp, top = 8.dp, bottom = 8.dp), verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(person.name, style = MaterialTheme.typography.titleSmall, color = c.onSurface)
                    Text(person.reason, style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant)
                }
                OdsButton("Adicionar", { onAdd(person) }, kind = ButtonKind.GHOST, testTag = "ai-add-${person.name}")
            }
        }
    }
}

/** Na lista: por que a pessoa assina e o que falta conferir ou preencher. */
@Composable
fun AiRowNote(recipient: DraftRecipient) {
    val note = recipient.ai ?: return
    val c = Ods.colors
    Row(Modifier.padding(top = 2.dp), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
        Icon("Sparkles", size = 16.dp, tint = c.accent)
        Text(note.reason, style = MaterialTheme.typography.bodySmall, color = c.onSurfaceVariant)
    }
    if (recipient.missingContact) Text("Falta o contato.", style = MaterialTheme.typography.bodySmall, color = c.warningInk)
    recipient.checkNotice?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = c.warningInk) }
}

/** No destinatário: o que a IA leu do documento, com o trecho e o CPF ou CNPJ. */
@Composable
fun AiNoteCard(note: AiNote) {
    val c = Ods.colors
    Row(
        Modifier.fillMaxWidth().clip(MaterialTheme.shapes.small).background(c.primaryContainer).testTagged("ai-note").padding(16.dp),
    ) {
        Icon("Sparkles", size = 20.dp, tint = c.onPrimaryContainer)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text(note.reason, style = MaterialTheme.typography.bodyMedium, color = c.onPrimaryContainer)
            note.quote?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = c.onPrimaryContainer) }
            note.taxIdNotice?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = c.onPrimaryContainer) }
        }
    }
}

/**
 * Assina como (o Papel de Preparar no web): até três papéis, que aparecem para quem assina e na trilha; "Outro" pede o texto. Sem
 * papel, a pessoa só assina.
 */
@Composable
fun SignRoles(recipient: DraftRecipient, roles: List<SignRole>, missingLabel: Boolean, onChange: (DraftRecipient) -> Unit) {
    if (roles.isEmpty()) return
    var adding by remember { mutableStateOf(false) }
    val chosen = recipient.signAs
    val name = { key: String -> roles.firstOrNull { it.key == key }?.label ?: key }
    val rows = (chosen + if (chosen.isEmpty() || adding) listOf("") else emptyList()).take(DraftRecipient.MAX_ROLES)
    rows.forEachIndexed { index, key ->
        SelectField(
            if (index == 0) "Assina como" else "E também como", key, listOf("") + roles.map { it.key }.filter { it == key || it !in chosen },
            { if (it.isEmpty()) (if (index == 0) "Sem papel" else "Escolha o papel") else name(it) },
            {
                adding = false
                onChange(recipient.withRole(index, it.ifEmpty { null }))
            },
            testTag = "sign-as-$index",
        )
    }
    if (recipient.toCheck("roles")) CheckNotice()
    if (DraftRecipient.OTHER_ROLE in chosen) {
        OdsTextField(
            recipient.signAsLabel, { onChange(recipient.copy(signAsLabel = it.take(60))) }, "Qual papel? Ex.: Síndico",
            error = if (missingLabel && recipient.signAsLabel.isBlank()) "Escreva o papel desta pessoa." else null, testTag = "sign-as-label",
        )
    }
    if (chosen.isNotEmpty() && chosen.size < DraftRecipient.MAX_ROLES && !adding) {
        OdsButton("Adicionar papel", { adding = true }, kind = ButtonKind.GHOST, icon = "Plus", testTag = "add-role")
    }
}

/** Lido com dúvida: some quando a pessoa muda o campo. */
@Composable
fun CheckNotice() {
    Text("Confira este campo.", Modifier.padding(start = 16.dp), style = MaterialTheme.typography.bodySmall, color = Ods.colors.warningInk)
}

package br.com.odsign.app.design

import androidx.compose.foundation.background
import androidx.compose.foundation.border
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
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.autofill.ContentType
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.contentType
import androidx.compose.ui.semantics.error
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.delay

/*
 * Telas de verificação no desenho das do Google (docs/design-system.md › Apps do celular): o ícone no topo, o título
 * 24/32, a frase com o número ou o e-mail mascarado, as caixas do código (48 × 56, raio 8, dígito 24/32, foco de 2 dp
 * no primary), o botão de confirmar, "Reenviar código" de texto com a contagem e "Tentar de outra forma" em lista.
 */

/** Cabeçalho da verificação: o ícone num círculo do primary-container, o título e a frase. */
@Composable
fun VerificationHeader(icon: String, title: String, message: AnnotatedString, modifier: Modifier = Modifier) {
    Column(modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
        Box(
            Modifier.size(56.dp).clip(CircleShape).background(MaterialTheme.colorScheme.primaryContainer),
            contentAlignment = Alignment.Center,
        ) {
            Icon(icon, size = 28.dp, tint = MaterialTheme.colorScheme.onPrimaryContainer)
        }
        Spacer(Modifier.height(16.dp))
        Text(
            title, style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.onSurface,
            textAlign = TextAlign.Center, modifier = Modifier.semantics { heading() },
        )
        Spacer(Modifier.height(8.dp))
        Text(message, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
    }
}

/**
 * As caixas do código num campo só: o teclado numérico, colar o código inteiro preenche todas e o Android oferece o
 * código do SMS ([ContentType.SmsOtpCode]). A caixa da vez ganha o contorno de 2 dp no primary; com erro, todas no
 * vermelho e a mensagem embaixo.
 */
@Composable
fun CodeBoxes(
    value: String,
    onValueChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    length: Int = 6,
    error: String? = null,
    help: String? = null,
    onDone: (() -> Unit)? = null,
    testTag: String? = null,
) {
    var focused by remember { mutableStateOf(false) }
    val scheme = MaterialTheme.colorScheme
    val label = "Código de $length dígitos"
    Column(modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp)) {
        BasicTextField(
            value = value,
            onValueChange = { onValueChange(it.filter(Char::isDigit).take(length)) },
            modifier = Modifier
                .fillMaxWidth()
                .onFocusChanged { focused = it.isFocused }
                .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier)
                .semantics {
                    contentDescription = label
                    contentType = ContentType.SmsOtpCode
                    if (error != null) error(error)
                },
            singleLine = true,
            cursorBrush = SolidColor(Color.Transparent),
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword, imeAction = if (onDone != null) ImeAction.Done else ImeAction.Next),
            keyboardActions = KeyboardActions(onDone = onDone?.let { done -> { done() } }),
            decorationBox = { inner ->
                Box(contentAlignment = Alignment.Center) {
                    // O texto de verdade fica invisível por baixo das caixas (é ele que recebe o teclado e o colar).
                    Box(Modifier.matchParentSize().alpha(0f)) { inner() }
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp, Alignment.CenterHorizontally)) {
                        repeat(length) { index ->
                            val digit = value.getOrNull(index)
                            val current = focused && (index == value.length || (value.length == length && index == length - 1))
                            val stroke = when {
                                error != null -> scheme.error
                                current -> scheme.primary
                                else -> scheme.outline
                            }
                            Box(
                                Modifier
                                    .weight(1f)
                                    .widthIn(max = 48.dp)
                                    .height(56.dp)
                                    .border(if (current || error != null) 2.dp else 1.dp, stroke, MaterialTheme.shapes.small),
                                contentAlignment = Alignment.Center,
                            ) {
                                Text(digit?.toString().orEmpty(), style = MaterialTheme.typography.headlineSmall.tabular(), color = scheme.onSurface)
                            }
                        }
                    }
                }
            },
        )
        val supporting = error ?: help
        if (supporting != null) {
            Text(
                supporting, style = MaterialTheme.typography.bodySmall,
                color = if (error != null) scheme.error else scheme.onSurfaceVariant, textAlign = TextAlign.Center,
            )
        }
    }
}

/**
 * "Reenviar código" de texto: desligado com a contagem ("Reenviar código em 0:42") durante a espera do servidor
 * ([seconds]); [round] reinicia a contagem a cada código enviado.
 */
@Composable
fun ResendCodeButton(seconds: Int, round: Any, busy: Boolean, onResend: () -> Unit, modifier: Modifier = Modifier, enabled: Boolean = true) {
    var remaining by remember { mutableIntStateOf(seconds) }
    LaunchedEffect(round) {
        remaining = seconds
        while (remaining > 0) {
            delay(1_000)
            remaining -= 1
        }
    }
    TextButton(onResend, modifier.testTagged("resend-code"), enabled = enabled && !busy && remaining <= 0) {
        if (busy) {
            Spinner(size = 18.dp)
            Spacer(Modifier.width(8.dp))
        }
        Text(
            if (remaining > 0) "Reenviar código em %d:%02d".format(remaining / 60, remaining % 60) else "Reenviar código",
            style = MaterialTheme.typography.labelLarge.tabular(),
        )
    }
}

/** Uma alternativa da verificação (app autenticador, código por SMS, códigos de recuperação, outro número…). */
data class OtherWay(val icon: String, val title: String, val supporting: String? = null, val tag: String? = null, val onClick: () -> Unit)

/** "Tentar de outra forma": as alternativas que o fluxo aceita, como lista do M3. */
@Composable
fun OtherWays(ways: List<OtherWay>, modifier: Modifier = Modifier, title: String = "Tentar de outra forma") {
    if (ways.isEmpty()) return
    Column(modifier.fillMaxWidth()) {
        Text(
            title, style = MaterialTheme.typography.titleSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.padding(start = 16.dp, bottom = 4.dp).semantics { heading() },
        )
        ways.forEachIndexed { index, way ->
            if (index > 0) ListDivider(inset = 56.dp)
            OdsListItem(
                way.title,
                modifier = if (way.tag != null) Modifier.testTagged(way.tag) else Modifier,
                supporting = way.supporting,
                icon = way.icon,
                onClick = way.onClick,
                trailing = { Icon("ChevronRight", size = 20.dp, tint = MaterialTheme.colorScheme.onSurfaceVariant) },
            )
        }
    }
}

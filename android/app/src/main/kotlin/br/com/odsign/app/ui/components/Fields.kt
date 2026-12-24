package br.com.odsign.app.ui.components

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.text.TextAutoSize
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.RadioButton
import androidx.compose.material3.RadioButtonDefaults
import androidx.compose.material3.SegmentedButton
import androidx.compose.material3.SegmentedButtonDefaults
import androidx.compose.material3.SingleChoiceSegmentedButtonRow
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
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
import androidx.compose.ui.focus.FocusDirection
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.contentType
import androidx.compose.ui.semantics.error
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.TextRange
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.TextFieldValue
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.rememberTextMeasurer
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import br.com.odsign.app.design.Icon
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.app.ui.theme.tabular
import br.com.odsign.core.domain.LoginIdentifier
import br.com.odsign.core.domain.OneTimeCode
import br.com.odsign.core.domain.PhoneNumber
import kotlinx.coroutines.delay

/**
 * Campo contornado (UiInput no celular): 56 de altura, raio 4, contorno em outline e o foco de 2 no primary, rótulo
 * flutuante, ajuda ou erro embaixo, senha com o botão de mostrar e o preenchimento automático pelo [autofill].
 */
@Composable
fun OdsTextField(
    value: String,
    onValueChange: (String) -> Unit,
    label: String,
    modifier: Modifier = Modifier,
    help: String? = null,
    error: String? = null,
    keyboardType: KeyboardType = KeyboardType.Text,
    capitalization: KeyboardCapitalization = KeyboardCapitalization.Sentences,
    autoCorrect: Boolean = true,
    singleLine: Boolean = true,
    minLines: Int = 1,
    maxLines: Int = if (singleLine) 1 else 6,
    password: Boolean = false,
    readOnly: Boolean = false,
    enabled: Boolean = true,
    imeAction: ImeAction = ImeAction.Default,
    onDone: (() -> Unit)? = null,
    autofill: ContentType? = null,
    textStyle: TextStyle = MaterialTheme.typography.bodyLarge,
    testTag: String? = null,
    trailing: (@Composable () -> Unit)? = null,
) {
    var visible by remember { mutableStateOf(false) }
    val c = Ods.colors
    val supporting = error ?: help
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        modifier = modifier
            .fillMaxWidth()
            .tagged(testTag)
            .semantics { if (autofill != null) contentType = autofill },
        label = { Text(label) },
        supportingText = supporting?.let { { Text(it) } },
        isError = error != null,
        readOnly = readOnly,
        enabled = enabled,
        textStyle = textStyle,
        singleLine = singleLine,
        minLines = minLines,
        maxLines = maxLines,
        visualTransformation = if (password && !visible) PasswordVisualTransformation() else VisualTransformation.None,
        keyboardOptions = KeyboardOptions(
            capitalization = if (password) KeyboardCapitalization.None else capitalization,
            autoCorrectEnabled = autoCorrect && !password,
            keyboardType = if (password) KeyboardType.Password else keyboardType,
            imeAction = imeAction,
        ),
        keyboardActions = KeyboardActions(onDone = onDone?.let { done -> { done() } }),
        trailingIcon = when {
            password -> {
                {
                    OdsIconButton(
                        if (visible) "VisibilityOff" else "Visibility",
                        if (visible) "Ocultar senha" else "Mostrar senha",
                        { visible = !visible },
                    )
                }
            }
            trailing != null -> trailing
            else -> null
        },
        shape = MaterialTheme.shapes.extraSmall,
        colors = fieldColors(),
    )
}

@Composable
private fun fieldColors() = Ods.colors.let { c ->
    OutlinedTextFieldDefaults.colors(
        focusedBorderColor = c.accent,
        unfocusedBorderColor = c.outline,
        focusedLabelColor = c.accent,
        cursorColor = c.accent,
        focusedContainerColor = c.card,
        unfocusedContainerColor = c.card,
        disabledContainerColor = c.card,
        errorContainerColor = c.card,
    )
}

/**
 * O celular com a máscara. O cursor fica atrás dos mesmos algarismos, e não na posição de antes: com ele parado, 11987654321
 * digitado virava (19) 65431-2781.
 */
@Composable
fun PhoneField(
    value: String,
    onValueChange: (String) -> Unit,
    label: String,
    modifier: Modifier = Modifier,
    error: String? = null,
    imeAction: ImeAction = ImeAction.Default,
    testTag: String? = null,
) {
    var field by remember { mutableStateOf(TextFieldValue(value, TextRange(value.length))) }
    // O valor mudou por fora (um contato escolhido): o cursor vai para o fim.
    val shown = if (field.text == value) field else TextFieldValue(value, TextRange(value.length))
    OutlinedTextField(
        value = shown,
        onValueChange = { typed ->
            val masked = PhoneNumber.typing(typed.text, typed.selection.end, shown.text)
            field = if (masked.text == typed.text) typed else TextFieldValue(masked.text, TextRange(masked.cursor))
            if (masked.text != value) onValueChange(masked.text)
        },
        modifier = modifier.fillMaxWidth().tagged(testTag),
        label = { Text(label) },
        supportingText = error?.let { { Text(it) } },
        isError = error != null,
        textStyle = MaterialTheme.typography.bodyLarge,
        singleLine = true,
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone, imeAction = imeAction),
        shape = MaterialTheme.shapes.extraSmall,
        colors = fieldColors(),
    )
}

/**
 * O campo único da entrada: e-mail ou número de telefone, que ganha a máscara enquanto só há números (LoginIdentifier). Sem
 * [phones], é o campo do e-mail. Avançar vai para a senha, quando ela está à vista, ou envia.
 */
@Composable
fun LoginField(
    value: String,
    onValueChange: (String) -> Unit,
    phones: Boolean,
    error: String?,
    onNext: (() -> Unit)?,
    testTag: String,
    modifier: Modifier = Modifier,
) {
    var field by remember { mutableStateOf(TextFieldValue(value, TextRange(value.length))) }
    val shown = if (field.text == value) field else TextFieldValue(value, TextRange(value.length))
    val focus = LocalFocusManager.current
    OutlinedTextField(
        value = shown,
        onValueChange = { typed ->
            val next = if (phones) LoginIdentifier.typing(typed.text, typed.selection.end, shown.text) else PhoneNumber.Typed(typed.text, typed.selection.end)
            field = if (next.text == typed.text) typed else TextFieldValue(next.text, TextRange(next.cursor))
            if (next.text != value) onValueChange(next.text)
        },
        modifier = modifier.fillMaxWidth().tagged(testTag).semantics { contentType = ContentType.Username + ContentType.EmailAddress },
        label = { Text(if (phones) "E-mail ou número de telefone" else "E-mail") },
        supportingText = error?.let { { Text(it) } },
        isError = error != null,
        textStyle = MaterialTheme.typography.bodyLarge,
        singleLine = true,
        keyboardOptions = KeyboardOptions(
            capitalization = KeyboardCapitalization.None, autoCorrectEnabled = false, keyboardType = KeyboardType.Email, imeAction = ImeAction.Next,
        ),
        keyboardActions = KeyboardActions(onNext = { if (onNext != null) onNext() else focus.moveFocus(FocusDirection.Down) }),
        shape = MaterialTheme.shapes.extraSmall,
        colors = fieldColors(),
    )
}

/** Seletor (UiSelect): o campo contornado só leitura com a seta e o menu com as opções. */
@Composable
fun <T> SelectField(label: String, value: T, options: List<T>, text: (T) -> String, onSelect: (T) -> Unit, modifier: Modifier = Modifier, testTag: String? = null) {
    var open by remember { mutableStateOf(false) }
    Box(modifier) {
        OdsTextField(
            text(value), {}, label, readOnly = true,
            trailing = { Icon("ArrowDropDown", size = 24.dp, tint = Ods.colors.onSurfaceVariant) },
        )
        Box(Modifier.matchParentSize().padding(top = 8.dp).clickable(role = Role.DropdownList) { open = true }.tagged(testTag))
        OdsMenu(open, { open = false }, options.map { option -> MenuItem(text(option), if (option == value) "Check" else null, { onSelect(option) }) })
    }
}

/** Interruptor do M3 (52 × 32), com o check na bolinha quando ligado. */
@Composable
fun OdsSwitch(checked: Boolean, onCheckedChange: ((Boolean) -> Unit)?) {
    val c = Ods.colors
    Switch(
        checked = checked,
        onCheckedChange = onCheckedChange,
        thumbContent = if (checked) {
            { Icon("Check", size = SwitchDefaults.IconSize, tint = c.primary) }
        } else {
            null
        },
        colors = SwitchDefaults.colors(
            checkedTrackColor = c.primary,
            checkedThumbColor = c.onPrimary,
            uncheckedTrackColor = c.surfaceContainerHighest,
            uncheckedBorderColor = c.outline,
            uncheckedThumbColor = c.outline,
        ),
    )
}

/** Linha com interruptor: ícone, texto, apoio e o interruptor; a linha inteira liga e desliga. */
@Composable
fun SwitchRow(text: String, checked: Boolean, onCheckedChange: (Boolean) -> Unit, icon: String? = null, supporting: String? = null, testTag: String? = null) {
    val c = Ods.colors
    Row(
        Modifier
            .fillMaxWidth()
            .toggleable(value = checked, role = Role.Switch, onValueChange = onCheckedChange)
            .tagged(testTag)
            .heightIn(min = 56.dp)
            .padding(horizontal = 16.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        icon?.let { Icon(it, size = 24.dp, tint = c.onSurfaceVariant) }
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(text, style = MaterialTheme.typography.bodyLarge, color = c.onSurface)
            supporting?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant) }
        }
        OdsSwitch(checked, null)
    }
}

/**
 * Uma escolha entre poucas (forma de envio): botões segmentados do M3 em outline-control, o escolhido no contêiner. Quando os
 * nomes não cabem (celular estreito ou letra grande), primeiro saem os ícones; se ainda não couberem, vira uma lista.
 */
@Composable
fun SegmentedControl(options: List<String>, selected: Int, onSelect: (Int) -> Unit, modifier: Modifier = Modifier, icons: List<String?>? = null) {
    val c = Ods.colors
    val measurer = rememberTextMeasurer()
    val style = MaterialTheme.typography.labelLarge
    BoxWithConstraints(modifier.fillMaxWidth()) {
        val widest = with(LocalDensity.current) { options.maxOf { measurer.measure(it, style, maxLines = 1).size.width }.toDp() }
        val room = maxWidth / options.size
        when {
            // O ícone de 18, os 8 até o texto e 4 de cada lado.
            widest + 34.dp <= room -> Segments(options, selected, onSelect, icons, check = true)
            widest + 24.dp <= room -> Segments(options, selected, onSelect, icons = null, check = false)
            else -> Column(Modifier.clip(MaterialTheme.shapes.medium).border(1.dp, c.outlineControl, MaterialTheme.shapes.medium)) {
                options.forEachIndexed { index, option ->
                    if (index > 0) ListDivider()
                    RadioRow(option, null, index == selected, { onSelect(index) }, icon = icons?.getOrNull(index))
                }
            }
        }
    }
}

@Composable
private fun Segments(options: List<String>, selected: Int, onSelect: (Int) -> Unit, icons: List<String?>?, check: Boolean) {
    val c = Ods.colors
    SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
        options.forEachIndexed { index, option ->
            SegmentedButton(
                selected = index == selected,
                onClick = { onSelect(index) },
                shape = SegmentedButtonDefaults.itemShape(index, options.size),
                colors = SegmentedButtonDefaults.colors(
                    activeContainerColor = c.primaryContainer,
                    activeContentColor = c.onPrimaryContainer,
                    activeBorderColor = c.outlineControl,
                    inactiveContainerColor = c.card,
                    inactiveContentColor = c.onSurface,
                    inactiveBorderColor = c.outlineControl,
                ),
                icon = {
                    val icon = icons?.getOrNull(index)
                    if (index == selected && check) {
                        Icon("Check", size = 18.dp)
                    } else if (icon != null) {
                        Icon(icon, size = 18.dp)
                    }
                },
            ) { Text(option, style = MaterialTheme.typography.labelLarge, maxLines = 1) }
        }
    }
}

/** Opção de uma escolha só (forma de autenticação): ícone, nome, detalhe e o rádio; a indisponível esmaecida. */
@Composable
fun RadioRow(title: String, detail: String?, selected: Boolean, onSelect: () -> Unit, icon: String? = null, enabled: Boolean = true, testTag: String? = null) {
    val c = Ods.colors
    Row(
        Modifier
            .fillMaxWidth()
            .selectable(selected = selected, enabled = enabled, role = Role.RadioButton, onClick = onSelect)
            .tagged(testTag)
            .heightIn(min = 56.dp)
            .padding(horizontal = 16.dp, vertical = 10.dp)
            .alpha(if (enabled) 1f else 0.6f),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        icon?.let { Icon(it, size = 24.dp, tint = if (selected) c.accent else c.onSurfaceVariant) }
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(title, style = MaterialTheme.typography.bodyLarge, color = c.onSurface)
            detail?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant) }
        }
        RadioButton(selected = selected, onClick = null, enabled = enabled, colors = RadioButtonDefaults.colors(selectedColor = c.accent, unselectedColor = c.outline))
    }
}

/** Busca em pílula do web (.ods-topbar-search): 48 de altura no toque, surface-container-high e a lupa à direita. */
@Composable
fun SearchPill(value: String, onValueChange: (String) -> Unit, placeholder: String, modifier: Modifier = Modifier, testTag: String? = null, onClear: (() -> Unit)? = null) {
    val c = Ods.colors
    var focused by remember { mutableStateOf(false) }
    BasicTextField(
        value = value,
        onValueChange = onValueChange,
        singleLine = true,
        textStyle = MaterialTheme.typography.bodyLarge.copy(color = c.onSurface),
        cursorBrush = SolidColor(c.accent),
        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search, autoCorrectEnabled = false),
        modifier = modifier
            .fillMaxWidth()
            .onFocusChanged { focused = it.isFocused }
            .tagged(testTag)
            .semantics { contentDescription = placeholder },
        decorationBox = { inner ->
            Row(
                Modifier
                    .fillMaxWidth()
                    .heightIn(min = 48.dp)
                    .clip(CircleShape)
                    .background(if (focused) c.card else c.surfaceContainerHigh)
                    .then(if (focused) Modifier.border(2.dp, c.accent, CircleShape) else Modifier)
                    .padding(start = 20.dp, end = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Box(Modifier.weight(1f)) {
                    if (value.isEmpty()) {
                        Text(
                            placeholder, style = MaterialTheme.typography.bodyLarge, color = c.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis,
                            autoSize = TextAutoSize.StepBased(minFontSize = 12.sp, maxFontSize = 16.sp, stepSize = 0.5.sp),
                        )
                    }
                    inner()
                }
                if (value.isNotEmpty() && onClear != null) {
                    OdsIconButton("X", "Limpar a busca", onClear)
                } else {
                    Box(Modifier.size(48.dp), contentAlignment = Alignment.Center) { Icon("Search", size = 24.dp, tint = c.onSurfaceVariant) }
                }
            }
        },
    )
}

// Telas de código no desenho da verificação das contas do Google.

/** Cabeçalho da verificação: o ícone num círculo do primary-container, o título e a frase. */
@Composable
fun VerificationHeader(icon: String, title: String, message: AnnotatedString, modifier: Modifier = Modifier) {
    val c = Ods.colors
    Column(modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
        IconCircle(icon, size = 56.dp, iconSize = 28.dp, background = c.primaryContainer, tint = c.onPrimaryContainer)
        Spacer(Modifier.height(16.dp))
        Text(title, style = MaterialTheme.typography.headlineSmall, color = c.onSurface, textAlign = TextAlign.Center, modifier = Modifier.semantics { heading() })
        Spacer(Modifier.height(8.dp))
        Text(message, style = MaterialTheme.typography.bodyMedium, color = c.onSurfaceVariant, textAlign = TextAlign.Center)
    }
}

/**
 * As caixas do código num campo só: teclado numérico, colar o código inteiro preenche todas e o Android oferece o
 * código do SMS ([ContentType.SmsOtpCode]). A caixa da vez ganha o contorno de 2 no primary; com erro, todas no erro.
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
    val c = Ods.colors
    val label = "Código de $length dígitos"
    Column(modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp)) {
        BasicTextField(
            value = TextFieldValue(value, TextRange(value.length)),
            onValueChange = { typed -> OneTimeCode.typed(typed.text, value, length).let { if (it != value) onValueChange(it) } },
            modifier = Modifier
                .fillMaxWidth()
                .onFocusChanged { focused = it.isFocused }
                .tagged(testTag)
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
                    Box(Modifier.matchParentSize().alpha(0f)) { inner() }
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp, Alignment.CenterHorizontally)) {
                        repeat(length) { index ->
                            val digit = value.getOrNull(index)
                            val current = focused && (index == value.length || (value.length == length && index == length - 1))
                            val stroke = when {
                                error != null -> c.danger
                                current -> c.accent
                                else -> c.outline
                            }
                            Box(
                                Modifier
                                    .weight(1f)
                                    .widthIn(max = 48.dp)
                                    .height(56.dp)
                                    .clip(MaterialTheme.shapes.small)
                                    .background(c.card)
                                    .border(if (current || error != null) 2.dp else 1.dp, stroke, MaterialTheme.shapes.small),
                                contentAlignment = Alignment.Center,
                            ) {
                                Text(digit?.toString().orEmpty(), style = MaterialTheme.typography.headlineSmall.tabular(), color = c.onSurface)
                            }
                        }
                    }
                }
            },
        )
        val supporting = error ?: help
        if (supporting != null) {
            Text(supporting, style = MaterialTheme.typography.bodySmall, color = if (error != null) c.danger else c.onSurfaceVariant, textAlign = TextAlign.Center)
        }
    }
}

/** "Reenviar código" de texto, desligado com a contagem durante a espera do servidor; [round] reinicia a contagem. */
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
            color = if (remaining > 0 || busy) Ods.colors.onSurfaceVariant else Ods.colors.accent,
        )
    }
}

/** Uma alternativa da verificação (app autenticador, WhatsApp, código de recuperação, outro e-mail). */
data class OtherWay(val icon: String, val title: String, val supporting: String? = null, val tag: String? = null, val enabled: Boolean = true, val onClick: () -> Unit)

/** "Tentar de outra forma" (.ods-auth-options): ícone, título, detalhe e o chevron. */
@Composable
fun OtherWays(ways: List<OtherWay>, modifier: Modifier = Modifier, title: String = "Tentar de outra forma") {
    if (ways.isEmpty()) return
    val c = Ods.colors
    Column(modifier.fillMaxWidth()) {
        Text(title, style = MaterialTheme.typography.titleSmall, color = c.onSurfaceVariant, modifier = Modifier.padding(start = 16.dp, bottom = 4.dp).semantics { heading() })
        ways.forEachIndexed { index, way ->
            if (index > 0) ListDivider(inset = 56.dp)
            ListRow(
                way.title, supporting = way.supporting, icon = way.icon, onClick = way.onClick.takeIf { way.enabled }, testTag = way.tag,
                titleColor = if (way.enabled) c.onSurface else c.onSurfaceVariant,
                trailing = { Icon("ChevronRight", size = 20.dp, tint = c.onSurfaceVariant) },
            )
        }
    }
}

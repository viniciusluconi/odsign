package br.com.odsign.app.features.auth

import androidx.activity.compose.BackHandler
import androidx.compose.animation.AnimatedContent
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.HorizontalDivider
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
import androidx.compose.ui.autofill.ContentType
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.contentType
import androidx.compose.ui.semantics.error
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.LinkAnnotation
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextLinkStyles
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.text.withLink
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import br.com.odsign.app.GoogleSignIn
import br.com.odsign.app.R
import br.com.odsign.app.design.InlineTopBar
import br.com.odsign.app.design.ModalTopBar
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.PrimaryButton
import br.com.odsign.app.design.SecondaryButton
import br.com.odsign.app.design.Spinner
import br.com.odsign.app.design.TextButton
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.design.medium
import br.com.odsign.app.design.semibold
import br.com.odsign.app.design.tabular
import br.com.odsign.app.design.testTagged
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.Tone
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/**
 * Entrada no app sem navegador (docs/modulos/app-login.md): login com e-mail e senha ou Google, senha nova por código
 * e o cadastro em três etapas. Nada de plano, preço ou teste grátis (regras das lojas).
 */
@Composable
fun AuthFlow(auth: AuthModel, google: GoogleSignIn) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    val open: (String) -> Unit = { WebPages.open(context, it) }

    LaunchedEffect(auth) { auth.loadOptions() }
    BackHandler(enabled = auth.step != AuthStep.LOGIN || auth.confirm != null) {
        if (auth.confirm != null) auth.dismissConfirm() else auth.back()
    }

    AnimatedContent(auth.step, transitionSpec = { fadeIn() togetherWith fadeOut() }, label = "entrada") { step ->
        when (step) {
            AuthStep.LOGIN -> LoginPage(
                auth,
                onSubmit = { scope.launch { auth.signIn() } },
                onGoogle = { scope.launch { auth.continueWithGoogle(google) } },
                onHelp = { open(HELP_URL) },
            )
            AuthStep.FORGOT_EMAIL -> ForgotEmailPage(auth) { scope.launch { auth.sendResetCode() } }
            AuthStep.FORGOT_RESET -> ForgotResetPage(
                auth,
                onSubmit = { scope.launch { auth.resetPassword() } },
                onResend = { scope.launch { auth.sendResetCode(resend = true) } },
            )
            AuthStep.SIGNUP_EMAIL -> SignupEmailPage(auth, open) { scope.launch { auth.submitSignupEmail() } }
            AuthStep.SIGNUP_DETAILS -> SignupDetailsPage(auth) { scope.launch { auth.submitDetails() } }
            AuthStep.SIGNUP_CODE -> SignupCodePage(
                auth,
                onSubmit = { scope.launch { auth.verifySignup() } },
                onResend = { scope.launch { auth.resendSignupCode() } },
            )
        }
    }

    AnimatedVisibility(auth.confirm != null, enter = slideInVertically { it } + fadeIn(), exit = slideOutVertically { it } + fadeOut()) {
        ConfirmGooglePage(auth) { scope.launch { auth.confirmGoogle() } }
    }
}

// Login

@Composable
private fun LoginPage(auth: AuthModel, onSubmit: () -> Unit, onGoogle: () -> Unit, onHelp: () -> Unit) {
    val busy = auth.busy != null
    Box(Modifier.fillMaxSize().background(Color.White), contentAlignment = Alignment.TopCenter) {
        Column(
            Modifier.widthIn(max = 520.dp).fillMaxSize().statusBarsPadding().navigationBarsPadding().imePadding()
                .verticalScroll(rememberScrollState()).padding(horizontal = 24.dp).padding(bottom = 16.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Spacer(Modifier.height(40.dp))
            Image(painterResource(R.drawable.brand_logo_horizontal), contentDescription = "ODSign", modifier = Modifier.height(40.dp))
            Spacer(Modifier.height(28.dp))
            Text(
                "Seus documentos assinados, onde você estiver", style = Type.title2, color = Theme.ink900, textAlign = TextAlign.Center,
                modifier = Modifier.semantics { heading() },
            )
            Text(
                "Entre com o e-mail e a senha da sua conta.", style = Type.subheadline, color = Theme.ink700, textAlign = TextAlign.Center,
                modifier = Modifier.padding(top = 8.dp),
            )
            Spacer(Modifier.height(28.dp))
            auth.error?.let { NoticeBanner(it, modifier = Modifier.padding(bottom = 16.dp)) }
            Column(verticalArrangement = Arrangement.spacedBy(16.dp)) {
                EmailField(auth, testTag = "login-email")
                AuthField(
                    "Senha", auth.password, { auth.password = it; auth.edited("password") },
                    error = auth.fieldError("password"), password = true, imeAction = ImeAction.Done, onDone = onSubmit,
                    autofill = ContentType.Password, testTag = "login-password",
                )
            }
            if (auth.passwordResetAvailable) {
                Box(Modifier.fillMaxWidth().padding(top = 4.dp), contentAlignment = Alignment.CenterEnd) {
                    TextButton("Esqueci minha senha", auth::startPasswordReset, modifier = Modifier.testTagged("forgot-password"))
                }
            } else {
                Spacer(Modifier.height(16.dp))
            }
            PrimaryButton("Entrar", onSubmit, Modifier.padding(top = 8.dp), enabled = !busy || auth.busy == AuthBusy.SUBMIT, loading = auth.busy == AuthBusy.SUBMIT, testTag = "login-button")
            if (auth.googleAvailable) {
                OrDivider()
                SecondaryButton(
                    "Continuar com o Google", onGoogle, enabled = !busy || auth.busy == AuthBusy.GOOGLE, loading = auth.busy == AuthBusy.GOOGLE,
                    testTag = "login-google",
                    leading = { Image(painterResource(R.drawable.brand_google), contentDescription = null, modifier = Modifier.size(20.dp)) },
                )
            }
            if (auth.signupAvailable) {
                Row(Modifier.padding(top = 20.dp), verticalAlignment = Alignment.CenterVertically) {
                    Text("Ainda não tem uma conta?", style = Type.subheadline, color = Theme.ink700)
                    TextButton("Criar conta", auth::startSignup, modifier = Modifier.testTagged("login-signup"))
                }
            }
            Spacer(Modifier.weight(1f).height(24.dp))
            TextButton("Precisa de ajuda para entrar?", onHelp, modifier = Modifier.padding(top = 8.dp))
        }
    }
}

@Composable
private fun OrDivider() {
    Row(Modifier.fillMaxWidth().padding(vertical = 20.dp), verticalAlignment = Alignment.CenterVertically) {
        HorizontalDivider(Modifier.weight(1f), thickness = 1.dp, color = Theme.linha)
        Text("ou", style = Type.footnote.medium(), color = Theme.ink500, modifier = Modifier.padding(horizontal = 12.dp))
        HorizontalDivider(Modifier.weight(1f), thickness = 1.dp, color = Theme.linha)
    }
}

// Senha nova

@Composable
private fun ForgotEmailPage(auth: AuthModel, onSubmit: () -> Unit) {
    AuthPage("Esqueci minha senha", auth::back) {
        PageTitle("Crie uma senha nova", "Informe o e-mail da sua conta. Enviaremos um código de 6 dígitos para criar uma senha nova.")
        auth.error?.let { NoticeBanner(it) }
        EmailField(auth, imeAction = ImeAction.Done, onDone = onSubmit, testTag = "forgot-email")
        PrimaryButton("Enviar código", onSubmit, loading = auth.busy == AuthBusy.SUBMIT, testTag = "forgot-send")
    }
}

@Composable
private fun ForgotResetPage(auth: AuthModel, onSubmit: () -> Unit, onResend: () -> Unit) {
    AuthPage("Esqueci minha senha", auth::back) {
        PageTitle(
            "Digite o código",
            "Se houver uma conta com ${auth.email.trim()}, enviamos para ele um código de 6 dígitos. Digite o código e crie uma senha nova.",
        )
        auth.error?.let { NoticeBanner(it) }
        CodeField(auth, testTag = "reset-code")
        AuthField(
            "Nova senha", auth.password, { auth.password = it; auth.edited("password") },
            error = auth.fieldError("password"), help = "Mínimo de ${auth.passwordMin} caracteres.", password = true,
            imeAction = ImeAction.Done, onDone = onSubmit, autofill = ContentType.NewPassword, testTag = "reset-password",
        )
        PrimaryButton("Salvar e entrar", onSubmit, loading = auth.busy == AuthBusy.SUBMIT, testTag = "reset-submit")
        ResendCode(auth, onResend)
    }
}

// Cadastro

@Composable
private fun SignupEmailPage(auth: AuthModel, open: (String) -> Unit, onSubmit: () -> Unit) {
    AuthPage("Criar conta", auth::back) {
        StepIndicator(1)
        PageTitle("Crie a sua conta", "Comece pelo e-mail que você vai usar para entrar no ODSign.")
        auth.error?.let { NoticeBanner(it) }
        auth.existing?.let {
            NoticeBanner(it, tone = Tone.INFO, actionTitle = "Entrar") { auth.backToLogin(auth.email.trim()) }
        }
        if (auth.identity != null) {
            AuthField(
                "E-mail", auth.email, {}, readOnly = true,
                help = "Confirmado pelo Google. Você vai entrar com a sua conta Google.", testTag = "signup-email",
            )
        } else {
            EmailField(auth, imeAction = ImeAction.Done, onDone = onSubmit, testTag = "signup-email")
        }
        Row(
            Modifier.fillMaxWidth().clip(RoundedCornerShape(4.dp))
                .toggleable(value = auth.marketing, role = Role.Checkbox) { auth.marketing = it }
                .padding(vertical = 4.dp)
                .testTagged("signup-marketing"),
            verticalAlignment = Alignment.Top,
        ) {
            Checkbox(
                checked = auth.marketing, onCheckedChange = null,
                colors = CheckboxDefaults.colors(checkedColor = Theme.accent, uncheckedColor = Theme.ink500, checkmarkColor = Color.White),
            )
            Spacer(Modifier.width(10.dp))
            Text(MARKETING_TEXT, style = Type.subheadline, color = Theme.ink900, modifier = Modifier.weight(1f).padding(top = 2.dp))
        }
        TermsLine(auth, open)
        PrimaryButton("Continuar", onSubmit, loading = auth.busy == AuthBusy.SUBMIT, testTag = "signup-continue")
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.Center, verticalAlignment = Alignment.CenterVertically) {
            Text("Já tem uma conta?", style = Type.subheadline, color = Theme.ink700)
            TextButton("Entrar", { auth.backToLogin() })
        }
    }
}

@Composable
private fun SignupDetailsPage(auth: AuthModel, onSubmit: () -> Unit) {
    AuthPage("Criar conta", auth::back) {
        StepIndicator(2)
        PageTitle("Seus dados", "Conte um pouco sobre você.")
        auth.error?.let { NoticeBanner(it) }
        AuthField(
            "Nome", auth.firstName, { auth.firstName = it; auth.edited("first_name") }, error = auth.fieldError("first_name"),
            capitalization = KeyboardCapitalization.Words, autofill = ContentType.PersonFirstName, testTag = "signup-first-name",
        )
        AuthField(
            "Sobrenome", auth.lastName, { auth.lastName = it; auth.edited("last_name") }, error = auth.fieldError("last_name"),
            capitalization = KeyboardCapitalization.Words, autofill = ContentType.PersonLastName, testTag = "signup-last-name",
        )
        AuthField(
            "Celular", auth.phone, { auth.phone = PhoneNumber.typing(it); auth.edited("phone") }, error = auth.fieldError("phone"),
            help = "Com DDD. Enviaremos um código por SMS para confirmar.", keyboardType = KeyboardType.Phone,
            autofill = ContentType.PhoneNumber, testTag = "signup-phone",
        )
        AuthField(
            "Empresa (opcional)", auth.company, { auth.company = it; auth.edited("company") }, error = auth.fieldError("company"),
            help = "Vira o nome da conta. Em branco, usamos o seu nome.", capitalization = KeyboardCapitalization.Words,
            imeAction = if (auth.withoutPassword) ImeAction.Done else ImeAction.Next, onDone = onSubmit, testTag = "signup-company",
        )
        if (!auth.withoutPassword) {
            AuthField(
                "Crie uma senha", auth.password, { auth.password = it; auth.edited("password") }, error = auth.fieldError("password"),
                help = "Mínimo de ${auth.passwordMin} caracteres.", password = true, imeAction = ImeAction.Done, onDone = onSubmit,
                autofill = ContentType.NewPassword, testTag = "signup-password",
            )
        }
        PrimaryButton("Próximo", onSubmit, loading = auth.busy == AuthBusy.SUBMIT, testTag = "signup-next")
        AccountEmail(auth)
    }
}

@Composable
private fun SignupCodePage(auth: AuthModel, onSubmit: () -> Unit, onResend: () -> Unit) {
    AuthPage("Criar conta", auth::back) {
        StepIndicator(3)
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text("Confirme seu celular", style = Type.title2, color = Theme.ink900, modifier = Modifier.semantics { heading() })
            Text(
                buildAnnotatedString {
                    append("Enviamos um código de 6 dígitos por SMS para ")
                    withStyle(SpanStyle(fontWeight = FontWeight.SemiBold, color = Theme.ink900)) { append(auth.masked ?: "o seu celular") }
                    append(". Digite-o para liberar o acesso.")
                },
                style = Type.subheadline, color = Theme.ink700,
            )
        }
        auth.error?.let { NoticeBanner(it) }
        CodeField(auth, help = "O código vale por ${auth.ttl} minutos.", onDone = onSubmit, testTag = "signup-code")
        PrimaryButton("Confirmar e entrar", onSubmit, loading = auth.busy == AuthBusy.SUBMIT, testTag = "signup-verify")
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            ResendCode(auth, onResend)
            TextButton("Alterar celular", auth::changePhone, modifier = Modifier.testTagged("signup-change-phone"))
        }
        AccountEmail(auth)
    }
}

/** O e-mail da conta no pé das etapas 2 e 3, como no site. */
@Composable
private fun AccountEmail(auth: AuthModel) {
    Column(Modifier.fillMaxWidth().padding(top = 8.dp)) {
        HorizontalDivider(thickness = 1.dp, color = Theme.linha)
        Text(
            buildAnnotatedString {
                append("E-mail da conta: ")
                withStyle(SpanStyle(fontWeight = FontWeight.Medium, color = Theme.ink900)) { append(auth.email) }
                if (auth.identity != null || auth.withoutPassword) append(" (entra com o Google)")
            },
            style = Type.footnote, color = Theme.ink700, modifier = Modifier.padding(top = 12.dp),
        )
    }
}

@Composable
private fun TermsLine(auth: AuthModel, open: (String) -> Unit) {
    val link = TextLinkStyles(SpanStyle(color = Theme.accent, textDecoration = TextDecoration.Underline))
    Text(
        buildAnnotatedString {
            append("Ao criar a conta, você concorda com os ")
            withLink(LinkAnnotation.Clickable("termos", link) { open(auth.termsUrl) }) { append("Termos de uso") }
            append(" e a ")
            withLink(LinkAnnotation.Clickable("privacidade", link) { open(auth.privacyUrl) }) { append("Política de privacidade") }
            append(".")
        },
        style = Type.footnote, color = Theme.ink700,
    )
}

@Composable
private fun StepIndicator(step: Int) {
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.semantics(mergeDescendants = true) { }) {
        repeat(3) { index ->
            Box(Modifier.padding(end = 4.dp).width(24.dp).height(4.dp).clip(CircleShape).background(if (index < step) Theme.accent else Theme.linha))
        }
        Text("Etapa $step de 3", style = Type.caption.medium().tabular(), color = Theme.ink700, modifier = Modifier.padding(start = 6.dp))
    }
}

/** Reenviar o código depois da espera do servidor (`resend_in`), com a contagem. */
@Composable
private fun ResendCode(auth: AuthModel, onResend: () -> Unit) {
    var remaining by remember { mutableIntStateOf(auth.resendIn) }
    LaunchedEffect(auth.codeRound) {
        remaining = auth.resendIn
        while (remaining > 0) {
            delay(1_000)
            remaining -= 1
        }
    }
    when {
        auth.busy == AuthBusy.RESEND -> Box(Modifier.heightIn(min = 32.dp).padding(horizontal = 4.dp), contentAlignment = Alignment.CenterStart) { Spinner() }
        remaining > 0 -> Text(
            "Reenviar código em %d:%02d".format(remaining / 60, remaining % 60),
            style = Type.subheadline.medium().tabular(), color = Theme.ink500, modifier = Modifier.padding(horizontal = 4.dp, vertical = 6.dp),
        )
        else -> TextButton("Reenviar código", onResend, enabled = auth.busy == null, modifier = Modifier.testTagged("resend-code"))
    }
}

/** O e-mail do Google já tem conta: a senha dela liga o Google (tela por cima, com o X, como as folhas do iPhone). */
@Composable
private fun ConfirmGooglePage(auth: AuthModel, onConfirm: () -> Unit) {
    val pending = auth.confirm ?: return
    Column(Modifier.fillMaxSize().background(Color.White).consumeTouches()) {
        ModalTopBar("Continuar com o Google", onClose = { if (auth.busy == null) auth.dismissConfirm() }, closeLabel = "Cancelar")
        Box(Modifier.fillMaxWidth().weight(1f), contentAlignment = Alignment.TopCenter) {
            Column(
                Modifier.widthIn(max = 520.dp).fillMaxSize().navigationBarsPadding().imePadding()
                    .verticalScroll(rememberScrollState()).padding(horizontal = 24.dp, vertical = 24.dp),
                verticalArrangement = Arrangement.spacedBy(20.dp),
            ) {
                PageTitle("Ligar a sua conta Google", pending.message)
                AuthField(
                    "Senha do ODSign", auth.confirmPassword, { auth.confirmPassword = it }, error = auth.confirmError, password = true,
                    imeAction = ImeAction.Done, onDone = onConfirm, autofill = ContentType.Password, testTag = "confirm-password",
                )
                PrimaryButton("Entrar", onConfirm, loading = auth.busy == AuthBusy.CONFIRM, testTag = "confirm-google")
                Text(
                    "Depois disso, você também entra com o Google nesta conta.",
                    style = Type.footnote, color = Theme.ink700,
                )
            }
        }
    }
}

// Estrutura e campos

/** Etapas depois do login: barra com voltar, conteúdo com rolagem que sobe com o teclado. */
@Composable
private fun AuthPage(title: String, onBack: () -> Unit, content: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxSize().background(Color.White)) {
        InlineTopBar(title, onBack = { onBack() }, background = Color.White)
        Box(Modifier.fillMaxWidth().weight(1f), contentAlignment = Alignment.TopCenter) {
            Column(
                Modifier.widthIn(max = 520.dp).fillMaxSize().navigationBarsPadding().imePadding()
                    .verticalScroll(rememberScrollState()).padding(horizontal = 24.dp, vertical = 24.dp),
                verticalArrangement = Arrangement.spacedBy(20.dp),
                content = content,
            )
        }
    }
}

@Composable
private fun PageTitle(title: String, subtitle: String) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Text(title, style = Type.title2, color = Theme.ink900, modifier = Modifier.semantics { heading() })
        Text(subtitle, style = Type.subheadline, color = Theme.ink700)
    }
}

@Composable
private fun EmailField(auth: AuthModel, imeAction: ImeAction = ImeAction.Next, onDone: (() -> Unit)? = null, testTag: String) {
    AuthField(
        "E-mail", auth.email, { auth.email = it.trim(); auth.edited("email") }, error = auth.fieldError("email"),
        keyboardType = KeyboardType.Email, imeAction = imeAction, onDone = onDone,
        autofill = ContentType.EmailAddress, testTag = testTag,
    )
}

@Composable
private fun CodeField(auth: AuthModel, help: String? = null, onDone: (() -> Unit)? = null, testTag: String) {
    AuthField(
        "Código", auth.code, { auth.code = it.filter(Char::isDigit).take(6); auth.edited("code") }, error = auth.fieldError("code"),
        help = help, keyboardType = KeyboardType.NumberPassword, imeAction = if (onDone != null) ImeAction.Done else ImeAction.Next,
        onDone = onDone, autofill = ContentType.SmsOtpCode, testTag = testTag,
        style = Type.title3.tabular().copy(letterSpacing = 4.sp),
    )
}

/** Campo com rótulo em cima, borda que destaca no foco e o erro (ou a ajuda) embaixo, como os campos do app web. */
@Composable
private fun AuthField(
    label: String,
    value: String,
    onValueChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    error: String? = null,
    help: String? = null,
    keyboardType: KeyboardType = KeyboardType.Text,
    capitalization: KeyboardCapitalization = KeyboardCapitalization.None,
    password: Boolean = false,
    readOnly: Boolean = false,
    imeAction: ImeAction = ImeAction.Next,
    onDone: (() -> Unit)? = null,
    autofill: ContentType? = null,
    style: TextStyle = Type.body,
    testTag: String? = null,
) {
    var focused by remember { mutableStateOf(false) }
    var visible by remember { mutableStateOf(false) }
    val shape = RoundedCornerShape(Theme.radiusControl)
    val borderColor = when {
        error != null -> Theme.danger600
        focused && !readOnly -> Theme.accent
        else -> Theme.linha
    }
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Text(label, style = Type.footnote.medium(), color = Theme.ink900)
        BasicTextField(
            value = value,
            onValueChange = onValueChange,
            modifier = Modifier
                .fillMaxWidth()
                .onFocusChanged { focused = it.isFocused }
                .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier)
                .semantics {
                    contentDescription = label
                    if (autofill != null) contentType = autofill
                    if (error != null) this.error(error)
                },
            readOnly = readOnly,
            textStyle = style.copy(color = if (readOnly) Theme.ink700 else Theme.ink900),
            singleLine = true,
            cursorBrush = SolidColor(Theme.accent),
            visualTransformation = if (password && !visible) PasswordVisualTransformation() else VisualTransformation.None,
            keyboardOptions = KeyboardOptions(
                capitalization = capitalization,
                autoCorrectEnabled = false,
                keyboardType = if (password) KeyboardType.Password else keyboardType,
                imeAction = imeAction,
            ),
            keyboardActions = KeyboardActions(onDone = { onDone?.invoke() }),
            decorationBox = { inner ->
                Row(
                    Modifier
                        .fillMaxWidth()
                        .heightIn(min = 50.dp)
                        .clip(shape)
                        .background(if (readOnly) Theme.rascunho else Color.White)
                        .border(if (focused && !readOnly) 1.5.dp else 1.dp, borderColor, shape)
                        .padding(start = 14.dp, end = if (password) 4.dp else 14.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Box(Modifier.weight(1f).padding(vertical = 13.dp)) { inner() }
                    if (password) {
                        TextButton(
                            if (visible) "Ocultar" else "Mostrar", { visible = !visible },
                            style = Type.footnote.semibold(), modifier = Modifier.padding(horizontal = 6.dp),
                        )
                    }
                }
            },
        )
        when {
            error != null -> Text(error, style = Type.footnote, color = Theme.danger600)
            help != null -> Text(help, style = Type.footnote, color = Theme.ink700)
        }
    }
}

/** O mesmo texto gravado como prova do aceite no servidor (MarketingConsent::emailText). */
const val MARKETING_TEXT = "Quero receber dicas, novidades e ofertas do ODSign por e-mail. Posso cancelar quando quiser."

private const val HELP_URL = "https://odsign.com.br/ajuda"

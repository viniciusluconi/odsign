package br.com.odsign.app.features.auth

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import androidx.activity.compose.BackHandler
import androidx.compose.animation.AnimatedContent
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.BasicText
import androidx.compose.foundation.text.TextAutoSize
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.SheetValue
import androidx.compose.material3.Text
import androidx.compose.material3.rememberBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.autofill.ContentType
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.LinkAnnotation
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.TextLinkStyles
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.withLink
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import androidx.core.view.WindowCompat
import br.com.odsign.app.GoogleSignIn
import br.com.odsign.app.R
import br.com.odsign.app.design.ButtonKind
import br.com.odsign.app.design.CheckboxRow
import br.com.odsign.app.design.CodeBoxes
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.ListDivider
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.OdsButton
import br.com.odsign.app.design.OdsIconButton
import br.com.odsign.app.design.OdsTextField
import br.com.odsign.app.design.OdsTopBar
import br.com.odsign.app.design.OtherWay
import br.com.odsign.app.design.OtherWays
import br.com.odsign.app.design.ResendCodeButton
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.VerificationHeader
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.design.contentWidth
import br.com.odsign.app.design.tabular
import br.com.odsign.app.design.testTagged
import br.com.odsign.core.auth.TwoFactorFlow
import br.com.odsign.core.auth.TwoFactorMode
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.Tone
import kotlinx.coroutines.launch

/**
 * Entrada no app sem navegador (docs/modulos/app-login.md): boas-vindas com a arte da marca, a folha "Primeiros passos"
 * ou "Entrar" (Google e e-mail), o login com e-mail e senha, a senha nova por código e o cadastro em três etapas. Nada
 * de plano, preço ou teste grátis (regras das lojas). Desenho do M3 nas telas de entrada das contas do Google: símbolo,
 * título 24/32, campos contornados e o botão preenchido; as de código seguem as telas de verificação do Google.
 */
@Composable
fun AuthFlow(auth: AuthModel, google: GoogleSignIn) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    val open: (String) -> Unit = { WebPages.open(context, it) }

    LaunchedEffect(auth) { auth.loadOptions() }
    BackHandler(enabled = auth.step != AuthStep.WELCOME || auth.confirm != null) {
        if (auth.confirm != null) auth.dismissConfirm() else auth.back()
    }

    AnimatedContent(auth.step, transitionSpec = { fadeIn() togetherWith fadeOut() }, label = "entrada") { step ->
        when (step) {
            AuthStep.WELCOME -> WelcomePage(auth)
            AuthStep.LOGIN -> LoginPage(auth) { scope.launch { auth.signIn() } }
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
            AuthStep.TWO_FACTOR -> TwoFactorPage(
                auth,
                onSubmit = { scope.launch { auth.verifyTwoFactor() } },
                onResend = { scope.launch { auth.resendTwoFactorSms() } },
                onChoose = { mode -> scope.launch { auth.chooseTwoFactor(mode) } },
            )
        }
    }

    auth.sheet?.let { kind ->
        EntrySheet(kind, auth, open, onGoogle = { scope.launch { auth.continueWithGoogle(google) } })
    }

    AnimatedVisibility(auth.confirm != null, enter = slideInVertically { it } + fadeIn(), exit = slideOutVertically { it } + fadeOut()) {
        ConfirmGooglePage(auth) { scope.launch { auth.confirmGoogle() } }
    }
}

// Boas-vindas

/** Fundo do topo do site: nanquim com o brilho de ultramar no alto, à direita, e o de luz embaixo, à esquerda. */
private fun Modifier.heroBackground(): Modifier = drawBehind {
    drawRect(Theme.nanquim)
    drawRect(
        Brush.radialGradient(
            0f to Theme.ultramar.copy(alpha = 0.7f), 0.7f to Color.Transparent,
            center = Offset(size.width, size.height * -0.04f), radius = 520.dp.toPx(),
        ),
    )
    drawRect(
        Brush.radialGradient(
            0f to Theme.luz.copy(alpha = 0.35f), 0.7f to Color.Transparent,
            center = Offset(size.width * -0.12f, size.height * 1.04f), radius = 460.dp.toPx(),
        ),
    )
}

@Composable
private fun WelcomePage(auth: AuthModel) {
    LightSystemBarIcons()
    Box(Modifier.fillMaxSize().heroBackground(), contentAlignment = Alignment.TopCenter) {
        Column(
            Modifier.contentWidth().fillMaxSize().statusBarsPadding().navigationBarsPadding(),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Spacer(Modifier.height(24.dp))
            Image(painterResource(R.drawable.brand_logo_negativo), contentDescription = "ODSign", modifier = Modifier.height(30.dp))
            Spacer(Modifier.height(28.dp))
            BasicText(
                buildAnnotatedString {
                    append("Do combinado\n")
                    withStyle(SpanStyle(color = Theme.luz)) { append("ao assinado.") }
                },
                style = MaterialTheme.typography.displayMedium.copy(
                    fontWeight = FontWeight.W500, lineHeight = 1.08.em, letterSpacing = (-0.02).em,
                    color = Color.White, textAlign = TextAlign.Center,
                ),
                maxLines = 2,
                autoSize = TextAutoSize.StepBased(minFontSize = 28.sp, maxFontSize = 44.sp, stepSize = 1.sp),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 24.dp).semantics { heading() },
            )
            Image(
                painterResource(R.drawable.welcome_art), contentDescription = null, contentScale = ContentScale.Fit,
                modifier = Modifier.weight(1f).fillMaxWidth().padding(vertical = 8.dp),
            )
            Column(Modifier.fillMaxWidth().padding(horizontal = 24.dp).padding(bottom = 24.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                auth.error?.let { NoticeBanner(it) }
                Button(
                    { auth.openSheet(AuthSheet.START) },
                    Modifier.fillMaxWidth().testTagged("welcome-start"),
                    colors = ButtonDefaults.buttonColors(containerColor = Color.White, contentColor = Theme.nanquim),
                ) { Text("Primeiros passos") }
                OutlinedButton(
                    { auth.openSheet(AuthSheet.SIGN_IN) },
                    Modifier.fillMaxWidth().testTagged("welcome-sign-in"),
                    border = BorderStroke(1.dp, Color.White.copy(alpha = 0.38f)),
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = Color.White),
                ) { Text("Já tenho uma conta") }
            }
        }
    }
}

/** Ícones claros na barra de status e na de navegação enquanto o fundo escuro das boas-vindas está na tela. */
@Composable
private fun LightSystemBarIcons() {
    val view = LocalView.current
    DisposableEffect(view) {
        val window = view.context.findActivity()?.window
        if (window == null || view.isInEditMode) return@DisposableEffect onDispose { }
        val controller = WindowCompat.getInsetsController(window, view)
        val status = controller.isAppearanceLightStatusBars
        val navigation = controller.isAppearanceLightNavigationBars
        controller.isAppearanceLightStatusBars = false
        controller.isAppearanceLightNavigationBars = false
        onDispose {
            controller.isAppearanceLightStatusBars = status
            controller.isAppearanceLightNavigationBars = navigation
        }
    }
}

private tailrec fun Context.findActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.findActivity()
    else -> null
}

/** Folha inferior do M3 das boas-vindas: Google, e-mail, o aceite das novidades e os termos, com o Cancelar. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun EntrySheet(kind: AuthSheet, auth: AuthModel, open: (String) -> Unit, onGoogle: () -> Unit) {
    // Só fechada ou aberta por inteiro (sem a meia altura).
    val state = rememberBottomSheetState(SheetValue.Hidden, setOf(SheetValue.Hidden, SheetValue.Expanded))
    val scope = rememberCoroutineScope()
    val close: (() -> Unit) -> Unit = { then -> scope.launch { state.hide() }.invokeOnCompletion { then() } }
    val signup = kind == AuthSheet.START && auth.signupAvailable

    ModalBottomSheet(
        onDismissRequest = auth::dismissSheet,
        sheetState = state,
        containerColor = MaterialTheme.colorScheme.surfaceContainerLow,
    ) {
        Column(
            Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(horizontal = 24.dp).padding(bottom = 8.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Text(
                if (kind == AuthSheet.START) "Primeiros passos" else "Entrar", style = MaterialTheme.typography.headlineSmall,
                textAlign = TextAlign.Center, modifier = Modifier.padding(bottom = 8.dp).semantics { heading() },
            )
            auth.error?.let { NoticeBanner(it) }
            if (auth.googleAvailable) {
                OdsButton(
                    "Continuar com Google", onGoogle, Modifier.fillMaxWidth(), kind = ButtonKind.OUTLINED,
                    enabled = auth.busy == null || auth.busy == AuthBusy.GOOGLE, loading = auth.busy == AuthBusy.GOOGLE, testTag = "sheet-google",
                    leading = { Image(painterResource(R.drawable.brand_google), contentDescription = null, modifier = Modifier.size(18.dp)) },
                )
            }
            OdsButton(
                if (signup) "Continuar com um e-mail" else "Usar e-mail e senha",
                { close { if (signup) auth.startSignup() else auth.backToLogin() } },
                Modifier.fillMaxWidth(), kind = ButtonKind.OUTLINED, enabled = auth.busy == null,
                icon = if (signup) "Mail" else "CircleUser", testTag = "sheet-email",
            )
            if (auth.signupAvailable) {
                CheckboxRow(MARKETING_TEXT, auth.marketing, { auth.marketing = it }, Modifier.testTagged("sheet-marketing"))
            }
            TermsText(auth.termsLink, auth.privacyLink, open)
            OdsButton("Cancelar", { close(auth::dismissSheet) }, kind = ButtonKind.TEXT, testTag = "sheet-cancel")
        }
    }
}

// Login

@Composable
private fun LoginPage(auth: AuthModel, onSubmit: () -> Unit) {
    AuthFrame(
        "Entre na sua conta do ODSign", onClose = auth::backToWelcome,
        footer = if (auth.signupAvailable) {
            { FooterLink("Crie uma conta nova", auth::startSignup, testTag = "login-signup") }
        } else {
            null
        },
    ) {
        auth.error?.let { NoticeBanner(it) }
        EmailField(auth, testTag = "login-email")
        OdsTextField(
            auth.password, { auth.password = it; auth.edited("password") }, "Senha",
            error = auth.fieldError("password"), password = true, imeAction = ImeAction.Done, onDone = onSubmit,
            autofill = ContentType.Password, testTag = "login-password",
        )
        SubmitButton("Entrar", onSubmit, auth, filled = auth.email.isNotBlank() && auth.password.isNotEmpty(), testTag = "login-button")
        if (auth.passwordResetAvailable) {
            OdsButton("Esqueceu a senha?", auth::startPasswordReset, kind = ButtonKind.TEXT, testTag = "forgot-password")
        }
    }
}

// Senha nova

@Composable
private fun ForgotEmailPage(auth: AuthModel, onSubmit: () -> Unit) {
    AuthFrame(
        "Crie uma senha nova", onClose = { auth.back() }, closeIsBack = true,
        subtitle = AnnotatedString("Informe o e-mail da sua conta. Enviaremos um código de 6 dígitos para criar uma senha nova."),
    ) {
        auth.error?.let { NoticeBanner(it) }
        EmailField(auth, imeAction = ImeAction.Done, onDone = onSubmit, testTag = "forgot-email")
        SubmitButton("Enviar código", onSubmit, auth, filled = auth.email.isNotBlank(), testTag = "forgot-send")
    }
}

@Composable
private fun ForgotResetPage(auth: AuthModel, onSubmit: () -> Unit, onResend: () -> Unit) {
    AuthFrame(
        "Digite o código", onClose = { auth.back() }, closeIsBack = true, icon = "Mail",
        subtitle = buildAnnotatedString {
            append("Se houver uma conta com ")
            withStyle(SpanStyle(fontWeight = FontWeight.W500, color = MaterialTheme.colorScheme.onSurface)) { append(auth.email.trim()) }
            append(", enviamos para ele um código de 6 dígitos. Digite o código e crie uma senha nova.")
        },
    ) {
        auth.error?.let { NoticeBanner(it) }
        CodeBoxes(auth.code, { auth.code = it; auth.edited("code") }, error = auth.fieldError("code"), testTag = "reset-code")
        OdsTextField(
            auth.password, { auth.password = it; auth.edited("password") }, "Nova senha",
            error = auth.fieldError("password"), help = "Mínimo de ${auth.passwordMin} caracteres.", password = true,
            imeAction = ImeAction.Done, onDone = onSubmit, autofill = ContentType.NewPassword, testTag = "reset-password",
        )
        SubmitButton("Salvar e entrar", onSubmit, auth, filled = auth.code.length == 6 && auth.password.isNotEmpty(), testTag = "reset-submit")
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            ResendCodeButton(auth.resendIn, auth.codeRound, busy = auth.busy == AuthBusy.RESEND, onResend = onResend, enabled = auth.busy == null)
        }
    }
}

// Cadastro

@Composable
private fun SignupEmailPage(auth: AuthModel, open: (String) -> Unit, onSubmit: () -> Unit) {
    val google = auth.identity != null
    AuthFrame(
        "Olá! Boas-vindas ao ODSign", onClose = auth::backToWelcome,
        subtitle = AnnotatedString(if (google) "Continue com o e-mail da sua conta Google" else "Insira seu e-mail para começar"),
        footer = { FooterLink("Entrar em uma conta existente", { auth.backToLogin() }, testTag = "signup-sign-in") },
    ) {
        auth.error?.let { NoticeBanner(it) }
        auth.existing?.let {
            NoticeBanner("O e-mail ${auth.email.trim()} já tem conta no ODSign.", tone = Tone.INFO, actionTitle = "Entrar com ele") {
                auth.backToLogin(auth.email.trim())
            }
        }
        if (google) {
            OdsTextField(
                auth.email, {}, "E-mail", readOnly = true,
                help = "Confirmado pelo Google. Você vai entrar com a sua conta Google.", testTag = "signup-email",
            )
        } else {
            EmailField(auth, imeAction = ImeAction.Done, onDone = onSubmit, testTag = "signup-email")
        }
        CheckboxRow(MARKETING_TEXT, auth.marketing, { auth.marketing = it }, Modifier.testTagged("signup-marketing"))
        SubmitButton("Continuar", onSubmit, auth, filled = auth.email.isNotBlank(), testTag = "signup-continue")
        TermsText(auth.termsUrl, auth.privacyUrl, open)
    }
}

@Composable
private fun SignupDetailsPage(auth: AuthModel, onSubmit: () -> Unit) {
    AuthFrame(
        "Seus dados", onClose = { auth.back() }, closeIsBack = true, step = 2,
        subtitle = AnnotatedString("Conte um pouco sobre você."), footer = { AccountEmail(auth) },
    ) {
        auth.error?.let { NoticeBanner(it) }
        OdsTextField(
            auth.firstName, { auth.firstName = it; auth.edited("first_name") }, "Nome", error = auth.fieldError("first_name"),
            capitalization = KeyboardCapitalization.Words, autoCorrect = false, imeAction = ImeAction.Next,
            autofill = ContentType.PersonFirstName, testTag = "signup-first-name",
        )
        OdsTextField(
            auth.lastName, { auth.lastName = it; auth.edited("last_name") }, "Sobrenome", error = auth.fieldError("last_name"),
            capitalization = KeyboardCapitalization.Words, autoCorrect = false, imeAction = ImeAction.Next,
            autofill = ContentType.PersonLastName, testTag = "signup-last-name",
        )
        OdsTextField(
            auth.phone, { auth.phone = PhoneNumber.typing(it); auth.edited("phone") }, "Celular", error = auth.fieldError("phone"),
            help = "Com DDD. Enviaremos um código por SMS para confirmar.", keyboardType = KeyboardType.Phone, imeAction = ImeAction.Next,
            autofill = ContentType.PhoneNumber, testTag = "signup-phone",
        )
        OdsTextField(
            auth.company, { auth.company = it; auth.edited("company") }, "Empresa (opcional)", error = auth.fieldError("company"),
            help = "Vira o nome da conta. Em branco, usamos o seu nome.", capitalization = KeyboardCapitalization.Words, autoCorrect = false,
            imeAction = if (auth.withoutPassword) ImeAction.Done else ImeAction.Next, onDone = onSubmit, testTag = "signup-company",
        )
        if (!auth.withoutPassword) {
            OdsTextField(
                auth.password, { auth.password = it; auth.edited("password") }, "Crie uma senha", error = auth.fieldError("password"),
                help = "Mínimo de ${auth.passwordMin} caracteres.", password = true, imeAction = ImeAction.Done, onDone = onSubmit,
                autofill = ContentType.NewPassword, testTag = "signup-password",
            )
        }
        val filled = auth.firstName.isNotBlank() && auth.lastName.isNotBlank() && auth.phone.isNotBlank() &&
            (auth.withoutPassword || auth.password.isNotEmpty())
        SubmitButton("Próximo", onSubmit, auth, filled = filled, testTag = "signup-next")
    }
}

/** Etapa 3: a verificação do celular por SMS, no desenho das telas de verificação do Google. */
@Composable
private fun SignupCodePage(auth: AuthModel, onSubmit: () -> Unit, onResend: () -> Unit) {
    AuthFrame(
        "Confirme seu celular", onClose = { auth.back() }, closeIsBack = true, step = 3, icon = "Sms",
        subtitle = buildAnnotatedString {
            append("Enviamos um código de 6 dígitos por SMS para ")
            withStyle(SpanStyle(fontWeight = FontWeight.W500, color = MaterialTheme.colorScheme.onSurface)) { append(auth.masked ?: "o seu celular") }
            append(". Digite-o para liberar o acesso.")
        },
        footer = { AccountEmail(auth) },
    ) {
        auth.error?.let { NoticeBanner(it) }
        CodeBoxes(
            auth.code, { auth.code = it; auth.edited("code") }, error = auth.fieldError("code"),
            help = "O código vale por ${auth.ttl} minutos.", onDone = onSubmit, testTag = "signup-code",
        )
        SubmitButton("Confirmar e entrar", onSubmit, auth, filled = auth.code.length == 6, testTag = "signup-verify")
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            ResendCodeButton(auth.resendIn, auth.codeRound, busy = auth.busy == AuthBusy.RESEND, onResend = onResend, enabled = auth.busy == null)
        }
        OtherWays(
            listOf(OtherWay("Smartphone", "Alterar celular", "Receber o código em outro número", tag = "signup-change-phone", onClick = auth::changePhone)),
        )
    }
}

// Verificação em duas etapas

/**
 * O código da verificação em duas etapas, no desenho da verificação das contas do Google: o ícone da forma (app
 * autenticador, SMS ou recuperação), o título, a frase com o celular mascarado, as seis caixas (ou o campo livre do
 * código de recuperação), Confirmar, Reenviar com a contagem no SMS e "Tentar de outra forma" com as formas aceitas.
 */
@Composable
private fun TwoFactorPage(auth: AuthModel, onSubmit: () -> Unit, onResend: () -> Unit, onChoose: (TwoFactorMode) -> Unit) {
    val flow = auth.twoFactor ?: return
    val mode = auth.twoFactorMode
    val recovery = mode == TwoFactorMode.RECOVERY
    AuthFrame(
        TwoFactorFlow.TITLE, onClose = { auth.back() }, closeIsBack = true, icon = twoFactorIcon(mode),
        subtitle = highlighted(flow.message(mode, auth.twoFactorSent), flow.smsPhone.takeIf { mode == TwoFactorMode.SMS }),
    ) {
        auth.error?.let { NoticeBanner(it) }
        if (recovery) {
            OdsTextField(
                auth.code, auth::updateTwoFactorCode, "Código de recuperação", error = auth.fieldError("code"),
                capitalization = KeyboardCapitalization.None, autoCorrect = false, imeAction = ImeAction.Done, onDone = onSubmit,
                testTag = "two-factor-recovery",
            )
        } else {
            CodeBoxes(auth.code, auth::updateTwoFactorCode, error = auth.fieldError("code"), onDone = onSubmit, testTag = "two-factor-code")
        }
        SubmitButton(
            "Confirmar", onSubmit, auth, filled = if (recovery) auth.code.isNotBlank() else auth.code.length == TwoFactorFlow.CODE_LENGTH,
            testTag = "two-factor-verify",
        )
        if (mode == TwoFactorMode.SMS) {
            Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
                ResendCodeButton(auth.resendIn, auth.codeRound, busy = auth.busy == AuthBusy.RESEND, onResend = onResend, enabled = auth.busy == null)
            }
        }
        OtherWays(
            flow.otherWays(mode).map { other ->
                OtherWay(twoFactorIcon(other), flow.wayTitle(other), flow.waySupporting(other), tag = "two-factor-way-${other.name.lowercase()}") { onChoose(other) }
            },
            Modifier.padding(top = 8.dp),
        )
    }
}

private fun twoFactorIcon(mode: TwoFactorMode): String = when (mode) {
    TwoFactorMode.AUTHENTICATOR -> "ShieldLock"
    TwoFactorMode.SMS -> "Sms"
    TwoFactorMode.RECOVERY -> "Password"
}

/** A frase com o trecho (o celular mascarado) em 500 e na cor do texto. */
@Composable
private fun highlighted(text: String, part: String?): AnnotatedString = buildAnnotatedString {
    val at = if (part.isNullOrEmpty()) -1 else text.indexOf(part)
    if (part == null || at < 0) {
        append(text)
    } else {
        append(text.substring(0, at))
        withStyle(SpanStyle(fontWeight = FontWeight.W500, color = MaterialTheme.colorScheme.onSurface)) { append(part) }
        append(text.substring(at + part.length))
    }
}

/** O e-mail da conta no pé das etapas 2 e 3, como no site. */
@Composable
private fun AccountEmail(auth: AuthModel) {
    Text(
        buildAnnotatedString {
            append("E-mail da conta: ")
            withStyle(SpanStyle(fontWeight = FontWeight.W500, color = MaterialTheme.colorScheme.onSurface)) { append(auth.email) }
            if (auth.identity != null || auth.withoutPassword) append(" (entra com o Google)")
        },
        style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
        textAlign = TextAlign.Center, modifier = Modifier.padding(horizontal = 24.dp),
    )
}

/** "Ao continuar, você concorda…": os nomes no primary abrem a página (some sem os dois links). */
@Composable
private fun TermsText(termsUrl: String?, privacyUrl: String?, open: (String) -> Unit) {
    if (termsUrl == null && privacyUrl == null) return
    val strong = SpanStyle(fontWeight = FontWeight.W500, color = MaterialTheme.colorScheme.primary)
    fun AnnotatedString.Builder.part(tag: String, label: String, url: String?) {
        if (url == null) {
            withStyle(strong) { append(label) }
        } else {
            withLink(LinkAnnotation.Clickable(tag, TextLinkStyles(strong)) { open(url) }) { append(label) }
        }
    }
    Text(
        buildAnnotatedString {
            append("Ao continuar, você concorda com os ")
            part("termos", "Termos de uso", termsUrl)
            append(" e reconhece que leu a ")
            part("privacidade", "Política de privacidade", privacyUrl)
            append(".")
        },
        style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
        textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth(),
    )
}

/** Etapa do cadastro: o indicador linear do M3 e "Etapa 2 de 3". */
@Composable
private fun StepIndicator(step: Int) {
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.semantics(mergeDescendants = true) { }) {
        LinearProgressIndicator(progress = { step / 3f }, modifier = Modifier.width(72.dp), strokeCap = StrokeCap.Round)
        Text(
            "Etapa $step de 3", style = MaterialTheme.typography.labelMedium.tabular(), color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.padding(start = 8.dp),
        )
    }
}

/** O e-mail do Google já tem conta: a senha dela liga o Google (tela cheia do M3 por cima, com o X). */
@Composable
private fun ConfirmGooglePage(auth: AuthModel, onConfirm: () -> Unit) {
    val pending = auth.confirm ?: return
    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.surface).consumeTouches()) {
        OdsTopBar("Continuar com o Google", onBack = { if (auth.busy == null) auth.dismissConfirm() }, navigationIcon = "X", navigationLabel = "Cancelar")
        Box(Modifier.fillMaxWidth().weight(1f), contentAlignment = Alignment.TopCenter) {
            Column(
                Modifier.contentWidth().fillMaxSize().navigationBarsPadding().imePadding()
                    .verticalScroll(rememberScrollState()).padding(horizontal = 24.dp, vertical = 16.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(16.dp),
            ) {
                Image(painterResource(R.drawable.brand_google), contentDescription = null, modifier = Modifier.size(40.dp))
                Text(
                    "Ligar a sua conta Google", style = MaterialTheme.typography.headlineSmall, textAlign = TextAlign.Center,
                    modifier = Modifier.semantics { heading() },
                )
                Text(pending.message, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
                OdsTextField(
                    auth.confirmPassword, { auth.confirmPassword = it }, "Senha do ODSign", error = auth.confirmError, password = true,
                    imeAction = ImeAction.Done, onDone = onConfirm, autofill = ContentType.Password, testTag = "confirm-password",
                )
                OdsButton(
                    "Entrar", onConfirm, Modifier.fillMaxWidth(), enabled = auth.confirmPassword.isNotEmpty(),
                    loading = auth.busy == AuthBusy.CONFIRM, testTag = "confirm-google",
                )
                Text(
                    "Depois disso, você também entra com o Google nesta conta.", style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center,
                )
            }
        }
    }
}

// Estrutura e campos

/**
 * Moldura das telas de entrada: o botão de ícone no alto (X para as boas-vindas, seta para a etapa anterior), o
 * símbolo (ou, nas de código, o ícone da verificação), o título 24/32 centrado, o conteúdo com rolagem que sobe com o
 * teclado e o pé com a divisória e o link.
 */
@Composable
private fun AuthFrame(
    title: String,
    onClose: () -> Unit,
    closeIsBack: Boolean = false,
    subtitle: AnnotatedString? = null,
    step: Int? = null,
    icon: String? = null,
    footer: (@Composable () -> Unit)? = null,
    content: @Composable ColumnScope.() -> Unit,
) {
    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.surface).statusBarsPadding().navigationBarsPadding().imePadding()) {
        Box(Modifier.fillMaxWidth().padding(horizontal = 4.dp, vertical = 8.dp)) {
            OdsIconButton(
                if (closeIsBack) "ArrowLeft" else "X", if (closeIsBack) "Voltar" else "Fechar", onClose,
                Modifier.testTagged("auth-close"), tint = MaterialTheme.colorScheme.onSurface,
            )
        }
        Box(Modifier.fillMaxWidth().weight(1f), contentAlignment = Alignment.TopCenter) {
            Column(
                Modifier.contentWidth().fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 24.dp).padding(bottom = 24.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                if (icon != null) {
                    VerificationHeader(icon, title, subtitle ?: AnnotatedString(""))
                    step?.let { Box(Modifier.padding(top = 12.dp)) { StepIndicator(it) } }
                } else {
                    Image(painterResource(R.drawable.brand_symbol), contentDescription = null, modifier = Modifier.size(48.dp))
                    Spacer(Modifier.height(16.dp))
                    Text(
                        title, style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.onSurface,
                        textAlign = TextAlign.Center, modifier = Modifier.semantics { heading() },
                    )
                    step?.let { Box(Modifier.padding(top = 12.dp)) { StepIndicator(it) } }
                    subtitle?.let {
                        Text(
                            it, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant,
                            textAlign = TextAlign.Center, modifier = Modifier.padding(top = 8.dp),
                        )
                    }
                }
                Spacer(Modifier.height(24.dp))
                Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(16.dp), content = content)
            }
        }
        footer?.let {
            ListDivider()
            Box(Modifier.fillMaxWidth().padding(vertical = 8.dp), contentAlignment = Alignment.Center) { it() }
        }
    }
}

@Composable
private fun FooterLink(text: String, onClick: () -> Unit, testTag: String) {
    OdsButton(text, onClick, kind = ButtonKind.TEXT, testTag = testTag)
}

/** Botão principal das telas de entrada: preenchido do M3, desligado até os campos estarem preenchidos. */
@Composable
private fun SubmitButton(text: String, onClick: () -> Unit, auth: AuthModel, filled: Boolean, testTag: String) {
    val loading = auth.busy == AuthBusy.SUBMIT
    OdsButton(
        text, onClick, Modifier.fillMaxWidth().padding(top = 8.dp),
        enabled = filled && (auth.busy == null || loading), loading = loading, testTag = testTag,
    )
}

@Composable
private fun EmailField(auth: AuthModel, imeAction: ImeAction = ImeAction.Next, onDone: (() -> Unit)? = null, testTag: String) {
    OdsTextField(
        auth.email, { auth.email = it.trim(); auth.edited("email") }, "E-mail", error = auth.fieldError("email"),
        keyboardType = KeyboardType.Email, capitalization = KeyboardCapitalization.None, autoCorrect = false,
        imeAction = imeAction, onDone = onDone, autofill = ContentType.EmailAddress, testTag = testTag,
    )
}

/** O mesmo texto gravado como prova do aceite no servidor (MarketingConsent::emailText). */
const val MARKETING_TEXT = "Quero receber dicas, novidades e ofertas do ODSign por e-mail. Posso cancelar quando quiser."

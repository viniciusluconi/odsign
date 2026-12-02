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
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsPressedAsState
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
import androidx.compose.foundation.text.BasicText
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.text.TextAutoSize
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.BottomSheetDefaults
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.Text
import androidx.compose.material3.SheetValue
import androidx.compose.material3.rememberBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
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
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.contentType
import androidx.compose.ui.semantics.error
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.AnnotatedString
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
import androidx.compose.ui.text.style.LineHeightStyle
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.text.withLink
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import androidx.core.view.WindowCompat
import br.com.odsign.app.GoogleSignIn
import br.com.odsign.app.R
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.Inter
import br.com.odsign.app.design.ModalTopBar
import br.com.odsign.app.design.NoticeBanner
import br.com.odsign.app.design.Spinner
import br.com.odsign.app.design.TextButton
import br.com.odsign.app.design.Theme
import br.com.odsign.app.design.Type
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.design.consumeTouches
import br.com.odsign.app.design.medium
import br.com.odsign.app.design.semibold
import br.com.odsign.app.design.tabular
import br.com.odsign.app.design.testTagged
import br.com.odsign.core.domain.PhoneNumber
import br.com.odsign.core.domain.Tone
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/**
 * Entrada no app sem navegador (docs/modulos/app-login.md): boas-vindas com a arte da marca, a folha "Primeiros passos"
 * ou "Entrar" (Google e e-mail), o login com e-mail e senha, a senha nova por código e o cadastro em três etapas. Nada
 * de plano, preço ou teste grátis (regras das lojas).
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
            Modifier.widthIn(max = 520.dp).fillMaxSize().statusBarsPadding().navigationBarsPadding(),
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
                style = headlineStyle,
                maxLines = 2,
                autoSize = TextAutoSize.StepBased(minFontSize = 28.sp, maxFontSize = 44.sp, stepSize = 1.sp),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp).semantics { heading() },
            )
            Image(
                painterResource(R.drawable.welcome_art), contentDescription = null, contentScale = ContentScale.Fit,
                modifier = Modifier.weight(1f).fillMaxWidth().padding(vertical = 8.dp),
            )
            Column(Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 24.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                auth.error?.let { NoticeBanner(it, modifier = Modifier.clip(RoundedCornerShape(Theme.radiusControl))) }
                Pill("Primeiros passos", { auth.openSheet(AuthSheet.START) }, container = Color.White, content = Theme.nanquim, testTag = "welcome-start")
                Pill(
                    "Já tenho uma conta", { auth.openSheet(AuthSheet.SIGN_IN) }, container = Color.Transparent, content = Color.White,
                    border = BorderStroke(1.5.dp, Color.White.copy(alpha = 0.38f)), testTag = "welcome-sign-in",
                )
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

/** Folha das boas-vindas: Google, e-mail, o aceite das novidades e os termos, com o Cancelar. */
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
        shape = RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp),
        containerColor = Color.White,
        contentColor = Theme.ink900,
        dragHandle = { BottomSheetDefaults.DragHandle(color = Theme.ink300) },
    ) {
        Column(
            Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp).padding(bottom = 8.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Text(
                if (kind == AuthSheet.START) "Primeiros passos" else "Entrar", style = sheetTitleStyle, color = Theme.ink900,
                textAlign = TextAlign.Center, modifier = Modifier.padding(bottom = 12.dp).semantics { heading() },
            )
            auth.error?.let { NoticeBanner(it) }
            if (auth.googleAvailable) {
                Pill(
                    "Continuar com Google", onGoogle, container = Color.White, content = Theme.ink900,
                    border = BorderStroke(1.dp, Theme.ink300), enabled = auth.busy == null || auth.busy == AuthBusy.GOOGLE,
                    loading = auth.busy == AuthBusy.GOOGLE, testTag = "sheet-google",
                    leading = { Image(painterResource(R.drawable.brand_google), contentDescription = null, modifier = Modifier.size(20.dp)) },
                )
            }
            Pill(
                if (signup) "Continuar com um e-mail" else "Usar e-mail e senha",
                { close { if (signup) auth.startSignup() else auth.backToLogin() } },
                container = Color.White, content = Theme.ink900, border = BorderStroke(1.dp, Theme.ink300),
                enabled = auth.busy == null, testTag = "sheet-email",
                leading = { Icon(if (signup) "Mail" else "CircleUser", size = 20.dp, tint = Theme.ink900) },
            )
            if (auth.signupAvailable) MarketingRow(auth, testTag = "sheet-marketing")
            TermsText(auth.termsLink, auth.privacyLink, open, color = Theme.ink700, underline = false)
            TextButton(
                "Cancelar", { close(auth::dismissSheet) }, style = Type.headline, color = Theme.ink700,
                modifier = Modifier.padding(top = 4.dp).testTagged("sheet-cancel"),
            )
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
        PillField(
            "Senha", auth.password, { auth.password = it; auth.edited("password") },
            error = auth.fieldError("password"), password = true, imeAction = ImeAction.Done, onDone = onSubmit,
            autofill = ContentType.Password, testTag = "login-password",
        )
        PrimaryPill(
            "Entrar", onSubmit, auth, filled = auth.email.isNotBlank() && auth.password.isNotEmpty(), testTag = "login-button",
        )
        if (auth.passwordResetAvailable) {
            Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.CenterStart) {
                TextButton("Esqueceu a senha?", auth::startPasswordReset, style = Type.callout.semibold(), modifier = Modifier.testTagged("forgot-password"))
            }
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
        PrimaryPill("Enviar código", onSubmit, auth, filled = auth.email.isNotBlank(), testTag = "forgot-send")
    }
}

@Composable
private fun ForgotResetPage(auth: AuthModel, onSubmit: () -> Unit, onResend: () -> Unit) {
    AuthFrame(
        "Digite o código", onClose = { auth.back() }, closeIsBack = true,
        subtitle = AnnotatedString(
            "Se houver uma conta com ${auth.email.trim()}, enviamos para ele um código de 6 dígitos. Digite o código e crie uma senha nova.",
        ),
    ) {
        auth.error?.let { NoticeBanner(it) }
        CodeField(auth, testTag = "reset-code")
        PillField(
            "Nova senha", auth.password, { auth.password = it; auth.edited("password") },
            error = auth.fieldError("password"), help = "Mínimo de ${auth.passwordMin} caracteres.", password = true,
            imeAction = ImeAction.Done, onDone = onSubmit, autofill = ContentType.NewPassword, testTag = "reset-password",
        )
        PrimaryPill("Salvar e entrar", onSubmit, auth, filled = auth.code.length == 6 && auth.password.isNotEmpty(), testTag = "reset-submit")
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) { ResendCode(auth, onResend) }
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
            PillField(
                "E-mail", auth.email, {}, readOnly = true,
                help = "Confirmado pelo Google. Você vai entrar com a sua conta Google.", testTag = "signup-email",
            )
        } else {
            EmailField(auth, imeAction = ImeAction.Done, onDone = onSubmit, testTag = "signup-email")
        }
        MarketingRow(auth, testTag = "signup-marketing")
        PrimaryPill("Continuar", onSubmit, auth, filled = auth.email.isNotBlank(), testTag = "signup-continue")
        TermsText(auth.termsUrl, auth.privacyUrl, open, color = Theme.ink500, underline = true)
    }
}

@Composable
private fun SignupDetailsPage(auth: AuthModel, onSubmit: () -> Unit) {
    AuthFrame(
        "Seus dados", onClose = { auth.back() }, closeIsBack = true, step = 2,
        subtitle = AnnotatedString("Conte um pouco sobre você."), footer = { AccountEmail(auth) },
    ) {
        auth.error?.let { NoticeBanner(it) }
        PillField(
            "Nome", auth.firstName, { auth.firstName = it; auth.edited("first_name") }, error = auth.fieldError("first_name"),
            capitalization = KeyboardCapitalization.Words, autofill = ContentType.PersonFirstName, testTag = "signup-first-name",
        )
        PillField(
            "Sobrenome", auth.lastName, { auth.lastName = it; auth.edited("last_name") }, error = auth.fieldError("last_name"),
            capitalization = KeyboardCapitalization.Words, autofill = ContentType.PersonLastName, testTag = "signup-last-name",
        )
        PillField(
            "Celular", auth.phone, { auth.phone = PhoneNumber.typing(it); auth.edited("phone") }, error = auth.fieldError("phone"),
            help = "Com DDD. Enviaremos um código por SMS para confirmar.", keyboardType = KeyboardType.Phone,
            autofill = ContentType.PhoneNumber, testTag = "signup-phone",
        )
        PillField(
            "Empresa (opcional)", auth.company, { auth.company = it; auth.edited("company") }, error = auth.fieldError("company"),
            help = "Vira o nome da conta. Em branco, usamos o seu nome.", capitalization = KeyboardCapitalization.Words,
            imeAction = if (auth.withoutPassword) ImeAction.Done else ImeAction.Next, onDone = onSubmit, testTag = "signup-company",
        )
        if (!auth.withoutPassword) {
            PillField(
                "Crie uma senha", auth.password, { auth.password = it; auth.edited("password") }, error = auth.fieldError("password"),
                help = "Mínimo de ${auth.passwordMin} caracteres.", password = true, imeAction = ImeAction.Done, onDone = onSubmit,
                autofill = ContentType.NewPassword, testTag = "signup-password",
            )
        }
        val filled = auth.firstName.isNotBlank() && auth.lastName.isNotBlank() && auth.phone.isNotBlank() &&
            (auth.withoutPassword || auth.password.isNotEmpty())
        PrimaryPill("Próximo", onSubmit, auth, filled = filled, testTag = "signup-next")
    }
}

@Composable
private fun SignupCodePage(auth: AuthModel, onSubmit: () -> Unit, onResend: () -> Unit) {
    AuthFrame(
        "Confirme seu celular", onClose = { auth.back() }, closeIsBack = true, step = 3,
        subtitle = buildAnnotatedString {
            append("Enviamos um código de 6 dígitos por SMS para ")
            withStyle(SpanStyle(fontWeight = FontWeight.SemiBold, color = Theme.ink900)) { append(auth.masked ?: "o seu celular") }
            append(". Digite-o para liberar o acesso.")
        },
        footer = { AccountEmail(auth) },
    ) {
        auth.error?.let { NoticeBanner(it) }
        CodeField(auth, help = "O código vale por ${auth.ttl} minutos.", onDone = onSubmit, testTag = "signup-code")
        PrimaryPill("Confirmar e entrar", onSubmit, auth, filled = auth.code.length == 6, testTag = "signup-verify")
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.Center, verticalAlignment = Alignment.CenterVertically) {
            ResendCode(auth, onResend)
            Text("·", style = Type.subheadline, color = Theme.ink500, modifier = Modifier.padding(horizontal = 8.dp))
            TextButton("Alterar celular", auth::changePhone, style = Type.subheadline.semibold(), modifier = Modifier.testTagged("signup-change-phone"))
        }
    }
}

/** O e-mail da conta no pé das etapas 2 e 3, como no site. */
@Composable
private fun AccountEmail(auth: AuthModel) {
    Text(
        buildAnnotatedString {
            append("E-mail da conta: ")
            withStyle(SpanStyle(fontWeight = FontWeight.Medium, color = Theme.ink900)) { append(auth.email) }
            if (auth.identity != null || auth.withoutPassword) append(" (entra com o Google)")
        },
        style = Type.footnote, color = Theme.ink700, textAlign = TextAlign.Center, modifier = Modifier.padding(horizontal = 24.dp),
    )
}

/** O aceite das novidades por e-mail (o `marketing` da etapa 1), o mesmo na folha e na tela do e-mail. */
@Composable
private fun MarketingRow(auth: AuthModel, testTag: String) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(4.dp))
            .toggleable(value = auth.marketing, role = Role.Checkbox) { auth.marketing = it }
            .padding(vertical = 4.dp)
            .testTagged(testTag),
        verticalAlignment = Alignment.Top,
    ) {
        Checkbox(
            checked = auth.marketing, onCheckedChange = null,
            colors = CheckboxDefaults.colors(checkedColor = Theme.accent, uncheckedColor = Theme.ink500, checkmarkColor = Color.White),
        )
        Spacer(Modifier.width(10.dp))
        Text(MARKETING_TEXT, style = Type.subheadline, color = Theme.ink900, modifier = Modifier.weight(1f).padding(top = 2.dp))
    }
}

/** "Ao continuar, você concorda…": os nomes em negrito abrem a página (some sem os dois links). */
@Composable
private fun TermsText(termsUrl: String?, privacyUrl: String?, open: (String) -> Unit, color: Color, underline: Boolean) {
    if (termsUrl == null && privacyUrl == null) return
    val strong = SpanStyle(
        fontWeight = FontWeight.Bold, color = if (underline) color else Theme.ink900,
        textDecoration = if (underline) TextDecoration.Underline else null,
    )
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
        style = Type.footnote, color = color, textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth(),
    )
}

@Composable
private fun StepIndicator(step: Int) {
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.semantics(mergeDescendants = true) { }) {
        repeat(3) { index ->
            Box(Modifier.padding(end = 4.dp).width(20.dp).height(4.dp).clip(CircleShape).background(if (index < step) Theme.accent else Theme.linha))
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
        auth.busy == AuthBusy.RESEND -> Box(Modifier.heightIn(min = 32.dp).padding(horizontal = 4.dp), contentAlignment = Alignment.Center) { Spinner() }
        remaining > 0 -> Text(
            "Reenviar código em %d:%02d".format(remaining / 60, remaining % 60),
            style = Type.subheadline.medium().tabular(), color = Theme.ink500, modifier = Modifier.padding(horizontal = 4.dp, vertical = 6.dp),
        )
        else -> TextButton(
            "Reenviar código", onResend, style = Type.subheadline.semibold(), enabled = auth.busy == null,
            modifier = Modifier.testTagged("resend-code"),
        )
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
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(16.dp),
            ) {
                Text("Ligar a sua conta Google", style = frameTitleStyle, color = Theme.ink900, textAlign = TextAlign.Center, modifier = Modifier.semantics { heading() })
                Text(pending.message, style = Type.body, color = Theme.ink700, textAlign = TextAlign.Center)
                PillField(
                    "Senha do ODSign", auth.confirmPassword, { auth.confirmPassword = it }, error = auth.confirmError, password = true,
                    imeAction = ImeAction.Done, onDone = onConfirm, autofill = ContentType.Password, testTag = "confirm-password",
                )
                Pill(
                    "Entrar", onConfirm, container = if (auth.confirmPassword.isNotEmpty()) Theme.accent else Theme.rascunho,
                    content = if (auth.confirmPassword.isNotEmpty()) Color.White else Theme.ink500,
                    enabled = auth.confirmPassword.isNotEmpty(), loading = auth.busy == AuthBusy.CONFIRM, testTag = "confirm-google",
                )
                Text("Depois disso, você também entra com o Google nesta conta.", style = Type.footnote, color = Theme.ink700, textAlign = TextAlign.Center)
            }
        }
    }
}

// Estrutura e campos

/**
 * Moldura das telas brancas: o botão redondo no alto (X para as boas-vindas, seta para a etapa anterior), o símbolo, o
 * título centrado, o conteúdo com rolagem que sobe com o teclado e o pé com a linha e o link.
 */
@Composable
private fun AuthFrame(
    title: String,
    onClose: () -> Unit,
    closeIsBack: Boolean = false,
    subtitle: AnnotatedString? = null,
    step: Int? = null,
    footer: (@Composable () -> Unit)? = null,
    content: @Composable ColumnScope.() -> Unit,
) {
    Column(Modifier.fillMaxSize().background(Color.White).statusBarsPadding().navigationBarsPadding().imePadding()) {
        Box(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 8.dp)) {
            CircleButton(if (closeIsBack) "ArrowLeft" else "X", if (closeIsBack) "Voltar" else "Fechar", onClose)
        }
        Box(Modifier.fillMaxWidth().weight(1f), contentAlignment = Alignment.TopCenter) {
            Column(
                Modifier.widthIn(max = 520.dp).fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 24.dp).padding(bottom = 24.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Spacer(Modifier.height(12.dp))
                Image(painterResource(R.drawable.brand_symbol), contentDescription = null, modifier = Modifier.size(56.dp))
                Spacer(Modifier.height(20.dp))
                Text(title, style = frameTitleStyle, color = Theme.ink900, textAlign = TextAlign.Center, modifier = Modifier.semantics { heading() })
                step?.let { Box(Modifier.padding(top = 10.dp)) { StepIndicator(it) } }
                subtitle?.let {
                    Text(it, style = Type.body, color = Theme.ink700, textAlign = TextAlign.Center, modifier = Modifier.padding(top = 8.dp))
                }
                Spacer(Modifier.height(28.dp))
                Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(16.dp), content = content)
            }
        }
        footer?.let {
            HorizontalDivider(thickness = 1.dp, color = Theme.linha)
            Box(Modifier.fillMaxWidth().padding(vertical = 12.dp), contentAlignment = Alignment.Center) { it() }
        }
    }
}

/** Botão redondo de 44 dp com borda clara e sombra leve (fechar ou voltar). */
@Composable
private fun CircleButton(icon: String, label: String, onClick: () -> Unit) {
    Box(
        Modifier.size(44.dp).shadow(2.dp, CircleShape).clip(CircleShape).background(Color.White).border(1.dp, Theme.linha, CircleShape)
            .clickable(role = Role.Button, onClick = onClick).semantics { contentDescription = label }.testTagged("auth-close"),
        contentAlignment = Alignment.Center,
    ) {
        Icon(icon, size = 20.dp, tint = Theme.ink900)
    }
}

@Composable
private fun FooterLink(text: String, onClick: () -> Unit, testTag: String) {
    TextButton(text, onClick, style = Type.callout.semibold(), color = Theme.accent, modifier = Modifier.testTagged(testTag))
}

/** Botão em pílula de 54 dp: marca ou ícone à esquerda, texto no centro. */
@Composable
private fun Pill(
    text: String,
    onClick: () -> Unit,
    container: Color,
    content: Color,
    modifier: Modifier = Modifier,
    border: BorderStroke? = null,
    enabled: Boolean = true,
    loading: Boolean = false,
    testTag: String? = null,
    leading: (@Composable () -> Unit)? = null,
) {
    val interaction = remember { MutableInteractionSource() }
    val pressed by interaction.collectIsPressedAsState()
    Box(
        modifier
            .fillMaxWidth()
            .heightIn(min = 54.dp)
            .alpha(if (pressed) 0.85f else 1f)
            .clip(CircleShape)
            .background(container)
            .then(if (border != null) Modifier.border(border, CircleShape) else Modifier)
            .clickable(interaction, null, enabled = enabled && !loading, role = Role.Button, onClick = onClick)
            .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier)
            .padding(horizontal = 20.dp, vertical = 12.dp),
        contentAlignment = Alignment.Center,
    ) {
        if (leading != null) Box(Modifier.align(Alignment.CenterStart)) { leading() }
        if (loading) {
            Spinner(color = content)
        } else {
            Text(
                text, style = Type.headline, color = content, textAlign = TextAlign.Center,
                modifier = Modifier.padding(horizontal = if (leading != null) 28.dp else 0.dp),
            )
        }
    }
}

/** Botão principal das telas brancas: ultramar quando os campos estão preenchidos, cinza antes disso. */
@Composable
private fun PrimaryPill(text: String, onClick: () -> Unit, auth: AuthModel, filled: Boolean, testTag: String) {
    val loading = auth.busy == AuthBusy.SUBMIT
    val enabled = filled && (auth.busy == null || loading)
    Pill(
        text, onClick, container = if (enabled) Theme.accent else Theme.rascunho, content = if (enabled) Color.White else Theme.ink500,
        enabled = enabled, loading = loading, testTag = testTag,
    )
}

@Composable
private fun EmailField(auth: AuthModel, imeAction: ImeAction = ImeAction.Next, onDone: (() -> Unit)? = null, testTag: String) {
    PillField(
        "E-mail", auth.email, { auth.email = it.trim(); auth.edited("email") }, error = auth.fieldError("email"),
        keyboardType = KeyboardType.Email, imeAction = imeAction, onDone = onDone,
        autofill = ContentType.EmailAddress, testTag = testTag,
    )
}

@Composable
private fun CodeField(auth: AuthModel, help: String? = null, onDone: (() -> Unit)? = null, testTag: String) {
    PillField(
        "Código", auth.code, { auth.code = it.filter(Char::isDigit).take(6); auth.edited("code") }, error = auth.fieldError("code"),
        help = help, keyboardType = KeyboardType.NumberPassword, imeAction = if (onDone != null) ImeAction.Done else ImeAction.Next,
        onDone = onDone, autofill = ContentType.SmsOtpCode, testTag = testTag,
        style = Type.title3.tabular().copy(letterSpacing = 4.sp),
    )
}

/** Campo em pílula cinza, sem borda: o nome do campo como texto de exemplo, borda ultramar no foco, erro (ou ajuda) embaixo. */
@Composable
private fun PillField(
    placeholder: String,
    value: String,
    onValueChange: (String) -> Unit,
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
    val borderColor = when {
        error != null -> Theme.danger600
        focused && !readOnly -> Theme.accent
        else -> null
    }
    Column(Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(6.dp)) {
        BasicTextField(
            value = value,
            onValueChange = onValueChange,
            modifier = Modifier
                .fillMaxWidth()
                .onFocusChanged { focused = it.isFocused }
                .then(if (testTag != null) Modifier.testTagged(testTag) else Modifier)
                .semantics {
                    contentDescription = placeholder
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
                        .heightIn(min = 56.dp)
                        .clip(CircleShape)
                        .background(if (readOnly) Theme.rascunho else Theme.muted)
                        .then(if (borderColor != null) Modifier.border(1.5.dp, borderColor, CircleShape) else Modifier)
                        .padding(start = 20.dp, end = if (password) 6.dp else 20.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Box(Modifier.weight(1f).padding(vertical = 14.dp)) {
                        if (value.isEmpty()) Text(placeholder, style = Type.body, color = Theme.ink500)
                        inner()
                    }
                    if (password) {
                        Box(
                            Modifier.size(44.dp).clip(CircleShape).clickable(role = Role.Button) { visible = !visible }
                                .semantics { contentDescription = if (visible) "Ocultar senha" else "Mostrar senha" },
                            contentAlignment = Alignment.Center,
                        ) {
                            Icon("Eye", size = 20.dp, tint = if (visible) Theme.accent else Theme.ink500)
                        }
                    }
                }
            },
        )
        when {
            error != null -> Text(error, style = Type.footnote, color = Theme.danger600, modifier = Modifier.padding(horizontal = 20.dp))
            help != null -> Text(help, style = Type.footnote, color = Theme.ink700, modifier = Modifier.padding(horizontal = 20.dp))
        }
    }
}

/** Título das boas-vindas: Inter Bold, apertado como o do site (o tamanho diminui se não couber em duas linhas). */
private val headlineStyle = TextStyle(
    fontFamily = Inter, fontWeight = FontWeight.Bold, fontSize = 44.sp, lineHeight = 1.02.em, letterSpacing = (-0.045).em,
    color = Color.White, textAlign = TextAlign.Center,
    lineHeightStyle = LineHeightStyle(LineHeightStyle.Alignment.Center, LineHeightStyle.Trim.Both),
)

private val frameTitleStyle = TextStyle(fontFamily = Inter, fontWeight = FontWeight.Bold, fontSize = 28.sp, lineHeight = 34.sp)
private val sheetTitleStyle = TextStyle(fontFamily = Inter, fontWeight = FontWeight.Bold, fontSize = 26.sp, lineHeight = 32.sp)

/** O mesmo texto gravado como prova do aceite no servidor (MarketingConsent::emailText). */
const val MARKETING_TEXT = "Quero receber dicas, novidades e ofertas do ODSign por e-mail. Posso cancelar quando quiser."

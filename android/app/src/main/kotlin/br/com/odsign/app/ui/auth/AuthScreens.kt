package br.com.odsign.app.ui.auth

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import androidx.activity.compose.BackHandler
import androidx.compose.animation.expandVertically
import androidx.compose.animation.shrinkVertically
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.draw.clip
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.animation.animateContentSize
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
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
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
import br.com.odsign.app.auth.AuthBusy
import br.com.odsign.app.auth.AuthModel
import br.com.odsign.app.auth.AuthSheet
import br.com.odsign.app.auth.AuthStep
import br.com.odsign.app.design.Icon
import br.com.odsign.app.design.WebPages
import br.com.odsign.app.ui.components.ButtonKind
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.CodeBoxes
import br.com.odsign.app.ui.components.ListDivider
import br.com.odsign.app.ui.components.LoginField
import br.com.odsign.app.ui.components.OdsButton
import br.com.odsign.app.ui.components.OdsIconButton
import br.com.odsign.app.ui.components.OdsTextField
import br.com.odsign.app.ui.components.OtherWay
import br.com.odsign.app.ui.components.OtherWays
import br.com.odsign.app.ui.components.ResendCodeButton
import br.com.odsign.app.ui.components.VerificationHeader
import br.com.odsign.app.ui.components.consumeTouches
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.shell.FocusBar
import br.com.odsign.app.ui.theme.Brand
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.app.ui.theme.tabular
import br.com.odsign.core.auth.TwoFactorFlow
import br.com.odsign.core.auth.TwoFactorMode
import br.com.odsign.core.domain.Tone
import br.com.odsign.core.models.PhoneCodeSent
import kotlinx.coroutines.delay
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

    // Ao abrir a entrada e, se não vieram (sem rede), de novo ao abrir as opções de entrar.
    LaunchedEffect(auth) { auth.loadOptions() }
    LaunchedEffect(auth.sheet) {
        if (auth.sheet != null && auth.options == null) auth.loadOptions()
    }
    BackHandler(enabled = auth.step != AuthStep.WELCOME || auth.confirm != null) {
        if (auth.confirm != null) auth.dismissConfirm() else auth.back()
    }

    AnimatedContent(auth.step, transitionSpec = { fadeIn() togetherWith fadeOut() }, label = "entrada") { step ->
        when (step) {
            AuthStep.WELCOME -> WelcomePage(auth, open, onGoogle = { scope.launch { auth.continueWithGoogle(google) } })
            AuthStep.LOGIN -> LoginPage(auth, onGoogle = { scope.launch { auth.continueWithGoogle(google) } }) { scope.launch { auth.submitLogin() } }
            AuthStep.PHONE_CODE -> PhoneCodePage(
                auth,
                onSubmit = { scope.launch { auth.verifyPhone() } },
                onResend = { channel -> scope.launch { auth.resendPhone(channel) } },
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
            AuthStep.TWO_FACTOR -> TwoFactorPage(
                auth,
                onSubmit = { scope.launch { auth.verifyTwoFactor() } },
                onChoose = auth::chooseTwoFactor,
                onResend = { scope.launch { auth.resendTwoFactor() } },
            )
        }
    }


    AnimatedVisibility(auth.confirm != null, enter = slideInVertically { it } + fadeIn(), exit = slideOutVertically { it } + fadeOut()) {
        ConfirmGooglePage(auth) { scope.launch { auth.confirmGoogle() } }
    }
}

// Boas-vindas

/** Fundo do topo do site: nanquim com o brilho de ultramar no alto, à direita, e o de luz embaixo, à esquerda. */
private fun Modifier.heroBackground(): Modifier = drawBehind {
    drawRect(Brand.nanquim)
    drawRect(
        Brush.radialGradient(
            0f to Brand.ultramar.copy(alpha = 0.7f), 0.7f to Color.Transparent,
            center = Offset(size.width, size.height * -0.04f), radius = 520.dp.toPx(),
        ),
    )
    drawRect(
        Brush.radialGradient(
            0f to Brand.luz.copy(alpha = 0.35f), 0.7f to Color.Transparent,
            center = Offset(size.width * -0.12f, size.height * 1.04f), radius = 460.dp.toPx(),
        ),
    )
}

/**
 * Boas-vindas na tela inteira (16/12/2026): o fundo do topo do site de ponta a ponta, o logotipo, a frase e a arte; embaixo,
 * um painel colado nas bordas (passa por baixo da barra de navegação), com Primeiros passos e Já tenho uma conta, que dá
 * lugar às opções de entrar (Google, e-mail e os termos) no próprio painel, sem folha por cima.
 */
@Composable
private fun WelcomePage(auth: AuthModel, open: (String) -> Unit, onGoogle: () -> Unit) {
    LightSystemBarIcons()
    BackHandler(enabled = auth.sheet != null) { auth.dismissSheet() }
    val c = Ods.colors
    Column(Modifier.fillMaxSize().heroBackground()) {
        Column(
            Modifier.weight(1f).fillMaxWidth().statusBarsPadding(),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Spacer(Modifier.height(24.dp))
            Image(painterResource(R.drawable.brand_logo_negativo), contentDescription = "ODSign", modifier = Modifier.height(30.dp))
            Spacer(Modifier.height(28.dp))
            BasicText(
                buildAnnotatedString {
                    append("Do combinado\n")
                    withStyle(SpanStyle(color = Brand.luz)) { append("ao assinado.") }
                },
                style = MaterialTheme.typography.displayMedium.copy(
                    fontWeight = FontWeight.W500, lineHeight = 1.08.em, letterSpacing = (-0.02).em,
                    color = Color.White, textAlign = TextAlign.Center,
                ),
                maxLines = 2,
                // O mínimo pequeno: com a letra grande, o painel cresce e a frase diminui, em vez de sumir atrás dele.
                autoSize = TextAutoSize.StepBased(minFontSize = 8.sp, maxFontSize = 44.sp, stepSize = 1.sp),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 24.dp).semantics { heading() },
            )
            Image(
                painterResource(R.drawable.welcome_art), contentDescription = null, contentScale = ContentScale.Fit,
                modifier = Modifier.weight(1f).fillMaxWidth().padding(vertical = 8.dp),
            )
        }
        // O painel de baixo: largura toda, cantos de 28 só em cima, o card até a borda de baixo da tela.
        Column(
            Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp))
                .background(c.card)
                .animateContentSize()
                .navigationBarsPadding()
                .padding(horizontal = 24.dp, vertical = 24.dp)
                .testTagged("welcome-panel"),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            val kind = auth.sheet
            auth.error?.let { Callout(it) }
            if (kind == null) {
                OdsButton("Primeiros passos", { auth.openSheet(AuthSheet.START) }, Modifier.fillMaxWidth(), testTag = "welcome-start")
                OdsButton("Já tenho uma conta", { auth.openSheet(AuthSheet.SIGN_IN) }, Modifier.fillMaxWidth(), kind = ButtonKind.SECONDARY, testTag = "welcome-sign-in")
            } else {
                EntryOptions(kind, auth, open, onGoogle)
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

/** As opções de entrar no painel das boas-vindas: Google, e-mail e os termos, com Voltar. */
@Composable
private fun EntryOptions(kind: AuthSheet, auth: AuthModel, open: (String) -> Unit, onGoogle: () -> Unit) {
    val signup = kind == AuthSheet.START && auth.signupAvailable
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        OdsIconButton("ArrowLeft", "Voltar", auth::dismissSheet, Modifier.testTagged("sheet-cancel"), tint = Ods.colors.onSurface)
        Text(
            if (kind == AuthSheet.START) "Primeiros passos" else "Entrar", style = MaterialTheme.typography.headlineSmall, color = Ods.colors.onSurface,
            textAlign = TextAlign.Center, modifier = Modifier.weight(1f).semantics { heading() },
        )
        // A largura da seta, para o título ficar no meio do painel.
        Spacer(Modifier.width(48.dp))
    }
    GoogleButton(auth, onGoogle, testTag = "sheet-google")
    OdsButton(
        if (signup) "Continuar com um e-mail" else if (auth.acceptsPhone) "Usar e-mail ou telefone" else "Usar e-mail e senha",
        { if (signup) auth.startSignup() else auth.backToLogin() },
        Modifier.fillMaxWidth(), kind = ButtonKind.SECONDARY, enabled = auth.busy == null,
        icon = if (signup) "Mail" else "CircleUser", testTag = "sheet-email",
    )
    TermsText(auth.termsLink, auth.privacyLink, open)
}

@Composable
private fun GoogleButton(auth: AuthModel, onGoogle: () -> Unit, testTag: String) {
    if (!auth.googleAvailable) return
    OdsButton(
        "Continuar com Google", onGoogle, Modifier.fillMaxWidth(), kind = ButtonKind.SECONDARY,
        enabled = auth.busy == null || auth.busy == AuthBusy.GOOGLE, loading = auth.busy == AuthBusy.GOOGLE, testTag = testTag,
        leading = { Image(painterResource(R.drawable.brand_google), contentDescription = null, modifier = Modifier.size(18.dp)) },
    )
}

// Login

/**
 * O Google sempre à vista e um campo só, de e-mail ou número de telefone, como no site (docs/modulos/login-telefone.md): com o
 * e-mail reconhecido, a senha desliza por baixo; com o telefone, Continuar leva ao código, sem senha.
 */
@Composable
private fun LoginPage(auth: AuthModel, onGoogle: () -> Unit, onSubmit: () -> Unit) {
    AuthFrame(
        "Entre na sua conta do ODSign", onClose = auth::backToWelcome,
        footer = if (auth.signupAvailable) {
            { FooterLink("Crie uma conta nova", auth::startSignup, testTag = "login-signup") }
        } else {
            null
        },
    ) {
        auth.error?.let { Callout(it) }
        GoogleButton(auth, onGoogle, testTag = "login-google")
        val open = auth.showsPassword
        Column {
            LoginField(
                auth.email, auth::updateLogin, phones = auth.acceptsPhone, error = auth.fieldError("email"),
                onNext = onSubmit.takeIf { !open }, testTag = "login-email",
            )
            AnimatedVisibility(open, enter = expandVertically() + fadeIn(), exit = shrinkVertically() + fadeOut()) {
                OdsTextField(
                    auth.password, { auth.password = it; auth.edited("password") }, "Senha", Modifier.padding(top = 16.dp),
                    error = auth.fieldError("password"), password = true, imeAction = ImeAction.Done, onDone = onSubmit,
                    autofill = ContentType.Password, testTag = "login-password",
                )
            }
        }
        SubmitButton(
            if (open) "Entrar" else "Continuar", onSubmit, auth, filled = auth.email.isNotBlank() && (!open || auth.password.isNotEmpty()),
            testTag = "login-button",
        )
        if (auth.passwordResetAvailable) {
            OdsButton("Esqueceu a senha?", auth::startPasswordReset, kind = ButtonKind.GHOST, testTag = "forgot-password")
        }
    }
}

/**
 * O código para entrar com o número de telefone, pelo WhatsApp ou por SMS. A tela é a mesma com e sem conta, então nunca diz se
 * o código saiu.
 */
@Composable
private fun PhoneCodePage(auth: AuthModel, onSubmit: () -> Unit, onResend: (String) -> Unit) {
    val sent = auth.phoneSent ?: return
    AuthFrame(
        "Digite o código", onClose = { auth.back() }, closeIsBack = true, icon = channelIcon(sent.channel),
        subtitle = buildAnnotatedString {
            append(sent.message.substringBefore(sent.phone))
            withStyle(SpanStyle(fontWeight = FontWeight.W500, color = Ods.colors.onSurface)) { append(sent.phone) }
            append(sent.message.substringAfter(sent.phone))
        },
    ) {
        auth.error?.let { Callout(it) }
        CodeBoxes(auth.code, { auth.code = it; auth.edited("code") }, error = auth.fieldError("code"), onDone = onSubmit, testTag = "phone-code")
        SubmitButton("Entrar", onSubmit, auth, filled = auth.code.length == 6, testTag = "phone-code-button")
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            ResendCodeButton(auth.resendIn, auth.codeRound, busy = auth.busy == AuthBusy.RESEND, onResend = { onResend(sent.channel) }, enabled = auth.busy == null)
        }
        OtherWays(
            listOfNotNull(
                sent.other?.let { other ->
                    var wait by remember(other, auth.codeRound) { mutableIntStateOf(auth.phoneWait(other)) }
                    LaunchedEffect(other, auth.codeRound) {
                        while (wait > 0) {
                            delay(1_000)
                            wait = auth.phoneWait(other)
                        }
                    }
                    OtherWay(
                        channelIcon(other), if (other == PhoneCodeSent.SMS) "Receber por SMS" else "Receber pelo WhatsApp",
                        if (wait > 0) "Disponível em $wait s" else null, tag = "phone-code-other", enabled = wait == 0 && auth.busy == null,
                    ) { onResend(other) }
                },
                OtherWay("Mail", "Entrar com o e-mail", tag = "phone-code-email") { auth.backToLogin("") },
            ),
            Modifier.padding(top = 8.dp),
        )
        Text(
            "Não chegou? Entre com o e-mail e confirme o celular em Meu perfil.", style = MaterialTheme.typography.bodySmall,
            color = Ods.colors.onSurfaceVariant, textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth(),
        )
    }
}

private fun channelIcon(channel: String): String = if (channel == PhoneCodeSent.SMS) "Sms" else "brand-whatsapp"

// Senha nova

@Composable
private fun ForgotEmailPage(auth: AuthModel, onSubmit: () -> Unit) {
    AuthFrame(
        "Crie uma senha nova", onClose = { auth.back() }, closeIsBack = true,
        subtitle = AnnotatedString("Informe o e-mail da sua conta. Enviaremos um código de 6 dígitos para criar uma senha nova."),
    ) {
        auth.error?.let { Callout(it) }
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
            withStyle(SpanStyle(fontWeight = FontWeight.W500, color = Ods.colors.onSurface)) { append(auth.email.trim()) }
            append(", enviamos para ele um código de 6 dígitos. Digite o código e crie uma senha nova.")
        },
    ) {
        auth.error?.let { Callout(it) }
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
        auth.error?.let { Callout(it) }
        auth.existing?.let {
            Callout("O e-mail ${auth.email.trim()} já tem conta no ODSign.", tone = Tone.INFO, actionTitle = "Entrar com ele") {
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
        SubmitButton("Continuar", onSubmit, auth, filled = auth.email.isNotBlank(), testTag = "signup-continue")
        TermsText(auth.termsUrl, auth.privacyUrl, open)
    }
}

@Composable
private fun SignupDetailsPage(auth: AuthModel, onSubmit: () -> Unit) {
    AuthFrame(
        "Seus dados", onClose = { auth.back() }, closeIsBack = true, step = 2, steps = if (auth.withoutPassword) 2 else 3,
        subtitle = AnnotatedString("Conte um pouco sobre você."), footer = { AccountEmail(auth) },
    ) {
        auth.error?.let { Callout(it) }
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
        val filled = auth.firstName.isNotBlank() && auth.lastName.isNotBlank() &&
            (auth.withoutPassword || auth.password.isNotEmpty())
        SubmitButton(if (auth.withoutPassword) "Criar conta" else "Próximo", onSubmit, auth, filled = filled, testTag = "signup-next")
    }
}

/** Etapa 3: o código enviado ao e-mail (pelo Google não há esta etapa), no desenho das telas de verificação do Google. */
@Composable
private fun SignupCodePage(auth: AuthModel, onSubmit: () -> Unit, onResend: () -> Unit) {
    AuthFrame(
        "Confirme seu e-mail", onClose = { auth.back() }, closeIsBack = true, step = 3, icon = "Mail",
        subtitle = buildAnnotatedString {
            append("Enviamos um código de 6 dígitos para ")
            withStyle(SpanStyle(fontWeight = FontWeight.W500, color = Ods.colors.onSurface)) { append(auth.masked ?: auth.email) }
            append(". Digite-o para liberar o acesso.")
        },
    ) {
        auth.error?.let { Callout(it) }
        CodeBoxes(
            auth.code, { auth.code = it; auth.edited("code") }, error = auth.fieldError("code"),
            help = "O código vale por ${auth.ttl} minutos.", onDone = onSubmit, testTag = "signup-code",
        )
        SubmitButton("Confirmar e entrar", onSubmit, auth, filled = auth.code.length == 6, testTag = "signup-verify")
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            ResendCodeButton(auth.resendIn, auth.codeRound, busy = auth.busy == AuthBusy.RESEND, onResend = onResend, enabled = auth.busy == null)
        }
        OtherWays(
            listOf(OtherWay("Mail", "Usar outro e-mail", "Receber o código em outro endereço", tag = "signup-change-email", onClick = auth::changeEmail)),
        )
    }
}

// Verificação em duas etapas

/**
 * O código da verificação em duas etapas, no desenho da verificação das contas do Google: o ícone da forma (app
 * autenticador, WhatsApp ou recuperação), o título, a frase, as seis caixas (ou o campo livre do código de recuperação),
 * Confirmar, o Reenviar do WhatsApp e "Tentar de outra forma" com a outra forma.
 */
@Composable
private fun TwoFactorPage(auth: AuthModel, onSubmit: () -> Unit, onChoose: (TwoFactorMode) -> Unit, onResend: () -> Unit) {
    val flow = auth.twoFactor ?: return
    val mode = auth.twoFactorMode
    val recovery = mode == TwoFactorMode.RECOVERY
    AuthFrame(
        TwoFactorFlow.TITLE, onClose = { auth.back() }, closeIsBack = true, icon = twoFactorIcon(mode),
        subtitle = AnnotatedString(flow.message(mode)),
    ) {
        auth.error?.let { Callout(it) }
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
        if (mode == TwoFactorMode.WHATSAPP) {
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
    TwoFactorMode.WHATSAPP -> "brand-whatsapp"
    TwoFactorMode.RECOVERY -> "Password"
}

/** O e-mail da conta no pé das etapas 2 e 3, como no site. */
@Composable
private fun AccountEmail(auth: AuthModel) {
    Text(
        buildAnnotatedString {
            append("E-mail da conta: ")
            withStyle(SpanStyle(fontWeight = FontWeight.W500, color = Ods.colors.onSurface)) { append(auth.email) }
            if (auth.identity != null || auth.withoutPassword) append(" (entra com o Google)")
        },
        style = MaterialTheme.typography.bodySmall, color = Ods.colors.onSurfaceVariant,
        textAlign = TextAlign.Center, modifier = Modifier.padding(horizontal = 24.dp),
    )
}

/** "Ao continuar, você concorda…": os nomes no primary abrem a página (some sem os dois links). */
@Composable
private fun TermsText(termsUrl: String?, privacyUrl: String?, open: (String) -> Unit) {
    if (termsUrl == null && privacyUrl == null) return
    val strong = SpanStyle(fontWeight = FontWeight.W500, color = Ods.colors.accent)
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
        style = MaterialTheme.typography.bodySmall, color = Ods.colors.onSurfaceVariant,
        textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth(),
    )
}

/** Etapa do cadastro: o indicador linear do M3 e "Etapa 2 de 3" (de 2, pelo Google). */
@Composable
private fun StepIndicator(step: Int, steps: Int) {
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.semantics(mergeDescendants = true) { }) {
        LinearProgressIndicator(progress = { step / steps.toFloat() }, modifier = Modifier.width(72.dp), strokeCap = StrokeCap.Round)
        Text(
            "Etapa $step de $steps", style = MaterialTheme.typography.labelMedium.tabular(), color = Ods.colors.onSurfaceVariant,
            modifier = Modifier.padding(start = 8.dp),
        )
    }
}

/** O e-mail do Google já tem conta: a senha dela liga o Google (tela cheia do M3 por cima, com o X). */
@Composable
private fun ConfirmGooglePage(auth: AuthModel, onConfirm: () -> Unit) {
    val pending = auth.confirm ?: return
    Column(Modifier.fillMaxSize().background(Ods.colors.card).consumeTouches()) {
        FocusBar("Continuar com o Google", { if (auth.busy == null) auth.dismissConfirm() }, closeLabel = "Cancelar")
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
                Text(pending.message, style = MaterialTheme.typography.bodyMedium, color = Ods.colors.onSurfaceVariant, textAlign = TextAlign.Center)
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
                    color = Ods.colors.onSurfaceVariant, textAlign = TextAlign.Center,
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
    steps: Int = 3,
    icon: String? = null,
    footer: (@Composable () -> Unit)? = null,
    content: @Composable ColumnScope.() -> Unit,
) {
    Column(Modifier.fillMaxSize().background(Ods.colors.card).statusBarsPadding().navigationBarsPadding().imePadding()) {
        Box(Modifier.fillMaxWidth().padding(horizontal = 4.dp, vertical = 8.dp)) {
            OdsIconButton(
                if (closeIsBack) "ArrowLeft" else "X", if (closeIsBack) "Voltar" else "Fechar", onClose,
                Modifier.testTagged("auth-close"), tint = Ods.colors.onSurface,
            )
        }
        Box(Modifier.fillMaxWidth().weight(1f), contentAlignment = Alignment.TopCenter) {
            Column(
                Modifier.contentWidth().fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 24.dp).padding(bottom = 24.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                // O cabeçalho do AuthLayout do web: o logotipo, o ícone num círculo do primary-container (nas de código),
                // o título 24/32 e o subtítulo.
                Image(
                    painterResource(if (Ods.colors.dark) R.drawable.brand_logo_negativo else R.drawable.brand_logo_horizontal),
                    contentDescription = "ODSign", modifier = Modifier.height(28.dp),
                )
                Spacer(Modifier.height(24.dp))
                if (icon != null) {
                    VerificationHeader(icon, title, subtitle ?: AnnotatedString(""))
                    step?.let { Box(Modifier.padding(top = 12.dp)) { StepIndicator(it, steps) } }
                } else {
                    Text(
                        title, style = MaterialTheme.typography.headlineSmall, color = Ods.colors.onSurface,
                        textAlign = TextAlign.Center, modifier = Modifier.semantics { heading() },
                    )
                    step?.let { Box(Modifier.padding(top = 12.dp)) { StepIndicator(it, steps) } }
                    subtitle?.let {
                        Text(
                            it, style = MaterialTheme.typography.bodyMedium, color = Ods.colors.onSurfaceVariant,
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
    OdsButton(text, onClick, kind = ButtonKind.GHOST, testTag = testTag)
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

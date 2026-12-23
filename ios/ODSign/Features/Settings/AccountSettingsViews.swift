import ODSignCore
import SwiftUI
import UIKit

// Meu perfil e Segurança no app (16/12/2026, docs/modulos/app-menu-e-configuracoes.md): o nome, a troca do e-mail de
// login pelo código, o celular só leitura, a troca da senha (com o link para quem não sabe a atual), a verificação em
// duas etapas completa e o bloqueio pela biometria.

// MARK: - Meu perfil

/// Meu perfil: o nome (Salvar); o e-mail com Alterar e-mail (o e-mail novo e a senha atual; depois o código de 6 dígitos
/// enviado a ele, com Cancelar a troca); o celular só leitura (a confirmação segue no site); o papel e a empresa.
struct ProfileSection: View {
    @Environment(AppModel.self) private var app
    @State private var profile: Profile?
    @State private var name = ""
    @State private var nameError: String?
    @State private var savingName = false
    @State private var changingEmail = false
    @State private var code = ""
    @State private var codeError: String?
    @State private var busy: String?
    @State private var error: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 16) {
            PageHeader("Meu perfil", description: "Os seus dados na conta do ODSign.")
            if let profile {
                nameCard(profile)
                emailCard(profile)
                phoneCard(profile)
                if let me = app.me {
                    ContentCard {
                        VStack(alignment: .leading, spacing: 16) {
                            InfoRow(label: "Papel", value: me.user.roleLabel)
                            if let company = me.account.name, !company.isEmpty {
                                InfoRow(label: "Empresa", value: company)
                            }
                        }
                    }
                }
            } else if let error {
                Callout(error, actionTitle: "Tentar de novo") {
                    Task { await load() }
                }
            } else {
                LoadingView()
            }
        }
        .task { await load() }
        .sheet(isPresented: $changingEmail) {
            EmailChangeSheet { result in
                apply(result)
                code = ""
                codeError = nil
            }
            .environment(app)
        }
    }

    private func nameCard(_ profile: Profile) -> some View {
        ContentCard {
            VStack(alignment: .leading, spacing: 16) {
                HStack(spacing: 16) {
                    Avatar(profile.name, colorIndex: 0, size: 56)
                    VStack(alignment: .leading, spacing: 2) {
                        Text(profile.name)
                            .font(.title3)
                            .foregroundStyle(Theme.onSurface)
                            .lineLimit(2)
                        Text(profile.email)
                            .font(.subheadline)
                            .foregroundStyle(Theme.onSurfaceVariant)
                            .lineLimit(1)
                            .truncationMode(.middle)
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                }
                .accessibilityElement(children: .combine)
                OutlinedField("Nome", text: $name, error: nameError, content: .name, capitalization: .words, identifier: "profile-name")
                HStack {
                    Spacer(minLength: 0)
                    Button {
                        Task { await saveName() }
                    } label: {
                        ButtonLabel("Salvar", loading: savingName)
                    }
                    .pill(.filled)
                    .disabled(savingName || name.trimmingCharacters(in: .whitespaces).isEmpty || name.trimmingCharacters(in: .whitespaces) == profile.name)
                    .accessibilityIdentifier("profile-save")
                }
            }
        }
    }

    @ViewBuilder
    private func emailCard(_ profile: Profile) -> some View {
        ContentCard("E-mail de login") {
            VStack(alignment: .leading, spacing: 16) {
                InfoRow(label: "E-mail", value: profile.email)
                if let pending = profile.emailChange {
                    Callout("Enviamos um código de 6 dígitos para \(pending). Digite-o para trocar o e-mail de login.", title: "Confirme o e-mail novo", tone: .info)
                    VerificationCodeField(code: $code, error: codeError, identifier: "email-code", autofocus: false)
                    HStack(spacing: 8) {
                        Button("Cancelar a troca") {
                            Task { await cancelEmail() }
                        }
                        .pill(.text)
                        .padding(.leading, -12)
                        .disabled(busy != nil)
                        .accessibilityIdentifier("email-cancel")
                        Spacer(minLength: 0)
                        Button {
                            Task { await confirmEmail() }
                        } label: {
                            ButtonLabel("Confirmar", loading: busy == "confirm")
                        }
                        .pill(.filled)
                        .disabled(code.count < 6 || busy != nil)
                        .accessibilityIdentifier("email-confirm")
                    }
                } else {
                    Button {
                        changingEmail = true
                    } label: {
                        ButtonLabel("Alterar e-mail", symbol: "envelope")
                    }
                    .pill(.outlined)
                    .accessibilityIdentifier("profile-email")
                }
            }
        }
    }

    private func phoneCard(_ profile: Profile) -> some View {
        ContentCard("Celular") {
            VStack(alignment: .leading, spacing: 12) {
                InfoRow(label: "Celular", value: profile.phone ?? "Nenhum celular cadastrado")
                Text(profile.phoneVerified ? "Celular confirmado. Para trocar, use o site." : "A confirmação do celular é feita no site.")
                    .font(.caption)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .fixedSize(horizontal: false, vertical: true)
                Button {
                    app.openWeb((app.me?.links.web ?? AppConfig.baseURL.absoluteString) + "/configuracoes/perfil")
                } label: {
                    ButtonLabel("Abrir no site", symbol: "arrow.up.forward")
                }
                .pill(.text)
                .padding(.leading, -12)
                .accessibilityIdentifier("profile-phone-web")
            }
        }
    }

    private func apply(_ result: ProfileResult) {
        profile = result.profile
        name = result.profile.name
        if let message = result.message {
            app.show(message: message)
        }
    }

    private func load() async {
        do {
            let fresh = try await app.api.profile()
            profile = fresh
            name = fresh.name
            error = nil
        } catch {
            self.error = app.message(for: error)
        }
    }

    private func saveName() async {
        nameError = nil
        savingName = true
        defer { savingName = false }
        do {
            apply(try await app.api.updateProfile(name: name.trimmingCharacters(in: .whitespaces)))
            // O nome novo na gaveta e no menu do perfil.
            try? await app.loadMe()
        } catch {
            app.message(for: error)
            let fields = FieldErrors(error)
            nameError = fields["name"] ?? fields.general
        }
    }

    private func confirmEmail() async {
        codeError = nil
        busy = "confirm"
        defer { busy = nil }
        do {
            apply(try await app.api.confirmEmailChange(code: code))
            code = ""
            try? await app.loadMe()
        } catch {
            app.message(for: error)
            let fields = FieldErrors(error)
            codeError = fields["code"] ?? fields.general
        }
    }

    private func cancelEmail() async {
        busy = "cancel"
        defer { busy = nil }
        do {
            apply(try await app.api.cancelEmailChange())
            code = ""
            codeError = nil
        } catch {
            app.show(error)
        }
    }
}

/// Alterar e-mail, numa folha: o e-mail novo e a senha atual; o código vai ao e-mail novo e a tela de Meu perfil pede.
struct EmailChangeSheet: View {
    @Environment(AppModel.self) private var app
    @Environment(\.dismiss) private var dismiss
    let done: (ProfileResult) -> Void
    @State private var email = ""
    @State private var password = ""
    @State private var errors = FieldErrors()
    @State private var sending = false

    init(done: @escaping (ProfileResult) -> Void) {
        self.done = done
    }

    var body: some View {
        SheetForm(title: "Alterar e-mail", confirmTitle: "Enviar código", confirmIdentifier: "email-send", enabled: EmailAddress.isValid(email) && !password.isEmpty, busy: sending) {
            Task { await send() }
        } content: {
            Text("O código de confirmação vai para o e-mail novo. O e-mail de login só muda depois que você digitar o código.")
                .font(.subheadline)
                .foregroundStyle(Theme.onSurfaceVariant)
                .fixedSize(horizontal: false, vertical: true)
            if let message = errors.general {
                Callout(message)
            }
            OutlinedField("E-mail novo", text: $email, error: errors["email"], keyboard: .emailAddress, content: .emailAddress, capitalization: .never, identifier: "email-new")
            OutlinedField("Senha atual", text: $password, error: errors["current_password"], secure: true, content: .password, identifier: "email-password")
        }
    }

    private func send() async {
        errors = FieldErrors()
        sending = true
        defer { sending = false }
        do {
            let result = try await app.api.requestEmailChange(email: email.trimmingCharacters(in: .whitespaces), currentPassword: password)
            done(result)
            dismiss()
        } catch {
            app.message(for: error)
            errors = FieldErrors(error)
        }
    }
}

// MARK: - Segurança

/// O que pede o código atual da verificação em duas etapas.
enum TwoFactorAction: Identifiable {
    case switchTo(String)
    case regenerate
    case disable

    var id: String {
        switch self {
        case .switchTo(let method): return "switch-\(method)"
        case .regenerate: return "regenerate"
        case .disable: return "disable"
        }
    }

    var title: String {
        switch self {
        case .switchTo(let method): return method == TwoFactorSetup.whatsapp ? "Trocar para o WhatsApp" : "Trocar para o app autenticador"
        case .regenerate: return "Gerar novos códigos"
        case .disable: return "Desativar a verificação"
        }
    }

    var confirmTitle: String {
        switch self {
        case .switchTo: return "Continuar"
        case .regenerate: return "Gerar códigos"
        case .disable: return "Desativar"
        }
    }

    var explanation: String {
        switch self {
        case .switchTo: return "Confirme com o código atual. Depois, ative a forma nova com o primeiro código dela; os códigos de recuperação continuam os mesmos."
        case .regenerate: return "Os códigos de recuperação de agora deixam de valer e você recebe 8 novos."
        case .disable: return "Ao entrar, o ODSign volta a pedir só a senha."
        }
    }
}

/// Segurança: Alterar senha (com "Não sabe a senha atual?"), a verificação em duas etapas (ativar pelo app autenticador
/// ou pelo WhatsApp, o primeiro código, os códigos de recuperação uma vez só, trocar a forma, gerar novos e desativar com
/// o código atual) e o bloqueio pela biometria.
struct SecuritySection: View {
    @Environment(AppModel.self) private var app
    @Environment(\.openURL) private var openURL
    @State private var profile: Profile?
    @State private var setup: TwoFactorSetup?
    @State private var setupCode = ""
    @State private var setupError: String?
    @State private var busy: String?
    @State private var resendRound = 0
    @State private var recoveryCodes: [String] = []
    @State private var changingPassword = false
    @State private var action: TwoFactorAction?
    @State private var error: String?

    var body: some View {
        @Bindable var app = app
        VStack(alignment: .leading, spacing: 16) {
            PageHeader("Segurança")
            if !recoveryCodes.isEmpty {
                RecoveryCodesCard(codes: recoveryCodes) {
                    withAnimation { recoveryCodes = [] }
                }
            }
            ContentCard("Senha") {
                VStack(alignment: .leading, spacing: 12) {
                    Text("Troque a senha de entrar no ODSign. Ela precisa ter pelo menos 6 caracteres.")
                        .font(.subheadline)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .fixedSize(horizontal: false, vertical: true)
                    Button {
                        changingPassword = true
                    } label: {
                        ButtonLabel("Alterar senha", symbol: "key")
                    }
                    .pill(.outlined)
                    .accessibilityIdentifier("security-password")
                }
            }
            ContentCard("Verificação em duas etapas") {
                VStack(alignment: .leading, spacing: 16) {
                    if let profile {
                        twoFactor(profile)
                    } else if let error {
                        Callout(error, actionTitle: "Tentar de novo") {
                            Task { await load() }
                        }
                    } else {
                        ProgressView()
                            .tint(Theme.accent)
                            .frame(maxWidth: .infinity)
                    }
                }
            }
            ContentCard(padded: false) {
                SwitchRow("Bloquear com \(app.biometryName)", detail: "Pede o \(app.biometryName) ao voltar para o app depois de 30 segundos fora.", symbol: app.biometrySymbol, isOn: $app.lockEnabled, identifier: "lock-toggle")
            }
        }
        .task { await load() }
        .sheet(isPresented: $changingPassword) {
            PasswordSheet()
                .environment(app)
        }
        .sheet(item: $action) { action in
            TwoFactorCodeSheet(action: action, usesWhatsApp: profile?.twoFactor.usesWhatsApp ?? false) { result in
                handle(result, after: action)
            }
            .environment(app)
        }
    }

    // MARK: Verificação em duas etapas

    @ViewBuilder
    private func twoFactor(_ profile: Profile) -> some View {
        let state = profile.twoFactor
        if let setup {
            setupView(setup, switching: state.enabled)
        } else if state.enabled {
            HStack(spacing: 8) {
                StatusChip(text: "Ativada", tone: .success, symbol: "checkmark.shield", accessibilityPrefix: "Verificação em duas etapas")
                if state.required {
                    Text("Obrigatória para o Superadmin")
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
            }
            InfoRow(label: "Forma em uso", value: state.usesWhatsApp ? "\(state.methodLabel)\(state.phone.map { " (\($0))" } ?? "")" : state.methodLabel)
            InfoRow(label: "Códigos de recuperação", value: state.codesLeft == 1 ? "Resta 1 código" : "Restam \(state.codesLeft) códigos")
            VStack(alignment: .leading, spacing: 8) {
                if let other = otherMethod(state) {
                    Button {
                        action = .switchTo(other)
                    } label: {
                        ButtonLabel(other == TwoFactorSetup.whatsapp ? "Trocar para o WhatsApp" : "Trocar para o app autenticador", symbol: "arrow.triangle.2.circlepath")
                    }
                    .pill(.outlined)
                    .accessibilityIdentifier("two-factor-switch")
                }
                Button {
                    action = .regenerate
                } label: {
                    ButtonLabel("Gerar novos códigos", symbol: "list.number")
                }
                .pill(.outlined)
                .accessibilityIdentifier("two-factor-regenerate")
                if !state.required {
                    Button {
                        action = .disable
                    } label: {
                        ButtonLabel("Desativar", symbol: "xmark.shield")
                    }
                    .pill(.dangerText)
                    .padding(.leading, -12)
                    .accessibilityIdentifier("two-factor-disable")
                }
            }
        } else {
            Text("Além da senha, o ODSign pede um código de 6 dígitos ao entrar. Escolha como receber o código.")
                .font(.subheadline)
                .foregroundStyle(Theme.onSurfaceVariant)
                .fixedSize(horizontal: false, vertical: true)
            VStack(alignment: .leading, spacing: 8) {
                Button {
                    Task { await start(TwoFactorSetup.totp) }
                } label: {
                    ButtonLabel("Ativar pelo app autenticador", symbol: "lock.shield", loading: busy == TwoFactorSetup.totp)
                }
                .pill(.tonal, fullWidth: true)
                .disabled(busy != nil)
                .accessibilityIdentifier("two-factor-totp")
                if state.whatsappAvailable {
                    Button {
                        Task { await start(TwoFactorSetup.whatsapp) }
                    } label: {
                        ButtonLabel("Ativar pelo WhatsApp", symbol: "brand-whatsapp", loading: busy == TwoFactorSetup.whatsapp)
                    }
                    .pill(.outlined, fullWidth: true)
                    .disabled(busy != nil)
                    .accessibilityIdentifier("two-factor-whatsapp")
                } else {
                    Text("Para receber o código pelo WhatsApp, confirme o celular no site.")
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .fixedSize(horizontal: false, vertical: true)
                }
            }
        }
    }

    /// A forma para onde dá para trocar: do app autenticador para o WhatsApp (com o celular confirmado) e de volta.
    private func otherMethod(_ state: TwoFactorState) -> String? {
        if state.usesWhatsApp {
            return TwoFactorSetup.totp
        }
        return state.whatsappAvailable ? TwoFactorSetup.whatsapp : nil
    }

    /// A ativação em andamento: a chave e o "Abrir no app autenticador", ou o código enviado ao WhatsApp; o primeiro
    /// código confirma.
    @ViewBuilder
    private func setupView(_ setup: TwoFactorSetup, switching: Bool) -> some View {
        if setup.isWhatsApp {
            Text("Enviamos um código pelo WhatsApp para \(setup.phone ?? "o seu celular"). Digite-o para \(switching ? "trocar a forma" : "ativar").")
                .font(.subheadline)
                .foregroundStyle(Theme.onSurface)
                .fixedSize(horizontal: false, vertical: true)
        } else {
            Text("1. Adicione o ODSign ao app autenticador (Google Authenticator, Microsoft Authenticator, 1Password ou outro), pelo botão ou com a chave.")
                .font(.subheadline)
                .foregroundStyle(Theme.onSurface)
                .fixedSize(horizontal: false, vertical: true)
            if let uri = setup.uri.flatMap({ URL(string: $0) }) {
                Button {
                    openURL(uri) { accepted in
                        if !accepted {
                            app.show(message: "Nenhum app autenticador abriu. Copie a chave e adicione no app.")
                        }
                    }
                } label: {
                    ButtonLabel("Abrir no app autenticador", symbol: "arrow.up.forward.app")
                }
                .pill(.tonal, fullWidth: true)
                .accessibilityIdentifier("two-factor-open")
            }
            if let secret = setup.secret {
                HStack(spacing: 8) {
                    VStack(alignment: .leading, spacing: 2) {
                        Text("Chave")
                            .font(.caption)
                            .foregroundStyle(Theme.onSurfaceVariant)
                        Text(secret)
                            .font(.callout.monospaced())
                            .foregroundStyle(Theme.onSurface)
                            .textSelection(.enabled)
                            .fixedSize(horizontal: false, vertical: true)
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                    IconButton("doc.on.doc", label: "Copiar a chave", identifier: "two-factor-copy") {
                        SecretClipboard.copy(setup.plainSecret ?? secret)
                        app.show(message: "Chave copiada. Cole em até 2 minutos.")
                    }
                }
                .padding(.leading, 12)
                .background(RoundedRectangle(cornerRadius: Theme.Radius.sm, style: .continuous).fill(Theme.surfaceLow))
            }
            Text("2. Digite o código de 6 dígitos que o app mostra.")
                .font(.subheadline)
                .foregroundStyle(Theme.onSurface)
                .fixedSize(horizontal: false, vertical: true)
        }
        VerificationCodeField(code: $setupCode, error: setupError, identifier: "two-factor-code", autofocus: false)
        if setup.isWhatsApp {
            ResendCodeButton(seconds: setup.resendIn ?? 0, sending: busy == "resend", round: resendRound) {
                Task { await resend() }
            }
        }
        HStack(spacing: 8) {
            Button("Cancelar") {
                Task { await cancel() }
            }
            .pill(.text)
            .padding(.leading, -12)
            .disabled(busy != nil)
            .accessibilityIdentifier("two-factor-cancel")
            Spacer(minLength: 0)
            Button {
                Task { await confirm() }
            } label: {
                ButtonLabel(switching ? "Confirmar" : "Ativar", loading: busy == "confirm")
            }
            .pill(.filled)
            .disabled(setupCode.count < 6 || busy != nil)
            .accessibilityIdentifier("two-factor-confirm")
        }
    }

    private func load() async {
        do {
            profile = try await app.api.profile()
            error = nil
        } catch {
            self.error = app.message(for: error)
        }
    }

    private func start(_ method: String) async {
        busy = method
        defer { busy = nil }
        do {
            let result = try await app.api.startTwoFactor(method: method)
            begin(result)
        } catch {
            app.show(error)
        }
    }

    private func begin(_ result: ProfileResult) {
        profile = result.profile
        setupCode = ""
        setupError = nil
        withAnimation { setup = result.setup }
        if let message = result.message {
            app.show(message: message)
        }
    }

    private func resend() async {
        guard let setup else { return }
        busy = "resend"
        defer { busy = nil }
        do {
            let result = try await app.api.startTwoFactor(method: setup.method)
            profile = result.profile
            self.setup = result.setup ?? setup
            resendRound += 1
            if let message = result.message {
                app.show(message: message)
            }
        } catch {
            app.show(error)
        }
    }

    private func confirm() async {
        setupError = nil
        busy = "confirm"
        defer { busy = nil }
        do {
            let result = try await app.api.confirmTwoFactor(code: setupCode)
            profile = result.profile
            withAnimation {
                setup = nil
                recoveryCodes = result.recoveryCodes
            }
            setupCode = ""
            if let message = result.message {
                app.show(message: message)
            }
        } catch {
            app.message(for: error)
            let fields = FieldErrors(error)
            setupError = fields["code"] ?? fields.general
        }
    }

    private func cancel() async {
        busy = "cancel"
        defer { busy = nil }
        let result = try? await app.api.cancelTwoFactorSetup()
        if let result {
            profile = result.profile
        }
        withAnimation { setup = nil }
        setupCode = ""
        setupError = nil
    }

    /// O resultado da folha do código atual: a forma nova para confirmar, os códigos novos ou a verificação desativada.
    private func handle(_ result: ProfileResult, after action: TwoFactorAction) {
        profile = result.profile
        switch action {
        case .switchTo:
            begin(result)
        case .regenerate:
            withAnimation { recoveryCodes = result.recoveryCodes }
            if let message = result.message {
                app.show(message: message)
            }
        case .disable:
            withAnimation {
                setup = nil
                recoveryCodes = []
            }
            if let message = result.message {
                app.show(message: message)
            }
        }
    }
}

/// Os códigos de recuperação, mostrados uma vez só: a lista, Copiar, Compartilhar e Já guardei.
struct RecoveryCodesCard: View {
    @Environment(AppModel.self) private var app
    let codes: [String]
    let done: () -> Void

    init(codes: [String], done: @escaping () -> Void) {
        self.codes = codes
        self.done = done
    }

    private var text: String { codes.joined(separator: "\n") }

    var body: some View {
        ContentCard("Códigos de recuperação") {
            VStack(alignment: .leading, spacing: 16) {
                Callout("Guarde estes códigos num lugar seguro: eles aparecem só agora. Cada um vale uma vez para entrar se você ficar sem o código.", tone: .warning)
                LazyVGrid(columns: [GridItem(.flexible()), GridItem(.flexible())], alignment: .leading, spacing: 8) {
                    ForEach(codes, id: \.self) { code in
                        Text(code)
                            .font(.callout.monospaced())
                            .foregroundStyle(Theme.onSurface)
                            .textSelection(.enabled)
                    }
                }
                .padding(12)
                .background(RoundedRectangle(cornerRadius: Theme.Radius.sm, style: .continuous).fill(Theme.surfaceLow))
                .accessibilityElement(children: .combine)
                .accessibilityIdentifier("recovery-codes")
                HStack(spacing: 8) {
                    Button {
                        SecretClipboard.copy(text)
                        app.show(message: "Códigos copiados. Cole em até 2 minutos.")
                    } label: {
                        ButtonLabel("Copiar", symbol: "doc.on.doc")
                    }
                    .pill(.outlined, compact: true)
                    .accessibilityIdentifier("recovery-copy")
                    ShareLink(item: text) {
                        ButtonLabel("Compartilhar", symbol: "square.and.arrow.up")
                    }
                    .pill(.outlined, compact: true)
                    .accessibilityIdentifier("recovery-share")
                    Spacer(minLength: 0)
                }
                Button("Já guardei", action: done)
                    .pill(.filled, fullWidth: true)
                    .accessibilityIdentifier("recovery-done")
            }
        }
    }
}

/// O código atual para trocar a forma, gerar novos códigos ou desativar; quem usa o WhatsApp pede o código por lá. Sem o
/// celular ou o app autenticador, vale um código de recuperação (como no site e no Android).
struct TwoFactorCodeSheet: View {
    @Environment(AppModel.self) private var app
    @Environment(\.dismiss) private var dismiss
    let action: TwoFactorAction
    let usesWhatsApp: Bool
    let done: (ProfileResult) -> Void
    @State private var code = ""
    @State private var error: String?
    @State private var busy = false
    @State private var sendingCode = false
    @State private var recovery = false

    init(action: TwoFactorAction, usesWhatsApp: Bool, done: @escaping (ProfileResult) -> Void) {
        self.action = action
        self.usesWhatsApp = usesWhatsApp
        self.done = done
    }

    var body: some View {
        SheetForm(title: action.title, confirmTitle: action.confirmTitle, confirmIdentifier: "two-factor-action-confirm", enabled: recovery ? !code.trimmingCharacters(in: .whitespaces).isEmpty : code.count >= 6, busy: busy, destructive: action.id == TwoFactorAction.disable.id) {
            Task { await run() }
        } content: {
            Text(action.explanation)
                .font(.subheadline)
                .foregroundStyle(Theme.onSurfaceVariant)
                .fixedSize(horizontal: false, vertical: true)
            Text(recovery ? "Digite um dos seus códigos de recuperação. Ele deixa de valer depois de usado." : usesWhatsApp ? "Digite o código de 6 dígitos que chega pelo WhatsApp." : "Digite o código de 6 dígitos do app autenticador.")
                .font(.subheadline.weight(.medium))
                .foregroundStyle(Theme.onSurface)
                .fixedSize(horizontal: false, vertical: true)
            if recovery {
                OutlinedField("Código de recuperação", text: $code, error: error, content: .oneTimeCode, capitalization: .never, identifier: "two-factor-recovery-code")
                    .autocorrectionDisabled()
            } else {
                VerificationCodeField(code: $code, error: error, identifier: "two-factor-current-code")
            }
            Button {
                recovery.toggle()
                code = ""
                error = nil
            } label: {
                ButtonLabel(recovery ? (usesWhatsApp ? "Usar o código do WhatsApp" : "Usar o código do app autenticador") : "Usar um código de recuperação", symbol: "key")
            }
            .pill(.text)
            .padding(.leading, -12)
            .accessibilityIdentifier("two-factor-use-recovery")
            if usesWhatsApp && !recovery {
                Button {
                    Task { await sendCode() }
                } label: {
                    ButtonLabel("Enviar código pelo WhatsApp", symbol: "brand-whatsapp", loading: sendingCode)
                }
                .pill(.text)
                .padding(.leading, -12)
                .disabled(sendingCode)
                .accessibilityIdentifier("two-factor-send-code")
            }
        }
    }

    private func sendCode() async {
        sendingCode = true
        defer { sendingCode = false }
        do {
            app.show(message: try await app.api.sendTwoFactorCode())
        } catch {
            self.error = FieldErrors(error)["code"] ?? app.message(for: error)
        }
    }

    /// O que vai ao servidor: os 6 dígitos ou o código de recuperação sem os espaços das pontas.
    private var entered: String { code.trimmingCharacters(in: .whitespacesAndNewlines) }

    private func run() async {
        error = nil
        busy = true
        defer { busy = false }
        do {
            let result: ProfileResult
            switch action {
            case .switchTo(let method):
                result = try await app.api.startTwoFactor(method: method, code: entered)
            case .regenerate:
                result = try await app.api.regenerateRecoveryCodes(code: entered)
            case .disable:
                result = try await app.api.disableTwoFactor(code: entered)
            }
            done(result)
            dismiss()
        } catch {
            app.message(for: error)
            let fields = FieldErrors(error)
            self.error = fields["code"] ?? fields.general
        }
    }
}

/// Alterar senha, numa folha: a atual, a nova e a confirmação; "Não sabe a senha atual?" manda o link por e-mail.
struct PasswordSheet: View {
    @Environment(AppModel.self) private var app
    @Environment(\.dismiss) private var dismiss
    @State private var current = ""
    @State private var password = ""
    @State private var confirmation = ""
    @State private var errors = FieldErrors()
    @State private var saving = false
    @State private var sendingLink = false
    @State private var linkMessage: String?

    var body: some View {
        SheetForm(title: "Alterar senha", confirmTitle: "Salvar", confirmIdentifier: "password-save", enabled: !current.isEmpty && password.count >= 6 && !confirmation.isEmpty, busy: saving) {
            Task { await save() }
        } content: {
            if let message = errors.general {
                Callout(message)
            }
            if let linkMessage {
                Callout(linkMessage, tone: .success)
            }
            OutlinedField("Senha atual", text: $current, error: errors["current_password"], secure: true, content: .password, identifier: "password-current")
            Button {
                Task { await sendLink() }
            } label: {
                ButtonLabel("Não sabe a senha atual?", loading: sendingLink)
            }
            .pill(.text)
            .padding(.leading, -12)
            .padding(.top, -8)
            .disabled(sendingLink)
            .accessibilityIdentifier("password-link")
            OutlinedField("Senha nova", text: $password, supporting: "Pelo menos 6 caracteres.", error: errors["password"], secure: true, content: .newPassword, identifier: "password-new")
            OutlinedField("Confirme a senha nova", text: $confirmation, error: errors["password_confirmation"], secure: true, content: .newPassword, identifier: "password-confirmation")
        }
    }

    private func save() async {
        errors = FieldErrors()
        guard password == confirmation else {
            errors.values["password_confirmation"] = "As senhas não conferem."
            return
        }
        saving = true
        defer { saving = false }
        do {
            let message = try await app.api.changePassword(current: current, password: password, confirmation: confirmation)
            app.show(message: message)
            dismiss()
        } catch {
            app.message(for: error)
            errors = FieldErrors(error)
        }
    }

    private func sendLink() async {
        sendingLink = true
        defer { sendingLink = false }
        do {
            linkMessage = try await app.api.sendPasswordLink()
        } catch {
            app.message(for: error)
            errors = FieldErrors(error)
        }
    }
}

/// Folha de formulário (raio 28, no card): o X e o título na barra, a ação principal à direita e o conteúdo com os campos.
struct SheetForm<Content: View>: View {
    let title: String
    let confirmTitle: String
    var confirmIdentifier: String
    var enabled = true
    var busy = false
    var destructive = false
    let confirm: () -> Void
    @ViewBuilder let content: () -> Content
    @Environment(\.dismiss) private var dismiss

    init(title: String, confirmTitle: String, confirmIdentifier: String, enabled: Bool = true, busy: Bool = false, destructive: Bool = false, confirm: @escaping () -> Void, @ViewBuilder content: @escaping () -> Content) {
        self.title = title
        self.confirmTitle = confirmTitle
        self.confirmIdentifier = confirmIdentifier
        self.enabled = enabled
        self.busy = busy
        self.destructive = destructive
        self.confirm = confirm
        self.content = content
    }

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: 16) {
                    content()
                }
                .padding(.horizontal, 24)
                .padding(.top, 8)
                .padding(.bottom, 32)
            }
            .scrollDismissesKeyboard(.interactively)
            .background(Theme.card)
            .navigationTitle(title)
            .navigationBarTitleDisplayMode(.inline)
            .toolbarBackground(Theme.card, for: .navigationBar)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button {
                        dismiss()
                    } label: {
                        Image(systemName: "xmark")
                    }
                    .accessibilityLabel("Cancelar")
                }
                ToolbarItem(placement: .confirmationAction) {
                    if busy {
                        ProgressView()
                    } else {
                        Button(confirmTitle, action: confirm)
                            .fontWeight(.semibold)
                            .tint(destructive ? Theme.danger : Theme.accent)
                            .disabled(!enabled)
                            .accessibilityIdentifier(confirmIdentifier)
                    }
                }
            }
        }
        .tint(Theme.accent)
        .interactiveDismissDisabled(busy)
        .presentationCornerRadius(Theme.Radius.xl)
        .presentationBackground(Theme.card)
    }
}

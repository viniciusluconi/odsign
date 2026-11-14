import AuthenticationServices
import ODSignCore
import SwiftUI

/// Login: abre a página segura do ODSign no navegador do sistema (mesmo e-mail e senha da conta, ou código por SMS) e
/// volta ao app. Sem cadastro nem compra no app (regras da App Store; ver docs/estrategia-app-ios.md).
struct LoginView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.webAuthenticationSession) private var webAuthenticationSession
    @State private var page: WebPage?

    var body: some View {
        VStack(spacing: 0) {
            Spacer(minLength: 24)
            Image("LogoHorizontal")
                .resizable()
                .scaledToFit()
                .frame(height: 40)
                .accessibilityLabel("ODSign")
                .padding(.bottom, 40)
            VStack(spacing: 12) {
                Text("Seus documentos assinados, onde você estiver")
                    .font(Theme.display(28, relativeTo: .largeTitle))
                    .foregroundStyle(Theme.ink900)
                    .multilineTextAlignment(.center)
                Text("Envie para assinatura, acompanhe cada destinatário e compartilhe o documento assinado com a trilha completa.")
                    .font(Theme.body(16))
                    .foregroundStyle(Theme.ink700)
                    .multilineTextAlignment(.center)
            }
            .padding(.horizontal, 8)
            featureList
                .padding(.top, 32)
            Spacer(minLength: 24)
            if let error = app.loginError {
                NoticeBanner(message: error)
                    .padding(.bottom, 16)
            }
            Button {
                Task { await app.signIn(with: webAuthenticationSession) }
            } label: {
                if app.signingIn {
                    ProgressView().tint(.white)
                } else {
                    Text("Entrar")
                }
            }
            .buttonStyle(PrimaryButtonStyle())
            .disabled(app.signingIn)
            .accessibilityIdentifier("login-button")
            Text("Você entra pela página segura do ODSign, com o mesmo e-mail e senha da sua conta.")
                .font(Theme.label(13, relativeTo: .footnote))
                .foregroundStyle(Theme.ink500)
                .multilineTextAlignment(.center)
                .padding(.top, 12)
            Button("Precisa de ajuda para entrar?") {
                page = WebPage(url: URL(string: "https://docs.odsign.com.br")!)
            }
            .font(Theme.label(14))
            .foregroundStyle(Theme.accent)
            .padding(.top, 8)
        }
        .padding(.horizontal, 24)
        .padding(.bottom, 16)
        .frame(maxWidth: 520)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(Color.white.ignoresSafeArea())
        .sheet(item: $page) { page in
            SafariView(url: page.url).ignoresSafeArea()
        }
    }

    private var featureList: some View {
        VStack(alignment: .leading, spacing: 14) {
            feature("send", "Envie PDFs e fotos de documentos por e-mail, WhatsApp ou SMS")
            feature("notifications", "Saiba na hora quando alguém assinar")
            feature("verified", "Baixe o documento assinado com a trilha de assinaturas")
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }

    private func feature(_ icon: String, _ text: String) -> some View {
        HStack(alignment: .top, spacing: 12) {
            Icon(icon, size: 20)
                .foregroundStyle(Theme.accent)
                .frame(width: 36, height: 36)
                .background(Circle().fill(Theme.nevoa))
            Text(text)
                .font(Theme.body(15))
                .foregroundStyle(Theme.ink900)
                .frame(maxWidth: .infinity, alignment: .leading)
                .padding(.top, 7)
        }
    }
}

/// Conta ou usuário parado: sem caminho de contratação (o app não vende), só o aviso para falar com o administrador.
struct InactiveView: View {
    @Environment(AppModel.self) private var app
    let message: String
    @State private var retrying = false

    init(message: String) {
        self.message = message
    }

    var body: some View {
        VStack(spacing: 20) {
            Spacer()
            Icon("lock", size: 48)
                .foregroundStyle(Theme.ink500)
            Text("Acesso suspenso")
                .font(Theme.display(26))
                .foregroundStyle(Theme.ink900)
            Text(message)
                .font(Theme.body(16))
                .foregroundStyle(Theme.ink700)
                .multilineTextAlignment(.center)
            Spacer()
            Button {
                retrying = true
                Task {
                    await app.retryInactive()
                    retrying = false
                }
            } label: {
                if retrying { ProgressView().tint(.white) } else { Text("Tentar de novo") }
            }
            .buttonStyle(PrimaryButtonStyle())
            Button("Sair desta conta") {
                Task { await app.signOut() }
            }
            .buttonStyle(SecondaryButtonStyle())
        }
        .padding(24)
        .background(Color.white.ignoresSafeArea())
    }
}

/// Bloqueio por Face ID (opcional, em Conta): aparece ao abrir o app depois de um tempo fora.
struct LockView: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        VStack(spacing: 20) {
            Spacer()
            Image("Symbol")
                .resizable()
                .scaledToFit()
                .frame(width: 64, height: 64)
                .accessibilityHidden(true)
            Text("ODSign bloqueado")
                .font(Theme.display(24))
                .foregroundStyle(Theme.ink900)
            Text("Use o \(app.biometryName) para ver os seus envelopes.")
                .font(Theme.body(16))
                .foregroundStyle(Theme.ink700)
                .multilineTextAlignment(.center)
            Spacer()
            Button("Desbloquear") {
                Task { await app.unlock() }
            }
            .buttonStyle(PrimaryButtonStyle())
        }
        .padding(24)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(Color.white.ignoresSafeArea())
        .task { await app.unlock() }
    }
}

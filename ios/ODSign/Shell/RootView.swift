import ODSignCore
import SwiftUI
import UIKit

/// Escolhe a tela pela sessão: abertura, boas-vindas (entrar e criar conta), conta parada, atualização ou a área da conta (com o
/// bloqueio pela biometria por cima, que o `LockWindow` leva também para cima das folhas e telas apresentadas). As
/// confirmações (alerta do sistema) e o aviso rápido ficam aqui, por cima de tudo.
struct RootView: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        @Bindable var app = app
        ZStack {
            switch app.state {
            case .launching:
                LaunchView()
            case .signedOut:
                WelcomeView()
            case .inactive(let message):
                InactiveView(message: message)
            case .updateRequired(let message):
                UpdateView(message: message)
            case .signedIn:
                WorkspaceView()
            }
            if app.isLocked && app.state == .signedIn {
                LockView()
                    .transition(.opacity)
                    .zIndex(1)
            }
        }
        .animation(.easeInOut(duration: 0.25), value: app.state)
        .animation(.easeInOut(duration: 0.2), value: app.isLocked)
        .toast($app.toast)
        .dialogAlert($app.dialog)
    }
}

/// A mesma imagem da tela de abertura do sistema (`UILaunchScreen`: o fundo e o símbolo de 96 pt, claro ou escuro).
struct LaunchView: View {
    var body: some View {
        ZStack {
            Color("LaunchBackground").ignoresSafeArea()
            Image("Symbol")
                .resizable()
                .scaledToFit()
                .frame(width: 96, height: 96)
                .accessibilityLabel("ODSign")
        }
    }
}

/// Conta ou usuário parado, no desenho da entrada: sem caminho de contratação (o app não vende), só o aviso para falar
/// com o administrador, Tentar de novo e Sair.
struct InactiveView: View {
    @Environment(AppModel.self) private var app
    let message: String

    var body: some View {
        AuthScreen(leading: .none, action: {}, icon: "lock", title: "Acesso suspenso", subtitle: message) {
            VStack(spacing: 12) {
                RetryButton(kind: .filled)
                Button("Sair desta conta") {
                    Task { await app.signOut() }
                }
                .pill(.outlined, fullWidth: true)
                .accessibilityIdentifier("inactive-sign-out")
            }
        }
    }
}

/// App abaixo da versão mínima: a loja resolve. Sem o Sair, que só faria a pessoa entrar de novo depois de atualizar.
struct UpdateView: View {
    @Environment(\.openURL) private var openURL
    let message: String

    var body: some View {
        AuthScreen(leading: .none, action: {}, icon: "arrow.down.circle", title: "Atualize o ODSign", subtitle: message) {
            VStack(spacing: 12) {
                Button("Atualizar") {
                    openURL(AppConfig.storeURL)
                }
                .pill(.filled, fullWidth: true)
                .accessibilityIdentifier("update-app")
                RetryButton(kind: .outlined)
            }
        }
    }
}

private struct RetryButton: View {
    @Environment(AppModel.self) private var app
    let kind: PillKind
    @State private var retrying = false

    init(kind: PillKind) {
        self.kind = kind
    }

    var body: some View {
        Button {
            retrying = true
            Task {
                await app.retryInactive()
                retrying = false
            }
        } label: {
            ButtonLabel("Tentar de novo", loading: retrying)
        }
        .pill(kind, fullWidth: true)
        .disabled(retrying)
        .accessibilityIdentifier("inactive-retry")
    }
}

/// Bloqueio pela biometria (opcional, em Configurações › Segurança), no desenho da entrada: aparece ao abrir o app depois
/// de um tempo fora.
struct LockView: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        AuthScreen(leading: .none, action: {}, icon: app.biometrySymbol, title: "ODSign bloqueado", subtitle: "Use o \(app.biometryName) para ver os seus envelopes.") {
            Button {
                Task { await app.unlock() }
            } label: {
                ButtonLabel("Desbloquear", symbol: app.biometrySymbol)
            }
            .pill(.filled, fullWidth: true)
            .accessibilityIdentifier("unlock")
        }
        .task { await app.unlock() }
    }
}

import ODSignCore
import SwiftUI

/// Escolhe a tela pela sessão: abertura, boas-vindas (entrar e criar conta), conta parada ou o app (com o bloqueio por Face ID por cima).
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
            case .signedIn:
                MainTabView()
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
    }
}

struct LaunchView: View {
    var body: some View {
        ZStack {
            Color.white.ignoresSafeArea()
            Image("Symbol")
                .resizable()
                .scaledToFit()
                .frame(width: 72, height: 72)
                .accessibilityLabel("ODSign")
        }
    }
}

/// Abas do app. "Enviar" não é uma tela: abre o envio de documento por cima e volta para a aba anterior.
struct MainTabView: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        @Bindable var app = app
        TabView(selection: $app.selectedTab) {
            HomeView()
                .tabItem { tabLabel("Início", icon: "House") }
                .tag(AppTab.home)
            EnvelopesView()
                .tabItem { tabLabel("Envelopes", icon: "FileText") }
                .tag(AppTab.envelopes)
            Color.clear
                .tabItem { Label { Text("Enviar") } icon: { Icon.image("Plus") } }
                .tag(AppTab.send)
                .accessibilityIdentifier("tab-send")
            NotificationsView()
                .tabItem { tabLabel("Notificações", icon: "Bell") }
                .badge(app.summary.unseen)
                .tag(AppTab.notifications)
            AccountView()
                .tabItem { tabLabel("Conta", icon: "CircleUser") }
                .tag(AppTab.account)
        }
        .onChange(of: app.selectedTab) { previous, current in
            if current == .send {
                app.selectedTab = previous == .send ? .home : previous
                app.startNewEnvelope()
            }
        }
        .sheet(item: $app.newEnvelope) { request in
            NewEnvelopeView(initialFile: request.file)
                .environment(app)
        }
    }

    /// Ícone em contorno nas duas situações, como no menu do site: a aba ativa se destaca pela cor.
    private func tabLabel(_ title: String, icon: String) -> some View {
        Label {
            Text(title)
        } icon: {
            Icon.image(icon)
        }
    }
}

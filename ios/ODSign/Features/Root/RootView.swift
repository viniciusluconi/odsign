import ODSignCore
import SwiftUI

/// Escolhe a tela pela sessão: abertura, login, conta parada ou o app (com o bloqueio por Face ID por cima).
struct RootView: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        @Bindable var app = app
        ZStack {
            switch app.state {
            case .launching:
                LaunchView()
            case .signedOut:
                LoginView()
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
                .tabItem { tabLabel("Início", icon: "home", tab: .home) }
                .tag(AppTab.home)
            EnvelopesView()
                .tabItem { tabLabel("Envelopes", icon: "description", tab: .envelopes) }
                .tag(AppTab.envelopes)
            Color.clear
                .tabItem { Label { Text("Enviar") } icon: { Image("ms-add") } }
                .tag(AppTab.send)
                .accessibilityIdentifier("tab-send")
            NotificationsView()
                .tabItem { tabLabel("Notificações", icon: "notifications", tab: .notifications) }
                .badge(app.summary.unseen)
                .tag(AppTab.notifications)
            AccountView()
                .tabItem { tabLabel("Conta", icon: "account_circle", tab: .account) }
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

    /// Ícone cheio na aba ativa (regra do menu do site).
    private func tabLabel(_ title: String, icon: String, tab: AppTab) -> some View {
        Label {
            Text(title)
        } icon: {
            Image(app.selectedTab == tab ? "ms-\(icon)-fill" : "ms-\(icon)")
        }
    }
}

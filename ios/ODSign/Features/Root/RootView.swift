import ODSignCore
import SwiftUI
import UIKit

/// Escolhe a tela pela sessão: abertura, boas-vindas (entrar e criar conta), conta parada ou o app (com o bloqueio por
/// Face ID por cima). As confirmações (alerta do sistema) e o aviso rápido (no vidro, no topo) ficam aqui, por cima de
/// tudo.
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

/// As quatro abas na barra de abas do sistema (no vidro no iOS 26), sempre inteira e com os ícones em contorno. Tocar
/// na aba que já está aberta volta ao começo dela. O envio de documento abre por cima, a partir do Início ou de Envelopes.
struct MainTabView: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        @Bindable var app = app
        TabView(selection: selection) {
            HomeView()
                .tabItem { OutlineLabel("Início", symbol: "house") }
                .tag(AppTab.home)
            EnvelopesView()
                .tabItem { OutlineLabel("Envelopes", symbol: "doc.text") }
                .tag(AppTab.envelopes)
            NotificationsView()
                .tabItem { OutlineLabel("Notificações", symbol: "bell") }
                .badge(app.summary.unseen)
                .tag(AppTab.notifications)
            AccountView()
                .tabItem { OutlineLabel("Conta", symbol: "person.crop.circle") }
                .tag(AppTab.account)
        }
        .fixedTabBar()
        .sheet(item: $app.newEnvelope) { request in
            NewEnvelopeView(initialFile: request.file)
                .environment(app)
        }
    }

    /// A aba escolhida; o toque na aba que já está aberta volta ao começo dela, como nos apps do sistema.
    private var selection: Binding<AppTab> {
        Binding {
            app.selectedTab
        } set: { tab in
            if tab == app.selectedTab {
                popToRoot(tab)
            }
            app.selectedTab = tab
        }
    }

    private func popToRoot(_ tab: AppTab) {
        switch tab {
        case .home: app.homePath = NavigationPath()
        case .envelopes: app.envelopesPath = NavigationPath()
        case .notifications: app.notificationsPath = NavigationPath()
        case .account: app.accountPath = NavigationPath()
        }
    }
}

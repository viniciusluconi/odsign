import Combine
import ODSignCore
import SwiftUI
import UIKit

/// Escolhe a tela pela sessão: abertura, boas-vindas (entrar e criar conta), conta parada ou o app (com o bloqueio por
/// Face ID por cima). As janelas de confirmação (M3) e o aviso rápido ficam aqui, por cima de tudo.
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
        .toast($app.toast, bottomInset: toastInset)
        .dialogHost($app.dialog)
    }

    /// O aviso rápido fica acima da barra de navegação de baixo quando ela está na tela.
    private var toastInset: CGFloat {
        app.state == .signedIn && !app.hidesNavigationBar ? Theme.navigationBarHeight + 12 : 16
    }
}

struct LaunchView: View {
    var body: some View {
        ZStack {
            Theme.surfaceContainerLowest.ignoresSafeArea()
            Image("Symbol")
                .resizable()
                .scaledToFit()
                .frame(width: 72, height: 72)
                .accessibilityLabel("ODSign")
        }
    }
}

/// Abas do app com a barra de navegação de baixo do M3 (no lugar da barra de abas do iOS, que fica escondida). "Enviar"
/// não é uma tela: abre o envio de documento por cima e a aba atual continua.
struct MainTabView: View {
    @Environment(AppModel.self) private var app
    @State private var keyboardVisible = false

    var body: some View {
        @Bindable var app = app
        TabView(selection: $app.selectedTab) {
            tab(HomeView(), .home)
            tab(EnvelopesView(), .envelopes)
            tab(Color.clear, .send)
            tab(NotificationsView(), .notifications)
            tab(AccountView(), .account)
        }
        .onChange(of: app.selectedTab) { previous, current in
            if current == .send {
                app.selectedTab = previous == .send ? .home : previous
                app.startNewEnvelope()
            }
        }
        .onReceive(NotificationCenter.default.publisher(for: UIResponder.keyboardWillShowNotification)) { _ in
            keyboardVisible = true
        }
        .onReceive(NotificationCenter.default.publisher(for: UIResponder.keyboardWillHideNotification)) { _ in
            keyboardVisible = false
        }
        .sheet(item: $app.newEnvelope) { request in
            NewEnvelopeView(initialFile: request.file)
                .environment(app)
                .font(.m3(.bodyLarge))
        }
    }

    /// Cada aba esconde a barra do iOS (aplicado fora da pilha de navegação, vale para todas as telas dela) e leva a
    /// barra do M3 embaixo, menos com o teclado aberto ou na conversa do Atendimento.
    private func tab<Content: View>(_ content: Content, _ tab: AppTab) -> some View {
        content
            .toolbar(.hidden, for: .tabBar)
            .safeAreaInset(edge: .bottom, spacing: 0) {
                if !keyboardVisible && !app.hidesNavigationBar {
                    navigationBar
                }
            }
            .tag(tab)
    }

    private var navigationBar: some View {
        BottomNavigationBar(items: [
            NavigationBarItem(id: .home, title: "Início", icon: "House", identifier: "tab-home"),
            NavigationBarItem(id: .envelopes, title: "Envelopes", icon: "FileText", identifier: "tab-envelopes"),
            NavigationBarItem(id: .send, title: "Enviar", icon: "Plus", identifier: "tab-send"),
            NavigationBarItem(id: .notifications, title: "Notificações", icon: "Bell", badge: app.summary.unseen, identifier: "tab-notifications"),
            NavigationBarItem(id: .account, title: "Conta", icon: "CircleUser", identifier: "tab-account"),
        ], selected: app.selectedTab) { tab in
            if tab == .send {
                app.startNewEnvelope()
            } else if tab == app.selectedTab {
                popToRoot(tab)
            } else {
                app.selectedTab = tab
            }
        }
    }

    /// Tocar na aba que já está aberta volta ao começo dela, como na barra de abas do iOS.
    private func popToRoot(_ tab: AppTab) {
        switch tab {
        case .home: app.homePath = NavigationPath()
        case .envelopes: app.envelopesPath = NavigationPath()
        case .notifications: app.notificationsPath = NavigationPath()
        case .account: app.accountPath = NavigationPath()
        case .send: break
        }
    }
}

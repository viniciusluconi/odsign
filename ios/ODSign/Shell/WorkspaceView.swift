import ODSignCore
import SwiftUI
import UIKit

/// A área da conta no layout do web (16/12/2026): a gaveta lateral à esquerda, o cabeçalho único em cima e, embaixo dele,
/// a página escolhida na gaveta com as telas empilhadas pela navegação do sistema. Preparar abre em tela cheia por
/// cima; as páginas da web (ajuda, termos, perfil no site) abrem no Safari do app.
struct WorkspaceView: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        @Bindable var app = app
        DrawerContainer(isOpen: $app.isDrawerOpen, edgeEnabled: app.path.isEmpty) {
            DrawerView()
        } content: {
            VStack(spacing: 0) {
                // Acima da pilha: o que rola para fora da página nunca fica por cima do cabeçalho.
                AppHeader()
                    .zIndex(1)
                NavigationStack(path: $app.path) {
                    root
                        .navigationDestination(for: AppRoute.self) { route in
                            screen(route)
                        }
                }
            }
            .background(Theme.canvas.ignoresSafeArea())
        }
        .fullScreenCover(item: $app.newEnvelope) { request in
            PrepareView(initialFiles: request.files)
                .environment(app)
        }
        .sheet(item: $app.webPage) { page in
            SafariView(url: page.url)
                .ignoresSafeArea()
        }
        .task {
            if app.home == nil {
                await app.loadHome()
            }
        }
    }

    @ViewBuilder
    private var root: some View {
        switch app.destination {
        case .home:
            HomeView()
        case .envelopes:
            EnvelopesView()
        case .settings:
            SettingsView()
        }
    }

    @ViewBuilder
    private func screen(_ route: AppRoute) -> some View {
        switch route {
        case .envelope(let id):
            EnvelopeDetailView(id: id)
        case .audit(let id):
            AuditView(id: id)
        case .notifications:
            NotificationsView()
        case .search:
            SearchView()
        case .settings(let section):
            SettingsSectionView(section: section)
        }
    }
}

// MARK: - Cabeçalho único

/// Uma barra só em todas as telas da conta, no canvas e sem título (a barra do web abaixo de 1024 px): o Menu (ou a seta
/// Voltar nas telas empilhadas) e o símbolo à esquerda; Pesquisar, Notificações com o número de não vistas e o perfil à
/// direita.
struct AppHeader: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        HStack(spacing: 0) {
            if app.path.isEmpty {
                IconButton("line.3.horizontal", label: "Menu", identifier: "menu-button") {
                    app.isDrawerOpen = true
                }
            } else {
                IconButton("chevron.backward", label: "Voltar", identifier: "header-back") {
                    app.goBack()
                }
            }
            Button {
                app.navigate(to: .home)
            } label: {
                BrandSymbol(size: 28)
                    .frame(width: 40, height: 48)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("ODSign, Início")
            .accessibilityIdentifier("header-brand")
            Spacer(minLength: 8)
            IconButton("magnifyingglass", label: "Pesquisar", identifier: "header-search") {
                app.push(.search)
            }
            IconButton("bell", label: "Notificações", identifier: "header-notifications", badge: app.summary.unseen) {
                app.openNotifications()
            }
            ProfileMenu()
        }
        .padding(.horizontal, 4)
        .frame(height: 56)
        .background(Theme.canvas)
        .animation(.easeOut(duration: 0.15), value: app.path.isEmpty)
    }
}

/// O avatar de 32 no botão de 40 e o menu do perfil: o nome e o e-mail no topo, Meu perfil, Segurança, Notificações,
/// Central de ajuda e Sair.
struct ProfileMenu: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        Menu {
            if let me = app.me {
                Section {
                    Button {
                        app.openSettings(.profile)
                    } label: {
                        Text(me.user.name)
                        Text(me.user.email)
                    }
                }
            }
            Section {
                Button {
                    app.openSettings(.profile)
                } label: {
                    Label("Meu perfil", systemImage: "person.crop.circle")
                }
                Button {
                    app.openSettings(.security)
                } label: {
                    Label("Segurança", systemImage: "lock")
                }
                Button {
                    app.openSettings(.notifications)
                } label: {
                    Label("Notificações", systemImage: "bell")
                }
                Button {
                    app.openWeb(app.me?.links.help)
                } label: {
                    Label("Central de ajuda", systemImage: "questionmark.circle")
                }
            }
            Section {
                Button(role: .destructive) {
                    app.confirmSignOut()
                } label: {
                    Label("Sair", systemImage: "rectangle.portrait.and.arrow.right")
                }
            }
        } label: {
            Avatar(app.me?.user.name ?? "", colorIndex: 0, size: 32)
                .frame(width: 48, height: 48)
                .contentShape(Rectangle())
        }
        .accessibilityLabel("Perfil")
        .accessibilityIdentifier("header-profile")
    }
}

// MARK: - Gaveta (o mecanismo)

/// Gaveta lateral própria, no estilo do app do Claude no iPhone (o iOS não tem gaveta do sistema): a página desliza para
/// a direita junto com a gaveta e escurece. Abre pelo botão Menu e pelo gesto da borda esquerda (só na página da gaveta;
/// nas telas empilhadas a borda volta, como no sistema); fecha tocando no fundo, arrastando para a esquerda e ao escolher.
struct DrawerContainer<Drawer: View, Content: View>: View {
    @Binding var isOpen: Bool
    var edgeEnabled: Bool
    @ViewBuilder let drawer: () -> Drawer
    @ViewBuilder let content: () -> Content

    @State private var drag: CGFloat = 0
    @State private var tracking = false

    init(isOpen: Binding<Bool>, edgeEnabled: Bool, @ViewBuilder drawer: @escaping () -> Drawer, @ViewBuilder content: @escaping () -> Content) {
        _isOpen = isOpen
        self.edgeEnabled = edgeEnabled
        self.drawer = drawer
        self.content = content
    }

    var body: some View {
        GeometryReader { proxy in
            let width = min(proxy.size.width * 0.85, 320)
            let offset = max(0, min(width, (isOpen ? width : 0) + drag))
            let progress = width > 0 ? offset / width : 0
            ZStack(alignment: .topLeading) {
                content()
                    .frame(width: proxy.size.width, height: proxy.size.height)
                    .offset(x: offset)
                    .accessibilityHidden(isOpen)
                if progress > 0 {
                    Theme.scrim
                        .opacity(progress)
                        .ignoresSafeArea()
                        .offset(x: offset)
                        .contentShape(Rectangle())
                        .onTapGesture { settle(open: false) }
                        .gesture(closeGesture(width))
                        .accessibilityElement()
                        .accessibilityLabel("Fechar o menu")
                        .accessibilityAddTraits(.isButton)
                        .accessibilityAction { settle(open: false) }
                        .accessibilityIdentifier("drawer-scrim")
                }
                drawer()
                    .frame(width: width)
                    .frame(maxHeight: .infinity)
                    .offset(x: offset - width)
                    .simultaneousGesture(closeGesture(width))
                    .accessibilityHidden(!isOpen)
                if edgeEnabled && !isOpen {
                    // A borda esquerda abaixo do cabeçalho (o botão Menu continua inteiro).
                    Color.clear
                        .frame(width: 16)
                        .frame(maxHeight: .infinity)
                        .padding(.top, 56)
                        .contentShape(Rectangle())
                        .gesture(openGesture(width))
                        .accessibilityHidden(true)
                }
            }
            .animation(.spring(response: 0.34, dampingFraction: 0.9), value: isOpen)
        }
        .sensoryFeedback(.impact(weight: .light), trigger: isOpen)
    }

    private func openGesture(_ width: CGFloat) -> some Gesture {
        DragGesture(minimumDistance: 8, coordinateSpace: .global)
            .onChanged { value in
                drag = max(0, value.translation.width)
            }
            .onEnded { value in
                settle(open: value.translation.width > width / 3 || value.predictedEndTranslation.width > width / 2)
            }
    }

    private func closeGesture(_ width: CGFloat) -> some Gesture {
        DragGesture(minimumDistance: 12, coordinateSpace: .global)
            .onChanged { value in
                if !tracking {
                    // Só o arrasto para os lados fecha (rolar a gaveta não).
                    guard abs(value.translation.width) > abs(value.translation.height) else { return }
                    tracking = true
                }
                drag = min(0, value.translation.width)
            }
            .onEnded { value in
                let close = tracking && (value.translation.width < -width / 3 || value.predictedEndTranslation.width < -width / 2)
                tracking = false
                settle(open: !close)
            }
    }

    private func settle(open: Bool) {
        withAnimation(.spring(response: 0.34, dampingFraction: 0.9)) {
            isOpen = open
            drag = 0
        }
    }
}

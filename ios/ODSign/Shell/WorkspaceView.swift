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
        DrawerContainer(isOpen: $app.isDrawerOpen, edgeEnabled: app.path.isEmpty, onClosed: { app.drawerDidClose() }) {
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
        .fullScreenCover(item: $app.newEnvelope, onDismiss: { app.envelopeClosed() }) { request in
            PrepareView(model: request.model)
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
        case .whatsapp:
            WhatsAppAcceptView()
        case .templates:
            TemplatesView()
        case .contacts:
            ContactsView()
        case .reports:
            ReportsView()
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
        case .template(let id):
            TemplateDetailView(id: id)
        case .useTemplate(let id):
            UseTemplateView(id: id)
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
/// a direita junto com a gaveta e escurece na mesma proporção. Abre pelo botão Menu e pelo gesto da borda esquerda (só na
/// página da gaveta; nas telas empilhadas a borda volta, como no sistema); fecha tocando no fundo, arrastando para a
/// esquerda e ao escolher. No arrasto, a gaveta e a página acompanham o dedo; ao soltar, terminam o caminho com uma mola
/// sem repique (com Reduzir movimento, uma transição curta, sem a mola). `onClosed` avisa quando a gaveta acabou de
/// fechar: a escolha feita nela só troca a página nessa hora.
struct DrawerContainer<Drawer: View, Content: View>: View {
    @Binding var isOpen: Bool
    var edgeEnabled: Bool
    var onClosed: () -> Void
    @ViewBuilder let drawer: () -> Drawer
    @ViewBuilder let content: () -> Content

    @Environment(\.accessibilityReduceMotion) private var reduceMotion
    /// Quanto a gaveta está para fora, de 0 (fechada) à largura dela (aberta).
    @State private var position: CGFloat = 0
    @State private var width: CGFloat = 320
    /// O arrasto em andamento: a posição de onde começou e se é para os lados (rolar a gaveta não fecha).
    @State private var dragOrigin: CGFloat?
    @State private var horizontal: Bool?

    init(isOpen: Binding<Bool>, edgeEnabled: Bool, onClosed: @escaping () -> Void = {}, @ViewBuilder drawer: @escaping () -> Drawer, @ViewBuilder content: @escaping () -> Content) {
        _isOpen = isOpen
        self.edgeEnabled = edgeEnabled
        self.onClosed = onClosed
        self.drawer = drawer
        self.content = content
    }

    /// 85% da tela até 320.
    static func drawerWidth(_ screen: CGFloat) -> CGFloat {
        min(screen * 0.85, 320)
    }

    var body: some View {
        GeometryReader { proxy in
            let offset = min(max(position, 0), width)
            let progress = width > 0 ? offset / width : 0
            ZStack(alignment: .topLeading) {
                // O fundo da gaveta por baixo de tudo, de ponta a ponta: nenhuma faixa vazia aparece no movimento.
                Theme.card
                    .ignoresSafeArea()
                content()
                    .frame(width: proxy.size.width, height: proxy.size.height)
                    .offset(x: offset)
                    .accessibilityHidden(isOpen)
                Theme.scrim
                    .opacity(progress)
                    .ignoresSafeArea()
                    .offset(x: offset)
                    .contentShape(Rectangle())
                    .allowsHitTesting(progress > 0)
                    .onTapGesture { settle(open: false) }
                    .gesture(closeGesture)
                    .accessibilityElement()
                    .accessibilityLabel("Fechar o menu")
                    .accessibilityAddTraits(.isButton)
                    .accessibilityAction { settle(open: false) }
                    .accessibilityHidden(!isOpen)
                    .accessibilityIdentifier("drawer-scrim")
                drawer()
                    .frame(width: width)
                    .frame(maxHeight: .infinity)
                    .background(alignment: .leading) {
                        UnevenRoundedRectangle(bottomTrailingRadius: Theme.Radius.lg, topTrailingRadius: Theme.Radius.lg, style: .continuous)
                            .fill(Theme.card)
                            .ignoresSafeArea()
                    }
                    .offset(x: offset - width)
                    .simultaneousGesture(closeGesture)
                    .accessibilityHidden(!isOpen)
                if edgeEnabled && !isOpen {
                    // A borda esquerda abaixo do cabeçalho (o botão Menu continua inteiro).
                    Color.clear
                        .frame(width: 20)
                        .frame(maxHeight: .infinity)
                        .padding(.top, 56)
                        .contentShape(Rectangle())
                        .gesture(openGesture)
                        .accessibilityHidden(true)
                }
            }
            .onAppear {
                width = Self.drawerWidth(proxy.size.width)
                position = isOpen ? width : 0
            }
            .onChange(of: proxy.size.width) { _, screen in
                width = Self.drawerWidth(screen)
                if dragOrigin == nil {
                    position = isOpen ? width : 0
                }
            }
        }
        .onChange(of: isOpen) { _, open in
            move(open: open)
        }
        .sensoryFeedback(.impact(weight: .light), trigger: isOpen)
    }

    /// Abrir pela borda: a gaveta sai junto com o dedo.
    private var openGesture: some Gesture {
        DragGesture(minimumDistance: 8, coordinateSpace: .global)
            .onChanged { value in
                if dragOrigin == nil {
                    dragOrigin = 0
                }
                position = min(width, max(0, value.translation.width))
            }
            .onEnded { value in
                dragOrigin = nil
                settle(open: value.translation.width > width / 3 || value.predictedEndTranslation.width > width / 2)
            }
    }

    /// Fechar arrastando a gaveta ou o fundo para a esquerda: a página volta junto com o dedo.
    private var closeGesture: some Gesture {
        DragGesture(minimumDistance: 12, coordinateSpace: .global)
            .onChanged { value in
                if horizontal == nil {
                    horizontal = abs(value.translation.width) > abs(value.translation.height)
                }
                guard horizontal == true else { return }
                if dragOrigin == nil {
                    dragOrigin = position
                }
                position = max(0, min(width, (dragOrigin ?? width) + value.translation.width))
            }
            .onEnded { value in
                let tracked = horizontal == true
                horizontal = nil
                dragOrigin = nil
                guard tracked else { return }
                settle(open: !(value.translation.width < -width / 3 || value.predictedEndTranslation.width < -width / 2))
            }
    }

    /// Termina o gesto: troca o estado (e o `onChange` anima) ou volta ao lugar, se o estado não mudou.
    private func settle(open: Bool) {
        if open == isOpen {
            move(open: open)
        } else {
            isOpen = open
        }
    }

    /// Leva a gaveta ao fim do caminho, de onde estiver (o dedo ou o meio de outra animação), e avisa quando fechou.
    private func move(open: Bool) {
        let target = open ? width : 0
        let animation: Animation = reduceMotion ? .easeOut(duration: 0.2) : .spring(response: 0.32, dampingFraction: 1)
        withAnimation(animation, completionCriteria: .logicallyComplete) {
            position = target
        } completion: {
            if !isOpen && !open {
                onClosed()
            }
        }
    }
}

import ODSignCore
import SwiftUI
import UIKit
import UserNotifications

/// Conta: quem está no app, o painel Super Administrador (só para o Superadmin completo), bloqueio com Face ID, notificações, ajuda e documentos legais, sair e excluir a conta.
/// Sem plano, preço ou contratação (o app é igual para todos; ver docs/estrategia-app-ios.md). Cartões do M3 com itens
/// de lista e o interruptor do M3.
struct AccountView: View {
    @Environment(AppModel.self) private var app
    @State private var page: WebPage?
    @State private var pushStatus: UNAuthorizationStatus = .notDetermined

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.accountPath) {
            ScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    if let me = app.me {
                        profile(me)
                        if me.user.superadmin {
                            section(nil, footer: "Resumo, contas, usuários e atendimento da plataforma.") {
                                NavigationLink {
                                    SuperadminView()
                                } label: {
                                    ListItem("Super Administrador", icon: "ShieldCheck", iconTint: Theme.primary) {
                                        ListChevron()
                                    }
                                }
                                .buttonStyle(.listRow)
                                .accessibilityIdentifier("superadmin")
                            }
                        }
                    }
                    section("Segurança", footer: "Pede o \(app.biometryName) ao voltar para o app depois de 30 segundos fora.") {
                        Toggle(isOn: $app.lockEnabled) {
                            HStack(spacing: 16) {
                                ListItemIcon(name: "Lock")
                                Text("Bloquear com \(app.biometryName)")
                                    .textStyle(.bodyLarge)
                                    .foregroundStyle(Theme.onSurface)
                            }
                        }
                        .toggleStyle(.m3)
                        .padding(.horizontal, 16)
                        .padding(.vertical, 8)
                        .frame(minHeight: 56)
                    }
                    section("Notificações", footer: "Os avisos seguem as suas preferências em Configurações › Notificações do ODSign.") {
                        ListItem("Notificações no iPhone", icon: "Bell") {
                            Text(pushLabel)
                                .textStyle(.labelLarge)
                                .foregroundStyle(pushStatus == .authorized ? Theme.seal : Theme.onSurfaceVariant)
                        }
                        if pushStatus == .denied {
                            ListDivider(inset: 56)
                            Button("Ativar nos Ajustes do iPhone") {
                                if let url = URL(string: UIApplication.openSettingsURLString) {
                                    UIApplication.shared.open(url)
                                }
                            }
                            .buttonStyle(.m3(.text))
                            .padding(.leading, 44)
                            .frame(maxWidth: .infinity, alignment: .leading)
                        } else if pushStatus == .notDetermined {
                            ListDivider(inset: 56)
                            Button("Ativar notificações") {
                                Task {
                                    await app.requestPushPermission()
                                    await refreshPushStatus()
                                }
                            }
                            .buttonStyle(.m3(.text))
                            .padding(.leading, 44)
                            .frame(maxWidth: .infinity, alignment: .leading)
                        }
                    }
                    section("Ajuda e informações") {
                        linkRow("Central de ajuda", icon: "CircleHelp", url: app.me?.links.help)
                        ListDivider(inset: 56)
                        linkRow("Termos de uso", icon: "FileBadge", url: app.me?.links.terms)
                        ListDivider(inset: 56)
                        linkRow("Política de privacidade", icon: "ShieldLock", url: app.me?.links.privacy)
                    }
                    section(nil) {
                        Button {
                            app.dialog = DialogRequest(title: "Sair do ODSign neste iPhone?", message: "O aparelho é desconectado e deixa de receber as notificações.", icon: "LogOut", confirmTitle: "Sair", destructive: true) {
                                Task { await app.signOut() }
                            }
                        } label: {
                            ListItem("Sair", icon: "LogOut")
                        }
                        .buttonStyle(.listRow)
                        .accessibilityIdentifier("sign-out")
                        ListDivider(inset: 56)
                        NavigationLink {
                            DeleteAccountView()
                        } label: {
                            ListItem("Excluir minha conta", icon: "Trash2", iconTint: Theme.error, headlineColor: Theme.error) {
                                ListChevron()
                            }
                        }
                        .buttonStyle(.listRow)
                    }
                    Text("ODSign \(AppConfig.version) (\(AppConfig.build))")
                        .monospacedDigit()
                        .textStyle(.labelSmall)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .frame(maxWidth: .infinity, alignment: .center)
                }
                .padding(Theme.margin)
            }
            .background(Theme.surface)
            .navigationTitle("Conta")
            .navigationDestination(for: SuperadminRoute.self) { route in
                switch route {
                case .panel: SuperadminView()
                case .support: SupportListView()
                case .conversation(let id): SupportConversationView(id: id, title: "Conversa")
                }
            }
            .sheet(item: $page) { page in
                SafariView(url: page.url)
                    .ignoresSafeArea()
            }
            .task { await refreshPushStatus() }
        }
    }

    /// Quem está no app: avatar, nome (title-large), e-mail e o perfil na conta.
    private func profile(_ me: Me) -> some View {
        HStack(spacing: 16) {
            AvatarView(name: me.user.name, colorIndex: me.user.id, size: 56)
            VStack(alignment: .leading, spacing: 2) {
                Text(me.user.name)
                    .textStyle(.titleLarge)
                    .foregroundStyle(Theme.onSurface)
                Text(me.user.email)
                    .textStyle(.bodyMedium)
                    .foregroundStyle(Theme.onSurfaceVariant)
                Text([me.user.roleLabel, me.account.name].compactMap { $0 }.joined(separator: " · "))
                    .textStyle(.labelMedium)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
        }
        .m3Card()
    }

    /// Rótulo acima do cartão, o cartão com os itens e o texto de apoio embaixo.
    private func section<Content: View>(_ title: String?, footer: String? = nil, @ViewBuilder content: () -> Content) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            if let title {
                SectionHeader(title)
            }
            VStack(spacing: 0) {
                content()
            }
            .m3Card(padding: 0)
            .clipShape(RoundedRectangle(cornerRadius: Theme.Shape.medium))
            if let footer {
                Text(footer)
                    .textStyle(.bodySmall)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .padding(.horizontal, 16)
            }
        }
    }

    private var pushLabel: String {
        switch pushStatus {
        case .authorized, .provisional, .ephemeral: return "Ativadas"
        case .denied: return "Desativadas"
        default: return "Não ativadas"
        }
    }

    private func refreshPushStatus() async {
        pushStatus = await UNUserNotificationCenter.current().notificationSettings().authorizationStatus
    }

    private func linkRow(_ title: String, icon: String, url: String?) -> some View {
        Button {
            if let url, let link = URL(string: url) {
                page = WebPage(url: link)
            }
        } label: {
            ListItem(title, icon: icon) {
                Icon("ExternalLink", size: 20)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
        }
        .buttonStyle(.listRow)
    }
}

/// Excluir a conta (exigência da App Store): o pedido sai daqui; a equipe confirma por e-mail e exclui em até 15 dias.
struct DeleteAccountView: View {
    @Environment(AppModel.self) private var app
    @State private var reason = ""
    @State private var sending = false
    @State private var done: String?

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 24) {
                VStack(alignment: .leading, spacing: 12) {
                    Text("Ao pedir a exclusão, a equipe do ODSign exclui a sua conta e os seus dados pessoais e confirma pelo seu e-mail em até 15 dias.")
                    Text("Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei, como explica a Política de privacidade.")
                    if app.me?.user.isAdmin ?? false {
                        Text("Se você administra a conta da empresa, diga no motivo se ela também deve ser excluída.")
                    }
                }
                .textStyle(.bodyMedium)
                .foregroundStyle(Theme.onSurface)
                .fixedSize(horizontal: false, vertical: true)
                .m3Card()
                if let done {
                    NoticeBanner(message: done, tone: .info)
                } else {
                    OutlinedTextField("Conte por que quer excluir (opcional)", text: Binding(get: { reason }, set: { reason = String($0.prefix(500)) }), supporting: "\(reason.count)/500", lines: 2...5, identifier: "deletion-reason")
                        .environment(\.fieldContainer, Theme.surface)
                    Button {
                        app.dialog = DialogRequest(title: "Pedir a exclusão da conta?", message: "A equipe do ODSign confirma pelo seu e-mail antes de excluir.", icon: "Trash2", confirmTitle: "Pedir exclusão", destructive: true) {
                            Task { await send() }
                        }
                    } label: {
                        ButtonLabel("Pedir a exclusão da conta", loading: sending)
                    }
                    .buttonStyle(.m3(.filled, fullWidth: true, destructive: true))
                    .disabled(sending)
                    .accessibilityIdentifier("request-deletion")
                }
            }
            .padding(Theme.margin)
        }
        .background(Theme.surface)
        .navigationTitle("Excluir minha conta")
        .navigationBarTitleDisplayMode(.inline)
    }

    private func send() async {
        sending = true
        defer { sending = false }
        do {
            let text = reason.trimmingCharacters(in: .whitespacesAndNewlines)
            done = try await app.api.requestAccountDeletion(reason: text.isEmpty ? nil : text)
        } catch {
            app.show(error)
        }
    }
}

import ODSignCore
import SwiftUI
import UIKit
import UserNotifications

/// Conta, no desenho dos Ajustes do iPhone: quem está no app, o painel Super Administrador (só para o Superadmin
/// completo), bloqueio com Face ID, notificações, ajuda e documentos legais, sair e excluir a conta. Sem plano, preço ou
/// contratação (o app é igual para todos; ver docs/estrategia-app-ios.md).
struct AccountView: View {
    @Environment(AppModel.self) private var app
    @State private var page: WebPage?
    @State private var pushStatus: UNAuthorizationStatus = .notDetermined

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.accountPath) {
            List {
                if let me = app.me {
                    Section {
                        profile(me)
                    }
                    if me.user.superadmin {
                        Section {
                            NavigationLink {
                                SuperadminView()
                            } label: {
                                Label {
                                    Text("Super Administrador")
                                } icon: {
                                    IconTile("checkmark.shield.fill")
                                }
                            }
                            .accessibilityIdentifier("superadmin")
                        } footer: {
                            Text("Resumo, contas, usuários e atendimento da plataforma.")
                        }
                    }
                }
                Section {
                    Toggle(isOn: $app.lockEnabled) {
                        Label {
                            Text("Bloquear com \(app.biometryName)")
                        } icon: {
                            IconTile(app.biometrySymbol, tone: .success)
                        }
                    }
                    .accessibilityIdentifier("lock-toggle")
                } header: {
                    SectionHeader("Segurança")
                } footer: {
                    Text("Pede o \(app.biometryName) ao voltar para o app depois de 30 segundos fora.")
                }
                Section {
                    LabeledContent {
                        Text(pushLabel)
                            .foregroundStyle(pushStatus == .authorized ? Theme.seal : Color.secondary)
                    } label: {
                        Label {
                            Text("Notificações no iPhone")
                        } icon: {
                            IconTile("bell.badge.fill", tone: .danger)
                        }
                    }
                    if pushStatus == .denied {
                        Button("Ativar nos Ajustes do iPhone") {
                            if let url = URL(string: UIApplication.openSettingsURLString) {
                                UIApplication.shared.open(url)
                            }
                        }
                    } else if pushStatus == .notDetermined {
                        Button("Ativar notificações") {
                            Task {
                                await app.requestPushPermission()
                                await refreshPushStatus()
                            }
                        }
                    }
                } header: {
                    SectionHeader("Notificações")
                } footer: {
                    Text("Os avisos seguem as suas preferências em Configurações › Notificações do ODSign.")
                }
                Section {
                    linkRow("Central de ajuda", symbol: "questionmark.circle.fill", tone: .info, url: app.me?.links.help)
                    linkRow("Termos de uso", symbol: "doc.text.fill", tone: .neutral, url: app.me?.links.terms)
                    linkRow("Política de privacidade", symbol: "hand.raised.fill", tone: .accent, url: app.me?.links.privacy)
                } header: {
                    SectionHeader("Ajuda e informações")
                }
                Section {
                    Button(role: .destructive) {
                        app.dialog = DialogRequest(title: "Sair do ODSign neste iPhone?", message: "O aparelho é desconectado e deixa de receber as notificações.", confirmTitle: "Sair", destructive: true) {
                            Task { await app.signOut() }
                        }
                    } label: {
                        Text("Sair")
                            .foregroundStyle(Theme.danger)
                            .frame(maxWidth: .infinity)
                    }
                    .accessibilityIdentifier("sign-out")
                }
                Section {
                    NavigationLink {
                        DeleteAccountView()
                    } label: {
                        Text("Excluir minha conta")
                            .foregroundStyle(Theme.danger)
                    }
                    .accessibilityIdentifier("delete-account")
                } footer: {
                    Text("ODSign \(AppConfig.version) (\(AppConfig.build))")
                        .monospacedDigit()
                        .frame(maxWidth: .infinity)
                        .padding(.top, 12)
                }
            }
            .listStyle(.insetGrouped)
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
            .onReceive(NotificationCenter.default.publisher(for: UIApplication.willEnterForegroundNotification)) { _ in
                // Voltou dos Ajustes do iPhone: a situação das notificações pode ter mudado.
                Task { await refreshPushStatus() }
            }
        }
    }

    /// Quem está no app: o avatar, o nome, o e-mail e o perfil na conta (como o cartão do topo dos Ajustes).
    private func profile(_ me: Me) -> some View {
        HStack(spacing: 14) {
            AvatarView(name: me.user.name, colorIndex: me.user.id, size: 60)
            VStack(alignment: .leading, spacing: 2) {
                Text(me.user.name)
                    .font(.title3.weight(.semibold))
                    .lineLimit(2)
                Text(me.user.email)
                    .font(.subheadline)
                    .foregroundStyle(.secondary)
                    .lineLimit(1)
                    .truncationMode(.middle)
                Text([me.user.roleLabel, me.account.name].compactMap { $0 }.joined(separator: " · "))
                    .font(.footnote)
                    .foregroundStyle(.secondary)
                    .lineLimit(2)
            }
        }
        .padding(.vertical, 6)
        .accessibilityElement(children: .combine)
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

    private func linkRow(_ title: String, symbol: String, tone: Tone, url: String?) -> some View {
        Button {
            if let url, let link = URL(string: url) {
                page = WebPage(url: link)
            }
        } label: {
            HStack {
                Label {
                    Text(title)
                        .foregroundStyle(Color.primary)
                } icon: {
                    IconTile(symbol, tone: tone)
                }
                Spacer(minLength: 8)
                Image(systemName: "arrow.up.forward")
                    .font(.footnote.weight(.semibold))
                    .foregroundStyle(Color(.tertiaryLabel))
            }
        }
        .accessibilityHint("Abre a página")
    }
}

/// Excluir a conta (exigência da App Store): o pedido sai daqui; a equipe confirma por e-mail e exclui em até 15 dias.
struct DeleteAccountView: View {
    @Environment(AppModel.self) private var app
    @State private var reason = ""
    @State private var sending = false
    @State private var done: String?

    var body: some View {
        Form {
            Section {
                VStack(alignment: .leading, spacing: 12) {
                    TonalIcon(symbol: "person.crop.circle.badge.xmark", tone: .danger, size: 48)
                    Text("Ao pedir a exclusão, a equipe do ODSign exclui a sua conta e os seus dados pessoais e confirma pelo seu e-mail em até 15 dias.")
                    Text("Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei, como explica a Política de privacidade.")
                        .foregroundStyle(.secondary)
                    if app.me?.user.isAdmin ?? false {
                        Text("Se você administra a conta da empresa, diga no motivo se ela também deve ser excluída.")
                            .foregroundStyle(.secondary)
                    }
                }
                .font(.subheadline)
                .fixedSize(horizontal: false, vertical: true)
                .padding(.vertical, 6)
            }
            if let done {
                Section {
                    NoticeBanner(message: done, tone: .info)
                        .bareRow()
                }
            } else {
                Section {
                    TextField("Conte por que quer excluir (opcional)", text: Binding(get: { reason }, set: { reason = String($0.prefix(500)) }), axis: .vertical)
                        .lineLimit(3...6)
                        .accessibilityIdentifier("deletion-reason")
                } header: {
                    SectionHeader("Motivo")
                } footer: {
                    Text("\(reason.count)/500")
                        .monospacedDigit()
                }
                Section {
                    Button(role: .destructive) {
                        app.dialog = DialogRequest(title: "Pedir a exclusão da conta?", message: "A equipe do ODSign confirma pelo seu e-mail antes de excluir.", confirmTitle: "Pedir exclusão", destructive: true) {
                            Task { await send() }
                        }
                    } label: {
                        HStack {
                            Spacer()
                            if sending {
                                ProgressView()
                            } else {
                                Text("Pedir a exclusão da conta")
                                    .fontWeight(.semibold)
                                    .foregroundStyle(Theme.danger)
                            }
                            Spacer()
                        }
                    }
                    .disabled(sending)
                    .accessibilityIdentifier("request-deletion")
                }
            }
        }
        .scrollDismissesKeyboard(.interactively)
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

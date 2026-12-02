import ODSignCore
import SwiftUI
import UIKit
import UserNotifications

/// Conta: quem está no app, o painel Super Administrador (só para o Superadmin completo), bloqueio com Face ID, notificações, ajuda e documentos legais, sair e excluir a conta.
/// Sem plano, preço ou contratação (o app é igual para todos; ver docs/estrategia-app-ios.md).
struct AccountView: View {
    @Environment(AppModel.self) private var app
    @State private var page: WebPage?
    @State private var confirmSignOut = false
    @State private var pushStatus: UNAuthorizationStatus = .notDetermined

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.accountPath) {
            List {
                if let me = app.me {
                    Section {
                        HStack(spacing: 14) {
                            AvatarView(name: me.user.name, colorIndex: me.user.id, size: 56)
                            VStack(alignment: .leading, spacing: 3) {
                                Text(me.user.name)
                                    .font(.title3.weight(.semibold))
                                    .foregroundStyle(Theme.ink900)
                                Text(me.user.email)
                                    .font(.subheadline)
                                    .foregroundStyle(Theme.ink700)
                                Text([me.user.roleLabel, me.account.name].compactMap { $0 }.joined(separator: " · "))
                                    .font(.footnote.weight(.medium))
                                    .foregroundStyle(Theme.ink500)
                            }
                        }
                        .padding(.vertical, 6)
                    }
                    if me.user.superadmin {
                        Section {
                            NavigationLink {
                                SuperadminView()
                            } label: {
                                Label {
                                    Text("Super Administrador")
                                        .foregroundStyle(Theme.ink900)
                                } icon: {
                                    Icon("ShieldCheck", size: 20).foregroundStyle(Theme.accent)
                                }
                                .font(.body)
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
                            Icon("Lock", size: 20).foregroundStyle(Theme.accent)
                        }
                    }
                    .font(.body)
                } header: {
                    Text("Segurança")
                } footer: {
                    Text("Pede o \(app.biometryName) ao voltar para o app depois de 30 segundos fora.")
                }
                Section {
                    HStack {
                        Label {
                            Text("Notificações no iPhone")
                        } icon: {
                            Icon("Bell", size: 20).foregroundStyle(Theme.accent)
                        }
                        Spacer()
                        Text(pushLabel)
                            .font(.subheadline.weight(.medium))
                            .foregroundStyle(pushStatus == .authorized ? Theme.selo : Theme.ink500)
                    }
                    .font(.body)
                    if pushStatus == .denied {
                        Button("Ativar nos Ajustes do iPhone") {
                            if let url = URL(string: UIApplication.openSettingsURLString) {
                                UIApplication.shared.open(url)
                            }
                        }
                        .foregroundStyle(Theme.accent)
                    } else if pushStatus == .notDetermined {
                        Button("Ativar notificações") {
                            Task {
                                await app.requestPushPermission()
                                await refreshPushStatus()
                            }
                        }
                        .foregroundStyle(Theme.accent)
                    }
                } header: {
                    Text("Notificações")
                } footer: {
                    Text("Os avisos seguem as suas preferências em Configurações › Notificações do ODSign.")
                }
                Section {
                    linkRow("Central de ajuda", icon: "CircleHelp", url: app.me?.links.help)
                    linkRow("Termos de uso", icon: "FileBadge", url: app.me?.links.terms)
                    linkRow("Política de privacidade", icon: "ShieldLock", url: app.me?.links.privacy)
                } header: {
                    Text("Ajuda e informações")
                }
                Section {
                    Button(role: .destructive) {
                        confirmSignOut = true
                    } label: {
                        Label {
                            Text("Sair")
                        } icon: {
                            Icon("LogOut", size: 20)
                        }
                    }
                    .accessibilityIdentifier("sign-out")
                }
                Section {
                    NavigationLink {
                        DeleteAccountView()
                    } label: {
                        Text("Excluir minha conta")
                            .foregroundStyle(Theme.danger600)
                    }
                } footer: {
                    Text("ODSign \(AppConfig.version) (\(AppConfig.build))")
                        .font(.caption.weight(.medium).monospacedDigit())
                        .frame(maxWidth: .infinity, alignment: .center)
                        .padding(.top, 12)
                }
            }
            .navigationTitle("Conta")
            .confirmationDialog("Sair do ODSign neste iPhone?", isPresented: $confirmSignOut, titleVisibility: .visible) {
                Button("Sair", role: .destructive) {
                    Task { await app.signOut() }
                }
            } message: {
                Text("O aparelho é desconectado e deixa de receber as notificações.")
            }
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
            HStack {
                Label {
                    Text(title)
                        .foregroundStyle(Theme.ink900)
                } icon: {
                    Icon(icon, size: 20).foregroundStyle(Theme.accent)
                }
                Spacer()
                Icon("ExternalLink", size: 16)
                    .foregroundStyle(Theme.ink500)
            }
            .font(.body)
        }
    }
}

/// Excluir a conta (exigência da App Store): o pedido sai daqui; a equipe confirma por e-mail e exclui em até 15 dias.
struct DeleteAccountView: View {
    @Environment(AppModel.self) private var app
    @State private var reason = ""
    @State private var confirm = false
    @State private var sending = false
    @State private var done: String?

    var body: some View {
        Form {
            Section {
                VStack(alignment: .leading, spacing: 10) {
                    Text("Ao pedir a exclusão, a equipe do ODSign exclui a sua conta e os seus dados pessoais e confirma pelo seu e-mail em até 15 dias.")
                    Text("Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei, como explica a Política de privacidade.")
                    if app.me?.user.isAdmin ?? false {
                        Text("Se você administra a conta da empresa, diga no motivo se ela também deve ser excluída.")
                    }
                }
                .font(.subheadline)
                .foregroundStyle(Theme.ink900)
                .padding(.vertical, 4)
            }
            Section {
                TextField("Conte por que quer excluir (opcional)", text: $reason, axis: .vertical)
                    .lineLimit(2...5)
                    .font(.body)
                    .onChange(of: reason) { _, value in
                        if value.count > 500 {
                            reason = String(value.prefix(500))
                        }
                    }
            } header: {
                Text("Motivo")
            }
            if let done {
                Section {
                    NoticeBanner(message: done, tone: .info)
                        .listRowInsets(EdgeInsets())
                }
            } else {
                Section {
                    Button(role: .destructive) {
                        confirm = true
                    } label: {
                        if sending { ProgressView() } else { Text("Pedir a exclusão da conta") }
                    }
                    .disabled(sending)
                    .accessibilityIdentifier("request-deletion")
                }
            }
        }
        .navigationTitle("Excluir minha conta")
        .navigationBarTitleDisplayMode(.inline)
        .alert("Pedir a exclusão da conta?", isPresented: $confirm) {
            Button("Pedir exclusão", role: .destructive) {
                Task { await send() }
            }
            Button("Cancelar", role: .cancel) {}
        } message: {
            Text("A equipe do ODSign confirma pelo seu e-mail antes de excluir.")
        }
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

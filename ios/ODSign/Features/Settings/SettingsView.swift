import ODSignCore
import SwiftUI
import UIKit
import UserNotifications

/// Configurações, com as seções do web que a API do app tem: Meu perfil (editável), Segurança (senha, verificação em duas
/// etapas e o bloqueio pela biometria), Notificações e Ajuda e informações, Sair e Excluir minha conta. Plano e cobrança
/// fica na gaveta, só para o administrador (a página do site).
struct SettingsView: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                PageHeader("Configurações")
                if let me = app.me {
                    ContentCard {
                        HStack(spacing: 16) {
                            Avatar(me.user.name, colorIndex: 0, size: 56)
                            VStack(alignment: .leading, spacing: 2) {
                                Text(me.user.name)
                                    .font(.body.weight(.medium))
                                    .foregroundStyle(Theme.onSurface)
                                    .lineLimit(2)
                                Text(me.user.email)
                                    .font(.subheadline)
                                    .foregroundStyle(Theme.onSurfaceVariant)
                                    .lineLimit(1)
                                    .truncationMode(.middle)
                                Text([me.user.roleLabel, me.account.name].compactMap { $0 }.joined(separator: " · "))
                                    .font(.caption)
                                    .foregroundStyle(Theme.onSurfaceVariant)
                                    .lineLimit(2)
                            }
                            .frame(maxWidth: .infinity, alignment: .leading)
                        }
                        .accessibilityElement(children: .combine)
                    }
                }
                ContentCard(padded: false) {
                    VStack(spacing: 0) {
                        ForEach(Array(SettingsSection.listed.enumerated()), id: \.element) { index, section in
                            if index > 0 {
                                RowDivider(leading: 56)
                            }
                            NavigationRow(section.title, detail: section.detail, symbol: section.symbol, identifier: "settings-\(section.rawValue)") {
                                app.push(.settings(section))
                            }
                        }
                    }
                }
                ContentCard(padded: false) {
                    VStack(spacing: 0) {
                        NavigationRow("Sair", symbol: "rectangle.portrait.and.arrow.right", destructive: true, identifier: "sign-out") {
                            app.confirmSignOut()
                        }
                        RowDivider(leading: 56)
                        NavigationRow("Excluir minha conta", symbol: "person.crop.circle.badge.xmark", destructive: true, identifier: "delete-account") {
                            app.push(.settings(.deletion))
                        }
                    }
                }
                Text("ODSign \(AppConfig.version) (\(AppConfig.build))")
                    .font(.caption)
                    .monospacedDigit()
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .frame(maxWidth: .infinity)
                    .padding(.top, 8)
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .workspacePage()
    }
}

extension SettingsSection {
    /// As seções da lista de Configurações (Excluir minha conta fica no fim, junto de Sair).
    static let listed: [SettingsSection] = [.profile, .security, .notifications, .help]

    var title: String {
        switch self {
        case .profile: return "Meu perfil"
        case .security: return "Segurança"
        case .notifications: return "Notificações"
        case .help: return "Ajuda e informações"
        case .deletion: return "Excluir minha conta"
        }
    }

    var detail: String? {
        switch self {
        case .profile: return "Nome, e-mail de login e celular"
        case .security: return "Senha, verificação em duas etapas e bloqueio"
        case .notifications: return "Avisos no iPhone"
        case .help: return "Central de ajuda, termos e privacidade"
        case .deletion: return nil
        }
    }

    var symbol: String {
        switch self {
        case .profile: return "person.crop.circle"
        case .security: return "lock"
        case .notifications: return "bell"
        case .help: return "questionmark.circle"
        case .deletion: return "person.crop.circle.badge.xmark"
        }
    }
}

/// Uma seção de Configurações, empilhada (a seta Voltar do cabeçalho leva à lista).
struct SettingsSectionView: View {
    let section: SettingsSection

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                switch section {
                case .profile:
                    ProfileSection()
                case .security:
                    SecuritySection()
                case .notifications:
                    DeviceNotificationsSection()
                case .help:
                    HelpSection()
                case .deletion:
                    DeleteAccountSection()
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .scrollDismissesKeyboard(.interactively)
        .workspacePage()
    }
}

/// Notificações do aparelho: a situação da permissão do iPhone e o atalho para os Ajustes.
private struct DeviceNotificationsSection: View {
    @Environment(AppModel.self) private var app
    @State private var status: UNAuthorizationStatus = .notDetermined

    var body: some View {
        PageHeader("Notificações", description: "Os avisos seguem as suas preferências em Configurações › Notificações do ODSign no site.")
        ContentCard {
            VStack(alignment: .leading, spacing: 12) {
                HStack(spacing: 16) {
                    IconCircle("bell")
                    VStack(alignment: .leading, spacing: 2) {
                        Text("Notificações no iPhone")
                            .font(.body)
                            .foregroundStyle(Theme.onSurface)
                        Text(label)
                            .font(.caption)
                            .foregroundStyle(Theme.onSurfaceVariant)
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                    StatusChip(text: chip, tone: status == .authorized || status == .provisional || status == .ephemeral ? .success : .neutral, accessibilityPrefix: "Notificações")
                }
                if status == .denied {
                    Button("Ativar nos Ajustes do iPhone") {
                        if let url = URL(string: UIApplication.openSettingsURLString) {
                            UIApplication.shared.open(url)
                        }
                    }
                    .pill(.tonal)
                } else if status == .notDetermined {
                    Button("Ativar notificações") {
                        Task {
                            await app.requestPushPermission()
                            await refresh()
                        }
                    }
                    .pill(.tonal)
                    .accessibilityIdentifier("push-enable")
                }
            }
        }
        .task { await refresh() }
        .onReceive(NotificationCenter.default.publisher(for: UIApplication.willEnterForegroundNotification)) { _ in
            // Voltou dos Ajustes do iPhone: a situação das notificações pode ter mudado.
            Task { await refresh() }
        }
    }

    private var chip: String {
        switch status {
        case .authorized, .provisional, .ephemeral: return "Ativadas"
        case .denied: return "Desativadas"
        default: return "Não ativadas"
        }
    }

    private var label: String {
        switch status {
        case .authorized, .provisional, .ephemeral: return "Você recebe os avisos dos seus envelopes."
        case .denied: return "Desativadas nos Ajustes do iPhone."
        default: return "Ative para receber os avisos dos seus envelopes."
        }
    }

    private func refresh() async {
        status = await UNUserNotificationCenter.current().notificationSettings().authorizationStatus
    }
}

/// Ajuda e informações: Central de ajuda, Termos de uso, Política de privacidade e a versão.
private struct HelpSection: View {
    @Environment(AppModel.self) private var app

    var body: some View {
        PageHeader("Ajuda e informações")
        ContentCard(padded: false) {
            VStack(spacing: 0) {
                NavigationRow("Central de ajuda", symbol: "questionmark.circle", external: true, identifier: "help-center") {
                    app.openWeb(app.me?.links.help)
                }
                RowDivider(leading: 56)
                NavigationRow("Termos de uso", symbol: "doc.text", external: true, identifier: "help-terms") {
                    app.openWeb(app.me?.links.terms)
                }
                RowDivider(leading: 56)
                NavigationRow("Política de privacidade", symbol: "hand.raised", external: true, identifier: "help-privacy") {
                    app.openWeb(app.me?.links.privacy)
                }
            }
        }
        InfoRow(label: "Versão do app", value: "ODSign \(AppConfig.version) (\(AppConfig.build))")
            .padding(.horizontal, 4)
    }
}

/// Excluir minha conta (exigência da App Store): o pedido sai daqui; a equipe confirma por e-mail e exclui em até 15 dias.
private struct DeleteAccountSection: View {
    @Environment(AppModel.self) private var app
    @State private var reason = ""
    @State private var sending = false
    @State private var done: String?

    var body: some View {
        PageHeader("Excluir minha conta")
        ContentCard {
            VStack(alignment: .leading, spacing: 12) {
                IconCircle("person.crop.circle.badge.xmark", size: 48, background: Theme.dangerContainer, foreground: Theme.dangerInk)
                Text("Ao pedir a exclusão, a equipe do ODSign exclui a sua conta e os seus dados pessoais e confirma pelo seu e-mail em até 15 dias.")
                    .foregroundStyle(Theme.onSurface)
                Text("Documentos assinados e trilhas de assinatura podem ser guardados pelo prazo exigido em lei, como explica a Política de privacidade.")
                    .foregroundStyle(Theme.onSurfaceVariant)
                if app.me?.user.isAdmin ?? false {
                    Text("Se você administra a conta da empresa, diga no motivo se ela também deve ser excluída.")
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
            }
            .font(.subheadline)
            .fixedSize(horizontal: false, vertical: true)
        }
        if let done {
            Callout(done, tone: .info)
        } else {
            ContentCard {
                VStack(alignment: .leading, spacing: 16) {
                    OutlinedField("Motivo (opcional)", text: Binding(get: { reason }, set: { reason = PlainText.limited($0, to: 500) }), supporting: "\(PlainText.count(reason))/500", lines: 3...6, identifier: "deletion-reason")
                    Button {
                        app.dialog = DialogRequest(title: "Pedir a exclusão da conta?", message: "A equipe do ODSign confirma pelo seu e-mail antes de excluir.", confirmTitle: "Pedir exclusão", destructive: true) {
                            Task { await send() }
                        }
                    } label: {
                        ButtonLabel("Pedir a exclusão da conta", loading: sending)
                    }
                    .pill(.danger, fullWidth: true)
                    .disabled(sending)
                    .accessibilityIdentifier("request-deletion")
                }
            }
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

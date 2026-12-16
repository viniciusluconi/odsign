import ODSignCore
import SwiftUI
import UniformTypeIdentifiers

/// Início (como o `Home.vue`): "Boas-vindas, Nome"; o uso do mês do administrador com limite (sem plano nem preço, pela
/// regra das lojas); a área de envio, que abre a escolha dos arquivos e, com eles, Preparar; a Visão geral e o Acesso
/// rápido em cartões de destaque; o que aguarda a pessoa e, só nos apps, os Últimos envelopes.
struct HomeView: View {
    @Environment(AppModel.self) private var app
    @State private var showImporter = false
    @State private var signing = SigningLauncher()

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 24) {
                PageHeader(firstName.isEmpty ? "Boas-vindas" : "Boas-vindas, \(firstName)")
                if let error = app.homeError, app.home == nil {
                    Callout(error, actionTitle: "Tentar de novo") {
                        Task { await app.loadHome() }
                    }
                }
                if let usage = app.home?.usage {
                    UsageBanner(usage: usage)
                }
                if app.me?.user.canSend ?? false {
                    DropZone(subtitle: "Toque para escolher os documentos", identifier: "home-send") {
                        showImporter = true
                    }
                }
                if let home = app.home {
                    overview(home.overview)
                    quickAccess
                    if !home.tasks.isEmpty {
                        tasks(home.tasks)
                    }
                    recent(home.recent)
                } else if app.homeError == nil {
                    LoadingView()
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .refreshable {
            await app.loadHome()
            await app.refreshSummary()
        }
        .task {
            await app.loadHome()
        }
        .fileImporter(isPresented: $showImporter, allowedContentTypes: UploadTypes.allowed(app.me?.capabilities), allowsMultipleSelection: true) { result in
            guard case .success(let urls) = result else { return }
            let files = urls.compactMap { AppModel.uploadFile(from: $0) }
            if files.count < urls.count {
                app.show(message: "Não foi possível ler um dos arquivos.")
            }
            if !files.isEmpty {
                app.startNewEnvelope(files: files)
            }
        }
        .signingSheet(signing) {
            await app.loadHome()
        }
        .workspacePage()
    }

    private var firstName: String {
        app.me?.user.name.split(separator: " ").first.map(String.init) ?? ""
    }

    /// Visão geral: Aguardando outras pessoas, Rascunhos e Concluídos (6 meses), que abrem a lista.
    private func overview(_ overview: HomeOverview) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle("Visão geral", symbol: "chart.bar")
            FeatureCard("Aguardando outras pessoas", symbol: "clock", value: overview.waiting, identifier: "overview-waiting") {
                app.showEnvelopes(.waiting)
            }
            FeatureCard("Rascunhos", symbol: "doc.badge.ellipsis", value: overview.drafts, identifier: "overview-drafts") {
                app.showEnvelopes(.drafts)
            }
            FeatureCard("Concluídos (6 meses)", symbol: "checkmark.seal", value: overview.completed, identifier: "overview-completed") {
                app.showEnvelopes(.completed)
            }
        }
    }

    /// Acesso rápido: Notificações e Verificar autenticidade.
    private var quickAccess: some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle("Acesso rápido", symbol: "square.grid.2x2")
            FeatureCard("Notificações", symbol: "bell", identifier: "quick-notifications") {
                app.openNotifications()
            }
            FeatureCard("Verificar autenticidade", symbol: "checkmark.shield", identifier: "quick-verify") {
                app.openWeb(AppConfig.verifyURL.absoluteString)
            }
        }
    }

    /// Aguardando você: o avatar de quem enviou, o assunto, "De Fulano · há 2 h" e Assinar.
    private func tasks(_ rows: [EnvelopeRow]) -> some View {
        ContentCard("Aguardando você", padded: false) {
            VStack(spacing: 0) {
                ForEach(Array(rows.enumerated()), id: \.element.id) { index, row in
                    if index > 0 {
                        RowDivider(leading: 68)
                    }
                    HStack(spacing: 12) {
                        Button {
                            app.push(.envelope(row.id))
                        } label: {
                            HStack(spacing: 12) {
                                Avatar(row.sender ?? row.subject, colorIndex: Avatar.colorIndex(for: row.sender ?? ""), size: 40)
                                VStack(alignment: .leading, spacing: 2) {
                                    Text(row.subject)
                                        .font(.subheadline.weight(.medium))
                                        .foregroundStyle(Theme.onSurface)
                                        .lineLimit(2)
                                        .multilineTextAlignment(.leading)
                                    Text([row.sender.map { "De \($0)" }, Formatting.relative(row.updatedAt)].compactMap { $0 }.filter { !$0.isEmpty }.joined(separator: " · "))
                                        .font(.caption)
                                        .foregroundStyle(Theme.onSurfaceVariant)
                                        .lineLimit(1)
                                }
                                .frame(maxWidth: .infinity, alignment: .leading)
                            }
                            .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                        Button {
                            Task { await signing.open(row.id, app) }
                        } label: {
                            ButtonLabel("Assinar", loading: signing.busy == row.id)
                        }
                        .pill(.tonal, compact: true)
                        .disabled(signing.busy != nil)
                        .accessibilityLabel("Assinar \(row.subject)")
                    }
                    .padding(.horizontal, 16)
                    .padding(.vertical, 12)
                }
            }
        }
    }

    /// Últimos envelopes (só nos apps), com Ver todos.
    private func recent(_ rows: [EnvelopeRow]) -> some View {
        ContentCard("Últimos envelopes", padded: false) {
            if !rows.isEmpty {
                Button("Ver todos") {
                    app.showEnvelopes(.all)
                }
                .pill(.text, compact: true)
                .accessibilityIdentifier("home-see-all")
            }
        } content: {
            if rows.isEmpty {
                EmptyState(symbol: "tray", title: "Nenhum envelope ainda", message: "Os envelopes que você enviar ou assinar aparecem aqui.")
            } else {
                EnvelopeList(rows: rows)
            }
        }
    }
}

/// O uso do mês no callout do `.ods-plan-banner`, sem botão: o contêiner do primary (âmbar a partir de 80% e vermelho
/// no limite), o ícone num círculo cheio, "3 de 5 envelopes usados neste mês" e o indicador.
struct UsageBanner: View {
    let usage: HomeUsage

    private var tone: Tone {
        usage.isFull ? .danger : (usage.isNear ? .warning : .accent)
    }

    var body: some View {
        let colors = Theme.tone(tone)
        HStack(alignment: .top, spacing: 16) {
            Image(systemName: usage.isFull ? "exclamationmark.triangle" : "chart.bar")
                .font(.system(size: 18))
                .foregroundStyle(tone == .accent ? Theme.onPrimary : colors.container)
                .frame(width: 40, height: 40)
                .background(Circle().fill(tone == .accent ? Theme.primary : colors.color))
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 8) {
                (Text("\(usage.used)").fontWeight(.semibold) + Text(" de \(usage.limit) envelopes usados neste mês"))
                    .font(.subheadline)
                    .foregroundStyle(colors.ink)
                    .fixedSize(horizontal: false, vertical: true)
                LinearMeter(value: usage.used > 0 ? max(0.02, usage.ratio) : 0, color: tone == .accent ? Theme.primary : colors.color, label: "Envelopes usados neste mês")
                if usage.isFull {
                    Text("Limite do mês atingido. Fale com o administrador da conta.")
                        .font(.caption.weight(.medium))
                        .foregroundStyle(colors.ink)
                }
            }
        }
        .padding(16)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous).fill(colors.container))
        .accessibilityElement(children: .combine)
        .accessibilityLabel("\(usage.used) de \(usage.limit) envelopes usados neste mês")
        .accessibilityIdentifier("home-usage")
    }
}

/// A área de envio (`.ods-dropzone`): tracejada em outline-control, raio 16, o ícone de envio num círculo do contêiner
/// do primary, **Enviar documentos** e a frase de apoio; a área inteira é o botão.
struct DropZone: View {
    var title = "Enviar documentos"
    let subtitle: String
    var identifier: String
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            VStack(spacing: 12) {
                Image(systemName: "arrow.up.doc")
                    .font(.system(size: 22))
                    .foregroundStyle(Theme.onPrimaryContainer)
                    .frame(width: 56, height: 56)
                    .background(Circle().fill(Theme.primaryContainer))
                    .accessibilityHidden(true)
                VStack(spacing: 4) {
                    Text(title)
                        .font(.title2)
                        .foregroundStyle(Theme.onSurface)
                    Text(subtitle)
                        .font(.subheadline)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
                .multilineTextAlignment(.center)
            }
            .padding(.vertical, 28)
            .padding(.horizontal, 16)
            .frame(maxWidth: .infinity)
            .background(RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous).fill(Theme.card))
            .overlay(
                RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous)
                    .strokeBorder(Theme.outlineControl, style: StrokeStyle(lineWidth: 1.5, dash: [6, 5]))
            )
            .contentShape(RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous))
        }
        .buttonStyle(PressableStyle())
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(title). \(subtitle)")
        .accessibilityAddTraits(.isButton)
        .accessibilityIdentifier(identifier)
    }
}

/// Os formatos aceitos no seletor de arquivos (o Word só quando a conta aceita).
enum UploadTypes {
    static let defaults = ["pdf", "jpg", "jpeg", "png"]

    static func allowed(_ capabilities: Capabilities?) -> [UTType] {
        var types: [UTType] = [.pdf, .jpeg, .png]
        if capabilities?.fileTypes.contains("docx") ?? false {
            types.append(contentsOf: [UTType(filenameExtension: "doc"), UTType(filenameExtension: "docx")].compactMap { $0 })
        }
        return types
    }
}

// MARK: - Assinar agora (página segura no Safari do app)

/// Abre a página de assinatura da própria pessoa no Safari do app (Assinar no Início e no envelope).
@Observable
@MainActor
final class SigningLauncher {
    var busy: String?
    var page: WebPage?

    func open(_ id: String, _ app: AppModel) async {
        busy = id
        defer { busy = nil }
        do {
            page = WebPage(url: try await app.api.signingURL(id: id))
        } catch {
            app.show(error)
        }
    }
}

extension View {
    /// A folha com a página de assinatura; ao fechar, os dados da tela e os contadores atualizam.
    func signingSheet(_ launcher: SigningLauncher, onDismiss: @escaping () async -> Void) -> some View {
        modifier(SigningSheetModifier(launcher: launcher, onDismiss: onDismiss))
    }
}

private struct SigningSheetModifier: ViewModifier {
    @Environment(AppModel.self) private var app
    @Bindable var launcher: SigningLauncher
    let onDismiss: () async -> Void

    init(launcher: SigningLauncher, onDismiss: @escaping () async -> Void) {
        self.launcher = launcher
        self.onDismiss = onDismiss
    }

    func body(content: Content) -> some View {
        content.sheet(item: $launcher.page, onDismiss: {
            Task {
                await onDismiss()
                await app.refreshSummary()
            }
        }) { page in
            SafariView(url: page.url)
                .ignoresSafeArea()
        }
    }
}

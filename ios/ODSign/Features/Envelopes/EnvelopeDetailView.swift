import ODSignCore
import QuickLook
import StoreKit
import SwiftUI

@Observable
@MainActor
final class EnvelopeDetailModel {
    let id: String
    var detail: EnvelopeDetail?
    var error: String?
    var busy: String?

    init(id: String) {
        self.id = id
    }

    func load(_ app: AppModel) async {
        do {
            let fresh = try await app.api.envelope(id: id)
            detail = fresh
            app.saw(fresh)
            error = nil
        } catch {
            self.error = app.message(for: error)
        }
    }

    func perform(_ label: String, _ app: AppModel, _ action: () async throws -> EnvelopeDetail, success: String) async {
        busy = label
        defer { busy = nil }
        do {
            let fresh = try await action()
            detail = fresh
            app.saw(fresh)
            app.show(message: success)
        } catch {
            app.show(error)
        }
    }
}

/// Envelope (como o `Show.vue`): o assunto como título, com o chip da situação e a linha de quem enviou; a ação
/// principal no topo (Assinar, Reenviar ou Baixar) e o ⋮ com Histórico e Anular; os avisos de anulado, recusado e
/// expirado; os cartões Documentos (prévia), Destinatários, Mensagem, Documentos assinados e Provas.
struct EnvelopeDetailView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.requestReview) private var requestReview
    @State private var model: EnvelopeDetailModel
    @State private var previewURL: URL?
    @State private var sharedFile: SharedFile?
    @State private var signing = SigningLauncher()
    @State private var showVoid = false

    init(id: String) {
        _model = State(initialValue: EnvelopeDetailModel(id: id))
    }

    var body: some View {
        Group {
            if let detail = model.detail {
                content(detail)
            } else if let error = model.error {
                ScrollView {
                    EmptyState(symbol: "exclamationmark.triangle", title: "Não foi possível abrir o envelope", message: error, actionTitle: "Tentar de novo") {
                        Task { await model.load(app) }
                    }
                }
            } else {
                LoadingView()
                    .frame(maxHeight: .infinity)
            }
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .task { await model.load(app) }
        .onChange(of: app.webPage == nil) { _, closed in
            // Voltou do site: o rascunho pode ter mudado ou saído.
            if closed {
                Task { await model.load(app) }
            }
        }
        .quickLookPreview($previewURL)
        .sheet(item: $sharedFile) { file in
            ShareSheet(items: [file.url])
                .presentationDetents([.medium, .large])
        }
        .signingSheet(signing) {
            await model.load(app)
        }
        .sheet(isPresented: $showVoid) {
            VoidSheet { reason in
                await model.perform("void", app, { try await app.api.void(id: model.id, reason: reason) }, success: "Envelope anulado. Os destinatários serão avisados.")
            }
        }
        .workspacePage()
    }

    private func content(_ detail: EnvelopeDetail) -> some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                if let error = model.error {
                    // A atualização falhou: o que está embaixo é de antes.
                    Callout(error, actionTitle: "Tentar de novo") {
                        Task { await model.load(app) }
                    }
                }
                header(detail)
                primaryAction(detail)
                notices(detail)
                documents(detail)
                recipients(detail)
                if let message = detail.message, !message.isEmpty {
                    ContentCard("Mensagem") {
                        Text(message)
                            .font(.body)
                            .foregroundStyle(Theme.onSurface)
                            .textSelection(.enabled)
                            .frame(maxWidth: .infinity, alignment: .leading)
                    }
                }
                if detail.hasFinal {
                    files(detail)
                }
                proofs(detail)
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .refreshable { await model.load(app) }
    }

    // MARK: - Topo

    private func header(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            PageHeader(detail.displaySubject) {
                moreMenu(detail)
            }
            HStack(spacing: 8) {
                StatusChip(status: detail.envelopeStatus, label: detail.statusLabel)
                if let expiry = expiryLine(detail) {
                    Label(expiry, systemImage: "alarm")
                        .labelStyle(.titleAndIcon)
                        .font(.caption.weight(.medium))
                        .foregroundStyle(Formatting.isExpiringSoon(detail.expiresAt) ? Theme.warning : Theme.onSurfaceVariant)
                }
            }
            if let sent = Self.sentLine(detail) {
                Text(sent)
                    .font(.subheadline)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
            if detail.envelopeStatus == .completed, let completed = detail.completedAt {
                Label("Concluído em \(Formatting.dateTime(completed))", systemImage: "checkmark.seal")
                    .labelStyle(.titleAndIcon)
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.success)
            }
            if detail.envelopeStatus.isInProgress {
                let done = detail.actionableRecipients.filter { $0.recipientStatus.isDone }.count
                VStack(alignment: .leading, spacing: 6) {
                    LinearMeter(value: detail.progress / 100)
                    Text("\(done) de \(detail.actionableRecipients.count) concluíram")
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
                .padding(.top, 4)
            }
        }
    }

    private func expiryLine(_ detail: EnvelopeDetail) -> String? {
        detail.envelopeStatus.isInProgress ? Formatting.expiry(detail.expiresAt) : nil
    }

    /// O ⋮ do topo: Histórico e Anular envelope (com o motivo).
    @ViewBuilder
    private func moreMenu(_ detail: EnvelopeDetail) -> some View {
        let p = detail.permissions
        if p.audit || p.void || p.resend {
            Menu {
                if p.audit {
                    Button {
                        app.push(.audit(detail.id))
                    } label: {
                        Label("Histórico", systemImage: "clock.arrow.circlepath")
                    }
                }
                if p.resend && detail.permissions.sign {
                    Button {
                        confirmResend()
                    } label: {
                        Label("Reenviar convite", systemImage: "arrow.uturn.forward")
                    }
                }
                if p.void {
                    Button(role: .destructive) {
                        showVoid = true
                    } label: {
                        Label("Anular envelope", systemImage: "nosign")
                    }
                }
            } label: {
                Image(systemName: "ellipsis")
                    .font(.system(size: 18, weight: .medium))
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .frame(width: 40, height: 40)
                    .contentShape(Circle())
            }
            .accessibilityLabel("Mais ações")
            .accessibilityIdentifier("envelope-more")
            .disabled(model.busy != nil)
        }
    }

    /// A ação principal: Assinar quando é a vez da pessoa; Reenviar em curso para quem gerencia; Baixar concluído.
    @ViewBuilder
    private func primaryAction(_ detail: EnvelopeDetail) -> some View {
        if detail.permissions.sign {
            VStack(alignment: .leading, spacing: 12) {
                Callout("A assinatura abre na página segura do ODSign, com a forma de autenticação escolhida pelo remetente.", title: "Chegou a sua vez de assinar", tone: .accent)
                Button {
                    Task { await signing.open(model.id, app) }
                } label: {
                    ButtonLabel("Assinar", symbol: "signature", loading: signing.busy == model.id)
                }
                .pill(.filled, fullWidth: true)
                .disabled(signing.busy != nil)
                .accessibilityIdentifier("sign-now")
            }
        } else if detail.permissions.resend && detail.envelopeStatus.isInProgress {
            Button {
                confirmResend()
            } label: {
                ButtonLabel("Reenviar convite", symbol: "arrow.uturn.forward", loading: model.busy == "resend")
            }
            .pill(.tonal, fullWidth: true)
            .disabled(model.busy != nil)
            .accessibilityIdentifier("resend")
        } else if detail.hasFinal && detail.files.contains(EnvelopeFile.signed.rawValue) {
            Button {
                Task { await share(.signed) }
            } label: {
                ButtonLabel("Baixar o documento assinado", symbol: "arrow.down.circle", loading: model.busy == "file-signed")
            }
            .pill(.filled, fullWidth: true)
            .disabled(model.busy != nil)
            .accessibilityIdentifier("download-signed")
        }
    }

    private func confirmResend() {
        app.dialog = DialogRequest(title: "Reenviar o convite?", message: "Quem ainda não assinou recebe o convite de novo, pela mesma forma de envio.", confirmTitle: "Reenviar") {
            Task { await model.perform("resend", app, { try await app.api.resend(id: model.id) }, success: "Convite reenviado.") }
        }
    }

    @ViewBuilder
    private func notices(_ detail: EnvelopeDetail) -> some View {
        if let web = app.me?.links.web, let address = detail.draftAddress(web: web) {
            Callout("Continue este rascunho no site.", tone: .accent, actionTitle: "Abrir no site") {
                app.openWeb(address)
            }
        }
        switch detail.envelopeStatus {
        case .voided:
            Callout(Self.endedLine(detail), title: "Envelope anulado", tone: .neutral)
        case .declined:
            Callout(Self.endedLine(detail), title: "Envelope recusado", tone: .danger)
        case .expired:
            Callout("O prazo para assinar terminou\(detail.expiresAt.map { " em \(Formatting.date($0))" } ?? ""). Ninguém mais consegue assinar este envelope.", title: "Envelope expirado", tone: .warning)
        default:
            EmptyView()
        }
    }

    static func sentLine(_ detail: EnvelopeDetail) -> String? {
        guard let sender = detail.sender?.name else { return nil }
        guard let sent = detail.sentAt else { return "Criado por \(sender)" }
        return "Enviado por \(sender) em \(Formatting.dateTime(sent))"
    }

    static func endedLine(_ detail: EnvelopeDetail) -> String {
        if detail.envelopeStatus == .voided {
            var text = "Anulado"
            if let at = detail.voidedAt {
                text += " em \(Formatting.dateTime(at))"
            }
            text += "."
            if let reason = detail.voidReason {
                text += " Motivo: \(reason)"
            }
            return text
        }
        let declined = detail.recipients.first { $0.recipientStatus == .declined }
        var text = "\(declined?.displayName ?? "Um destinatário") recusou"
        if let at = declined?.declinedAt {
            text += " em \(Formatting.dateTime(at))"
        }
        text += "."
        if let reason = declined?.declineReason {
            text += " Motivo: \(reason)"
        }
        return text
    }

    // MARK: - Cartões

    private func documents(_ detail: EnvelopeDetail) -> some View {
        ContentCard(detail.documents.count == 1 ? "Documento" : "Documentos", padded: false) {
            VStack(spacing: 0) {
                ForEach(Array(detail.documents.enumerated()), id: \.element.id) { index, document in
                    if index > 0 {
                        RowDivider(leading: 68)
                    }
                    Button {
                        Task { await preview(document) }
                    } label: {
                        FileRow(name: document.name, info: [Formatting.pages(document.pages), Formatting.fileSize(document.size)].filter { !$0.isEmpty }.joined(separator: " · "), symbol: "doc.text", busy: model.busy == "doc-\(document.id)", trailing: "eye")
                    }
                    .buttonStyle(RowButtonStyle())
                    .accessibilityLabel("Ver \(document.name)")
                }
            }
        }
    }

    private func recipients(_ detail: EnvelopeDetail) -> some View {
        ContentCard("Destinatários", padded: false) {
            VStack(alignment: .leading, spacing: 0) {
                ForEach(Array(detail.recipients.enumerated()), id: \.element.id) { index, recipient in
                    if index > 0 {
                        RowDivider(leading: 68)
                    }
                    RecipientRow(recipient: recipient, order: detail.signingOrderEnabled ? index + 1 : nil, colorIndex: index)
                }
                if detail.signingOrderEnabled {
                    Text("Na ordem da lista: cada pessoa recebe o convite depois da anterior.")
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .padding(.horizontal, 16)
                        .padding(.bottom, 12)
                }
            }
        }
    }

    /// Documentos assinados: baixar e compartilhar o assinado, o original e o pacote.
    private func files(_ detail: EnvelopeDetail) -> some View {
        ContentCard("Documentos assinados", padded: false) {
            VStack(spacing: 0) {
                ForEach(Array(EnvelopeFile.allCases.filter { detail.files.contains($0.rawValue) }.enumerated()), id: \.element.id) { index, file in
                    if index > 0 {
                        RowDivider(leading: 68)
                    }
                    Button {
                        Task { await share(file) }
                    } label: {
                        FileRow(name: file.label, info: file.detail, symbol: file.symbol, busy: model.busy == "file-\(file.rawValue)", trailing: "square.and.arrow.up")
                    }
                    .buttonStyle(RowButtonStyle())
                    .disabled(model.busy != nil)
                    .accessibilityIdentifier("file-\(file.rawValue)")
                }
            }
        }
    }

    /// Provas: o SHA-256 do documento e o carimbo do tempo.
    @ViewBuilder
    private func proofs(_ detail: EnvelopeDetail) -> some View {
        if let hash = detail.finalSha256 ?? detail.originalSha256 {
            ContentCard("Provas") {
                VStack(alignment: .leading, spacing: 12) {
                    InfoRow(label: detail.finalSha256 != nil ? "SHA-256 do documento assinado" : "SHA-256 do documento original", value: hash, monospaced: true)
                    if let timestamp = detail.proofs?.timestamp, timestamp.issued {
                        InfoRow(label: "Carimbo do tempo", value: "Emitido em \(Formatting.dateTime(timestamp.issuedAt))\(timestamp.authority.map { " por \($0)" } ?? "")")
                    }
                }
            }
        }
    }

    // MARK: - Arquivos

    private func preview(_ document: DocumentInfo) async {
        model.busy = "doc-\(document.id)"
        defer { model.busy = nil }
        do {
            let data = try await app.api.document(envelopeId: model.id, documentId: document.id)
            let name = document.name.lowercased().hasSuffix(".pdf") ? document.name : "\(document.name).pdf"
            previewURL = try TemporaryFiles.write(data, named: name)
        } catch {
            app.show(error)
        }
    }

    private func share(_ file: EnvelopeFile) async {
        model.busy = "file-\(file.rawValue)"
        defer { model.busy = nil }
        do {
            let result = try await app.api.file(envelopeId: model.id, kind: file)
            sharedFile = SharedFile(url: try TemporaryFiles.write(result.data, named: result.filename))
            if file == .signed && app.sentCount >= 2 && !AppConfig.isScreenshotRun {
                requestReview()
            }
        } catch {
            app.show(error)
        }
    }
}

/// Linha de arquivo: o ícone num círculo, o nome, a linha de apoio e a ação à direita (ou o indicador).
struct FileRow: View {
    let name: String
    var info: String
    var symbol: String
    var busy = false
    var trailing: String

    var body: some View {
        HStack(spacing: 16) {
            IconCircle(symbol, background: Theme.primaryContainer, foreground: Theme.onPrimaryContainer)
            VStack(alignment: .leading, spacing: 2) {
                Text(name)
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.onSurface)
                    .lineLimit(2)
                    .multilineTextAlignment(.leading)
                if !info.isEmpty {
                    Text(info)
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .multilineTextAlignment(.leading)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            if busy {
                ProgressView()
                    .tint(Theme.accent)
            } else {
                Image(systemName: trailing)
                    .font(.system(size: 18))
                    .foregroundStyle(Theme.accent)
                    .accessibilityHidden(true)
            }
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .contentShape(Rectangle())
    }
}

/// Destinatário: o avatar (com a ordem, quando há), o nome, o contato, a forma de envio e a autenticação, a etapa e o
/// chip da situação.
struct RecipientRow: View {
    let recipient: Recipient
    var order: Int?
    var colorIndex = 0

    var body: some View {
        HStack(alignment: .top, spacing: 12) {
            Avatar(recipient.displayName, colorIndex: colorIndex, size: 40)
                .overlay(alignment: .bottomTrailing) {
                    if let order {
                        Text("\(order)")
                            .font(.caption2.weight(.bold))
                            .foregroundStyle(Theme.onPrimary)
                            .frame(width: 18, height: 18)
                            .background(Circle().fill(Theme.primary))
                            .overlay(Circle().strokeBorder(Theme.card, lineWidth: 2))
                            .offset(x: 4, y: 4)
                            .accessibilityLabel("Ordem \(order)")
                    }
                }
            VStack(alignment: .leading, spacing: 3) {
                Text(recipient.displayName)
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.onSurface)
                if !recipient.contact.isEmpty {
                    Text(recipient.contact)
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .lineLimit(1)
                }
                HStack(spacing: 4) {
                    SymbolImage(recipient.deliveryChannel.symbol)
                    Text(recipient.deliveryChannel.label)
                    if recipient.kind != .cc, let auth = recipient.authLabel ?? recipient.authentication?.label {
                        Text("·")
                        Text(auth)
                            .lineLimit(1)
                    }
                    if recipient.kind == .cc {
                        Text("· Recebe uma cópia")
                    }
                }
                .font(.caption)
                .foregroundStyle(Theme.onSurfaceVariant)
                if let line = timeline {
                    Text(line)
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
                if let reason = recipient.declineReason, recipient.recipientStatus == .declined {
                    Text("Motivo: \(reason)")
                        .font(.caption)
                        .foregroundStyle(Theme.danger)
                }
                if recipient.kind != .cc {
                    StatusChip(recipient: recipient.recipientStatus)
                        .padding(.top, 4)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .accessibilityElement(children: .combine)
    }

    private var timeline: String? {
        if let signed = recipient.signedAt {
            return "\(recipient.kind == .viewer ? "Visualizou" : "Assinou") em \(Formatting.dateTime(signed))"
        }
        if let declined = recipient.declinedAt {
            return "Recusou em \(Formatting.dateTime(declined))"
        }
        if let viewed = recipient.deliveredAt {
            return "Abriu em \(Formatting.dateTime(viewed))"
        }
        if let sent = recipient.sentAt {
            return "Convite enviado em \(Formatting.dateTime(sent))"
        }
        return nil
    }
}

/// Anular, numa folha (raio 28, no card): o motivo vai para a trilha e para o aviso aos destinatários.
struct VoidSheet: View {
    @Environment(\.dismiss) private var dismiss
    let onConfirm: (String) async -> Void
    @State private var reason = ""
    @State private var sending = false

    init(onConfirm: @escaping (String) async -> Void) {
        self.onConfirm = onConfirm
    }

    private var trimmed: String { reason.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: 16) {
                    Text("Ninguém mais consegue assinar este envelope. Os destinatários são avisados e o motivo fica na trilha.")
                        .font(.subheadline)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .fixedSize(horizontal: false, vertical: true)
                    OutlinedField("Motivo", text: Binding(get: { reason }, set: { reason = PlainText.limited($0, to: 200) }), supporting: "\(PlainText.count(reason))/200", lines: 3...6, identifier: "void-reason")
                    HStack {
                        Spacer()
                        Button("Cancelar") { dismiss() }
                            .pill(.text)
                        Button {
                            sending = true
                            Task {
                                await onConfirm(trimmed)
                                sending = false
                                dismiss()
                            }
                        } label: {
                            ButtonLabel("Anular", loading: sending)
                        }
                        .pill(.danger)
                        .disabled(trimmed.isEmpty || sending)
                        .accessibilityIdentifier("void-confirm")
                    }
                }
                .padding(24)
            }
            .background(Theme.card)
            .navigationTitle("Anular envelope")
            .navigationBarTitleDisplayMode(.inline)
        }
        .presentationDetents([.medium, .large])
        .presentationCornerRadius(Theme.Radius.xl)
        .presentationBackground(Theme.card)
        .interactiveDismissDisabled(sending)
    }
}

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
            detail = try await app.api.envelope(id: id)
            error = nil
        } catch {
            self.error = app.message(for: error)
        }
    }

    func perform(_ label: String, _ app: AppModel, _ action: () async throws -> EnvelopeDetail, success: String) async {
        busy = label
        defer { busy = nil }
        do {
            detail = try await action()
            app.show(message: success)
        } catch {
            app.show(error)
        }
    }
}

/// Envelope: situação, sua vez de assinar, documentos, destinatários (forma de envio, autenticação e cada etapa),
/// ações de quem gerencia (reenviar, anular), arquivos da conclusão e o histórico, em cartões do M3.
struct EnvelopeDetailView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.requestReview) private var requestReview
    @State private var model: EnvelopeDetailModel
    @State private var previewURL: URL?
    @State private var sharedFile: SharedFile?
    @State private var signingPage: WebPage?
    @State private var showVoid = false

    init(id: String) {
        _model = State(initialValue: EnvelopeDetailModel(id: id))
    }

    var body: some View {
        Group {
            if let detail = model.detail {
                content(detail)
            } else if let error = model.error {
                EmptyStateView(icon: "CircleAlert", title: "Não foi possível abrir o envelope", message: error, actionTitle: "Tentar de novo") {
                    Task { await model.load(app) }
                }
            } else {
                LoadingView()
            }
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(Theme.surface)
        .navigationTitle("Envelope")
        .navigationBarTitleDisplayMode(.inline)
        .task { await model.load(app) }
        .refreshable { await model.load(app) }
        .quickLookPreview($previewURL)
        .sheet(item: $sharedFile) { file in
            ShareSheet(items: [file.url])
                .presentationDetents([.medium, .large])
        }
        .sheet(item: $signingPage, onDismiss: {
            Task {
                await model.load(app)
                await app.refreshSummary()
            }
        }) { page in
            SafariView(url: page.url)
                .ignoresSafeArea()
        }
        .sheet(isPresented: $showVoid) {
            VoidSheet { reason in
                await model.perform("void", app, { try await app.api.void(id: model.id, reason: reason) }, success: "Envelope anulado. Os destinatários serão avisados.")
            }
        }
    }

    @ViewBuilder
    private func content(_ detail: EnvelopeDetail) -> some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 24) {
                header(detail)
                if detail.permissions.sign {
                    signBanner
                }
                if detail.envelopeStatus == .voided || detail.envelopeStatus == .declined {
                    endedNotice(detail)
                }
                documents(detail)
                recipients(detail)
                if let message = detail.message, !message.isEmpty {
                    VStack(alignment: .leading, spacing: 8) {
                        SectionHeader("Mensagem")
                        Text(message)
                            .textStyle(.bodyMedium)
                            .foregroundStyle(Theme.onSurface)
                            .m3Card()
                    }
                }
                if detail.hasFinal {
                    files(detail)
                }
                actions(detail)
                integrity(detail)
            }
            .padding(Theme.margin)
        }
    }

    private func header(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            StatusPill(status: detail.envelopeStatus, label: detail.statusLabel)
            Text(detail.displaySubject)
                .textStyle(.headlineSmall)
                .foregroundStyle(Theme.onSurface)
                .accessibilityAddTraits(.isHeader)
            VStack(alignment: .leading, spacing: 2) {
                if let sent = Self.sentLine(detail) {
                    Text(sent)
                        .textStyle(.bodyMedium)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
                if detail.envelopeStatus == .completed, let completed = detail.completedAt {
                    Text("Concluído em \(Formatting.dateTime(completed))")
                        .textStyle(.labelLarge)
                        .foregroundStyle(Theme.seal)
                } else if detail.envelopeStatus.isInProgress, let expiry = Formatting.expiry(detail.expiresAt) {
                    Text(expiry)
                        .textStyle(.labelLarge)
                        .foregroundStyle(Formatting.isExpiringSoon(detail.expiresAt) ? Theme.warning : Theme.onSurfaceVariant)
                }
            }
            if detail.envelopeStatus.isInProgress {
                let done = detail.actionableRecipients.filter { $0.recipientStatus.isDone }.count
                VStack(alignment: .leading, spacing: 8) {
                    LinearProgress(value: detail.progress / 100)
                    Text("\(done) de \(detail.actionableRecipients.count) concluíram")
                        .textStyle(.bodySmall)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
                .padding(.top, 8)
            }
        }
        .padding(.horizontal, 4)
    }

    static func sentLine(_ detail: EnvelopeDetail) -> String? {
        guard let sender = detail.sender?.name else { return nil }
        guard let sent = detail.sentAt else { return "Criado por \(sender)" }
        return "Enviado por \(sender) em \(Formatting.dateTime(sent))"
    }

    static func endedLine(_ detail: EnvelopeDetail) -> String {
        if detail.envelopeStatus == .voided {
            var text = "Envelope anulado"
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

    /// Sua vez de assinar: cartão tonal (primary-container) com o botão preenchido.
    private var signBanner: some View {
        VStack(alignment: .leading, spacing: 8) {
            HStack(spacing: 12) {
                Icon("FilePen", size: 24)
                    .foregroundStyle(Theme.onPrimaryContainer)
                Text("Chegou a sua vez de assinar")
                    .textStyle(.titleMedium)
                    .foregroundStyle(Theme.onSurface)
            }
            Text("A assinatura abre na página segura do ODSign, com a forma de autenticação escolhida pelo remetente.")
                .textStyle(.bodyMedium)
                .foregroundStyle(Theme.onSurfaceVariant)
            Button {
                Task {
                    model.busy = "sign"
                    defer { model.busy = nil }
                    do {
                        signingPage = WebPage(url: try await app.api.signingURL(id: model.id))
                    } catch {
                        app.show(error)
                    }
                }
            } label: {
                ButtonLabel("Assinar agora", loading: model.busy == "sign")
            }
            .buttonStyle(.m3(.filled, fullWidth: true))
            .disabled(model.busy != nil)
            .padding(.top, 4)
            .accessibilityIdentifier("sign-now")
        }
        .m3Card(style: .tonal)
    }

    private func endedNotice(_ detail: EnvelopeDetail) -> some View {
        NoticeBanner(message: Self.endedLine(detail), tone: detail.envelopeStatus == .voided ? .neutral : .danger)
    }

    private func documents(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader(detail.documents.count == 1 ? "Documento" : "Documentos")
            VStack(spacing: 0) {
                ForEach(detail.documents) { document in
                    Button {
                        Task { await preview(document) }
                    } label: {
                        ListItem(document.name, supporting: [Formatting.pages(document.pages), Formatting.fileSize(document.size)].filter { !$0.isEmpty }.joined(separator: " · "), icon: "FilePdf", iconTint: Theme.primary) {
                            if model.busy == "doc-\(document.id)" {
                                CircularProgress(size: 24, lineWidth: 3)
                            } else {
                                Icon("Eye", size: 24)
                                    .foregroundStyle(Theme.onSurfaceVariant)
                            }
                        }
                    }
                    .buttonStyle(.listRow)
                    .accessibilityLabel("Ver \(document.name)")
                    if document.id != detail.documents.last?.id {
                        ListDivider(inset: 56)
                    }
                }
            }
            .m3Card(padding: 0)
            .clipShape(RoundedRectangle(cornerRadius: Theme.Shape.medium))
        }
    }

    private func recipients(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader("Destinatários")
            if detail.signingOrderEnabled {
                Text("Na ordem da lista: cada pessoa recebe o convite depois da anterior.")
                    .textStyle(.bodySmall)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .padding(.horizontal, 4)
            }
            VStack(spacing: 0) {
                ForEach(Array(detail.recipients.enumerated()), id: \.element.id) { index, recipient in
                    RecipientRow(recipient: recipient, order: detail.signingOrderEnabled ? index + 1 : nil, colorIndex: index)
                    if recipient.id != detail.recipients.last?.id {
                        ListDivider(inset: 72)
                    }
                }
            }
            .m3Card(padding: 0)
        }
    }

    private func files(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader("Baixar e compartilhar")
            VStack(spacing: 0) {
                ForEach(EnvelopeFile.allCases.filter { detail.files.contains($0.rawValue) }) { file in
                    Button {
                        Task { await share(file) }
                    } label: {
                        ListItem(file.label, supporting: file.detail, icon: file.icon, iconTint: file == .signed ? Theme.seal : Theme.primary) {
                            if model.busy == "file-\(file.rawValue)" {
                                CircularProgress(size: 24, lineWidth: 3)
                            } else {
                                Icon("Share", size: 24)
                                    .foregroundStyle(Theme.onSurfaceVariant)
                            }
                        }
                    }
                    .buttonStyle(.listRow)
                    .disabled(model.busy != nil)
                    if file != EnvelopeFile.allCases.last(where: { detail.files.contains($0.rawValue) }) {
                        ListDivider(inset: 56)
                    }
                }
            }
            .m3Card(padding: 0)
            .clipShape(RoundedRectangle(cornerRadius: Theme.Shape.medium))
        }
    }

    /// Ações de quem gerencia: botões contornados (Anular no vermelho), com a confirmação na janela do M3.
    @ViewBuilder
    private func actions(_ detail: EnvelopeDetail) -> some View {
        let p = detail.permissions
        if p.resend || p.void || p.audit {
            VStack(spacing: 0) {
                if p.resend {
                    Button {
                        app.dialog = DialogRequest(title: "Reenviar o convite?", message: "Quem ainda não assinou recebe o convite de novo, pela mesma forma de envio.", icon: "MailForward", confirmTitle: "Reenviar") {
                            Task { await model.perform("resend", app, { try await app.api.resend(id: model.id) }, success: "Convite reenviado.") }
                        }
                    } label: {
                        ButtonLabel("Reenviar convite", icon: "MailForward", loading: model.busy == "resend")
                    }
                    .buttonStyle(.m3(.outlined, fullWidth: true))
                    .disabled(model.busy != nil)
                }
                if p.audit {
                    NavigationLink(value: AuditRoute(id: detail.id)) {
                        ButtonLabel("Ver histórico", icon: "History")
                    }
                    .buttonStyle(.m3(.outlined, fullWidth: true))
                }
                if p.void {
                    Button {
                        showVoid = true
                    } label: {
                        ButtonLabel("Anular envelope", icon: "Ban")
                    }
                    .buttonStyle(.m3(.outlined, fullWidth: true, destructive: true))
                    .disabled(model.busy != nil)
                }
            }
        }
    }

    @ViewBuilder
    private func integrity(_ detail: EnvelopeDetail) -> some View {
        if let hash = detail.finalSha256 ?? detail.originalSha256 {
            VStack(alignment: .leading, spacing: 4) {
                Text(detail.finalSha256 != nil ? "SHA-256 do documento assinado" : "SHA-256 do documento original")
                    .textStyle(.labelMedium)
                    .foregroundStyle(Theme.onSurfaceVariant)
                Text(hash)
                    .monospacedDigit()
                    .textStyle(.bodySmall)
                    .foregroundStyle(Theme.onSurface)
                    .textSelection(.enabled)
                if let timestamp = detail.proofs?.timestamp, timestamp.issued {
                    Text("Carimbo do tempo emitido em \(Formatting.dateTime(timestamp.issuedAt))")
                        .textStyle(.bodySmall)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            .padding(.horizontal, 4)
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

/// Destinatário com a forma de envio, a autenticação e a etapa em que está (item de lista do M3 com avatar).
struct RecipientRow: View {
    let recipient: Recipient
    var order: Int?
    var colorIndex = 0

    var body: some View {
        HStack(alignment: .top, spacing: 16) {
            ZStack(alignment: .bottomTrailing) {
                AvatarView(name: recipient.displayName, colorIndex: colorIndex, size: 40)
                if let order {
                    Text("\(order)")
                        .textStyle(.labelSmall)
                        .foregroundStyle(Theme.inverseOnSurface)
                        .frame(width: 18, height: 18)
                        .background(Circle().fill(Theme.inverseSurface))
                        .offset(x: 4, y: 4)
                        .accessibilityLabel("Ordem \(order)")
                }
            }
            VStack(alignment: .leading, spacing: 2) {
                Text(recipient.displayName)
                    .textStyle(.bodyLarge)
                    .foregroundStyle(Theme.onSurface)
                if !recipient.contact.isEmpty {
                    Text(recipient.contact)
                        .textStyle(.bodyMedium)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .lineLimit(1)
                }
                HStack(spacing: 4) {
                    Icon(recipient.deliveryChannel.icon, size: 16)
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
                .textStyle(.labelMedium)
                .foregroundStyle(Theme.onSurfaceVariant)
                if let line = timeline {
                    Text(line)
                        .textStyle(.bodySmall)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
                if let reason = recipient.declineReason, recipient.recipientStatus == .declined {
                    Text("Motivo: \(reason)")
                        .textStyle(.bodySmall)
                        .foregroundStyle(Theme.error)
                }
                if recipient.kind != .cc {
                    RecipientStatusBadge(status: recipient.recipientStatus)
                        .padding(.top, 6)
                }
            }
            Spacer(minLength: 0)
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

/// Anular, no painel de baixo do M3: o motivo vai para a trilha e para o aviso aos destinatários.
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
        BottomSheet(title: "Anular envelope") {
            Text("Ninguém mais consegue assinar este envelope. Os destinatários são avisados por e-mail e o motivo fica na trilha.")
                .textStyle(.bodyMedium)
                .foregroundStyle(Theme.onSurfaceVariant)
                .fixedSize(horizontal: false, vertical: true)
            OutlinedTextField("Motivo", text: Binding(get: { reason }, set: { reason = String($0.prefix(200)) }), supporting: "\(reason.count)/200", lines: 3...6, identifier: "void-reason")
            HStack(spacing: 8) {
                Spacer()
                Button("Cancelar") { dismiss() }
                    .buttonStyle(.m3(.text))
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
                .buttonStyle(.m3(.filled, destructive: true))
                .disabled(trimmed.isEmpty || sending)
            }
        }
        .presentationDetents([.medium, .large])
    }
}

/// Histórico (trilha de auditoria) do envelope, em itens de lista do M3.
struct AuditView: View {
    @Environment(AppModel.self) private var app
    let id: String
    @State private var events: [AuditEvent] = []
    @State private var error: String?
    @State private var loading = true

    init(id: String) {
        self.id = id
    }

    var body: some View {
        List {
            if let error {
                NoticeBanner(message: error)
                    .listRowInsets(EdgeInsets(top: 8, leading: Theme.margin, bottom: 8, trailing: Theme.margin))
                    .listRowSeparator(.hidden)
                    .listRowBackground(Theme.surface)
            }
            ForEach(events) { event in
                VStack(alignment: .leading, spacing: 2) {
                    HStack(alignment: .firstTextBaseline) {
                        Text(event.actionLabel)
                            .textStyle(.bodyLarge)
                            .foregroundStyle(Theme.onSurface)
                        Spacer()
                        Text(Formatting.dateTime(event.createdAt))
                            .monospacedDigit()
                            .textStyle(.labelSmall)
                            .foregroundStyle(Theme.onSurfaceVariant)
                    }
                    if let description = event.description {
                        Text(description)
                            .textStyle(.bodyMedium)
                            .foregroundStyle(Theme.onSurfaceVariant)
                    }
                    HStack(spacing: 8) {
                        if let actor = event.actorName {
                            Text(actor)
                        }
                        if let ip = event.ip {
                            Text("IP \(ip)")
                                .monospacedDigit()
                        }
                    }
                    .textStyle(.bodySmall)
                    .foregroundStyle(Theme.onSurfaceVariant)
                }
                .padding(.horizontal, 16)
                .padding(.vertical, 12)
                .listRowInsets(EdgeInsets())
                .listRowBackground(Theme.surface)
                .listRowSeparatorTint(Theme.outlineVariant)
            }
        }
        .listStyle(.plain)
        .scrollContentBackground(.hidden)
        .background(Theme.surface)
        .overlay {
            if loading && events.isEmpty {
                LoadingView()
            }
        }
        .navigationTitle("Histórico")
        .navigationBarTitleDisplayMode(.inline)
        .task {
            defer { loading = false }
            do {
                events = try await app.api.auditEvents(id: id)
            } catch {
                self.error = app.message(for: error)
            }
        }
    }
}

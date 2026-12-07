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

/// Envelope: situação e andamento, a vez de assinar, documentos, destinatários (forma de envio, autenticação e cada
/// etapa), mensagem, arquivos da conclusão, as ações de quem gerencia (reenviar, histórico, anular) e a integridade, na
/// lista agrupada do sistema.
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
                EmptyStateView(symbol: "exclamationmark.triangle", title: "Não foi possível abrir o envelope", message: error, actionTitle: "Tentar de novo") {
                    Task { await model.load(app) }
                }
            } else {
                LoadingView()
            }
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(Color(.systemGroupedBackground))
        .navigationTitle("Envelope")
        .navigationBarTitleDisplayMode(.inline)
        .task { await model.load(app) }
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

    private func content(_ detail: EnvelopeDetail) -> some View {
        List {
            header(detail)
                .bareRow(top: 8, bottom: 4, horizontal: 4)
            if detail.permissions.sign {
                signCard
                    .bareRow(top: 4, bottom: 4)
            }
            if detail.envelopeStatus == .voided || detail.envelopeStatus == .declined {
                NoticeBanner(message: Self.endedLine(detail), tone: detail.envelopeStatus == .voided ? .neutral : .danger)
                    .bareRow(top: 4, bottom: 4)
            }
            documents(detail)
            recipients(detail)
            if let message = detail.message, !message.isEmpty {
                Section {
                    Text(message)
                        .font(.body)
                        .textSelection(.enabled)
                } header: {
                    SectionHeader("Mensagem")
                }
            }
            if detail.hasFinal {
                files(detail)
            }
            actions(detail)
        }
        .listStyle(.insetGrouped)
        .refreshable { await model.load(app) }
    }

    private func header(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            StatusPill(status: detail.envelopeStatus, label: detail.statusLabel)
            Text(detail.displaySubject)
                .font(.title2.bold())
                .foregroundStyle(.primary)
                .fixedSize(horizontal: false, vertical: true)
                .accessibilityAddTraits(.isHeader)
            VStack(alignment: .leading, spacing: 3) {
                if let sent = Self.sentLine(detail) {
                    Text(sent)
                        .font(.subheadline)
                        .foregroundStyle(.secondary)
                }
                if detail.envelopeStatus == .completed, let completed = detail.completedAt {
                    InlineLabel("Concluído em \(Formatting.dateTime(completed))", symbol: "checkmark.seal.fill")
                        .font(.subheadline.weight(.semibold))
                        .foregroundStyle(Theme.seal)
                } else if detail.envelopeStatus.isInProgress, let expiry = Formatting.expiry(detail.expiresAt) {
                    InlineLabel(expiry, symbol: "alarm")
                        .font(.subheadline.weight(.semibold))
                        .foregroundStyle(Formatting.isExpiringSoon(detail.expiresAt) ? Theme.warning : Color.secondary)
                }
            }
            if detail.envelopeStatus.isInProgress {
                let done = detail.actionableRecipients.filter { $0.recipientStatus.isDone }.count
                VStack(alignment: .leading, spacing: 6) {
                    ProgressBar(value: detail.progress / 100)
                    Text("\(done) de \(detail.actionableRecipients.count) concluíram")
                        .font(.footnote)
                        .foregroundStyle(.secondary)
                }
                .padding(.top, 4)
            }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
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

    /// A vez de assinar: o cartão na cor da marca com o botão Assinar agora.
    private var signCard: some View {
        VStack(alignment: .leading, spacing: 12) {
            HStack(spacing: 12) {
                Image(systemName: "signature")
                    .font(.title3.weight(.semibold))
                    .foregroundStyle(Theme.accent)
                    .frame(width: 40, height: 40)
                    .background(Circle().fill(Color(.secondarySystemGroupedBackground)))
                Text("Chegou a sua vez de assinar")
                    .font(.headline)
                    .foregroundStyle(.primary)
            }
            Text("A assinatura abre na página segura do ODSign, com a forma de autenticação escolhida pelo remetente.")
                .font(.subheadline)
                .foregroundStyle(.secondary)
                .fixedSize(horizontal: false, vertical: true)
            Button {
                Task { await openSigning() }
            } label: {
                ButtonLabel("Assinar agora", symbol: "signature", loading: model.busy == "sign")
            }
            .actionButton(.primary)
            .disabled(model.busy != nil)
            .padding(.top, 2)
            .accessibilityIdentifier("sign-now")
        }
        .padding(18)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(RoundedRectangle(cornerRadius: Theme.Radius.card, style: .continuous).fill(Theme.accentContainer))
    }

    private func openSigning() async {
        model.busy = "sign"
        defer { model.busy = nil }
        do {
            signingPage = WebPage(url: try await app.api.signingURL(id: model.id))
        } catch {
            app.show(error)
        }
    }

    private func documents(_ detail: EnvelopeDetail) -> some View {
        Section {
            ForEach(detail.documents) { document in
                Button {
                    Task { await preview(document) }
                } label: {
                    HStack(spacing: 12) {
                        IconTile("doc.richtext.fill", tone: .danger)
                        VStack(alignment: .leading, spacing: 2) {
                            Text(document.name)
                                .font(.body)
                                .foregroundStyle(Color.primary)
                                .lineLimit(2)
                                .multilineTextAlignment(.leading)
                            let info = [Formatting.pages(document.pages), Formatting.fileSize(document.size)].filter { !$0.isEmpty }.joined(separator: " · ")
                            if !info.isEmpty {
                                Text(info)
                                    .font(.footnote)
                                    .foregroundStyle(Color.secondary)
                            }
                        }
                        Spacer(minLength: 8)
                        if model.busy == "doc-\(document.id)" {
                            ProgressView()
                        } else {
                            Image(systemName: "eye")
                                .foregroundStyle(Theme.accent)
                        }
                    }
                    .contentShape(Rectangle())
                }
                .accessibilityLabel("Ver \(document.name)")
            }
        } header: {
            SectionHeader(detail.documents.count == 1 ? "Documento" : "Documentos")
        }
    }

    private func recipients(_ detail: EnvelopeDetail) -> some View {
        Section {
            ForEach(Array(detail.recipients.enumerated()), id: \.element.id) { index, recipient in
                RecipientRow(recipient: recipient, order: detail.signingOrderEnabled ? index + 1 : nil, colorIndex: index)
            }
        } header: {
            SectionHeader("Destinatários")
        } footer: {
            if detail.signingOrderEnabled {
                Text("Na ordem da lista: cada pessoa recebe o convite depois da anterior.")
            }
        }
    }

    private func files(_ detail: EnvelopeDetail) -> some View {
        Section {
            ForEach(EnvelopeFile.allCases.filter { detail.files.contains($0.rawValue) }) { file in
                Button {
                    Task { await share(file) }
                } label: {
                    HStack(spacing: 12) {
                        IconTile(file.symbol, tone: file == .signed ? .success : .accent)
                        VStack(alignment: .leading, spacing: 2) {
                            Text(file.label)
                                .font(.body)
                                .foregroundStyle(Color.primary)
                            Text(file.detail)
                                .font(.footnote)
                                .foregroundStyle(Color.secondary)
                                .multilineTextAlignment(.leading)
                        }
                        Spacer(minLength: 8)
                        if model.busy == "file-\(file.rawValue)" {
                            ProgressView()
                        } else {
                            Image(systemName: "square.and.arrow.up")
                                .foregroundStyle(Theme.accent)
                        }
                    }
                    .contentShape(Rectangle())
                }
                .disabled(model.busy != nil)
            }
        } header: {
            SectionHeader("Baixar e compartilhar")
        } footer: {
            integrity(detail)
        }
    }

    /// Ações de quem gerencia: reenviar (com a confirmação), o histórico e anular (no vermelho, com o motivo).
    @ViewBuilder
    private func actions(_ detail: EnvelopeDetail) -> some View {
        let p = detail.permissions
        if p.resend || p.void || p.audit {
            Section {
                if p.resend {
                    Button {
                        app.dialog = DialogRequest(title: "Reenviar o convite?", message: "Quem ainda não assinou recebe o convite de novo, pela mesma forma de envio.", confirmTitle: "Reenviar") {
                            Task { await model.perform("resend", app, { try await app.api.resend(id: model.id) }, success: "Convite reenviado.") }
                        }
                    } label: {
                        HStack {
                            Label("Reenviar convite", systemImage: "arrow.uturn.forward")
                            Spacer()
                            if model.busy == "resend" {
                                ProgressView()
                            }
                        }
                    }
                    .disabled(model.busy != nil)
                }
                if p.audit {
                    NavigationLink(value: AuditRoute(id: detail.id)) {
                        Label("Ver histórico", systemImage: "clock.arrow.circlepath")
                    }
                }
                if p.void {
                    Button(role: .destructive) {
                        showVoid = true
                    } label: {
                        Label("Anular envelope", systemImage: "nosign")
                    }
                    .disabled(model.busy != nil)
                }
            } footer: {
                if !detail.hasFinal {
                    integrity(detail)
                }
            }
        } else if !detail.hasFinal {
            Section {
            } footer: {
                integrity(detail)
            }
        }
    }

    @ViewBuilder
    private func integrity(_ detail: EnvelopeDetail) -> some View {
        if let hash = detail.finalSha256 ?? detail.originalSha256 {
            VStack(alignment: .leading, spacing: 4) {
                Text(detail.finalSha256 != nil ? "SHA-256 do documento assinado" : "SHA-256 do documento original")
                    .font(.footnote.weight(.semibold))
                Text(hash)
                    .font(.caption.monospaced())
                    .textSelection(.enabled)
                if let timestamp = detail.proofs?.timestamp, timestamp.issued {
                    Text("Carimbo do tempo emitido em \(Formatting.dateTime(timestamp.issuedAt))")
                        .font(.footnote)
                }
            }
            .padding(.top, 4)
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

/// Destinatário com a forma de envio, a autenticação e a etapa em que está (avatar com a ordem, quando há).
struct RecipientRow: View {
    let recipient: Recipient
    var order: Int?
    var colorIndex = 0

    var body: some View {
        HStack(alignment: .top, spacing: 12) {
            ZStack(alignment: .bottomTrailing) {
                AvatarView(name: recipient.displayName, colorIndex: colorIndex, size: 40)
                if let order {
                    Text("\(order)")
                        .font(.caption2.weight(.bold))
                        .foregroundStyle(Color(.systemBackground))
                        .frame(width: 18, height: 18)
                        .background(Circle().fill(Color.primary))
                        .overlay(Circle().strokeBorder(Color(.secondarySystemGroupedBackground), lineWidth: 2))
                        .offset(x: 4, y: 4)
                        .accessibilityLabel("Ordem \(order)")
                }
            }
            VStack(alignment: .leading, spacing: 3) {
                Text(recipient.displayName)
                    .font(.body.weight(.semibold))
                    .foregroundStyle(Color.primary)
                if !recipient.contact.isEmpty {
                    Text(recipient.contact)
                        .font(.subheadline)
                        .foregroundStyle(.secondary)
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
                .font(.footnote)
                .foregroundStyle(.secondary)
                if let line = timeline {
                    Text(line)
                        .font(.footnote)
                        .foregroundStyle(.secondary)
                }
                if let reason = recipient.declineReason, recipient.recipientStatus == .declined {
                    Text("Motivo: \(reason)")
                        .font(.footnote)
                        .foregroundStyle(Theme.danger)
                }
                if recipient.kind != .cc {
                    RecipientStatusBadge(status: recipient.recipientStatus)
                        .padding(.top, 4)
                }
            }
            // O separador começa no nome, e não nas iniciais do avatar.
            .alignmentGuide(.listRowSeparatorLeading) { $0[.leading] }
            Spacer(minLength: 0)
        }
        .padding(.vertical, 4)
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

/// Anular, no painel do sistema (no vidro no iOS 26): o motivo vai para a trilha e para o aviso aos destinatários.
struct VoidSheet: View {
    @Environment(\.dismiss) private var dismiss
    let onConfirm: (String) async -> Void
    @State private var reason = ""
    @State private var sending = false
    @FocusState private var focused: Bool

    init(onConfirm: @escaping (String) async -> Void) {
        self.onConfirm = onConfirm
    }

    private var trimmed: String { reason.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        NavigationStack {
            Form {
                Section {
                    TextField("Motivo", text: Binding(get: { reason }, set: { reason = String($0.prefix(200)) }), axis: .vertical)
                        .lineLimit(3...6)
                        .focused($focused)
                        .accessibilityIdentifier("void-reason")
                } header: {
                    SectionHeader("Motivo")
                } footer: {
                    Text("Ninguém mais consegue assinar este envelope. Os destinatários são avisados por e-mail e o motivo fica na trilha. \(reason.count)/200")
                }
            }
            .navigationTitle("Anular envelope")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button("Cancelar") { dismiss() }
                }
                ToolbarItem(placement: .confirmationAction) {
                    Button {
                        sending = true
                        Task {
                            await onConfirm(trimmed)
                            sending = false
                            dismiss()
                        }
                    } label: {
                        if sending {
                            ProgressView()
                        } else {
                            Text("Anular")
                        }
                    }
                    .toolbarProminent()
                    .tint(Theme.danger)
                    .disabled(trimmed.isEmpty || sending)
                    .accessibilityLabel("Anular")
                }
            }
            .onAppear { focused = true }
        }
        .presentationDetents([.medium, .large])
        .interactiveDismissDisabled(sending)
    }
}

/// Histórico (trilha de auditoria) do envelope, na lista do sistema.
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
                    .bareRow(top: 6, bottom: 6)
            }
            ForEach(events) { event in
                VStack(alignment: .leading, spacing: 3) {
                    HStack(alignment: .firstTextBaseline) {
                        Text(event.actionLabel)
                            .font(.body.weight(.semibold))
                            .foregroundStyle(.primary)
                        Spacer(minLength: 8)
                        Text(Formatting.dateTime(event.createdAt))
                            .font(.caption)
                            .monospacedDigit()
                            .foregroundStyle(.secondary)
                    }
                    if let description = event.description {
                        Text(description)
                            .font(.subheadline)
                            .foregroundStyle(.secondary)
                    }
                    HStack(spacing: 8) {
                        if let actor = event.actorName {
                            InlineLabel(actor, symbol: "person")
                        }
                        if let ip = event.ip {
                            Text("IP \(ip)")
                                .monospacedDigit()
                        }
                    }
                    .font(.footnote)
                    .foregroundStyle(.secondary)
                }
                .padding(.vertical, 2)
                .accessibilityElement(children: .combine)
            }
        }
        .listStyle(.insetGrouped)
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

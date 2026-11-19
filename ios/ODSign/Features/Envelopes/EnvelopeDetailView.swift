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
/// ações de quem gerencia (reenviar, anular), arquivos da conclusão e o histórico.
struct EnvelopeDetailView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.requestReview) private var requestReview
    @State private var model: EnvelopeDetailModel
    @State private var previewURL: URL?
    @State private var sharedFile: SharedFile?
    @State private var signingPage: WebPage?
    @State private var showVoid = false
    @State private var confirmResend = false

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
        .background(Theme.background)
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
        .confirmationDialog("Reenviar o convite?", isPresented: $confirmResend, titleVisibility: .visible) {
            Button("Reenviar para quem ainda não assinou") {
                Task { await model.perform("resend", app, { try await app.api.resend(id: model.id) }, success: "Convite reenviado.") }
            }
        } message: {
            Text("Quem ainda não assinou recebe o convite de novo, pela mesma forma de envio.")
        }
    }

    @ViewBuilder
    private func content(_ detail: EnvelopeDetail) -> some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 20) {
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
                        SectionTitle(text: "Mensagem")
                        Text(message)
                            .font(.subheadline)
                            .foregroundStyle(Theme.ink900)
                            .card()
                    }
                }
                if detail.hasFinal {
                    files(detail)
                }
                actions(detail)
                integrity(detail)
            }
            .padding(16)
        }
    }

    private func header(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            StatusPill(status: detail.envelopeStatus, label: detail.statusLabel)
            Text(detail.displaySubject)
                .font(.title.weight(.semibold))
                .foregroundStyle(Theme.ink900)
                .accessibilityAddTraits(.isHeader)
            VStack(alignment: .leading, spacing: 4) {
                if let sent = Self.sentLine(detail) {
                    Text(sent)
                        .font(.subheadline)
                        .foregroundStyle(Theme.ink700)
                }
                if detail.envelopeStatus == .completed, let completed = detail.completedAt {
                    Text("Concluído em \(Formatting.dateTime(completed))")
                        .font(.subheadline.weight(.medium))
                        .foregroundStyle(Theme.selo)
                } else if detail.envelopeStatus.isInProgress, let expiry = Formatting.expiry(detail.expiresAt) {
                    Text(expiry)
                        .font(.subheadline.weight(.medium))
                        .foregroundStyle(Formatting.isExpiringSoon(detail.expiresAt) ? Theme.warning600 : Theme.ink700)
                }
            }
            if detail.envelopeStatus.isInProgress {
                let done = detail.actionableRecipients.filter { $0.recipientStatus.isDone }.count
                VStack(alignment: .leading, spacing: 6) {
                    ProgressBar(value: detail.progress / 100)
                    Text("\(done) de \(detail.actionableRecipients.count) concluíram")
                        .font(.footnote.weight(.medium))
                        .foregroundStyle(Theme.ink700)
                }
                .padding(.top, 4)
            }
        }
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

    private var signBanner: some View {
        VStack(alignment: .leading, spacing: 12) {
            HStack(spacing: 10) {
                Icon("FilePen", size: 24)
                    .foregroundStyle(Theme.accent)
                Text("Chegou a sua vez de assinar")
                    .font(.headline.weight(.medium))
                    .foregroundStyle(Theme.ink900)
            }
            Text("A assinatura abre na página segura do ODSign, com a forma de autenticação escolhida pelo remetente.")
                .font(.subheadline)
                .foregroundStyle(Theme.ink700)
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
                if model.busy == "sign" { ProgressView().tint(.white) } else { Text("Assinar agora") }
            }
            .buttonStyle(PrimaryButtonStyle())
            .disabled(model.busy != nil)
            .accessibilityIdentifier("sign-now")
        }
        .padding(16)
        .background(RoundedRectangle(cornerRadius: Theme.radiusCard).fill(Theme.nevoa))
    }

    private func endedNotice(_ detail: EnvelopeDetail) -> some View {
        NoticeBanner(message: Self.endedLine(detail), tone: detail.envelopeStatus == .voided ? .neutral : .danger)
    }

    private func documents(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionTitle(text: detail.documents.count == 1 ? "Documento" : "Documentos")
            VStack(spacing: 0) {
                ForEach(detail.documents) { document in
                    Button {
                        Task { await preview(document) }
                    } label: {
                        HStack(spacing: 12) {
                            Icon("FilePdf", size: 24)
                                .foregroundStyle(Theme.accent)
                            VStack(alignment: .leading, spacing: 2) {
                                Text(document.name)
                                    .font(.subheadline.weight(.medium))
                                    .foregroundStyle(Theme.ink900)
                                    .lineLimit(2)
                                    .multilineTextAlignment(.leading)
                                Text([Formatting.pages(document.pages), Formatting.fileSize(document.size)].filter { !$0.isEmpty }.joined(separator: " · "))
                                    .font(.footnote)
                                    .foregroundStyle(Theme.ink700)
                            }
                            Spacer()
                            if model.busy == "doc-\(document.id)" {
                                ProgressView()
                            } else {
                                Icon("Eye", size: 20)
                                    .foregroundStyle(Theme.ink500)
                            }
                        }
                        .padding(14)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel("Ver \(document.name)")
                    if document.id != detail.documents.last?.id {
                        Divider().overlay(Theme.linhaTabela)
                    }
                }
            }
            .card(padding: 0)
        }
    }

    private func recipients(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionTitle(text: "Destinatários")
            if detail.signingOrderEnabled {
                Text("Na ordem da lista: cada pessoa recebe o convite depois da anterior.")
                    .font(.footnote)
                    .foregroundStyle(Theme.ink700)
            }
            VStack(spacing: 0) {
                ForEach(Array(detail.recipients.enumerated()), id: \.element.id) { index, recipient in
                    RecipientRow(recipient: recipient, order: detail.signingOrderEnabled ? index + 1 : nil, colorIndex: index)
                    if recipient.id != detail.recipients.last?.id {
                        Divider().overlay(Theme.linhaTabela)
                    }
                }
            }
            .card(padding: 0)
        }
    }

    private func files(_ detail: EnvelopeDetail) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionTitle(text: "Baixar e compartilhar")
            VStack(spacing: 0) {
                ForEach(EnvelopeFile.allCases.filter { detail.files.contains($0.rawValue) }) { file in
                    Button {
                        Task { await share(file) }
                    } label: {
                        HStack(spacing: 12) {
                            Icon(file.icon, size: 24)
                                .foregroundStyle(file == .signed ? Theme.selo : Theme.accent)
                            VStack(alignment: .leading, spacing: 2) {
                                Text(file.label)
                                    .font(.subheadline.weight(.medium))
                                    .foregroundStyle(Theme.ink900)
                                Text(file.detail)
                                    .font(.footnote)
                                    .foregroundStyle(Theme.ink700)
                                    .multilineTextAlignment(.leading)
                            }
                            Spacer()
                            if model.busy == "file-\(file.rawValue)" {
                                ProgressView()
                            } else {
                                Icon("Share", size: 20)
                                    .foregroundStyle(Theme.ink500)
                            }
                        }
                        .padding(14)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .disabled(model.busy != nil)
                    if file != EnvelopeFile.allCases.last(where: { detail.files.contains($0.rawValue) }) {
                        Divider().overlay(Theme.linhaTabela)
                    }
                }
            }
            .card(padding: 0)
        }
    }

    @ViewBuilder
    private func actions(_ detail: EnvelopeDetail) -> some View {
        let p = detail.permissions
        if p.resend || p.void || p.audit {
            VStack(spacing: 10) {
                if p.resend {
                    Button {
                        confirmResend = true
                    } label: {
                        Label {
                            Text("Reenviar convite")
                        } icon: {
                            if model.busy == "resend" { ProgressView() } else { Icon("MailForward", size: 20) }
                        }
                    }
                    .buttonStyle(SecondaryButtonStyle())
                    .disabled(model.busy != nil)
                }
                if p.audit {
                    NavigationLink(value: AuditRoute(id: detail.id)) {
                        Label {
                            Text("Ver histórico")
                        } icon: {
                            Icon("History", size: 20)
                        }
                    }
                    .buttonStyle(SecondaryButtonStyle())
                }
                if p.void {
                    Button {
                        showVoid = true
                    } label: {
                        Label {
                            Text("Anular envelope")
                        } icon: {
                            Icon("Ban", size: 20)
                        }
                    }
                    .buttonStyle(SecondaryButtonStyle(tone: Theme.danger600))
                    .disabled(model.busy != nil)
                }
            }
        }
    }

    @ViewBuilder
    private func integrity(_ detail: EnvelopeDetail) -> some View {
        if let hash = detail.finalSha256 ?? detail.originalSha256 {
            VStack(alignment: .leading, spacing: 6) {
                Text(detail.finalSha256 != nil ? "SHA-256 do documento assinado" : "SHA-256 do documento original")
                    .font(.caption.weight(.medium))
                    .foregroundStyle(Theme.ink700)
                Text(hash)
                    .font(.caption.weight(.medium).monospacedDigit())
                    .foregroundStyle(Theme.ink900)
                    .textSelection(.enabled)
                if let timestamp = detail.proofs?.timestamp, timestamp.issued {
                    Text("Carimbo do tempo emitido em \(Formatting.dateTime(timestamp.issuedAt))")
                        .font(.caption)
                        .foregroundStyle(Theme.ink700)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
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

/// Destinatário com a forma de envio, a autenticação e a etapa em que está.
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
                        .foregroundStyle(.white)
                        .frame(width: 18, height: 18)
                        .background(RoundedRectangle(cornerRadius: 2).fill(Theme.nanquim))
                        .offset(x: 4, y: 4)
                        .accessibilityLabel("Ordem \(order)")
                }
            }
            VStack(alignment: .leading, spacing: 4) {
                Text(recipient.displayName)
                    .font(.subheadline.weight(.semibold))
                    .foregroundStyle(Theme.ink900)
                if !recipient.contact.isEmpty {
                    Text(recipient.contact)
                        .font(.footnote)
                        .foregroundStyle(Theme.ink700)
                        .lineLimit(1)
                }
                HStack(spacing: 6) {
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
                .font(.caption.weight(.medium))
                .foregroundStyle(Theme.ink500)
                if let line = timeline {
                    Text(line)
                        .font(.caption)
                        .foregroundStyle(Theme.ink700)
                }
                if let reason = recipient.declineReason, recipient.recipientStatus == .declined {
                    Text("Motivo: \(reason)")
                        .font(.caption)
                        .foregroundStyle(Theme.danger600)
                }
            }
            Spacer(minLength: 0)
            if recipient.kind != .cc {
                RecipientStatusBadge(status: recipient.recipientStatus)
            }
        }
        .padding(14)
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

/// Anular: o motivo vai para a trilha e para o aviso aos destinatários.
struct VoidSheet: View {
    @Environment(\.dismiss) private var dismiss
    let onConfirm: (String) async -> Void
    @State private var reason = ""
    @State private var sending = false

    init(onConfirm: @escaping (String) async -> Void) {
        self.onConfirm = onConfirm
    }

    var body: some View {
        NavigationStack {
            Form {
                Section {
                    TextField("Motivo", text: $reason, axis: .vertical)
                        .lineLimit(3...6)
                        .font(.body)
                        .onChange(of: reason) { _, value in
                            if value.count > 200 {
                                reason = String(value.prefix(200))
                            }
                        }
                } footer: {
                    Text("Ninguém mais consegue assinar este envelope. Os destinatários são avisados por e-mail e o motivo fica na trilha.")
                        .font(.footnote)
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
                            await onConfirm(reason.trimmingCharacters(in: .whitespacesAndNewlines))
                            sending = false
                            dismiss()
                        }
                    } label: {
                        if sending { ProgressView() } else { Text("Anular").foregroundStyle(Theme.danger600) }
                    }
                    .disabled(reason.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty || sending)
                }
            }
        }
        .presentationDetents([.medium])
    }
}

/// Histórico (trilha de auditoria) do envelope.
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
                    .listRowBackground(Color.clear)
            }
            ForEach(events) { event in
                VStack(alignment: .leading, spacing: 4) {
                    HStack {
                        Text(event.actionLabel)
                            .font(.subheadline.weight(.semibold))
                            .foregroundStyle(Theme.ink900)
                        Spacer()
                        Text(Formatting.dateTime(event.createdAt))
                            .font(.caption.weight(.medium).monospacedDigit())
                            .foregroundStyle(Theme.ink500)
                    }
                    if let description = event.description {
                        Text(description)
                            .font(.subheadline)
                            .foregroundStyle(Theme.ink700)
                    }
                    HStack(spacing: 8) {
                        if let actor = event.actorName {
                            Text(actor)
                        }
                        if let ip = event.ip {
                            Text("IP \(ip)")
                                .font(.caption.weight(.medium).monospacedDigit())
                        }
                    }
                    .font(.caption.weight(.medium))
                    .foregroundStyle(Theme.ink500)
                }
                .padding(.vertical, 4)
                .listRowSeparatorTint(Theme.linhaTabela)
            }
        }
        .listStyle(.plain)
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

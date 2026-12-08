import ODSignCore
import PhotosUI
import QuickLook
import SwiftUI
import UniformTypeIdentifiers

@Observable
@MainActor
final class NewEnvelopeModel {
    var draft = EnvelopeDraft()
    var recent: [RecentRecipient] = []
    var sending = false
    var attempted = false
    var error: String?
    var created: EnvelopeDetail?
    var subjectEdited = false

    var isDirty: Bool { !draft.files.isEmpty || !draft.recipients.isEmpty || !draft.subject.isEmpty }

    func add(_ file: UploadFile) {
        draft.files.append(file)
        if !subjectEdited && draft.subject.isEmpty {
            draft.subject = String(file.baseName.prefix(100))
        }
    }

    func upsert(_ recipient: DraftRecipient) {
        if let index = draft.recipients.firstIndex(where: { $0.id == recipient.id }) {
            draft.recipients[index] = recipient
        } else {
            draft.recipients.append(recipient)
        }
    }

    func remove(_ id: UUID) {
        draft.recipients.removeAll { $0.id == id }
    }

    func loadRecent(_ app: AppModel) async {
        recent = (try? await app.api.recentRecipients()) ?? []
    }

    func send(_ app: AppModel) async {
        attempted = true
        error = nil
        guard draft.problems(capabilities: app.me?.capabilities).isEmpty else { return }
        sending = true
        defer { sending = false }
        do {
            created = try await app.api.createEnvelope(draft)
            app.sentCount += 1
            await app.refreshSummary()
        } catch {
            self.error = app.message(for: error)
        }
    }
}

/// Enviar documento: arquivos (Arquivos, câmera ou Fotos), assunto e mensagem, destinatários com a forma de envio e a
/// de autenticação de cada um (como a tela Preparar do site, sem campos) e a ordem de assinatura, no formulário do
/// sistema dentro do painel. Fechar (X) à esquerda e Enviar (no vidro colorido) à direita.
struct NewEnvelopeView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.dismiss) private var dismiss
    @State private var model = NewEnvelopeModel()
    @State private var showImporter = false
    @State private var showScanner = false
    @State private var photoItems: [PhotosPickerItem] = []
    @State private var editing: EditingRecipient?
    @State private var confirmingDiscard = false
    @State private var previewURL: URL?
    let initialFile: UploadFile?

    struct EditingRecipient: Identifiable {
        let recipient: DraftRecipient
        let isNew: Bool
        var id: UUID { recipient.id }
    }

    init(initialFile: UploadFile? = nil) {
        self.initialFile = initialFile
    }

    var body: some View {
        NavigationStack {
            Group {
                if let created = model.created {
                    SentView(detail: created) {
                        dismiss()
                        app.open(.envelope(created.id))
                    } onNew: {
                        model = NewEnvelopeModel()
                        Task { await model.loadRecent(app) }
                    }
                } else {
                    form
                }
            }
            .navigationTitle(model.created == nil ? "Enviar documento" : "Enviado")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                if model.created == nil {
                    ToolbarItem(placement: .cancellationAction) {
                        Button {
                            if model.isDirty { confirmingDiscard = true } else { dismiss() }
                        } label: {
                            Image(systemName: "xmark")
                        }
                        .accessibilityLabel("Cancelar")
                        .confirmationDialog("Descartar este envelope?", isPresented: $confirmingDiscard, titleVisibility: .visible) {
                            Button("Descartar", role: .destructive) { dismiss() }
                            Button("Continuar editando", role: .cancel) {}
                        } message: {
                            Text("Os documentos e destinatários escolhidos não serão enviados.")
                        }
                    }
                    ToolbarItem(placement: .confirmationAction) {
                        Button {
                            Task { await model.send(app) }
                        } label: {
                            if model.sending {
                                ProgressView()
                            } else {
                                Text("Enviar")
                            }
                        }
                        .toolbarProminent()
                        .disabled(model.sending)
                        .accessibilityLabel("Enviar")
                        .accessibilityIdentifier("send-envelope")
                    }
                } else {
                    ToolbarItem(placement: .cancellationAction) {
                        Button {
                            dismiss()
                        } label: {
                            Image(systemName: "xmark")
                        }
                        .accessibilityLabel("Fechar")
                    }
                }
            }
        }
        .interactiveDismissDisabled(model.isDirty && model.created == nil)
        .sensoryFeedback(.success, trigger: model.created?.id)
        .task {
            if let initialFile, model.draft.files.isEmpty {
                model.add(initialFile)
            }
            await model.loadRecent(app)
        }
    }

    private var problems: [String] {
        model.attempted ? model.draft.problems(capabilities: app.me?.capabilities) : []
    }

    private var form: some View {
        Form {
            documentsSection
            Section {
                TextField("Assunto", text: Binding(get: { model.draft.subject }, set: { model.draft.subject = String($0.prefix(100)); model.subjectEdited = true }))
                    .accessibilityIdentifier("subject")
                TextField("Mensagem para os destinatários (opcional)", text: $model.draft.message, axis: .vertical)
                    .lineLimit(3...6)
                    .accessibilityIdentifier("message")
            } header: {
                SectionHeader("Assunto e mensagem")
            }
            recipientsSection
            Section {
                Toggle(isOn: $model.draft.signingOrder) {
                    Label("Seguir a ordem da lista", systemImage: "list.number")
                }
            } footer: {
                Text(model.draft.signingOrder ? "Cada pessoa recebe o convite depois que a anterior concluir." : "Todos recebem o convite ao mesmo tempo.")
            }
            if !problems.isEmpty {
                Section {
                    ForEach(problems, id: \.self) { problem in
                        Label {
                            Text(problem)
                                .foregroundStyle(.primary)
                        } icon: {
                            Image(systemName: "exclamationmark.circle")
                                .foregroundStyle(Theme.danger)
                        }
                        .font(.subheadline)
                    }
                } header: {
                    SectionHeader("Antes de enviar")
                }
            }
            if let error = model.error {
                NoticeBanner(message: error)
                    .bareRow(top: 4, bottom: 4)
            }
        }
        .scrollDismissesKeyboard(.interactively)
        .fileImporter(isPresented: $showImporter, allowedContentTypes: allowedTypes, allowsMultipleSelection: true) { result in
            if case .success(let urls) = result {
                for url in urls {
                    if let file = AppModel.uploadFile(from: url) {
                        model.add(file)
                    } else {
                        app.show(message: "Não foi possível ler \(url.lastPathComponent).")
                    }
                }
            }
        }
        .fullScreenCover(isPresented: $showScanner) {
            DocumentScannerView { data in
                showScanner = false
                if let data {
                    let number = model.draft.files.count + 1
                    model.add(UploadFile(filename: number == 1 ? "Documento digitalizado.pdf" : "Documento digitalizado \(number).pdf", mimeType: "application/pdf", data: data, pages: PDFPages.count(data)))
                }
            }
            .ignoresSafeArea()
        }
        .onChange(of: photoItems) { _, items in
            guard !items.isEmpty else { return }
            Task { await loadPhotos(items) }
        }
        .quickLookPreview($previewURL)
        .sheet(item: $editing) { item in
            RecipientEditorView(recipient: item.recipient, isNew: item.isNew, capabilities: app.me?.capabilities, recent: model.recent) { saved in
                model.upsert(saved)
            } onDelete: {
                model.remove(item.recipient.id)
            }
        }
    }

    private var documentsSection: some View {
        Section {
            ForEach(model.draft.files) { file in
                // Tocar abre a prévia (Quick Look), para conferir o documento antes de enviar.
                Button {
                    preview(file)
                } label: {
                    HStack(spacing: 12) {
                        IconTile(Self.symbol(for: file), tone: file.fileExtension == "pdf" ? .danger : .accent)
                        VStack(alignment: .leading, spacing: 2) {
                            Text(file.filename)
                                .foregroundStyle(Color.primary)
                                .lineLimit(2)
                            let info = [Formatting.pages(file.pages), Formatting.fileSize(file.data.count)].filter { !$0.isEmpty }.joined(separator: " · ")
                            if !info.isEmpty {
                                Text(info)
                                    .font(.footnote)
                                    .foregroundStyle(Color.secondary)
                            }
                        }
                        .frame(maxWidth: .infinity, alignment: .leading)
                    }
                    .contentShape(Rectangle())
                }
                .accessibilityHint("Mostra o documento.")
                .contextMenu {
                    Button {
                        preview(file)
                    } label: {
                        Label("Visualizar", systemImage: "eye")
                    }
                    Button(role: .destructive) {
                        model.draft.files.removeAll { $0.id == file.id }
                    } label: {
                        Label("Remover", systemImage: "trash")
                    }
                }
            }
            .onDelete { offsets in
                model.draft.files.remove(atOffsets: offsets)
            }
            Menu {
                Button {
                    showImporter = true
                } label: {
                    Label("Escolher arquivo", systemImage: "folder")
                }
                if DocumentScannerView.isSupported {
                    Button {
                        showScanner = true
                    } label: {
                        Label("Digitalizar com a câmera", systemImage: "doc.viewfinder")
                    }
                }
                PhotosPicker(selection: $photoItems, maxSelectionCount: 10, matching: .images) {
                    Label("Escolher fotos", systemImage: "photo.on.rectangle")
                }
            } label: {
                Label(model.draft.files.isEmpty ? "Adicionar documento" : "Adicionar outro documento", systemImage: "doc.badge.plus")
                    .foregroundStyle(Theme.accent)
            }
            .accessibilityIdentifier("add-document")
        } header: {
            SectionHeader("Documentos")
        } footer: {
            Text(filesFooter)
        }
    }

    static func symbol(for file: UploadFile) -> String {
        if file.fileExtension == "pdf" { return "doc.richtext" }
        if ["jpg", "jpeg", "png"].contains(file.fileExtension) { return "photo" }
        return "doc.text"
    }

    private var filesFooter: String {
        let caps = app.me?.capabilities
        let types = (caps?.fileTypes ?? AccountFileTypes.defaults).filter { $0 != "jpeg" }.map { $0.uppercased() }
        return "\(types.joined(separator: ", ")), até \(caps?.maxFileMb ?? 25) MB cada."
    }

    private var recipientsSection: some View {
        Section {
            ForEach(Array(model.draft.recipients.enumerated()), id: \.element.id) { index, recipient in
                Button {
                    editing = EditingRecipient(recipient: recipient, isNew: false)
                } label: {
                    DraftRecipientRow(recipient: recipient, order: model.draft.signingOrder ? index + 1 : nil, problem: model.attempted ? recipient.problems(capabilities: app.me?.capabilities).first : nil)
                }
            }
            .onDelete { offsets in
                model.draft.recipients.remove(atOffsets: offsets)
            }
            .onMove { from, to in
                model.draft.recipients.move(fromOffsets: from, toOffset: to)
            }
            Button {
                editing = EditingRecipient(recipient: DraftRecipient(channel: app.me?.capabilities.defaultChannel ?? .email), isNew: true)
            } label: {
                Label("Adicionar destinatário", systemImage: "person.badge.plus")
            }
            .accessibilityIdentifier("add-recipient")
        } header: {
            SectionHeader("Destinatários")
        } footer: {
            if model.draft.recipients.count > 1 && model.draft.signingOrder {
                Text("Para mudar a ordem, toque e segure um destinatário e arraste.")
            }
        }
    }

    private var allowedTypes: [UTType] {
        var types: [UTType] = [.pdf, .jpeg, .png]
        if app.me?.capabilities.fileTypes.contains("docx") ?? false {
            types.append(contentsOf: [UTType(filenameExtension: "doc"), UTType(filenameExtension: "docx")].compactMap { $0 })
        }
        return types
    }

    private func preview(_ file: UploadFile) {
        do {
            previewURL = try TemporaryFiles.write(file.data, named: file.filename)
        } catch {
            app.show(message: "Não foi possível abrir \(file.filename).")
        }
    }

    private func loadPhotos(_ items: [PhotosPickerItem]) async {
        var number = model.draft.files.filter { $0.mimeType == "image/jpeg" }.count
        for item in items {
            guard let data = try? await item.loadTransferable(type: Data.self), let image = UIImage(data: data), let jpeg = image.jpegData(compressionQuality: 0.85) else {
                continue
            }
            number += 1
            model.add(UploadFile(filename: "Foto \(number).jpg", mimeType: "image/jpeg", data: jpeg))
        }
        photoItems = []
    }
}

enum AccountFileTypes {
    static let defaults = ["pdf", "jpg", "jpeg", "png"]
}

/// Destinatário na lista do envio: a ordem (ou o avatar), nome, contato, forma de envio e autenticação.
struct DraftRecipientRow: View {
    let recipient: DraftRecipient
    var order: Int?
    var problem: String?

    var body: some View {
        HStack(spacing: 12) {
            if let order {
                Text("\(order)")
                    .font(.headline)
                    .monospacedDigit()
                    .foregroundStyle(Theme.accent)
                    .frame(width: 40, height: 40)
                    .background(Circle().fill(Theme.accentContainer))
            } else {
                AvatarView(name: recipient.name, colorIndex: recipient.name.unicodeScalars.reduce(0) { $0 + Int($1.value) }, size: 40)
            }
            VStack(alignment: .leading, spacing: 2) {
                Text(recipient.name.isEmpty ? "Sem nome" : recipient.name)
                    .font(.body.weight(.semibold))
                    .foregroundStyle(Color.primary)
                Text(contact)
                    .font(.subheadline)
                    .foregroundStyle(Color.secondary)
                    .lineLimit(1)
                HStack(spacing: 4) {
                    SymbolImage(recipient.channel.symbol)
                    Text(recipient.channel.label)
                    Text("·")
                    Text(recipient.kind.signs ? recipient.authMethod.label : recipient.kind.label)
                        .lineLimit(1)
                }
                .font(.footnote)
                .foregroundStyle(Color.secondary)
                if let problem {
                    Text(problem)
                        .font(.footnote)
                        .foregroundStyle(Theme.danger)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            .alignmentGuide(.listRowSeparatorLeading) { $0[.leading] }
            Image(systemName: "chevron.forward")
                .font(.footnote.weight(.semibold))
                .foregroundStyle(Color(.tertiaryLabel))
        }
        .padding(.vertical, 2)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }

    private var contact: String {
        if recipient.channel == .email || recipient.normalizedPhone == nil {
            return recipient.email.isEmpty ? PhoneNumber.format(recipient.normalizedPhone) : recipient.email
        }
        return PhoneNumber.format(recipient.normalizedPhone)
    }
}

/// Confirmação do envio: o selo verde (com o pulo do símbolo), o título e os botões no vidro.
struct SentView: View {
    let detail: EnvelopeDetail
    let onOpen: () -> Void
    let onNew: () -> Void
    @State private var appeared = false

    var body: some View {
        VStack(spacing: 16) {
            Spacer()
            Image(systemName: "checkmark.seal")
                .font(.system(size: 72, weight: .semibold))
                .foregroundStyle(Theme.seal)
                .symbolEffect(.bounce, value: appeared)
                .accessibilityHidden(true)
            Text("Envelope enviado")
                .font(.title.bold())
                .accessibilityAddTraits(.isHeader)
            Text(detail.recipients.count == 1 ? "\(detail.recipients[0].displayName) vai receber o convite para \(detail.recipients[0].kind == .cc ? "a cópia" : "assinar")." : "Os destinatários vão receber o convite\(detail.signingOrderEnabled ? ", um de cada vez, na ordem da lista" : "").")
                .font(.body)
                .foregroundStyle(.secondary)
                .multilineTextAlignment(.center)
            Text("Você recebe um aviso a cada assinatura.")
                .font(.subheadline)
                .foregroundStyle(.secondary)
                .multilineTextAlignment(.center)
            Spacer()
            VStack(spacing: 12) {
                Button(action: onOpen) {
                    ButtonLabel("Ver envelope")
                }
                .actionButton(.primary)
                .accessibilityIdentifier("open-sent")
                Button(action: onNew) {
                    ButtonLabel("Enviar outro documento", spinner: Theme.accent)
                }
                .actionButton(.secondary)
            }
        }
        .padding(24)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(Color(.systemGroupedBackground))
        .onAppear { appeared = true }
    }
}

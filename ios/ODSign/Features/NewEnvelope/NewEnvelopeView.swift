import ODSignCore
import PhotosUI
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
/// de autenticação de cada um (como a tela Preparar do site, sem campos) e a ordem de assinatura.
struct NewEnvelopeView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.dismiss) private var dismiss
    @State private var model = NewEnvelopeModel()
    @State private var showImporter = false
    @State private var showScanner = false
    @State private var photoItems: [PhotosPickerItem] = []
    @State private var editing: EditingRecipient?
    @State private var confirmDiscard = false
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
                        Button("Cancelar") {
                            if model.isDirty { confirmDiscard = true } else { dismiss() }
                        }
                    }
                    ToolbarItem(placement: .confirmationAction) {
                        Button {
                            Task { await model.send(app) }
                        } label: {
                            if model.sending { ProgressView() } else { Text("Enviar").font(Theme.strong(16)) }
                        }
                        .disabled(model.sending)
                        .accessibilityIdentifier("send-envelope")
                    }
                } else {
                    ToolbarItem(placement: .confirmationAction) {
                        Button("Fechar") { dismiss() }
                    }
                }
            }
            .confirmationDialog("Descartar este envelope?", isPresented: $confirmDiscard, titleVisibility: .visible) {
                Button("Descartar", role: .destructive) { dismiss() }
            } message: {
                Text("Os documentos e destinatários escolhidos não serão enviados.")
            }
        }
        .interactiveDismissDisabled(model.isDirty && model.created == nil)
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
                    .font(Theme.body(16))
                    .accessibilityIdentifier("subject")
                TextField("Mensagem para os destinatários (opcional)", text: $model.draft.message, axis: .vertical)
                    .lineLimit(3...6)
                    .font(Theme.body(16))
            } header: {
                Text("Assunto e mensagem")
            }
            recipientsSection
            Section {
                Toggle(isOn: $model.draft.signingOrder) {
                    Label {
                        Text("Seguir a ordem da lista")
                    } icon: {
                        Icon("format_list_numbered", size: 20)
                    }
                }
                .font(Theme.body(16))
            } footer: {
                Text(model.draft.signingOrder ? "Cada pessoa recebe o convite depois que a anterior concluir." : "Todos recebem o convite ao mesmo tempo.")
            }
            if !problems.isEmpty {
                Section {
                    ForEach(problems, id: \.self) { problem in
                        Label {
                            Text(problem)
                                .font(Theme.body(14))
                        } icon: {
                            Icon("error", size: 18)
                        }
                        .foregroundStyle(Theme.danger600)
                    }
                } header: {
                    Text("Antes de enviar")
                }
            }
            if let error = model.error {
                Section {
                    NoticeBanner(message: error)
                        .listRowInsets(EdgeInsets())
                }
            }
        }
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
                HStack(spacing: 12) {
                    Icon(file.fileExtension == "pdf" ? "picture_as_pdf" : (["jpg", "jpeg", "png"].contains(file.fileExtension) ? "photo_camera" : "description"), size: 24)
                        .foregroundStyle(Theme.accent)
                    VStack(alignment: .leading, spacing: 2) {
                        Text(file.filename)
                            .font(Theme.label(15))
                            .foregroundStyle(Theme.ink900)
                            .lineLimit(2)
                        Text([Formatting.pages(file.pages), Formatting.fileSize(file.data.count)].filter { !$0.isEmpty }.joined(separator: " · "))
                            .font(Theme.body(13))
                            .foregroundStyle(Theme.ink700)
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
                    Label { Text("Escolher arquivo") } icon: { Image("ms-folder_open") }
                }
                if DocumentScannerView.isSupported {
                    Button {
                        showScanner = true
                    } label: {
                        Label { Text("Digitalizar com a câmera") } icon: { Image("ms-document_scanner") }
                    }
                }
                PhotosPicker(selection: $photoItems, maxSelectionCount: 10, matching: .images) {
                    Label { Text("Escolher fotos") } icon: { Image("ms-photo_camera") }
                }
            } label: {
                Label {
                    Text(model.draft.files.isEmpty ? "Adicionar documento" : "Adicionar outro documento")
                        .font(Theme.strong(16))
                } icon: {
                    Icon("upload_file", size: 20)
                }
                .foregroundStyle(Theme.accent)
            }
            .accessibilityIdentifier("add-document")
        } header: {
            Text("Documentos")
        } footer: {
            Text(filesFooter)
        }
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
                .buttonStyle(.plain)
            }
            .onDelete { offsets in
                model.draft.recipients.remove(atOffsets: offsets)
            }
            .onMove { from, to in
                model.draft.recipients.move(fromOffsets: from, toOffset: to)
            }
            Button {
                editing = EditingRecipient(recipient: DraftRecipient(), isNew: true)
            } label: {
                Label {
                    Text("Adicionar destinatário")
                        .font(Theme.strong(16))
                } icon: {
                    Icon("person_add", size: 20)
                }
                .foregroundStyle(Theme.accent)
            }
            .accessibilityIdentifier("add-recipient")
        } header: {
            Text("Destinatários")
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

/// Destinatário na lista do envio: nome, contato, forma de envio e autenticação.
struct DraftRecipientRow: View {
    let recipient: DraftRecipient
    var order: Int?
    var problem: String?

    var body: some View {
        HStack(spacing: 12) {
            if let order {
                Text("\(order)")
                    .font(Theme.bold(12, relativeTo: .caption))
                    .foregroundStyle(.white)
                    .frame(width: 22, height: 22)
                    .background(RoundedRectangle(cornerRadius: 2).fill(Theme.nanquim))
            }
            VStack(alignment: .leading, spacing: 3) {
                Text(recipient.name.isEmpty ? "Sem nome" : recipient.name)
                    .font(Theme.strong(15))
                    .foregroundStyle(Theme.ink900)
                Text(contact)
                    .font(Theme.body(13))
                    .foregroundStyle(Theme.ink700)
                    .lineLimit(1)
                HStack(spacing: 6) {
                    Icon(recipient.channel.symbol, size: 16)
                    Text(recipient.channel.label)
                    Text("·")
                    Text(recipient.kind.signs ? recipient.authMethod.label : recipient.kind.label)
                        .lineLimit(1)
                }
                .font(Theme.label(12, relativeTo: .caption))
                .foregroundStyle(Theme.ink500)
                if let problem {
                    Text(problem)
                        .font(Theme.body(12))
                        .foregroundStyle(Theme.danger600)
                }
            }
            Spacer(minLength: 0)
            Icon("chevron_right", size: 18)
                .foregroundStyle(Theme.ink500)
        }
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

/// Confirmação do envio.
struct SentView: View {
    let detail: EnvelopeDetail
    let onOpen: () -> Void
    let onNew: () -> Void

    var body: some View {
        VStack(spacing: 16) {
            Spacer()
            Icon("check_circle-fill", size: 48)
                .foregroundStyle(Theme.selo)
            Text("Envelope enviado")
                .font(Theme.display(26))
                .foregroundStyle(Theme.ink900)
            Text(detail.recipients.count == 1 ? "\(detail.recipients[0].displayName) vai receber o convite para \(detail.recipients[0].kind == .cc ? "a cópia" : "assinar")." : "Os destinatários vão receber o convite\(detail.signingOrderEnabled ? ", um de cada vez, na ordem da lista" : "").")
                .font(Theme.body(16))
                .foregroundStyle(Theme.ink700)
                .multilineTextAlignment(.center)
            Text("Você recebe um aviso a cada assinatura.")
                .font(Theme.body(14))
                .foregroundStyle(Theme.ink500)
            Spacer()
            Button("Ver envelope", action: onOpen)
                .buttonStyle(PrimaryButtonStyle())
                .accessibilityIdentifier("open-sent")
            Button("Enviar outro documento", action: onNew)
                .buttonStyle(SecondaryButtonStyle())
        }
        .padding(24)
        .background(Color.white)
    }
}

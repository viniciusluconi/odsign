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
/// de autenticação de cada um (como a tela Preparar do site, sem campos) e a ordem de assinatura. Janela de tela cheia
/// do M3: fechar (X) à esquerda e Enviar à direita, lista com os rótulos de seção, campos contornados e o interruptor.
struct NewEnvelopeView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.dismiss) private var dismiss
    @State private var model = NewEnvelopeModel()
    @State private var showImporter = false
    @State private var showScanner = false
    @State private var photoItems: [PhotosPickerItem] = []
    @State private var editing: EditingRecipient?
    @State private var dialog: DialogRequest?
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
                        IconButton("X", label: "Cancelar", target: 40) {
                            if model.isDirty { confirmDiscard() } else { dismiss() }
                        }
                    }
                    ToolbarItem(placement: .confirmationAction) {
                        Button {
                            Task { await model.send(app) }
                        } label: {
                            if model.sending {
                                CircularProgress(size: 24, lineWidth: 3)
                            } else {
                                Text("Enviar")
                                    .textStyle(.labelLarge)
                                    .foregroundStyle(Theme.primary)
                            }
                        }
                        .disabled(model.sending)
                        .accessibilityLabel("Enviar")
                        .accessibilityIdentifier("send-envelope")
                    }
                } else {
                    ToolbarItem(placement: .cancellationAction) {
                        IconButton("X", label: "Fechar", target: 40) { dismiss() }
                    }
                }
            }
        }
        .dialogHost($dialog)
        .interactiveDismissDisabled(model.isDirty && model.created == nil)
        .task {
            if let initialFile, model.draft.files.isEmpty {
                model.add(initialFile)
            }
            await model.loadRecent(app)
        }
    }

    private func confirmDiscard() {
        dialog = DialogRequest(title: "Descartar este envelope?", message: "Os documentos e destinatários escolhidos não serão enviados.", confirmTitle: "Descartar", destructive: true) {
            dismiss()
        }
    }

    private var problems: [String] {
        model.attempted ? model.draft.problems(capabilities: app.me?.capabilities) : []
    }

    private func header(_ title: String) -> some View {
        SectionHeader(title)
            .padding(.horizontal, Theme.margin - 4)
            .padding(.top, 16)
            .padding(.bottom, 4)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(Theme.surface)
            .listRowInsets(EdgeInsets())
    }

    private func footer(_ text: String) -> some View {
        Text(text)
            .textStyle(.bodySmall)
            .foregroundStyle(Theme.onSurfaceVariant)
            .padding(.horizontal, Theme.margin)
            .padding(.top, 4)
            .frame(maxWidth: .infinity, alignment: .leading)
            .listRowInsets(EdgeInsets())
    }

    private var form: some View {
        List {
            documentsSection
            Section {
                VStack(spacing: 16) {
                    OutlinedTextField("Assunto", text: Binding(get: { model.draft.subject }, set: { model.draft.subject = String($0.prefix(100)); model.subjectEdited = true }), identifier: "subject")
                    OutlinedTextField("Mensagem para os destinatários (opcional)", text: $model.draft.message, lines: 3...6, identifier: "message")
                }
                .padding(.horizontal, Theme.margin)
                .padding(.vertical, 8)
                .listRowInsets(EdgeInsets())
                .listRowSeparator(.hidden)
                .listRowBackground(Theme.surface)
            } header: {
                header("Assunto e mensagem")
            }
            recipientsSection
            Section {
                Toggle(isOn: $model.draft.signingOrder) {
                    HStack(spacing: 16) {
                        ListItemIcon(name: "ListOrdered")
                        Text("Seguir a ordem da lista")
                            .textStyle(.bodyLarge)
                            .foregroundStyle(Theme.onSurface)
                    }
                }
                .toggleStyle(.m3)
                .padding(.horizontal, 16)
                .frame(minHeight: 56)
                .listRowInsets(EdgeInsets())
                .listRowSeparator(.hidden)
                .listRowBackground(Theme.surface)
            } footer: {
                footer(model.draft.signingOrder ? "Cada pessoa recebe o convite depois que a anterior concluir." : "Todos recebem o convite ao mesmo tempo.")
            }
            if !problems.isEmpty {
                Section {
                    VStack(alignment: .leading, spacing: 8) {
                        ForEach(problems, id: \.self) { problem in
                            HStack(alignment: .top, spacing: 12) {
                                Icon("CircleAlert", size: 20)
                                    .foregroundStyle(Theme.error)
                                Text(problem)
                                    .textStyle(.bodyMedium)
                                    .foregroundStyle(Theme.onSurface)
                                    .frame(maxWidth: .infinity, alignment: .leading)
                            }
                        }
                    }
                    .padding(16)
                    .background(RoundedRectangle(cornerRadius: Theme.Shape.small).fill(Theme.errorContainer))
                    .padding(.horizontal, Theme.margin)
                    .listRowInsets(EdgeInsets())
                    .listRowSeparator(.hidden)
                    .listRowBackground(Theme.surface)
                } header: {
                    header("Antes de enviar")
                }
            }
            if let error = model.error {
                Section {
                    NoticeBanner(message: error)
                        .padding(.horizontal, Theme.margin)
                        .padding(.vertical, 8)
                        .listRowInsets(EdgeInsets())
                        .listRowSeparator(.hidden)
                        .listRowBackground(Theme.surface)
                }
            }
        }
        .listStyle(.plain)
        .scrollContentBackground(.hidden)
        .background(Theme.surface)
        .environment(\.fieldContainer, Theme.surface)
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
                ListItem(file.filename, supporting: [Formatting.pages(file.pages), Formatting.fileSize(file.data.count)].filter { !$0.isEmpty }.joined(separator: " · "), icon: file.fileExtension == "pdf" ? "FilePdf" : (["jpg", "jpeg", "png"].contains(file.fileExtension) ? "Camera" : "FileText"), iconTint: Theme.primary)
                    .listRowInsets(EdgeInsets())
                    .listRowBackground(Theme.surface)
                    .listRowSeparatorTint(Theme.outlineVariant)
            }
            .onDelete { offsets in
                model.draft.files.remove(atOffsets: offsets)
            }
            Menu {
                Button {
                    showImporter = true
                } label: {
                    Label { Text("Escolher arquivo") } icon: { Icon.image("FolderOpen") }
                }
                if DocumentScannerView.isSupported {
                    Button {
                        showScanner = true
                    } label: {
                        Label { Text("Digitalizar com a câmera") } icon: { Icon.image("ScanLine") }
                    }
                }
                PhotosPicker(selection: $photoItems, maxSelectionCount: 10, matching: .images) {
                    Label { Text("Escolher fotos") } icon: { Icon.image("Camera") }
                }
            } label: {
                ListItem(model.draft.files.isEmpty ? "Adicionar documento" : "Adicionar outro documento", icon: "FileUp", iconTint: Theme.primary, headlineColor: Theme.primary)
            }
            .listRowInsets(EdgeInsets())
            .listRowBackground(Theme.surface)
            .listRowSeparator(.hidden)
            .accessibilityIdentifier("add-document")
        } header: {
            header("Documentos")
        } footer: {
            footer(filesFooter)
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
                .buttonStyle(.listRow)
                .listRowInsets(EdgeInsets())
                .listRowBackground(Theme.surface)
                .listRowSeparatorTint(Theme.outlineVariant)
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
                ListItem("Adicionar destinatário", icon: "UserPlus", iconTint: Theme.primary, headlineColor: Theme.primary)
            }
            .buttonStyle(.listRow)
            .listRowInsets(EdgeInsets())
            .listRowBackground(Theme.surface)
            .listRowSeparator(.hidden)
            .accessibilityIdentifier("add-recipient")
        } header: {
            header("Destinatários")
        } footer: {
            if model.draft.recipients.count > 1 && model.draft.signingOrder {
                footer("Para mudar a ordem, toque e segure um destinatário e arraste.")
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

/// Destinatário na lista do envio (item de lista do M3): nome, contato, forma de envio e autenticação.
struct DraftRecipientRow: View {
    let recipient: DraftRecipient
    var order: Int?
    var problem: String?

    var body: some View {
        HStack(spacing: 16) {
            if let order {
                Text("\(order)")
                    .textStyle(.labelLarge)
                    .foregroundStyle(Theme.onPrimaryContainer)
                    .frame(width: 40, height: 40)
                    .background(Circle().fill(Theme.primaryContainer))
            } else {
                AvatarView(name: recipient.name, colorIndex: recipient.name.unicodeScalars.reduce(0) { $0 + Int($1.value) }, size: 40)
            }
            VStack(alignment: .leading, spacing: 2) {
                Text(recipient.name.isEmpty ? "Sem nome" : recipient.name)
                    .textStyle(.bodyLarge)
                    .foregroundStyle(Theme.onSurface)
                Text(contact)
                    .textStyle(.bodyMedium)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .lineLimit(1)
                HStack(spacing: 4) {
                    Icon(recipient.channel.icon, size: 16)
                    Text(recipient.channel.label)
                    Text("·")
                    Text(recipient.kind.signs ? recipient.authMethod.label : recipient.kind.label)
                        .lineLimit(1)
                }
                .textStyle(.labelMedium)
                .foregroundStyle(Theme.onSurfaceVariant)
                if let problem {
                    Text(problem)
                        .textStyle(.bodySmall)
                        .foregroundStyle(Theme.error)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            ListChevron()
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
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

/// Confirmação do envio: o ícone de 48 no verde do selo, o título e os botões preenchido e contornado.
struct SentView: View {
    let detail: EnvelopeDetail
    let onOpen: () -> Void
    let onNew: () -> Void

    var body: some View {
        VStack(spacing: 16) {
            Spacer()
            Icon("CircleCheck", size: 48)
                .foregroundStyle(Theme.seal)
            Text("Envelope enviado")
                .textStyle(.headlineSmall)
                .foregroundStyle(Theme.onSurface)
                .accessibilityAddTraits(.isHeader)
            Text(detail.recipients.count == 1 ? "\(detail.recipients[0].displayName) vai receber o convite para \(detail.recipients[0].kind == .cc ? "a cópia" : "assinar")." : "Os destinatários vão receber o convite\(detail.signingOrderEnabled ? ", um de cada vez, na ordem da lista" : "").")
                .textStyle(.bodyLarge)
                .foregroundStyle(Theme.onSurfaceVariant)
                .multilineTextAlignment(.center)
            Text("Você recebe um aviso a cada assinatura.")
                .textStyle(.bodyMedium)
                .foregroundStyle(Theme.onSurfaceVariant)
            Spacer()
            VStack(spacing: 0) {
                Button("Ver envelope", action: onOpen)
                    .buttonStyle(.m3(.filled, fullWidth: true))
                    .accessibilityIdentifier("open-sent")
                Button("Enviar outro documento", action: onNew)
                    .buttonStyle(.m3(.outlined, fullWidth: true))
            }
        }
        .padding(24)
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .background(Theme.surfaceContainerLowest)
    }
}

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
    /// A última tentativa ficou sem resposta: o envelope pode ter saído.
    var unanswered = false
    /// Fotos escolhidas que ainda não entraram na lista, de todas as escolhas.
    private var photosToRead = 0
    var readingPhotos: Bool { photosToRead > 0 }
    @ObservationIgnored private var sendKey = SendKey<EnvelopeDraft>()
    /// Preencher com IA: a pergunta a cada documento adicionado, a leitura e o que ela trouxe.
    @ObservationIgnored let ai = AiFillModel()

    init(files: [UploadFile] = [], mode: SendMode = .standard) {
        draft.mode = mode
        ai.prepare = self
        for file in files {
            add(file)
        }
    }

    var isDirty: Bool { !draft.files.isEmpty || !draft.recipients.isEmpty || !draft.subject.isEmpty }

    var stage: DraftStage {
        if sending { return .sending }
        if created != nil { return .none }
        return isDirty ? .editing : .empty
    }

    /// O que se perde ao descartar; depois de um envio sem resposta, o envelope pode ter saído.
    var discardMessage: String {
        unanswered
            ? "O envelope pode ter saído na última tentativa: confira em Envelopes. O que está nesta tela será descartado."
            : "Os documentos e destinatários escolhidos não serão enviados."
    }

    func add(_ file: UploadFile) {
        draft.files.append(file)
        if !subjectEdited && draft.subject.isEmpty {
            draft.subject = PlainText.limited(file.baseName, to: PlainText.subject)
        }
        ai.documentAdded()
    }

    /// Uma por vez, e as do iCloud demoram: até a última chegar, Enviar espera, para o envelope não sair sem ela. Devolve
    /// quantas não puderam ser lidas.
    func addPhotos(_ photos: [() async -> Data?]) async -> Int {
        photosToRead += photos.count
        var lost = 0
        for photo in photos {
            if let jpeg = await photo() {
                let number = draft.files.filter { $0.mimeType == "image/jpeg" }.count + 1
                add(UploadFile(filename: "Foto \(number).jpg", mimeType: "image/jpeg", data: jpeg))
            } else {
                lost += 1
            }
            photosToRead -= 1
        }
        return lost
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

    /// Sobe ou desce um destinatário na ordem da lista.
    func move(_ id: UUID, by offset: Int) {
        guard let index = draft.recipients.firstIndex(where: { $0.id == id }) else { return }
        let target = index + offset
        guard draft.recipients.indices.contains(target) else { return }
        draft.recipients.swapAt(index, target)
    }

    func loadRecent(_ app: AppModel) async {
        recent = (try? await app.api.recentRecipients()) ?? []
    }

    func send(_ app: AppModel) async {
        attempted = true
        error = nil
        guard !sending, !readingPhotos, !ai.applying, draft.problems(capabilities: app.me?.capabilities).isEmpty else { return }
        // Enviar com a IA lendo: vale a lista que a pessoa montou.
        ai.cancel()
        sending = true
        defer {
            sending = false
            app.sendingFinished(self)
        }
        do {
            created = try await app.api.createEnvelope(draft, key: sendKey.key(for: draft))
            // Saiu: o que vem agora é só atualizar os contadores, e a tela já é a da confirmação.
            sending = false
            // Preparar fechou no meio do envio: a pessoa fica sabendo como terminou.
            if app.newEnvelope?.model !== self {
                app.show(message: "Envelope enviado.")
            }
            app.sentCount += 1
            await app.refreshSummary()
            await app.loadHome()
        } catch {
            // Uma tentativa sem resposta pode ter saído, seja qual for o erro das seguintes.
            unanswered = unanswered || (error as? APIError) == APIError.noAnswer
            let text = app.sendingMessage(for: error)
            self.error = text
            if app.state == .signedIn, app.newEnvelope?.model !== self {
                app.toast = Toast(message: text, isError: true)
            }
        }
    }
}

/// Enviar documento (Preparar, o `FocusLayout` do web): tela cheia por cima, com a barra de 64 (X que pede para
/// descartar e o título) e, embaixo, a barra fixa com Descartar e Enviar para assinatura; os cartões Documentos (a área de
/// envio enquanto vazia; depois a lista, com Adicionar mais documentos: arquivo, digitalização e fotos),
/// Destinatários (ordem, nome, contato, forma de envio, papel e autenticação; Seguir a ordem da lista) e Mensagem; as
/// conferências antes de enviar num aviso de erro.
struct PrepareView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.dismiss) private var dismiss
    @State private var model: NewEnvelopeModel
    @State private var showImporter = false
    @State private var showScanner = false
    @State private var showPhotos = false
    @State private var photoItems: [PhotosPickerItem] = []
    @State private var editing: EditingRecipient?
    @State private var confirmingDiscard = false
    @State private var previewURL: URL?
    /// Quantas vezes a IA começou a ler: a tela vai até os destinatários.
    @State private var aiAccepted = 0

    struct EditingRecipient: Identifiable {
        let recipient: DraftRecipient
        let isNew: Bool
        var id: UUID { recipient.id }
    }

    init(model: NewEnvelopeModel) {
        _model = State(initialValue: model)
    }

    private var isWhatsApp: Bool { model.draft.isWhatsApp }
    private var isAskingAi: Bool { model.ai.isAsking(app) && !isCovered && !confirmingDiscard && app.linkToConfirm == nil }

    var body: some View {
        @Bindable var model = model
        VStack(spacing: 0) {
            topBar
            if let created = model.created {
                SentView(detail: created) {
                    dismiss()
                    app.open(.envelope(created.id))
                } onNew: {
                    let fresh = NewEnvelopeModel(mode: model.draft.mode)
                    app.newEnvelope?.model = fresh
                    self.model = fresh
                    Task { await self.model.loadRecent(app) }
                } onClose: {
                    dismiss()
                }
            } else {
                // Com o envio em curso, a tela não muda: o que está nela é o que está saindo.
                form
                    .disabled(model.sending)
                bottomBar
            }
        }
        .background(Theme.canvas.ignoresSafeArea())
        // Com outra tela por cima ou uma confirmação aberta, a pergunta espera.
        .accessibilityHidden(isAskingAi)
        .overlay { aiOffer }
        .animation(.easeOut(duration: 0.2), value: isAskingAi)
        .interactiveDismissDisabled(model.isDirty && model.created == nil)
        .sensoryFeedback(.success, trigger: model.created?.id)
        .confirmationDialog("Descartar este envelope?", isPresented: $confirmingDiscard, titleVisibility: .visible) {
            Button("Descartar", role: .destructive) { dismiss() }
            Button("Continuar editando", role: .cancel) {}
        } message: {
            Text(model.discardMessage)
        }
        .confirmsLink(app, model: model, when: !isCovered)
        .fileImporter(isPresented: $showImporter, allowedContentTypes: UploadTypes.allowed(app.me?.capabilities), allowsMultipleSelection: !isWhatsApp) { result in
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
        .photosPicker(isPresented: $showPhotos, selection: $photoItems, maxSelectionCount: isWhatsApp ? 1 : 10, matching: .images)
        .onChange(of: photoItems) { _, items in
            guard !items.isEmpty else { return }
            // A escolha seguinte começa vazia, mesmo com estas ainda chegando.
            photoItems = []
            Task { await loadPhotos(items) }
        }
        .quickLookPreview($previewURL)
        .sheet(item: $editing) { item in
            RecipientEditorView(recipient: item.recipient, isNew: item.isNew, capabilities: app.me?.capabilities, recent: model.recent, whatsappOnly: isWhatsApp, roles: app.me?.signRoles ?? [], suggest: suggestContacts) { saved in
                model.upsert(saved)
            } onDelete: {
                model.remove(item.recipient.id)
            }
            .confirmsLink(app, model: model, when: true)
        }
        .task {
            await model.loadRecent(app)
        }
        .toast(Binding(get: { app.toast }, set: { app.toast = $0 }))
    }

    @ViewBuilder
    private var aiOffer: some View {
        if isAskingAi {
            AiOfferDialog(documents: model.draft.files.count) {
                model.ai.accept(app)
                aiAccepted += 1
            } decline: {
                model.ai.decline()
            }
        }
    }

    /// Outra tela por cima de Preparar: a pergunta do link espera ela fechar (no destinatário, aparece sobre ele).
    private var isCovered: Bool {
        editing != nil || showImporter || showScanner || showPhotos || previewURL != nil
    }

    /// Os contatos da conta com o nome digitado; sem resposta, a pessoa segue digitando.
    private func suggestContacts(_ text: String) async -> [Contact] {
        guard app.me?.features?.contacts.available ?? false else { return [] }
        return (try? await app.api.suggestedContacts(for: text)) ?? []
    }

    private var problems: [String] {
        model.attempted ? model.draft.problems(capabilities: app.me?.capabilities) : []
    }

    // MARK: - Barras

    /// A barra de 64: o X (que pede para descartar) e o título.
    private var topBar: some View {
        HStack(spacing: 4) {
            IconButton("xmark", label: model.created == nil ? "Cancelar" : "Fechar", identifier: "prepare-close") {
                if model.created == nil && model.isDirty {
                    confirmingDiscard = true
                } else {
                    dismiss()
                }
            }
            .disabled(model.sending)
            .opacity(model.sending ? 0.38 : 1)
            Text(model.created == nil ? (isWhatsApp ? "Aceite via WhatsApp" : "Enviar documento") : "Enviado")
                .font(.title3)
                .foregroundStyle(Theme.onSurface)
                .lineLimit(1)
                .accessibilityAddTraits(.isHeader)
                .accessibilityIdentifier("prepare-title")
            Spacer(minLength: 0)
        }
        .padding(.horizontal, 4)
        .frame(height: 64)
        .background(Theme.canvas)
    }

    /// A barra fixa embaixo: Descartar e Enviar para assinatura (com o ícone de enviar preenchido).
    private var bottomBar: some View {
        HStack(spacing: 8) {
            Button("Descartar") {
                if model.isDirty {
                    confirmingDiscard = true
                } else {
                    dismiss()
                }
            }
            .pill(.text)
            .disabled(model.sending)
            .accessibilityIdentifier("prepare-discard")
            Spacer(minLength: 0)
            Button {
                Task { await model.send(app) }
            } label: {
                ButtonLabel("Enviar para assinatura", symbol: "paperplane.fill", loading: model.sending || model.readingPhotos)
            }
            .pill(.filled)
            .disabled(model.sending || model.readingPhotos || model.ai.applying)
            .accessibilityIdentifier("send-envelope")
        }
        .padding(.horizontal, Theme.pageMargin)
        .padding(.vertical, 12)
        .background(Theme.card.ignoresSafeArea(edges: .bottom))
        .overlay(alignment: .top) {
            RowDivider(leading: 0)
        }
    }

    // MARK: - Conteúdo

    private var form: some View {
        ScrollViewReader { proxy in
            fields
                .onChange(of: aiAccepted) { _, _ in
                    withAnimation { proxy.scrollTo("recipients", anchor: .top) }
                }
        }
    }

    private var fields: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                if let notice = app.waitingNotice {
                    Callout(notice, tone: .accent)
                }
                if !problems.isEmpty {
                    Callout(problems.joined(separator: "\n"), title: "Antes de enviar")
                        .accessibilityIdentifier("prepare-problems")
                }
                if let error = model.error {
                    Callout(error)
                }
                if isWhatsApp {
                    Callout("Cada pessoa recebe o documento no WhatsApp e aceita na própria conversa, confirmando com o CPF. O documento assinado volta para ela ali mesmo.", title: "Aceite via WhatsApp", tone: .info)
                        .accessibilityIdentifier("prepare-whatsapp-notice")
                }
                documentsCard
                recipientsCard
                    .id("recipients")
                if model.ai.status == .done, !model.ai.mentioned.isEmpty {
                    AiMentionedCard(mentioned: model.ai.mentioned) { model.ai.add($0, app) }
                }
                if isWhatsApp {
                    confirmationCard
                }
                messageCard
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 24)
        }
        .scrollDismissesKeyboard(.interactively)
    }

    // MARK: Documentos

    private var addMenu: some View {
        Group {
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
            Button {
                showPhotos = true
            } label: {
                Label("Escolher fotos", systemImage: "photo.on.rectangle")
            }
        }
    }

    private var documentsCard: some View {
        ContentCard(isWhatsApp ? "Documento" : "Documentos", padded: model.draft.files.isEmpty) {
            if model.draft.files.isEmpty {
                VStack(alignment: .leading, spacing: 8) {
                    Menu {
                        addMenu
                    } label: {
                        DropZoneLabel(title: isWhatsApp ? "Enviar documento" : "Enviar documentos", subtitle: isWhatsApp ? "Um documento por envio: toque para escolher, digitalizar ou tirar das fotos" : "Toque para escolher, digitalizar ou tirar das fotos")
                    }
                    .accessibilityIdentifier("add-document")
                    Text(filesHint)
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
            } else {
                VStack(spacing: 0) {
                    ForEach(Array(model.draft.files.enumerated()), id: \.element.id) { index, file in
                        if index > 0 {
                            RowDivider(leading: 68)
                        }
                        HStack(spacing: 0) {
                            Button {
                                preview(file)
                            } label: {
                                FileRow(name: file.filename, info: [Formatting.pages(file.pages), Formatting.fileSize(file.data.count)].filter { !$0.isEmpty }.joined(separator: " · "), symbol: Self.symbol(for: file), trailing: "eye")
                            }
                            .buttonStyle(RowButtonStyle())
                            .accessibilityLabel("Ver \(file.filename)")
                            IconButton("trash", label: "Remover \(file.filename)", identifier: "remove-document-\(index)") {
                                withAnimation {
                                    model.draft.files.removeAll { $0.id == file.id }
                                }
                            }
                            .padding(.trailing, 4)
                        }
                    }
                    if !isWhatsApp {
                        RowDivider(leading: 0)
                        Menu {
                            addMenu
                        } label: {
                            Label("Adicionar mais documentos", systemImage: "plus")
                            .font(.subheadline.weight(.medium))
                            .foregroundStyle(Theme.accent)
                            .frame(maxWidth: .infinity, minHeight: 48)
                            .background(Theme.primaryContainer.opacity(0.35))
                            .contentShape(Rectangle())
                        }
                        .accessibilityIdentifier("add-document")
                    }
                }
            }
        }
    }

    static func symbol(for file: UploadFile) -> String {
        if file.fileExtension == "pdf" { return "doc.richtext" }
        if ["jpg", "jpeg", "png"].contains(file.fileExtension) { return "photo" }
        return "doc.text"
    }

    private var filesHint: String {
        let caps = app.me?.capabilities
        let types = (caps?.fileTypes ?? UploadTypes.defaults).filter { $0 != "jpeg" }.map { $0.uppercased() }
        return "\(types.joined(separator: ", ")), até \(caps?.maxFileMb ?? 25) MB cada e \(caps?.totalMb ?? 30) MB no total."
    }

    // MARK: Destinatários

    private var recipientsCard: some View {
        @Bindable var model = model
        return ContentCard(isWhatsApp ? "Quem vai aceitar" : "Destinatários", padded: false) {
            VStack(alignment: .leading, spacing: 0) {
                AiResult(ai: model.ai, unavailable: model.draft.files.isEmpty ? nil : app.me?.features?.aiRecipients?.reason)
                if model.ai.status == .reading {
                    AiReadingPanel(step: model.ai.step) { model.ai.cancel() }
                } else {
                    people
                }
                if !isWhatsApp {
                    RowDivider(leading: 0)
                    signingOrderRow
                }
            }
        }
    }

    /// O primeiro problema da pessoa, depois de tocar em Enviar.
    private func problem(of recipient: DraftRecipient) -> String? {
        guard model.attempted else { return nil }
        let problems = isWhatsApp ? recipient.whatsappProblems() : recipient.problems(capabilities: app.me?.capabilities)
        return problems.first
    }

    /// A lista de quem recebe e o Adicionar; enquanto a IA lê, o lugar dela é do andamento.
    @ViewBuilder
    private var people: some View {
        ForEach(Array(model.draft.recipients.enumerated()), id: \.element.id) { index, recipient in
            if index > 0 {
                RowDivider(leading: 68)
            }
            DraftRecipientRow(recipient: recipient, order: model.draft.signingOrder && !isWhatsApp ? index + 1 : nil, problem: problem(of: recipient), canMoveUp: index > 0, canMoveDown: index < model.draft.recipients.count - 1, whatsappOnly: isWhatsApp, roles: app.me?.signRoles ?? []) {
                editing = EditingRecipient(recipient: recipient, isNew: false)
            } move: { offset in
                withAnimation { model.move(recipient.id, by: offset) }
            } remove: {
                withAnimation { model.remove(recipient.id) }
            }
        }
        if !model.draft.recipients.isEmpty {
            RowDivider(leading: 0)
        }
        Button {
            editing = EditingRecipient(recipient: DraftRecipient(channel: isWhatsApp ? .whatsapp : (app.me?.capabilities.defaultChannel ?? .email)), isNew: true)
        } label: {
            Label(isWhatsApp ? "Adicionar quem vai aceitar" : "Adicionar destinatário", systemImage: "person.badge.plus")
                .font(.subheadline.weight(.medium))
                .foregroundStyle(Theme.accent)
                .frame(maxWidth: .infinity, minHeight: 48)
                .contentShape(Rectangle())
        }
        .buttonStyle(RowButtonStyle())
        .accessibilityIdentifier("add-recipient")
    }

    private var signingOrderRow: some View {
        @Bindable var model = model
        return SwitchRow("Seguir a ordem da lista", detail: model.draft.signingOrder ? "Cada pessoa recebe o convite depois que a anterior concluir." : "Todos recebem o convite ao mesmo tempo.", symbol: "list.number", isOn: $model.draft.signingOrder, identifier: "signing-order")
    }

    // MARK: Confirmação (Aceite via WhatsApp)

    /// "Só o CPF" ou "CPF e foto do documento" (o documento pessoal pela câmera do WhatsApp, quando a conta tem).
    private var confirmationCard: some View {
        ContentCard("Como a pessoa confirma", padded: false) {
            VStack(spacing: 0) {
                ChoiceRow("Só o CPF", detail: "A pessoa toca em Assinar e confirma com o CPF, na conversa.", symbol: "person.text.rectangle", selected: !model.draft.requiresDocumentPhoto, identifier: "whatsapp-cpf") {
                    model.draft.requiresDocumentPhoto = false
                }
                if app.me?.capabilities.isAvailable(method: .document) ?? false {
                    RowDivider(leading: 56)
                    ChoiceRow("CPF e foto do documento", detail: "Além do CPF, a pessoa fotografa o documento pessoal pela câmera do WhatsApp.", symbol: "camera", selected: model.draft.requiresDocumentPhoto, identifier: "whatsapp-document") {
                        model.draft.requiresDocumentPhoto = true
                    }
                }
            }
        }
        .sensoryFeedback(.selection, trigger: model.draft.requiresDocumentPhoto)
    }

    // MARK: Mensagem

    private var messageCard: some View {
        @Bindable var model = model
        return ContentCard("Mensagem") {
            VStack(spacing: 16) {
                OutlinedField("Assunto", text: Binding(get: { model.draft.subject }, set: { model.draft.subject = PlainText.limited($0, to: PlainText.subject); model.subjectEdited = true }), supporting: "\(PlainText.count(model.draft.subject))/100", identifier: "subject")
                OutlinedField("Mensagem para os destinatários (opcional)", text: $model.draft.message, lines: 3...8, identifier: "message")
            }
        }
    }

    // MARK: - Arquivos

    private func preview(_ file: UploadFile) {
        do {
            previewURL = try TemporaryFiles.write(file.data, named: file.filename)
        } catch {
            app.show(message: "Não foi possível abrir \(file.filename).")
        }
    }

    private func loadPhotos(_ items: [PhotosPickerItem]) async {
        let lost = await model.addPhotos(items.map { item in
            {
                guard let data = try? await item.loadTransferable(type: Data.self) else { return nil }
                return UIImage(data: data)?.jpegData(compressionQuality: 0.85)
            }
        })
        if lost > 0 {
            app.show(message: lost == 1 ? "Uma foto não pôde ser lida e ficou de fora." : "\(lost) fotos não puderam ser lidas e ficaram de fora.")
        }
    }
}

private extension View {
    /// Um aviso ou um link tocado com o envelope em montagem: pergunta antes de descartar.
    func confirmsLink(_ app: AppModel, model: NewEnvelopeModel, when active: Bool) -> some View {
        confirmationDialog(
            "Descartar este envelope?",
            isPresented: Binding(get: { active && app.linkToConfirm != nil }, set: { if !$0 { app.linkToConfirm = nil } }),
            titleVisibility: .visible
        ) {
            Button("Descartar e abrir", role: .destructive) { [link = app.linkToConfirm] in
                if let link {
                    app.discardAndOpen(link)
                }
            }
            Button("Continuar editando", role: .cancel) {}
        } message: {
            Text(model.discardMessage)
        }
    }
}

/// O desenho da área de envio dentro do cartão Documentos de Preparar (o mesmo do Início).
private struct DropZoneLabel: View {
    var title = "Enviar documentos"
    let subtitle: String

    var body: some View {
        VStack(spacing: 12) {
            Image(systemName: "arrow.up.doc")
                .font(.system(size: 22))
                .foregroundStyle(Theme.onPrimaryContainer)
                .frame(width: 56, height: 56)
                .background(Circle().fill(Theme.primaryContainer))
            VStack(spacing: 4) {
                Text(title)
                    .font(.title3)
                    .foregroundStyle(Theme.onSurface)
                Text(subtitle)
                    .font(.subheadline)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
            .multilineTextAlignment(.center)
        }
        .padding(.vertical, 24)
        .padding(.horizontal, 16)
        .frame(maxWidth: .infinity)
        .overlay(
            RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous)
                .strokeBorder(Theme.outlineControl, style: StrokeStyle(lineWidth: 1.5, dash: [6, 5]))
        )
        .contentShape(RoundedRectangle(cornerRadius: Theme.Radius.lg, style: .continuous))
    }
}

/// Destinatário na lista de Preparar: a ordem (ou o avatar), o nome, o contato, a forma de envio, o papel e a
/// autenticação; o toque abre o editor e o ⋮ sobe, desce ou remove.
struct DraftRecipientRow: View {
    let recipient: DraftRecipient
    var order: Int?
    var problem: String?
    var canMoveUp = false
    var canMoveDown = false
    /// No Aceite via WhatsApp: só o celular e a assinatura pelo WhatsApp.
    var whatsappOnly = false
    /// Os nomes dos papéis na assinatura.
    var roles: [SignRole] = []
    let edit: () -> Void
    let move: (Int) -> Void
    let remove: () -> Void

    var body: some View {
        HStack(spacing: 0) {
            Button(action: edit) {
                HStack(spacing: 12) {
                    if let order {
                        Text("\(order)")
                            .font(.body.weight(.medium))
                            .monospacedDigit()
                            .foregroundStyle(Theme.onPrimaryContainer)
                            .frame(width: 40, height: 40)
                            .background(Circle().fill(Theme.primaryContainer))
                            .accessibilityLabel("Ordem \(order)")
                    } else {
                        Avatar(recipient.name, colorIndex: Avatar.colorIndex(for: recipient.name), size: 40)
                    }
                    VStack(alignment: .leading, spacing: 2) {
                        Text(recipient.name.isEmpty ? "Sem nome" : recipient.name)
                            .font(.subheadline.weight(.medium))
                            .foregroundStyle(Theme.onSurface)
                        if !contact.isEmpty {
                            Text(contact)
                                .font(.caption)
                                .foregroundStyle(Theme.onSurfaceVariant)
                                .lineLimit(1)
                        }
                        HStack(spacing: 4) {
                            SymbolImage(whatsappOnly ? Channel.whatsapp.symbol : recipient.channel.symbol)
                            Text(whatsappOnly ? Channel.whatsapp.label : recipient.channel.label)
                            Text("·")
                            Text(whatsappOnly ? "Assinatura pelo WhatsApp" : (recipient.kind.signs ? recipient.authMethod.label : recipient.kind.label))
                                .lineLimit(1)
                        }
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        if let role = recipient.roleText(roles) {
                            Text("Assina como \(role)")
                                .font(.caption)
                                .foregroundStyle(Theme.onSurfaceVariant)
                                .multilineTextAlignment(.leading)
                        }
                        AiRowNote(recipient: recipient)
                        if let problem {
                            Text(problem)
                                .font(.caption)
                                .foregroundStyle(Theme.danger)
                        }
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                }
                .padding(.leading, 16)
                .padding(.vertical, 12)
                .contentShape(Rectangle())
            }
            .buttonStyle(RowButtonStyle())
            .accessibilityHint("Abre o destinatário")
            Menu {
                Button(action: edit) {
                    Label("Editar", systemImage: "pencil")
                }
                if canMoveUp {
                    Button {
                        move(-1)
                    } label: {
                        Label("Mover para cima", systemImage: "arrow.up")
                    }
                }
                if canMoveDown {
                    Button {
                        move(1)
                    } label: {
                        Label("Mover para baixo", systemImage: "arrow.down")
                    }
                }
                Button(role: .destructive, action: remove) {
                    Label("Remover", systemImage: "trash")
                }
            } label: {
                Image(systemName: "ellipsis")
                    .font(.system(size: 17, weight: .medium))
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .frame(width: 48, height: 48)
                    .contentShape(Rectangle())
            }
            .accessibilityLabel("Mais ações de \(recipient.name.isEmpty ? "destinatário" : recipient.name)")
            .padding(.trailing, 4)
        }
    }

    private var contact: String {
        if whatsappOnly {
            return PhoneNumber.format(recipient.normalizedPhone)
        }
        if recipient.channel == .email || recipient.normalizedPhone == nil {
            return recipient.email.isEmpty ? PhoneNumber.format(recipient.normalizedPhone) : recipient.email
        }
        return PhoneNumber.format(recipient.normalizedPhone)
    }
}

/// Confirmação do envio: o selo no círculo verde, o título e os botões.
struct SentView: View {
    let detail: EnvelopeDetail
    let onOpen: () -> Void
    let onNew: () -> Void
    let onClose: () -> Void
    @State private var appeared = false

    init(detail: EnvelopeDetail, onOpen: @escaping () -> Void, onNew: @escaping () -> Void, onClose: @escaping () -> Void) {
        self.detail = detail
        self.onOpen = onOpen
        self.onNew = onNew
        self.onClose = onClose
    }

    var body: some View {
        ScrollView {
            VStack(spacing: 16) {
                Image(systemName: "checkmark.seal")
                    .font(.system(size: 36))
                    .foregroundStyle(Theme.successInk)
                    .frame(width: 80, height: 80)
                    .background(Circle().fill(Theme.successContainer))
                    .symbolEffect(.bounce, value: appeared)
                    .accessibilityHidden(true)
                Text("Envelope enviado")
                    .font(.title2)
                    .foregroundStyle(Theme.onSurface)
                    .accessibilityAddTraits(.isHeader)
                Text(message)
                    .font(.body)
                    .foregroundStyle(Theme.onSurfaceVariant)
                Text("Você recebe um aviso a cada assinatura.")
                    .font(.subheadline)
                    .foregroundStyle(Theme.onSurfaceVariant)
                VStack(spacing: 12) {
                    Button("Ver envelope", action: onOpen)
                        .pill(.filled, fullWidth: true)
                        .accessibilityIdentifier("open-sent")
                    Button("Enviar outro documento", action: onNew)
                        .pill(.outlined, fullWidth: true)
                    Button("Fechar", action: onClose)
                        .pill(.text)
                }
                .padding(.top, 16)
            }
            .multilineTextAlignment(.center)
            .padding(.horizontal, 24)
            .padding(.vertical, 32)
            .frame(maxWidth: .infinity)
            .background(RoundedRectangle(cornerRadius: Theme.Radius.xl, style: .continuous).fill(Theme.card))
            .padding(Theme.pageMargin)
        }
        .onAppear { appeared = true }
    }

    private var message: String {
        if detail.recipients.count == 1 {
            let recipient = detail.recipients[0]
            return "\(recipient.displayName) vai receber o convite para \(recipient.kind == .cc ? "a cópia" : "assinar")."
        }
        return "Os destinatários vão receber o convite\(detail.signingOrderEnabled ? ", um de cada vez, na ordem da lista" : "")."
    }
}

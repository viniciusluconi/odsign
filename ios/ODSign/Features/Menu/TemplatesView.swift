import ODSignCore
import SwiftUI

/// Modelos (o item da gaveta): a lista com a busca; o modelo mostra os documentos e os papéis e o Usar modelo pede quem
/// ocupa cada papel e envia. Criar e editar modelos ficam no site (precisam dos campos no documento).
struct TemplatesView: View {
    @Environment(AppModel.self) private var app
    @State private var list = PagedList<TemplateRow, String>()
    @State private var search = ""
    @State private var error: String?

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                PageHeader("Modelos", description: "Envie documentos que se repetem em poucos toques. Criar e editar modelos fica no site.")
                SearchPill(text: $search, prompt: "Buscar modelos", identifier: "templates-search")
                if let error {
                    Callout(error, actionTitle: "Tentar de novo") {
                        Task { await load() }
                    }
                }
                if list.isEmpty {
                    ContentCard {
                        if search.isEmpty {
                            EmptyState(symbol: "doc.on.doc", title: "Nenhum modelo ainda", message: "Os modelos criados no site aparecem aqui para usar no iPhone.")
                        } else {
                            EmptyState(symbol: "magnifyingglass", title: "Nada encontrado para “\(search)”", message: "Busque pelo nome ou pela descrição do modelo.")
                        }
                    }
                } else if items.isEmpty {
                    if error == nil {
                        LoadingView()
                    }
                } else {
                    ContentCard(padded: false) {
                        LazyVStack(spacing: 0) {
                            ForEach(Array(items.enumerated()), id: \.element.id) { index, template in
                                if index > 0 {
                                    RowDivider(leading: 68)
                                }
                                Button {
                                    app.push(.template(template.id))
                                } label: {
                                    TemplateRowView(template: template)
                                }
                                .buttonStyle(RowButtonStyle())
                                .accessibilityIdentifier("template-\(index)")
                                .onAppear {
                                    if template.id == items.last?.id {
                                        Task { await loadMore() }
                                    }
                                }
                            }
                        }
                    }
                    if list.loadingMore {
                        ProgressView()
                            .tint(Theme.accent)
                            .frame(maxWidth: .infinity)
                    }
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .scrollDismissesKeyboard(.interactively)
        .refreshable { await load(fromTheTop: true) }
        .task(id: search) {
            if !search.isEmpty {
                try? await Task.sleep(nanoseconds: 350_000_000)
                if Task.isCancelled { return }
            }
            await load()
        }
        .workspacePage()
    }

    private var items: [TemplateRow] { list.items }

    /// Ao voltar de um modelo, a pessoa continua onde estava; puxar para atualizar recomeça do topo.
    private func load(fromTheTop: Bool = false) async {
        let search = search
        list.want(search)
        if !list.answered && !fromTheTop {
            error = nil
        }
        do {
            let fetch = { (cursor: String?) in try await app.api.templates(search: search, page: cursor.flatMap(Int.init) ?? 1).slice }
            let first = fromTheTop ? try await fetch(nil) : nil
            let fresh = fromTheTop ? nil : try await list.reloaded(search, fetch: fetch)
            if Task.isCancelled { return }
            if let first {
                list.first(search, first)
            } else if let fresh {
                list.replace(with: fresh)
            }
            if list.wanted == search {
                error = nil
            }
        } catch is CancellationError {
            // Outra busca começou antes desta terminar.
        } catch {
            let text = app.message(for: error)
            if list.fail(search) {
                self.error = text
            }
        }
    }

    /// A página seguinte da busca que está na tela (a que chega depois de trocar a busca é descartada).
    private func loadMore() async {
        guard let search = list.wanted, let cursor = list.nextToAsk, let page = Int(cursor) else { return }
        list.ask(cursor)
        do {
            list.more(search, cursor, try await app.api.templates(search: search, page: page).slice)
        } catch {
            list.fail(search)
        }
    }
}

/// Linha do modelo: o ícone, o nome, a descrição e "1 documento · Cliente, Testemunha".
struct TemplateRowView: View {
    let template: TemplateRow

    var body: some View {
        HStack(spacing: 12) {
            IconCircle("doc.on.doc", background: Theme.primaryContainer, foreground: Theme.onPrimaryContainer)
            VStack(alignment: .leading, spacing: 2) {
                Text(template.name)
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.onSurface)
                    .lineLimit(2)
                    .multilineTextAlignment(.leading)
                if let description = template.description, !description.isEmpty {
                    Text(description)
                        .font(.caption)
                        .foregroundStyle(Theme.onSurfaceVariant)
                        .lineLimit(2)
                        .multilineTextAlignment(.leading)
                }
                Text(summary)
                    .font(.caption)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .lineLimit(1)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            Image(systemName: "chevron.forward")
                .font(.system(size: 13, weight: .semibold))
                .foregroundStyle(Theme.onSurfaceVariant)
                .accessibilityHidden(true)
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }

    private var summary: String {
        var parts = [template.documents == 1 ? "1 documento" : "\(template.documents) documentos"]
        if !template.roles.isEmpty {
            parts.append(template.roles.joined(separator: ", "))
        }
        return parts.joined(separator: " · ")
    }
}

/// O modelo: os documentos e os papéis de quem assina, com o Usar modelo.
struct TemplateDetailView: View {
    @Environment(AppModel.self) private var app
    let id: String
    @State private var template: TemplateDetail?
    @State private var error: String?

    init(id: String) {
        self.id = id
    }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                if let template {
                    PageHeader(template.name, description: template.description)
                    if app.me?.user.canSend ?? false {
                        Button {
                            app.push(.useTemplate(template.id))
                        } label: {
                            ButtonLabel("Usar modelo", symbol: "paperplane.fill")
                        }
                        .pill(.filled, fullWidth: true)
                        .disabled(template.documentsList.isEmpty)
                        .accessibilityIdentifier("template-use")
                        if template.documentsList.isEmpty {
                            Callout("Adicione um documento ao modelo, no site, para usá-lo.", tone: .info)
                        }
                    }
                    ContentCard("Documentos", padded: false) {
                        VStack(spacing: 0) {
                            ForEach(Array(template.documentsList.enumerated()), id: \.element.id) { index, document in
                                if index > 0 {
                                    RowDivider(leading: 68)
                                }
                                HStack(spacing: 12) {
                                    IconCircle("doc.richtext")
                                    VStack(alignment: .leading, spacing: 2) {
                                        Text(document.name)
                                            .font(.subheadline.weight(.medium))
                                            .foregroundStyle(Theme.onSurface)
                                        if let pages = document.pages {
                                            Text(Formatting.pages(pages))
                                                .font(.caption)
                                                .foregroundStyle(Theme.onSurfaceVariant)
                                        }
                                    }
                                    .frame(maxWidth: .infinity, alignment: .leading)
                                }
                                .padding(.horizontal, 16)
                                .padding(.vertical, 12)
                                .accessibilityElement(children: .combine)
                            }
                        }
                    }
                    if !template.recipients.isEmpty {
                        ContentCard("Papéis", padded: false) {
                            VStack(spacing: 0) {
                                ForEach(Array(template.recipients.enumerated()), id: \.element.id) { index, role in
                                    if index > 0 {
                                        RowDivider(leading: 68)
                                    }
                                    HStack(spacing: 12) {
                                        Text("\(index + 1)")
                                            .font(.body.weight(.medium))
                                            .monospacedDigit()
                                            .foregroundStyle(Theme.onPrimaryContainer)
                                            .frame(width: 40, height: 40)
                                            .background(Circle().fill(Theme.primaryContainer))
                                        VStack(alignment: .leading, spacing: 2) {
                                            Text(role.role)
                                                .font(.subheadline.weight(.medium))
                                                .foregroundStyle(Theme.onSurface)
                                            Text(roleDetail(role))
                                                .font(.caption)
                                                .foregroundStyle(Theme.onSurfaceVariant)
                                                .fixedSize(horizontal: false, vertical: true)
                                        }
                                        .frame(maxWidth: .infinity, alignment: .leading)
                                    }
                                    .padding(.horizontal, 16)
                                    .padding(.vertical, 12)
                                    .accessibilityElement(children: .combine)
                                }
                            }
                        }
                    }
                    if template.signingOrder {
                        Callout("As pessoas assinam uma de cada vez, na ordem dos papéis.", tone: .info)
                    }
                } else if let error {
                    Callout(error, actionTitle: "Tentar de novo") {
                        Task { await load() }
                    }
                } else {
                    LoadingView()
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .refreshable { await load() }
        .task { await load() }
        .workspacePage()
    }

    private func roleDetail(_ role: TemplateRole) -> String {
        var parts: [String] = [role.kind.label]
        if role.kind.signs, let method = role.authentication {
            parts.append(method.label)
        }
        if let name = role.name, !name.isEmpty {
            parts.append(name)
        }
        return parts.joined(separator: " · ")
    }

    private func load() async {
        do {
            template = try await app.api.template(id: id)
            error = nil
        } catch {
            self.error = app.message(for: error)
        }
    }
}

/// O que está sendo preenchido em Usar modelo e o envio.
@Observable
@MainActor
final class UseTemplateModel {
    let id: String
    var template: TemplateDetail?
    var fills: [TemplateFill] = []
    var subject = ""
    var attempted = false
    var sending = false
    var error: String?
    var sent: EnvelopeDetail?
    @ObservationIgnored private var sendKey = SendKey<TemplateUse>()

    init(id: String) {
        self.id = id
    }

    func problems(_ capabilities: Capabilities?) -> [String] {
        guard attempted else { return [] }
        var list: [String] = []
        if subject.trimmingCharacters(in: .whitespaces).isEmpty {
            list.append("Dê um assunto ao envelope.")
        }
        return list + fills.flatMap { $0.problems(capabilities: capabilities) }
    }

    func load(_ app: AppModel) async {
        do {
            let detail = try await app.api.template(id: id)
            template = detail
            subject = PlainText.limited(detail.subject ?? detail.name, to: PlainText.subject)
            fills = detail.fills(capabilities: app.me?.capabilities)
            error = nil
        } catch {
            self.error = app.message(for: error)
        }
    }

    /// Enviar outro documento: o formulário do modelo de novo.
    func another(_ capabilities: Capabilities?) {
        sent = nil
        // Outro documento é outro envio: com a chave de antes, o servidor devolveria o envelope que já saiu.
        sendKey = SendKey()
        attempted = false
        if let template {
            fills = template.fills(capabilities: capabilities)
        }
    }

    func send(_ app: AppModel) async {
        attempted = true
        error = nil
        guard !sending, let template, problems(app.me?.capabilities).isEmpty else { return }
        sending = true
        do {
            let text = subject.trimmingCharacters(in: .whitespacesAndNewlines)
            let use = TemplateUse(recipients: fills.map(\.body), subject: text == template.subject ? nil : text)
            sent = try await app.api.useTemplate(id: template.id, use, key: sendKey.key(for: use))
            // Saiu: o que vem agora é só atualizar os contadores, e a pessoa já pode enviar outro.
            sending = false
            // Saiu da página no meio do envio: a pessoa fica sabendo como terminou.
            if app.path.last != .useTemplate(id) {
                app.show(message: "Envelope enviado.")
            }
            app.sentCount += 1
            await app.refreshSummary()
            await app.loadHome()
        } catch {
            sending = false
            let text = app.sendingMessage(for: error)
            self.error = text
            if app.path.last != .useTemplate(id) {
                app.toast = Toast(message: text, isError: true)
            }
        }
    }
}

/// Usar modelo: para cada papel, o nome, a forma de envio e o e-mail ou o celular; Enviar manda o envelope e mostra a
/// confirmação.
struct UseTemplateView: View {
    @Environment(AppModel.self) private var app
    @State private var model: UseTemplateModel

    init(id: String) {
        _model = State(initialValue: UseTemplateModel(id: id))
    }

    private var capabilities: Capabilities? { app.me?.capabilities }

    private var channels: [Channel] {
        Channel.allCases.filter { capabilities?.isAvailable(channel: $0) ?? ($0 == .email) }
    }

    /// O modelo só com o documento, sem papéis: quem recebe é dito aqui, como em Preparar.
    private var choosesPeople: Bool { model.template?.recipients.isEmpty ?? false }

    private var problems: [String] { model.problems(capabilities) }

    var body: some View {
        Group {
            if let sent = model.sent {
                SentView(detail: sent) {
                    app.open(.envelope(sent.id))
                } onNew: {
                    model.another(capabilities)
                } onClose: {
                    app.goBack()
                    app.goBack()
                }
            } else {
                form
            }
        }
        .task {
            if model.template == nil {
                await model.load(app)
            }
        }
        .sensoryFeedback(.success, trigger: model.sent?.id)
        .workspacePage()
    }

    private var form: some View {
        @Bindable var model = model
        return ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                PageHeader("Usar modelo", description: model.template.map { "\($0.name): diga quem \(choosesPeople ? "recebe" : "fica em cada papel")." })
                if !problems.isEmpty {
                    Callout(problems.joined(separator: "\n"), title: "Antes de enviar")
                        .accessibilityIdentifier("use-template-problems")
                }
                if let error = model.error {
                    Callout(error)
                }
                if model.template == nil {
                    LoadingView()
                } else {
                    ForEach($model.fills) { $fill in
                        ContentCard(fill.role, trailing: {
                            if choosesPeople && model.fills.count > 1 {
                                IconButton("trash", label: "Remover destinatário", identifier: "use-remove-\(fill.id)") {
                                    model.fills.removeAll { $0.id == fill.id }
                                }
                            }
                        }, content: {
                            VStack(alignment: .leading, spacing: 16) {
                                OutlinedField("Nome completo", text: $fill.name, content: .name, capitalization: .words, identifier: "use-name-\(fill.id)")
                                if channels.count > 1 {
                                    SegmentedButtons(options: channels, selection: $fill.channel, label: \.label) { channel in
                                        "use-channel-\(fill.id)-\(channel.rawValue)"
                                    }
                                }
                                if fill.channel == .email {
                                    OutlinedField("E-mail", text: $fill.email, keyboard: .emailAddress, content: .emailAddress, capitalization: .never, identifier: "use-email-\(fill.id)")
                                } else {
                                    OutlinedField("Celular com DDD", text: Binding(get: { fill.phone }, set: { fill.phone = PhoneNumber.typing($0, previous: fill.phone) }), supporting: "O convite vai pelo \(fill.channel.label).", keyboard: .phonePad, content: .telephoneNumber, identifier: "use-phone-\(fill.id)")
                                }
                            }
                        })
                    }
                    if choosesPeople && model.fills.count < TemplateFill.limit {
                        Button {
                            model.fills.append(TemplateFill(person: (model.fills.map(\.id).max() ?? 0) + 1, capabilities: capabilities))
                        } label: {
                            ButtonLabel("Adicionar destinatário", symbol: "person.badge.plus")
                        }
                        .pill(.outlined, fullWidth: true)
                        .accessibilityIdentifier("use-add-person")
                    }
                    ContentCard("Mensagem") {
                        OutlinedField("Assunto", text: Binding(get: { model.subject }, set: { model.subject = PlainText.limited($0, to: PlainText.subject) }), supporting: "\(PlainText.count(model.subject))/100", identifier: "use-subject")
                    }
                    Button {
                        Task { await model.send(app) }
                    } label: {
                        ButtonLabel("Enviar para assinatura", symbol: "paperplane.fill", loading: model.sending)
                    }
                    .pill(.filled, fullWidth: true)
                    .disabled(model.sending)
                    .accessibilityIdentifier("use-template-send")
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .scrollDismissesKeyboard(.interactively)
    }
}

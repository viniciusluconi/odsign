import ODSignCore
import SwiftUI

@Observable
@MainActor
final class SupportListModel {
    var conversations: [SupportConversation] = []
    var counts: SupportCounts = .zero
    var more = false
    var queue: SupportQueue = .all
    var search = ""
    var error: String?
    var loading = false

    func reload(_ app: AppModel) async {
        loading = true
        defer { loading = false }
        do {
            let list = try await app.api.supportConversations(queue: queue, search: search)
            if Task.isCancelled { return }
            conversations = list.conversations
            counts = list.counts
            more = list.more
            error = nil
        } catch is CancellationError {
            // Nova busca começou antes desta terminar.
        } catch {
            self.error = app.message(for: error)
        }
    }

    /// Ao voltar de uma conversa: os contadores e a linha dela já vêm atualizados.
    func update(_ thread: SupportThread) {
        counts = thread.counts
        if let index = conversations.firstIndex(where: { $0.id == thread.conversation.id }) {
            conversations[index] = thread.conversation
        }
    }
}

/// Atendimento (WhatsApp com a equipe): filas Aguardando, Comigo e Não lidas com os contadores, busca e as conversas
/// mais recentes primeiro.
struct SupportListView: View {
    @Environment(AppModel.self) private var app
    @State private var model = SupportListModel()

    private struct QueryKey: Equatable {
        let queue: SupportQueue
        let search: String
    }

    var body: some View {
        List {
            PillPicker(options: SupportQueue.allCases, selection: $model.queue, label: \.label, count: { $0.count(in: model.counts) })
                .listRowInsets(EdgeInsets())
                .listRowSeparator(.hidden)
                .listRowBackground(Color.clear)
            if let error = model.error {
                NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                    Task { await model.reload(app) }
                }
                .listRowSeparator(.hidden)
                .listRowBackground(Color.clear)
            }
            ForEach(model.conversations) { conversation in
                NavigationLink {
                    SupportConversationView(id: conversation.id, title: conversation.title) { model.update($0) }
                } label: {
                    SupportRowView(conversation: conversation)
                }
                .listRowSeparatorTint(Theme.linhaTabela)
            }
            if model.more {
                Text("Mostrando as conversas mais recentes. Use a busca para encontrar outras.")
                    .font(.footnote)
                    .foregroundStyle(Theme.ink700)
                    .frame(maxWidth: .infinity)
                    .multilineTextAlignment(.center)
                    .listRowSeparator(.hidden)
                    .listRowBackground(Color.clear)
            }
        }
        .listStyle(.plain)
        .overlay {
            if model.loading && model.conversations.isEmpty {
                LoadingView()
            } else if model.conversations.isEmpty && model.error == nil && !model.loading {
                EmptyStateView(icon: model.search.isEmpty ? "MessageCircle" : "Search", title: model.search.isEmpty ? "Nenhuma conversa nesta fila." : "Nada encontrado para “\(model.search)”.")
                    .padding(.top, 60)
            }
        }
        .searchable(text: $model.search, prompt: "Nome, celular ou conta")
        .refreshable { await model.reload(app) }
        .task(id: QueryKey(queue: model.queue, search: model.search)) {
            if !model.search.isEmpty {
                try? await Task.sleep(nanoseconds: 350_000_000)
                if Task.isCancelled { return }
            }
            await model.reload(app)
        }
        .navigationTitle("Atendimento")
        .navigationBarTitleDisplayMode(.inline)
    }
}

struct SupportRowView: View {
    let conversation: SupportConversation

    var body: some View {
        HStack(alignment: .top, spacing: 12) {
            AvatarView(name: conversation.title, colorIndex: conversation.id, size: 40)
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .firstTextBaseline, spacing: 8) {
                    Text(conversation.title)
                        .font(.body.weight(conversation.unread > 0 ? .semibold : .medium))
                        .foregroundStyle(Theme.ink900)
                        .lineLimit(1)
                    Spacer(minLength: 8)
                    Text(Formatting.relative(conversation.lastMessageAt))
                        .font(.caption.weight(.medium))
                        .foregroundStyle(conversation.unread > 0 ? Theme.accent : Theme.ink500)
                }
                HStack(alignment: .firstTextBaseline, spacing: 8) {
                    Text(previewText)
                        .font(.subheadline)
                        .foregroundStyle(Theme.ink700)
                        .lineLimit(2)
                    Spacer(minLength: 8)
                    if conversation.unread > 0 {
                        Text(Formatting.badge(conversation.unread) ?? "")
                            .font(.caption2.weight(.bold).monospacedDigit())
                            .foregroundStyle(.white)
                            .padding(.horizontal, 6)
                            .frame(minWidth: 20, minHeight: 20)
                            .background(Capsule().fill(Theme.accent))
                            .accessibilityLabel("\(conversation.unread) não lidas")
                    }
                }
                Text([conversation.account, conversation.modeLabel].compactMap { $0 }.joined(separator: " · "))
                    .font(.footnote)
                    .foregroundStyle(Theme.ink500)
                    .lineLimit(1)
            }
        }
        .padding(.vertical, 4)
        .accessibilityElement(children: .combine)
    }

    private var previewText: String {
        let text = (conversation.preview ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
        if text.isEmpty { return conversation.phone ?? "Sem mensagens" }
        return conversation.direction == "out" ? "Você: \(text)" : text
    }
}

@Observable
@MainActor
final class SupportConversationModel {
    let id: Int
    var thread: SupportThread?
    var error: String?
    var draft = ""
    var busy: String?

    init(id: Int) {
        self.id = id
    }

    func load(_ app: AppModel, silently: Bool = false) async {
        do {
            thread = try await app.api.supportConversation(id: id)
            error = nil
        } catch is CancellationError {
            // A tela saiu antes da resposta.
        } catch {
            // Na releitura automática, um erro de rede não cobre a conversa que já está na tela.
            if !silently || thread == nil {
                self.error = app.message(for: error)
            }
        }
    }

    func send(_ app: AppModel) async {
        let text = draft.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !text.isEmpty, busy == nil else { return }
        busy = "send"
        defer { busy = nil }
        do {
            thread = try await app.api.sendSupportMessage(conversationId: id, text: text)
            draft = ""
        } catch {
            app.show(error)
        }
    }

    func take(_ app: AppModel) async {
        await perform("take", app, success: "Você assumiu a conversa. As respostas automáticas pararam.") {
            try await app.api.takeSupportConversation(id: self.id)
        }
    }

    func release(_ app: AppModel) async {
        await perform("release", app, success: "Conversa devolvida às respostas automáticas.") {
            try await app.api.releaseSupportConversation(id: self.id)
        }
    }

    private func perform(_ name: String, _ app: AppModel, success: String, _ call: () async throws -> SupportThread) async {
        busy = name
        defer { busy = nil }
        do {
            thread = try await call()
            app.show(message: success)
        } catch {
            app.show(error)
        }
    }
}

/// Conversa: mensagens em balões (recebidas à esquerda, da equipe e automáticas à direita, registros no centro), campo
/// para responder e Assumir/Devolver. Relê a conversa a cada 10 segundos enquanto está aberta, como a tela do site.
struct SupportConversationView: View {
    @Environment(AppModel.self) private var app
    @State private var model: SupportConversationModel
    @FocusState private var composing: Bool
    let title: String
    var onChange: ((SupportThread) -> Void)?

    init(id: Int, title: String, onChange: ((SupportThread) -> Void)? = nil) {
        _model = State(initialValue: SupportConversationModel(id: id))
        self.title = title
        self.onChange = onChange
    }

    var body: some View {
        ScrollViewReader { proxy in
            ScrollView {
                LazyVStack(spacing: 10) {
                    if let error = model.error, model.thread == nil {
                        NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                            Task { await model.load(app) }
                        }
                    }
                    if let thread = model.thread {
                        header(thread.conversation)
                        if thread.hasMore {
                            Text("As mensagens mais antigas estão no Atendimento do site.")
                                .font(.footnote)
                                .foregroundStyle(Theme.ink500)
                                .multilineTextAlignment(.center)
                        }
                        ForEach(thread.items) { item in
                            SupportBubble(item: item)
                                .id(item.key)
                        }
                    } else if model.error == nil {
                        ProgressView()
                            .frame(maxWidth: .infinity, minHeight: 200)
                    }
                }
                .padding(16)
            }
            .background(Theme.background)
            .scrollDismissesKeyboard(.interactively)
            .onChange(of: model.thread?.items.last?.key) { _, key in
                if let key {
                    withAnimation { proxy.scrollTo(key, anchor: .bottom) }
                }
            }
        }
        .safeAreaInset(edge: .bottom) {
            if model.thread != nil {
                composer
            }
        }
        .navigationTitle(model.thread?.conversation.title ?? title)
        .navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if let conversation = model.thread?.conversation {
                ToolbarItem(placement: .topBarTrailing) {
                    if model.busy == "take" || model.busy == "release" {
                        ProgressView()
                    } else if conversation.assignee?.id == app.me?.user.id {
                        Button("Devolver") {
                            Task { await model.release(app) }
                        }
                        .accessibilityHint("Devolve a conversa às respostas automáticas")
                    } else {
                        Button("Assumir") {
                            Task { await model.take(app) }
                        }
                        .fontWeight(.semibold)
                        .accessibilityHint("A equipe atende e as respostas automáticas param")
                    }
                }
            }
        }
        .task {
            await model.load(app)
            while !Task.isCancelled {
                try? await Task.sleep(nanoseconds: 10_000_000_000)
                if Task.isCancelled { break }
                await model.load(app, silently: true)
            }
        }
        .onChange(of: model.thread) { _, thread in
            if let thread {
                onChange?(thread)
            }
        }
    }

    private func header(_ conversation: SupportConversation) -> some View {
        VStack(spacing: 6) {
            Text([conversation.phone, conversation.account].compactMap { $0 }.joined(separator: " · "))
                .font(.footnote)
                .foregroundStyle(Theme.ink700)
                .multilineTextAlignment(.center)
            Text(conversation.modeLabel)
                .font(.caption.weight(.medium))
                .foregroundStyle(conversation.isWithTeam ? Theme.accent : Theme.ink700)
                .padding(.horizontal, 10)
                .padding(.vertical, 4)
                .background(Capsule().fill(conversation.isWithTeam ? Theme.accentSoft : Theme.muted))
            if !conversation.windowOpen {
                NoticeBanner(message: "A janela de 24 horas do WhatsApp está fechada: a mensagem livre só vale depois que a pessoa escrever de novo.", tone: .warning)
                    .padding(.top, 4)
            }
        }
        .frame(maxWidth: .infinity)
        .padding(.bottom, 6)
    }

    private var composer: some View {
        HStack(alignment: .bottom, spacing: 10) {
            TextField("Responder", text: $model.draft, axis: .vertical)
                .lineLimit(1...5)
                .font(.body)
                .focused($composing)
                .padding(.horizontal, 16)
                .padding(.vertical, 11)
                .frame(minHeight: Theme.controlHeight)
                .background(Capsule().fill(Theme.field))
                .background(Capsule().stroke(Theme.accent.opacity(0.2), lineWidth: 6).opacity(composing ? 1 : 0))
                .overlay(Capsule().stroke(composing ? Theme.accent : Theme.linha, lineWidth: 1))
                .accessibilityIdentifier("support-reply")
            Button {
                Task { await model.send(app) }
            } label: {
                ZStack {
                    if model.busy == "send" {
                        ProgressView().tint(.white)
                    } else {
                        Icon("Send", size: 20)
                            .foregroundStyle(.white)
                    }
                }
                .frame(width: Theme.controlHeight, height: Theme.controlHeight)
                .background(Circle().fill(Theme.accent.opacity(canSend ? 1 : 0.45)))
            }
            .disabled(!canSend)
            .accessibilityLabel("Enviar resposta")
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 10)
        .background(.bar)
    }

    private var canSend: Bool {
        model.busy == nil && !model.draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty
    }
}

/// Balão da conversa: recebida à esquerda em branco, da equipe à direita na primária, automática ou aviso à direita no
/// tom primary bem claro, registro de atendimento no centro.
struct SupportBubble: View {
    let item: SupportItem

    var body: some View {
        switch item.itemKind {
        case .event:
            Text(item.displayText)
                .font(.caption.weight(.medium))
                .foregroundStyle(Theme.ink700)
                .multilineTextAlignment(.center)
                .padding(.horizontal, 12)
                .padding(.vertical, 6)
                .background(Capsule().fill(Theme.muted))
                .frame(maxWidth: .infinity)
                .accessibilityLabel("\(item.displayText), \(Formatting.dateTime(item.at))")
        case .received:
            HStack {
                bubble(fill: Theme.card, text: Theme.ink900, meta: Theme.ink500, border: true, caption: nil)
                Spacer(minLength: 48)
            }
        case .sent:
            HStack {
                Spacer(minLength: 48)
                sentBubble
            }
        }
    }

    /// Da equipe na primária; automática ou aviso no tom primary bem claro; a que falhou no tom de erro.
    @ViewBuilder
    private var sentBubble: some View {
        if item.failed {
            bubble(fill: Theme.danger100, text: Theme.ink900, meta: Theme.ink700, border: false, caption: item.label)
        } else if item.source == "team" {
            bubble(fill: Theme.accent, text: .white, meta: Color.white.opacity(0.85), border: false, caption: item.label)
        } else {
            bubble(fill: Theme.accentSoft, text: Theme.ink900, meta: Theme.ink500, border: false, caption: item.label)
        }
    }

    private func bubble(fill: Color, text: Color, meta: Color, border: Bool, caption: String?) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            if let caption, !caption.isEmpty {
                Text(caption)
                    .font(.caption.weight(.semibold))
                    .foregroundStyle(meta)
            }
            Text(item.displayText)
                .font(.body)
                .foregroundStyle(text)
                .fixedSize(horizontal: false, vertical: true)
                .textSelection(.enabled)
            HStack(spacing: 4) {
                Text(Formatting.dateTime(item.at))
                if let status = item.statusLabel, item.itemKind == .sent {
                    Text("· \(status)")
                }
            }
            .font(.caption2)
            .foregroundStyle(item.failed ? Theme.danger600 : meta)
            if item.failed, let error = item.error, !error.isEmpty {
                Text(error)
                    .font(.caption)
                    .foregroundStyle(Theme.danger600)
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
        .background(RoundedRectangle(cornerRadius: Theme.radiusCard, style: .continuous).fill(fill))
        .overlay {
            if border {
                RoundedRectangle(cornerRadius: Theme.radiusCard, style: .continuous).stroke(Theme.linha, lineWidth: 1)
            }
        }
        .accessibilityElement(children: .combine)
    }
}

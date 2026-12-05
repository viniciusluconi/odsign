import ODSignCore
import QuickLook
import SwiftUI

@Observable
@MainActor
final class SupportConversationModel {
    let id: Int
    var thread: SupportThread?
    var rows: [SupportChatRow] = []
    var error: String?
    var draft = ""
    var busy: String?
    let media: SupportMediaStore
    let recorder = VoiceRecorder()

    init(id: Int) {
        self.id = id
        media = SupportMediaStore(conversationId: id)
    }

    private func apply(_ thread: SupportThread) {
        self.thread = thread
        rows = SupportChatRow.rows(thread.items)
    }

    func load(_ app: AppModel, silently: Bool = false) async {
        do {
            apply(try await app.api.supportConversation(id: id))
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
            apply(try await app.api.sendSupportMessage(conversationId: id, text: text))
            draft = ""
        } catch {
            app.show(error)
        }
    }

    /// Microfone: pede a permissão e começa a gravar.
    func startRecording(_ app: AppModel) async {
        guard busy == nil else { return }
        media.stop()
        do {
            try await recorder.start()
        } catch VoiceRecorder.Failure.denied {
            app.toast = Toast(message: "Permita o microfone em Ajustes › ODSign para gravar mensagens de voz.", isError: true)
        } catch {
            app.toast = Toast(message: "Não foi possível começar a gravação. Tente de novo.", isError: true)
        }
    }

    /// Para a gravação e envia o .m4a (audio/mp4) pela rota de arquivos da conversa.
    func sendVoice(_ app: AppModel) async {
        guard let url = recorder.finish() else {
            app.toast = Toast(message: "Mensagem de voz curta demais. Toque no microfone e fale um pouco mais.", isError: true)
            return
        }
        defer { try? FileManager.default.removeItem(at: url) }
        guard let data = try? Data(contentsOf: url) else {
            app.toast = Toast(message: "Não foi possível ler a gravação. Tente de novo.", isError: true)
            return
        }
        guard data.count <= VoiceRecorder.maxBytes else {
            app.toast = Toast(message: "Mensagem de voz de até 16 MB: grave uma mais curta.", isError: true)
            return
        }
        busy = "voice"
        defer { busy = nil }
        do {
            apply(try await app.api.sendSupportMedia(conversationId: id, file: data, filename: "mensagem-de-voz.m4a", mimeType: "audio/mp4"))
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
            apply(try await call())
            app.show(message: success)
        } catch {
            app.show(error)
        }
    }
}

/// Conversa do Atendimento no visual do WhatsApp: cabeçalho com avatar, nome e a situação do atendimento (Assumir e
/// Devolver no menu), fundo bege, balões com hora e checks, mensagens de voz, imagens e documentos, e o campo de
/// digitação no vidro, com emoji e microfone. Sem a barra de abas, para o campo ficar colado embaixo. Relê a conversa a
/// cada 10 segundos (e na hora, quando chega o push dela) enquanto está aberta. As cores do WhatsApp ficam só nesta
/// tela.
struct SupportConversationView: View {
    @Environment(AppModel.self) private var app
    @State private var model: SupportConversationModel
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
                LazyVStack(spacing: 2) {
                    if let error = model.error, model.thread == nil {
                        NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                            Task { await model.load(app) }
                        }
                        .padding(16)
                    }
                    if let thread = model.thread {
                        notices(thread)
                        ForEach(model.rows) { row in
                            rowView(row)
                                .id(row.id)
                        }
                    } else if model.error == nil {
                        ProgressView()
                            .controlSize(.large)
                            .frame(maxWidth: .infinity, minHeight: 240)
                    }
                    Color.clear.frame(height: 8).id("fim")
                }
                .padding(.vertical, 8)
            }
            .defaultScrollAnchor(.bottom)
            .scrollDismissesKeyboard(.interactively)
            .background { ChatWallpaper().ignoresSafeArea() }
            .refreshable { await model.load(app) }
            .onChange(of: model.rows.last?.id) { _, _ in
                withAnimation { proxy.scrollTo("fim", anchor: .bottom) }
            }
        }
        .safeAreaInset(edge: .bottom, spacing: 0) {
            if model.thread != nil {
                SupportComposer(
                    draft: $model.draft,
                    recorder: model.recorder,
                    busy: model.busy == "send" || model.busy == "voice",
                    onSend: { Task { await model.send(app) } },
                    onRecord: { Task { await model.startRecording(app) } },
                    onSendVoice: { Task { await model.sendVoice(app) } }
                )
            }
        }
        .toolbar(.hidden, for: .tabBar)
        .navigationBarTitleDisplayMode(.inline)
        .navigationTitle(model.thread?.conversation.title ?? title)
        .toolbar {
            ToolbarItem(placement: .principal) {
                header
            }
            if let conversation = model.thread?.conversation {
                ToolbarItem(placement: .topBarTrailing) {
                    menu(conversation)
                }
            }
        }
        .quickLookPreview(Binding(get: { model.media.previewURL }, set: { model.media.previewURL = $0 }))
        .task {
            // No limite de tempo da gravação, envia o que foi gravado.
            let current = model
            let appModel = app
            current.recorder.onLimit = { [weak current] in
                guard let current else { return }
                Task { await current.sendVoice(appModel) }
            }
            await model.load(app)
            while !Task.isCancelled {
                try? await Task.sleep(nanoseconds: 10_000_000_000)
                if Task.isCancelled { break }
                await model.load(app, silently: true)
            }
        }
        .onAppear {
            app.visibleSupportConversation = model.id
        }
        .onDisappear {
            if app.visibleSupportConversation == model.id {
                app.visibleSupportConversation = nil
            }
            model.media.stop()
            if model.recorder.isRecording {
                model.recorder.cancel()
            }
        }
        .onChange(of: app.supportPushTick) { _, _ in
            Task { await model.load(app, silently: true) }
        }
        .onChange(of: model.thread) { _, thread in
            if let thread {
                onChange?(thread)
            }
        }
    }

    @ViewBuilder
    private func rowView(_ row: SupportChatRow) -> some View {
        switch row {
        case .day(_, let label):
            ChatDayPill(label: label)
        case .event(let item):
            ChatSystemPill(text: item.displayText, time: item.at)
        case .message(let item, let tail):
            SupportMessageBubble(item: item, tail: tail, store: model.media, myName: app.me?.user.name)
        }
    }

    /// Avisos no topo: mensagens antigas que ficam no site e a janela de 24 h fechada.
    @ViewBuilder
    private func notices(_ thread: SupportThread) -> some View {
        if thread.hasMore {
            ChatSystemPill(text: "As mensagens mais antigas estão no Atendimento do site.")
        }
        if !thread.conversation.windowOpen {
            ChatSystemPill(text: "A janela de 24 horas do WhatsApp está fechada: a mensagem livre só vale depois que a pessoa escrever de novo.")
        }
    }

    /// Avatar com as iniciais, nome e a situação do atendimento, como o cabeçalho do WhatsApp.
    private var header: some View {
        let conversation = model.thread?.conversation
        let name = conversation?.title ?? title
        return HStack(spacing: 8) {
            AvatarView(name: name, colorIndex: model.id, size: 34)
            VStack(alignment: .leading, spacing: 0) {
                Text(name)
                    .font(.subheadline.weight(.semibold))
                    .foregroundStyle(.primary)
                    .lineLimit(1)
                if let conversation {
                    Text(Self.status(conversation))
                        .font(.caption)
                        .foregroundStyle(.secondary)
                        .lineLimit(1)
                }
            }
            Spacer(minLength: 0)
        }
        .frame(maxWidth: 260)
        .accessibilityElement(children: .combine)
    }

    /// "Atendimento humano · com Ana", "Aguardando a equipe" ou "Respostas automáticas".
    static func status(_ conversation: SupportConversation) -> String {
        if let assignee = conversation.assignee {
            return "Atendimento humano · com \(assignee.name)"
        }
        return conversation.isWithTeam ? "Atendimento humano · aguardando a equipe" : "Respostas automáticas"
    }

    private func menu(_ conversation: SupportConversation) -> some View {
        Menu {
            if conversation.assignee?.id == app.me?.user.id {
                Button {
                    Task { await model.release(app) }
                } label: {
                    Label("Devolver às respostas automáticas", systemImage: "arrow.uturn.backward")
                }
            } else {
                Button {
                    Task { await model.take(app) }
                } label: {
                    Label("Assumir a conversa", systemImage: "person.crop.circle.badge.checkmark")
                }
            }
            Button {
                Task { await model.load(app) }
            } label: {
                Label("Recarregar", systemImage: "arrow.clockwise")
            }
        } label: {
            if model.busy == "take" || model.busy == "release" {
                ProgressView()
            } else {
                Label("Opções da conversa", systemImage: ToolbarSymbol.more)
            }
        }
        .accessibilityLabel("Opções da conversa")
    }
}

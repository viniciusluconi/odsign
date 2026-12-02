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

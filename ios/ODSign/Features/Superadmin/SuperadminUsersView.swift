import ODSignCore
import SwiftUI

@Observable
@MainActor
final class SuperadminUserListModel {
    var items: [SuperadminUser] = []
    var meta: SuperadminPageMeta?
    var filter: SuperadminUserFilter = .all
    var search = ""
    var error: String?
    var loading = false
    var loadingMore = false

    func reload(_ app: AppModel) async {
        loading = true
        defer { loading = false }
        do {
            let page = try await app.api.superadminUsers(filter: filter, search: search, page: 1)
            if Task.isCancelled { return }
            items = page.data
            meta = page.meta
            error = nil
        } catch is CancellationError {
            // Nova busca começou antes desta terminar.
        } catch {
            self.error = app.message(for: error)
        }
    }

    func loadMore(_ app: AppModel) async {
        guard let meta, meta.hasMore, !loadingMore else { return }
        loadingMore = true
        defer { loadingMore = false }
        do {
            let page = try await app.api.superadminUsers(filter: filter, search: search, page: meta.currentPage + 1)
            let known = Set(items.map(\.id))
            items.append(contentsOf: page.data.filter { !known.contains($0.id) })
            self.meta = page.meta
        } catch {
            self.error = app.message(for: error)
        }
    }

    func replace(_ user: SuperadminUser) {
        if let index = items.firstIndex(where: { $0.id == user.id }) {
            items[index] = user
        }
    }
}

/// Usuários (só clientes; a equipe fica no site): busca por nome ou e-mail, chips Todos/Ativos/Bloqueados e páginas ao rolar.
struct SuperadminUsersView: View {
    @Environment(AppModel.self) private var app
    @State private var model = SuperadminUserListModel()

    private struct QueryKey: Equatable {
        let filter: SuperadminUserFilter
        let search: String
    }

    var body: some View {
        List {
            ChipPicker(options: SuperadminUserFilter.allCases, selection: $model.filter, label: \.label)
                .padding(.vertical, 4)
                .listRowInsets(EdgeInsets())
                .listRowSeparator(.hidden)
                .listRowBackground(Theme.surface)
            if let error = model.error {
                NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                    Task { await model.reload(app) }
                }
                .listRowInsets(EdgeInsets(top: 8, leading: Theme.margin, bottom: 8, trailing: Theme.margin))
                .listRowSeparator(.hidden)
                .listRowBackground(Theme.surface)
            }
            ForEach(model.items) { user in
                LinkRow {
                    SuperadminUserDetailView(id: user.id) { model.replace($0) }
                } label: {
                    UserRowView(user: user, showAccount: true)
                }
                .listRowInsets(EdgeInsets())
                .listRowBackground(Theme.surface)
                .listRowSeparatorTint(Theme.outlineVariant)
                .onAppear {
                    if user.id == model.items.last?.id {
                        Task { await model.loadMore(app) }
                    }
                }
            }
            if model.loadingMore {
                CircularProgress(size: 32)
                    .frame(maxWidth: .infinity)
                    .listRowSeparator(.hidden)
                    .listRowBackground(Theme.surface)
            }
        }
        .listStyle(.plain)
        .scrollContentBackground(.hidden)
        .background(Theme.surface)
        .overlay {
            if model.loading && model.items.isEmpty {
                LoadingView()
            } else if model.items.isEmpty && model.error == nil && !model.loading {
                EmptyStateView(icon: model.search.isEmpty ? "Users" : "Search", title: model.search.isEmpty ? "Nenhum usuário aqui." : "Nada encontrado para “\(model.search)”.")
                    .padding(.top, 60)
            }
        }
        .searchable(text: $model.search, prompt: "Nome ou e-mail")
        .refreshable { await model.reload(app) }
        .task(id: QueryKey(filter: model.filter, search: model.search)) {
            if !model.search.isEmpty {
                try? await Task.sleep(nanoseconds: 350_000_000)
                if Task.isCancelled { return }
            }
            await model.reload(app)
        }
        .navigationTitle("Usuários")
        .navigationBarTitleDisplayMode(.inline)
    }
}

/// Item de lista do usuário: avatar, nome, situação (fora de ativo), e-mail, conta e perfil.
struct UserRowView: View {
    let user: SuperadminUser
    var showAccount = true

    var body: some View {
        HStack(alignment: .top, spacing: 16) {
            AvatarView(name: user.name, colorIndex: user.id, size: 40)
            VStack(alignment: .leading, spacing: 2) {
                HStack(alignment: .firstTextBaseline, spacing: 8) {
                    Text(user.name)
                        .textStyle(.bodyLarge)
                        .foregroundStyle(Theme.onSurface)
                        .lineLimit(1)
                    Spacer(minLength: 8)
                    if user.status != "active" {
                        TonePill(text: user.statusLabel, tone: user.statusTone)
                    }
                }
                Text(user.email)
                    .textStyle(.bodyMedium)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .lineLimit(1)
                Text([showAccount ? user.account?.name : nil, user.roleLabel].compactMap { $0 }.joined(separator: " · "))
                    .textStyle(.bodySmall)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .lineLimit(1)
            }
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .contentShape(Rectangle())
        .accessibilityElement(children: .combine)
    }
}

@Observable
@MainActor
final class SuperadminUserModel {
    let id: Int
    var user: SuperadminUser?
    var error: String?
    var busy: String?

    init(id: Int) {
        self.id = id
    }

    func load(_ app: AppModel) async {
        do {
            user = try await app.api.superadminUser(id: id)
            error = nil
        } catch is CancellationError {
            // A tela saiu antes da resposta.
        } catch {
            self.error = app.message(for: error)
        }
    }

    func setBlocked(_ blocked: Bool, _ app: AppModel) async -> SuperadminUser? {
        busy = "status"
        defer { busy = nil }
        do {
            let result = try await app.api.setSuperadminUserBlocked(id: id, blocked: blocked)
            user = result.data
            app.show(message: result.message ?? (blocked ? "Usuário bloqueado." : "Usuário desbloqueado."))
            return result.data
        } catch {
            app.show(error)
            return nil
        }
    }

    func sendPasswordLink(_ app: AppModel) async {
        busy = "password"
        defer { busy = nil }
        do {
            let message = try await app.api.sendSuperadminPasswordLink(userId: id)
            app.show(message: message)
        } catch {
            app.show(error)
        }
    }

    func endSessions(_ app: AppModel) async -> SuperadminUser? {
        busy = "sessions"
        defer { busy = nil }
        do {
            let result = try await app.api.endSuperadminUserSessions(userId: id)
            user = result.data
            app.show(message: result.message ?? "Sessões encerradas.")
            return result.data
        } catch {
            app.show(error)
            return nil
        }
    }
}

/// Detalhe do usuário: dados, Bloquear/Desbloquear (com confirmação; bloquear encerra os acessos), link de nova senha,
/// Encerrar sessões (com confirmação) e "Abrir no site". As confirmações usam a janela do M3.
struct SuperadminUserDetailView: View {
    @Environment(AppModel.self) private var app
    @State private var model: SuperadminUserModel
    var onChange: ((SuperadminUser) -> Void)?

    init(id: Int, onChange: ((SuperadminUser) -> Void)? = nil) {
        _model = State(initialValue: SuperadminUserModel(id: id))
        self.onChange = onChange
    }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 24) {
                if let error = model.error, model.user == nil {
                    NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                        Task { await model.load(app) }
                    }
                }
                if let user = model.user {
                    HStack(spacing: 16) {
                        AvatarView(name: user.name, colorIndex: user.id, size: 56)
                        VStack(alignment: .leading, spacing: 4) {
                            Text(user.name)
                                .textStyle(.titleLarge)
                                .foregroundStyle(Theme.onSurface)
                            Text(user.email)
                                .textStyle(.bodyMedium)
                                .foregroundStyle(Theme.onSurfaceVariant)
                                .textSelection(.enabled)
                            TonePill(text: user.statusLabel, tone: user.statusTone)
                                .padding(.top, 4)
                        }
                    }
                    .m3Card()
                    DetailSection {
                        if let account = user.account {
                            NavigationLink {
                                SuperadminAccountDetailView(id: account.id)
                            } label: {
                                HStack(spacing: 0) {
                                    InfoRow(label: "Conta", value: account.name ?? "Conta \(account.id)")
                                    ListChevron()
                                        .padding(.trailing, 12)
                                }
                            }
                            .buttonStyle(.listRow)
                            ListDivider(inset: 16)
                        }
                        if let role = user.roleLabel {
                            InfoRow(label: "Perfil", value: role)
                            ListDivider(inset: 16)
                        }
                        if let phone = user.phone, !phone.isEmpty {
                            InfoRow(label: "Celular", value: PhoneNumber.format(phone))
                            ListDivider(inset: 16)
                        }
                        InfoRow(label: "Envelopes enviados", value: "\(user.envelopesSent ?? 0)")
                        ListDivider(inset: 16)
                        InfoRow(label: "Aparelhos conectados", value: "\(user.devices ?? 0)")
                        ListDivider(inset: 16)
                        InfoRow(label: "Último acesso", value: Formatting.dateTimeOrNever(user.lastLoginAt))
                        ListDivider(inset: 16)
                        InfoRow(label: "Cadastro", value: Formatting.date(user.createdAt))
                    }
                    DetailSection(footer: "O link de nova senha vai para o e-mail do usuário. Equipe e exclusão ficam no Superadmin do site.") {
                        ActionRow(title: user.isBlocked ? "Desbloquear usuário" : "Bloquear usuário", icon: user.isBlocked ? "CircleCheck" : "Lock", destructive: !user.isBlocked, busy: model.busy == "status") {
                            confirmStatus(user)
                        }
                        ListDivider(inset: 56)
                        ActionRow(title: "Enviar link de nova senha", icon: "KeyRound", busy: model.busy == "password") {
                            Task { await model.sendPasswordLink(app) }
                        }
                        ListDivider(inset: 56)
                        ActionRow(title: "Encerrar sessões", icon: "LogOut", destructive: true, busy: model.busy == "sessions") {
                            confirmSessions()
                        }
                        if user.webURL != nil {
                            ListDivider(inset: 56)
                            OpenOnWebRow(url: user.webURL)
                        }
                    }
                } else if model.error == nil {
                    CircularProgress()
                        .frame(maxWidth: .infinity, minHeight: 160)
                }
            }
            .padding(Theme.margin)
        }
        .background(Theme.surface)
        .navigationTitle(model.user?.name ?? "Usuário")
        .navigationBarTitleDisplayMode(.inline)
        .refreshable { await model.load(app) }
        .task {
            if model.user == nil {
                await model.load(app)
            }
        }
    }

    private func confirmStatus(_ user: SuperadminUser) {
        let blocked = user.isBlocked
        app.dialog = DialogRequest(
            title: blocked ? "Desbloquear o usuário?" : "Bloquear o usuário?",
            message: blocked ? "A pessoa volta a poder entrar no ODSign." : "Bloquear encerra as sessões no site e os acessos pelos apps, e a pessoa não entra mais até ser desbloqueada.",
            icon: blocked ? "CircleCheck" : "Lock",
            confirmTitle: blocked ? "Desbloquear" : "Bloquear",
            destructive: !blocked
        ) {
            Task {
                if let updated = await model.setBlocked(!blocked, app) {
                    onChange?(updated)
                }
            }
        }
    }

    private func confirmSessions() {
        app.dialog = DialogRequest(title: "Encerrar as sessões?", message: "A pessoa sai do ODSign no site e nos apps e precisa entrar de novo.", icon: "LogOut", confirmTitle: "Encerrar sessões", destructive: true) {
            Task {
                if let updated = await model.endSessions(app) {
                    onChange?(updated)
                }
            }
        }
    }
}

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

/// Usuários (só clientes; a equipe fica no site): busca por nome ou e-mail, filtro Todos/Ativos/Bloqueados e páginas ao rolar.
struct SuperadminUsersView: View {
    @Environment(AppModel.self) private var app
    @State private var model = SuperadminUserListModel()

    private struct QueryKey: Equatable {
        let filter: SuperadminUserFilter
        let search: String
    }

    var body: some View {
        List {
            PillPicker(options: SuperadminUserFilter.allCases, selection: $model.filter, label: \.label)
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
            ForEach(model.items) { user in
                NavigationLink {
                    SuperadminUserDetailView(id: user.id) { model.replace($0) }
                } label: {
                    UserRowView(user: user, showAccount: true)
                }
                .listRowSeparatorTint(Theme.linhaTabela)
                .onAppear {
                    if user.id == model.items.last?.id {
                        Task { await model.loadMore(app) }
                    }
                }
            }
            if model.loadingMore {
                ProgressView()
                    .frame(maxWidth: .infinity)
                    .listRowSeparator(.hidden)
            }
        }
        .listStyle(.plain)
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

struct UserRowView: View {
    let user: SuperadminUser
    var showAccount = true

    var body: some View {
        HStack(spacing: 12) {
            AvatarView(name: user.name, colorIndex: user.id, size: 36)
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .firstTextBaseline, spacing: 8) {
                    Text(user.name)
                        .font(.body.weight(.semibold))
                        .foregroundStyle(Theme.ink900)
                        .lineLimit(1)
                    Spacer(minLength: 8)
                    if user.status != "active" {
                        TonePill(text: user.statusLabel, tone: user.statusTone)
                    }
                }
                Text(user.email)
                    .font(.subheadline)
                    .foregroundStyle(Theme.ink700)
                    .lineLimit(1)
                Text([showAccount ? user.account?.name : nil, user.roleLabel].compactMap { $0 }.joined(separator: " · "))
                    .font(.footnote)
                    .foregroundStyle(Theme.ink500)
                    .lineLimit(1)
            }
        }
        .padding(.vertical, 4)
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
/// Encerrar sessões (com confirmação) e "Abrir no site".
struct SuperadminUserDetailView: View {
    @Environment(AppModel.self) private var app
    @State private var model: SuperadminUserModel
    @State private var confirmStatus = false
    @State private var confirmSessions = false
    var onChange: ((SuperadminUser) -> Void)?

    init(id: Int, onChange: ((SuperadminUser) -> Void)? = nil) {
        _model = State(initialValue: SuperadminUserModel(id: id))
        self.onChange = onChange
    }

    var body: some View {
        List {
            if let error = model.error, model.user == nil {
                NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                    Task { await model.load(app) }
                }
                .listRowInsets(EdgeInsets())
                .listRowBackground(Color.clear)
            }
            if let user = model.user {
                Section {
                    HStack(spacing: 14) {
                        AvatarView(name: user.name, colorIndex: user.id, size: 48)
                        VStack(alignment: .leading, spacing: 4) {
                            Text(user.name)
                                .font(.title3.weight(.semibold))
                                .foregroundStyle(Theme.ink900)
                            Text(user.email)
                                .font(.subheadline)
                                .foregroundStyle(Theme.ink700)
                                .textSelection(.enabled)
                            TonePill(text: user.statusLabel, tone: user.statusTone)
                        }
                    }
                    .padding(.vertical, 4)
                    if let account = user.account {
                        NavigationLink {
                            SuperadminAccountDetailView(id: account.id)
                        } label: {
                            InfoRow(label: "Conta", value: account.name ?? "Conta \(account.id)")
                        }
                    }
                    if let role = user.roleLabel {
                        InfoRow(label: "Perfil", value: role)
                    }
                    if let phone = user.phone, !phone.isEmpty {
                        InfoRow(label: "Celular", value: PhoneNumber.format(phone))
                    }
                    InfoRow(label: "Envelopes enviados", value: "\(user.envelopesSent ?? 0)")
                    InfoRow(label: "Aparelhos conectados", value: "\(user.devices ?? 0)")
                    InfoRow(label: "Último acesso", value: Formatting.dateTimeOrNever(user.lastLoginAt))
                    InfoRow(label: "Cadastro", value: Formatting.date(user.createdAt))
                }
                Section {
                    ActionRow(title: user.isBlocked ? "Desbloquear usuário" : "Bloquear usuário", icon: user.isBlocked ? "CircleCheck" : "Lock", destructive: !user.isBlocked, busy: model.busy == "status") {
                        confirmStatus = true
                    }
                    ActionRow(title: "Enviar link de nova senha", icon: "KeyRound", busy: model.busy == "password") {
                        Task { await model.sendPasswordLink(app) }
                    }
                    ActionRow(title: "Encerrar sessões", icon: "LogOut", destructive: true, busy: model.busy == "sessions") {
                        confirmSessions = true
                    }
                    OpenOnWebRow(url: user.webURL)
                } footer: {
                    Text("O link de nova senha vai para o e-mail do usuário. Equipe e exclusão ficam no Superadmin do site.")
                }
            } else if model.error == nil {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 160)
                    .listRowBackground(Color.clear)
            }
        }
        .navigationTitle(model.user?.name ?? "Usuário")
        .navigationBarTitleDisplayMode(.inline)
        .refreshable { await model.load(app) }
        .task {
            if model.user == nil {
                await model.load(app)
            }
        }
        .confirmationDialog(model.user?.isBlocked == true ? "Desbloquear o usuário?" : "Bloquear o usuário?", isPresented: $confirmStatus, titleVisibility: .visible) {
            if let user = model.user {
                Button(user.isBlocked ? "Desbloquear" : "Bloquear", role: user.isBlocked ? nil : .destructive) {
                    Task {
                        if let updated = await model.setBlocked(!user.isBlocked, app) {
                            onChange?(updated)
                        }
                    }
                }
            }
            Button("Cancelar", role: .cancel) {}
        } message: {
            Text(model.user?.isBlocked == true ? "A pessoa volta a poder entrar no ODSign." : "Bloquear encerra as sessões no site e os acessos pelos apps, e a pessoa não entra mais até ser desbloqueada.")
        }
        .confirmationDialog("Encerrar as sessões?", isPresented: $confirmSessions, titleVisibility: .visible) {
            Button("Encerrar sessões", role: .destructive) {
                Task {
                    if let updated = await model.endSessions(app) {
                        onChange?(updated)
                    }
                }
            }
            Button("Cancelar", role: .cancel) {}
        } message: {
            Text("A pessoa sai do ODSign no site e nos apps e precisa entrar de novo.")
        }
    }
}

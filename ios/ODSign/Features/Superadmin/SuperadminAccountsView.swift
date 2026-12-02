import ODSignCore
import SwiftUI

@Observable
@MainActor
final class SuperadminAccountListModel {
    var items: [SuperadminAccount] = []
    var meta: SuperadminPageMeta?
    var filter: SuperadminAccountFilter = .all
    var search = ""
    var error: String?
    var loading = false
    var loadingMore = false

    func reload(_ app: AppModel) async {
        loading = true
        defer { loading = false }
        do {
            let page = try await app.api.superadminAccounts(filter: filter, search: search, page: 1)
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
            let page = try await app.api.superadminAccounts(filter: filter, search: search, page: meta.currentPage + 1)
            let known = Set(items.map(\.id))
            items.append(contentsOf: page.data.filter { !known.contains($0.id) })
            self.meta = page.meta
        } catch {
            self.error = app.message(for: error)
        }
    }

    /// Depois de suspender ou reativar no detalhe, a linha muda sem recarregar a lista.
    func replace(_ account: SuperadminAccount) {
        if let index = items.firstIndex(where: { $0.id == account.id }) {
            items[index] = account
        }
    }
}

/// Contas: busca por nome, e-mail ou documento, filtro Todas/Ativas/Suspensas e páginas ao rolar.
struct SuperadminAccountsView: View {
    @Environment(AppModel.self) private var app
    @State private var model = SuperadminAccountListModel()

    private struct QueryKey: Equatable {
        let filter: SuperadminAccountFilter
        let search: String
    }

    var body: some View {
        List {
            PillPicker(options: SuperadminAccountFilter.allCases, selection: $model.filter, label: \.label)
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
            ForEach(model.items) { account in
                NavigationLink {
                    SuperadminAccountDetailView(id: account.id) { model.replace($0) }
                } label: {
                    AccountRowView(account: account)
                }
                .listRowSeparatorTint(Theme.linhaTabela)
                .onAppear {
                    if account.id == model.items.last?.id {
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
                EmptyStateView(icon: model.search.isEmpty ? "Building2" : "Search", title: model.search.isEmpty ? "Nenhuma conta aqui." : "Nada encontrado para “\(model.search)”.")
                    .padding(.top, 60)
            }
        }
        .searchable(text: $model.search, prompt: "Nome, e-mail ou documento")
        .refreshable { await model.reload(app) }
        .task(id: QueryKey(filter: model.filter, search: model.search)) {
            if !model.search.isEmpty {
                try? await Task.sleep(nanoseconds: 350_000_000)
                if Task.isCancelled { return }
            }
            await model.reload(app)
        }
        .navigationTitle("Contas")
        .navigationBarTitleDisplayMode(.inline)
    }
}

struct AccountRowView: View {
    let account: SuperadminAccount

    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            HStack(alignment: .firstTextBaseline, spacing: 8) {
                Text(account.name)
                    .font(.body.weight(.semibold))
                    .foregroundStyle(Theme.ink900)
                    .lineLimit(2)
                Spacer(minLength: 8)
                TonePill(text: account.situationLabel, tone: account.situationTone)
            }
            if let email = account.email, !email.isEmpty {
                Text(email)
                    .font(.subheadline)
                    .foregroundStyle(Theme.ink700)
                    .lineLimit(1)
            }
            Text(Self.counts(account))
                .font(.footnote)
                .foregroundStyle(Theme.ink500)
        }
        .padding(.vertical, 6)
        .accessibilityElement(children: .combine)
    }

    static func counts(_ account: SuperadminAccount) -> String {
        let users = account.usersCount ?? 0
        let month = account.envelopesMonth ?? 0
        return "\(users) usuário\(users == 1 ? "" : "s") · \(month) envelope\(month == 1 ? "" : "s") no mês"
    }
}

@Observable
@MainActor
final class SuperadminAccountModel {
    let id: Int
    var account: SuperadminAccount?
    var error: String?
    var busy = false

    init(id: Int) {
        self.id = id
    }

    func load(_ app: AppModel) async {
        do {
            account = try await app.api.superadminAccount(id: id)
            error = nil
        } catch is CancellationError {
            // A tela saiu antes da resposta.
        } catch {
            self.error = app.message(for: error)
        }
    }

    func setSuspended(_ suspended: Bool, _ app: AppModel) async -> SuperadminAccount? {
        busy = true
        defer { busy = false }
        do {
            let result = try await app.api.setSuperadminAccountSuspended(id: id, suspended: suspended)
            account = result.data
            app.show(message: result.message ?? (suspended ? "Conta suspensa." : "Conta reativada."))
            return result.data
        } catch {
            app.show(error)
            return nil
        }
    }
}

/// Detalhe da conta: dados, usuários (cada um abre o detalhe), Suspender/Reativar com confirmação e "Abrir no site".
struct SuperadminAccountDetailView: View {
    @Environment(AppModel.self) private var app
    @State private var model: SuperadminAccountModel
    @State private var confirmStatus = false
    var onChange: ((SuperadminAccount) -> Void)?

    init(id: Int, onChange: ((SuperadminAccount) -> Void)? = nil) {
        _model = State(initialValue: SuperadminAccountModel(id: id))
        self.onChange = onChange
    }

    var body: some View {
        List {
            if let error = model.error, model.account == nil {
                NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                    Task { await model.load(app) }
                }
                .listRowInsets(EdgeInsets())
                .listRowBackground(Color.clear)
            }
            if let account = model.account {
                Section {
                    VStack(alignment: .leading, spacing: 8) {
                        Text(account.name)
                            .font(.title3.weight(.semibold))
                            .foregroundStyle(Theme.ink900)
                        HStack(spacing: 8) {
                            TonePill(text: account.situationLabel, tone: account.situationTone)
                            if let reason = account.situation?.reason, !reason.isEmpty {
                                Text(reason)
                                    .font(.footnote)
                                    .foregroundStyle(Theme.ink700)
                            }
                        }
                    }
                    .padding(.vertical, 4)
                    if let email = account.email, !email.isEmpty {
                        InfoRow(label: "E-mail", value: email)
                    }
                    if let document = account.document, !document.isEmpty {
                        InfoRow(label: "Documento", value: document)
                    }
                    InfoRow(label: "Envelopes no mês", value: "\(account.envelopesMonth ?? 0)")
                    if let total = account.envelopesTotal {
                        InfoRow(label: "Envelopes enviados", value: "\(total)")
                    }
                    InfoRow(label: "Criada em", value: Formatting.date(account.createdAt))
                    InfoRow(label: "Último acesso", value: Formatting.dateTimeOrNever(account.lastActivityAt))
                    if account.isSuspended, let suspended = account.suspendedAt {
                        InfoRow(label: "Suspensa em", value: Formatting.dateTime(suspended))
                    }
                }
                Section {
                    if let users = account.users, !users.isEmpty {
                        ForEach(users) { user in
                            NavigationLink {
                                SuperadminUserDetailView(id: user.id)
                            } label: {
                                UserRowView(user: user, showAccount: false)
                            }
                        }
                    } else {
                        Text("Nenhum usuário nesta conta.")
                            .font(.subheadline)
                            .foregroundStyle(Theme.ink700)
                    }
                } header: {
                    Text("Usuários (\(account.usersCount ?? account.users?.count ?? 0))")
                } footer: {
                    if (account.usersCount ?? 0) > (account.users?.count ?? 0) {
                        Text("Mostrando os \(account.users?.count ?? 0) com acesso mais recente. A lista completa está em Usuários.")
                    }
                }
                Section {
                    ActionRow(title: account.isSuspended ? "Reativar conta" : "Suspender conta", icon: account.isSuspended ? "CircleCheck" : "Ban", destructive: !account.isSuspended, busy: model.busy) {
                        confirmStatus = true
                    }
                    OpenOnWebRow(url: account.webURL)
                } footer: {
                    Text("Plano, cobrança e exclusão ficam no Superadmin do site.")
                }
            } else if model.error == nil {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 160)
                    .listRowBackground(Color.clear)
            }
        }
        .navigationTitle(model.account?.name ?? "Conta")
        .navigationBarTitleDisplayMode(.inline)
        .refreshable { await model.load(app) }
        .task {
            if model.account == nil {
                await model.load(app)
            }
        }
        .confirmationDialog(model.account?.isSuspended == true ? "Reativar a conta?" : "Suspender a conta?", isPresented: $confirmStatus, titleVisibility: .visible) {
            if let account = model.account {
                Button(account.isSuspended ? "Reativar" : "Suspender", role: account.isSuspended ? nil : .destructive) {
                    Task {
                        if let updated = await model.setSuspended(!account.isSuspended, app) {
                            onChange?(updated)
                        }
                    }
                }
            }
            Button("Cancelar", role: .cancel) {}
        } message: {
            Text(model.account?.isSuspended == true ? "Os usuários da conta voltam a entrar e enviar envelopes." : "Os usuários da conta deixam de entrar e enviar envelopes até a conta ser reativada.")
        }
    }
}

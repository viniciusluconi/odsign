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

/// Contas: busca por nome, e-mail ou documento, chips Todas/Ativas/Suspensas e páginas ao rolar.
struct SuperadminAccountsView: View {
    @Environment(AppModel.self) private var app
    @State private var model = SuperadminAccountListModel()

    private struct QueryKey: Equatable {
        let filter: SuperadminAccountFilter
        let search: String
    }

    var body: some View {
        List {
            ChipBar(options: SuperadminAccountFilter.allCases, selection: $model.filter, label: \.label)
                .bareRow()
            if let error = model.error {
                NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                    Task { await model.reload(app) }
                }
                .bareRow(top: 6, bottom: 6, horizontal: Theme.margin)
            }
            ForEach(model.items) { account in
                NavigationLink {
                    SuperadminAccountDetailView(id: account.id) { model.replace($0) }
                } label: {
                    AccountRowView(account: account)
                }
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
                if model.search.isEmpty {
                    EmptyStateView(symbol: "building.2", title: "Nenhuma conta aqui")
                } else {
                    EmptyStateView(symbol: "magnifyingglass", title: "Nada encontrado para “\(model.search)”")
                }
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

/// Linha da conta: nome, situação, e-mail e os números do mês.
struct AccountRowView: View {
    let account: SuperadminAccount

    var body: some View {
        HStack(alignment: .top, spacing: 12) {
            TonalIcon(symbol: "building.2.fill", tone: .neutral, size: 38)
            VStack(alignment: .leading, spacing: 3) {
                HStack(alignment: .firstTextBaseline, spacing: 8) {
                    Text(account.name)
                        .font(.body.weight(.semibold))
                        .lineLimit(2)
                    Spacer(minLength: 8)
                    TonePill(text: account.situationLabel, tone: account.situationTone)
                }
                if let email = account.email, !email.isEmpty {
                    Text(email)
                        .font(.subheadline)
                        .foregroundStyle(.secondary)
                        .lineLimit(1)
                }
                Text(Self.counts(account))
                    .font(.footnote)
                    .foregroundStyle(.secondary)
            }
        }
        .padding(.vertical, 2)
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

/// Detalhe da conta: dados, usuários (cada um abre o detalhe), Suspender/Reativar com a confirmação no alerta do
/// sistema e "Abrir no site".
struct SuperadminAccountDetailView: View {
    @Environment(AppModel.self) private var app
    @State private var model: SuperadminAccountModel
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
                .bareRow(top: 4, bottom: 4)
            }
            if let account = model.account {
                VStack(alignment: .leading, spacing: 8) {
                    Text(account.name)
                        .font(.title2.bold())
                        .accessibilityAddTraits(.isHeader)
                    HStack(spacing: 8) {
                        TonePill(text: account.situationLabel, tone: account.situationTone)
                        if let reason = account.situation?.reason, !reason.isEmpty {
                            Text(reason)
                                .font(.footnote)
                                .foregroundStyle(.secondary)
                        }
                    }
                }
                .bareRow(top: 4, bottom: 4, horizontal: 4)
                DetailSection {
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
                DetailSection("Usuários (\(account.usersCount ?? account.users?.count ?? 0))", footer: (account.usersCount ?? 0) > (account.users?.count ?? 0) ? "Mostrando os \(account.users?.count ?? 0) com acesso mais recente. A lista completa está em Usuários." : nil) {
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
                            .foregroundStyle(.secondary)
                    }
                }
                DetailSection(footer: "Plano, cobrança e exclusão ficam no Superadmin do site.") {
                    ActionRow(title: account.isSuspended ? "Reativar conta" : "Suspender conta", symbol: account.isSuspended ? "checkmark.circle" : "nosign", destructive: !account.isSuspended, busy: model.busy) {
                        confirmStatus(account)
                    }
                    OpenOnWebRow(url: account.webURL)
                }
            } else if model.error == nil {
                ProgressView()
                    .controlSize(.large)
                    .frame(maxWidth: .infinity, minHeight: 160)
                    .bareRow()
            }
        }
        .listStyle(.insetGrouped)
        .navigationTitle(model.account?.name ?? "Conta")
        .navigationBarTitleDisplayMode(.inline)
        .refreshable { await model.load(app) }
        .task {
            if model.account == nil {
                await model.load(app)
            }
        }
    }

    private func confirmStatus(_ account: SuperadminAccount) {
        let suspended = account.isSuspended
        app.dialog = DialogRequest(
            title: suspended ? "Reativar a conta?" : "Suspender a conta?",
            message: suspended ? "Os usuários da conta voltam a entrar e enviar envelopes." : "Os usuários da conta deixam de entrar e enviar envelopes até a conta ser reativada.",
            confirmTitle: suspended ? "Reativar" : "Suspender",
            destructive: !suspended
        ) {
            Task {
                if let updated = await model.setSuspended(!suspended, app) {
                    onChange?(updated)
                }
            }
        }
    }
}

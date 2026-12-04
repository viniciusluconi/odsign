import ODSignCore
import SwiftUI

@Observable
@MainActor
final class SuperadminSummaryModel {
    var summary: SuperadminSummary?
    var health: ServerHealth?
    var error: String?
    var loading = false

    func load(_ app: AppModel) async {
        loading = summary == nil
        defer { loading = false }
        do {
            let api = app.api
            async let summary = api.superadminSummary()
            async let health = api.superadminHealth()
            self.summary = try await summary
            // A saúde do servidor não impede o resumo: sem ela, o cartão some.
            self.health = try? await health
            error = nil
        } catch is CancellationError {
            // A tela saiu antes da resposta.
        } catch {
            self.error = app.message(for: error)
        }
    }
}

/// Painel Super Administrador (só com `me.user.superadmin`): atalhos para Contas, Usuários e Atendimento e o Resumo
/// (totais, indicadores, o que precisa de atenção e a saúde do servidor). Sem dinheiro, planos, cobranças, integrações,
/// equipe nem exclusão: isso fica no Superadmin do site.
struct SuperadminView: View {
    @Environment(AppModel.self) private var app
    @State private var model = SuperadminSummaryModel()

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 24) {
                sections
                if let error = model.error {
                    NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                        Task { await model.load(app) }
                    }
                }
                if let summary = model.summary {
                    totals(summary.totals)
                    if !summary.attention.isEmpty {
                        attention(summary.attention)
                    }
                    if !summary.kpis.isEmpty {
                        kpis(summary.kpis)
                    }
                } else if model.loading {
                    CircularProgress()
                        .frame(maxWidth: .infinity, minHeight: 160)
                }
                if let health = model.health {
                    HealthCard(health: health)
                }
            }
            .padding(Theme.margin)
        }
        .background(Theme.surface)
        .navigationTitle("Super Administrador")
        .navigationBarTitleDisplayMode(.inline)
        .refreshable { await model.load(app) }
        .task {
            if model.summary == nil {
                await model.load(app)
            }
        }
    }

    /// Atalhos para as listas, como os itens da Visão geral do Início.
    private var sections: some View {
        DetailSection {
            NavigationLink {
                SuperadminAccountsView()
            } label: {
                SectionLinkLabel(title: "Contas", icon: "Building2", value: model.summary?.totals.accounts)
            }
            .buttonStyle(.listRow)
            ListDivider(inset: 56)
            NavigationLink {
                SuperadminUsersView()
            } label: {
                SectionLinkLabel(title: "Usuários", icon: "Users", value: model.summary?.totals.users)
            }
            .buttonStyle(.listRow)
            ListDivider(inset: 56)
            NavigationLink {
                SupportListView()
            } label: {
                SectionLinkLabel(title: "Atendimento", icon: "Headset", value: nil)
            }
            .buttonStyle(.listRow)
        }
    }

    private func totals(_ totals: SuperadminTotals) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader("Resumo")
            LazyVGrid(columns: [GridItem(.flexible(), spacing: 12), GridItem(.flexible(), spacing: 12)], spacing: 12) {
                TotalTile(title: "Contas", value: totals.accounts, detail: totals.accountsSuspended > 0 ? "\(totals.accountsSuspended) suspensa\(totals.accountsSuspended == 1 ? "" : "s")" : nil)
                TotalTile(title: "Usuários", value: totals.users, detail: nil)
                TotalTile(title: "Envelopes hoje", value: totals.envelopesToday, detail: nil)
                TotalTile(title: "Envelopes no mês", value: totals.envelopesMonth, detail: nil)
                TotalTile(title: "Cadastros hoje", value: totals.signupsToday, detail: nil)
            }
        }
    }

    private func attention(_ items: [SuperadminAttention]) -> some View {
        DetailSection("Precisa de atenção") {
            ForEach(items) { item in
                ListItem(item.label, supporting: item.detail, icon: item.attentionTone == .danger ? "CircleAlert" : "TriangleAlert", iconTint: Theme.colors(item.attentionTone).foreground) {
                    TonePill(text: "\(item.count)", tone: item.attentionTone)
                }
                .accessibilityElement(children: .combine)
                if item.id != items.last?.id {
                    ListDivider(inset: 56)
                }
            }
        }
    }

    private func kpis(_ items: [SuperadminKPI]) -> some View {
        DetailSection("Indicadores") {
            ForEach(items) { kpi in
                ListItem(kpi.label, supporting: kpi.detail, leading: { EmptyView() }, trailing: {
                    Text("\(kpi.value)")
                        .monospacedDigit()
                        .textStyle(.titleLarge)
                        .foregroundStyle(Theme.onSurface)
                })
                .accessibilityElement(children: .combine)
                if kpi.id != items.last?.id {
                    ListDivider()
                }
            }
        }
    }
}

/// Rótulo dos itens de atalho do painel (ícone, título, número e seta).
struct SectionLinkLabel: View {
    let title: String
    let icon: String
    let value: Int?

    var body: some View {
        ListItem(title, icon: icon, iconTint: Theme.primary) {
            HStack(spacing: 8) {
                if let value {
                    Text("\(value)")
                        .monospacedDigit()
                        .textStyle(.titleMedium)
                        .foregroundStyle(Theme.onSurfaceVariant)
                }
                ListChevron()
            }
        }
    }
}

/// Número do resumo (2 colunas): cartão do M3 com o número em display.
struct TotalTile: View {
    let title: String
    let value: Int
    let detail: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text("\(value)")
                .monospacedDigit()
                .textStyle(.headlineMedium)
                .foregroundStyle(Theme.onSurface)
            Text(title)
                .textStyle(.bodyMedium)
                .foregroundStyle(Theme.onSurfaceVariant)
                .lineLimit(2)
            if let detail {
                Text(detail)
                    .textStyle(.labelMedium)
                    .foregroundStyle(Theme.warning)
            }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .m3Card()
        .accessibilityElement(children: .combine)
    }
}

/// Saúde do servidor: CPU, memória e disco com o indicador linear (âmbar a partir de 80%, vermelho a partir de 90%) e as
/// tarefas da fila que falharam.
struct HealthCard: View {
    let health: ServerHealth

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader("Servidor")
            VStack(alignment: .leading, spacing: 16) {
                resource("CPU", health.cpu)
                resource("Memória", health.memory)
                resource("Disco", health.disk)
                ListDivider()
                HStack(spacing: 16) {
                    Icon("Server", size: 24)
                        .foregroundStyle(Theme.onSurfaceVariant)
                    Text("Tarefas com falha")
                        .textStyle(.bodyLarge)
                        .foregroundStyle(Theme.onSurface)
                    Spacer()
                    TonePill(text: "\(health.failedJobs)", tone: health.failedJobs > 0 ? .danger : .success)
                }
                .accessibilityElement(children: .combine)
            }
            .m3Card()
        }
    }

    @ViewBuilder
    private func resource(_ title: String, _ resource: ServerResource?) -> some View {
        if let resource {
            let colors = Theme.colors(resource.tone)
            VStack(alignment: .leading, spacing: 8) {
                HStack(alignment: .firstTextBaseline, spacing: 8) {
                    Text(title)
                        .textStyle(.titleSmall)
                        .foregroundStyle(Theme.onSurface)
                    if let detail = resource.detail {
                        Text(detail)
                            .textStyle(.bodySmall)
                            .foregroundStyle(Theme.onSurfaceVariant)
                    }
                    Spacer()
                    Text(resource.percentText)
                        .monospacedDigit()
                        .textStyle(.titleSmall)
                        .foregroundStyle(resource.tone == .accent ? Theme.onSurface : colors.foreground)
                }
                LinearProgress(value: resource.ratio ?? 0, color: colors.foreground)
            }
            .accessibilityElement(children: .ignore)
            .accessibilityLabel("\(title): \(resource.percentText)\(resource.detail.map { ", \($0)" } ?? "")")
        }
    }
}

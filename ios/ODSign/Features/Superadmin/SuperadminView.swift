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
                    ProgressView()
                        .frame(maxWidth: .infinity, minHeight: 160)
                }
                if let health = model.health {
                    HealthCard(health: health)
                }
            }
            .padding(16)
        }
        .background(Theme.background)
        .navigationTitle("Super Administrador")
        .navigationBarTitleDisplayMode(.inline)
        .refreshable { await model.load(app) }
        .task {
            if model.summary == nil {
                await model.load(app)
            }
        }
    }

    /// Atalhos para as listas, como as linhas da Visão geral do Início.
    private var sections: some View {
        VStack(spacing: 4) {
            NavigationLink {
                SuperadminAccountsView()
            } label: {
                SectionLinkLabel(title: "Contas", icon: "Building2", value: model.summary?.totals.accounts)
            }
            .buttonStyle(RowHighlightStyle())
            Divider().overlay(Theme.linhaTabela).padding(.horizontal, 8)
            NavigationLink {
                SuperadminUsersView()
            } label: {
                SectionLinkLabel(title: "Usuários", icon: "Users", value: model.summary?.totals.users)
            }
            .buttonStyle(RowHighlightStyle())
            Divider().overlay(Theme.linhaTabela).padding(.horizontal, 8)
            NavigationLink {
                SupportListView()
            } label: {
                SectionLinkLabel(title: "Atendimento", icon: "Headset", value: nil)
            }
            .buttonStyle(RowHighlightStyle())
        }
        .card(padding: 8)
    }

    private func totals(_ totals: SuperadminTotals) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(text: "Resumo")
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
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(text: "Precisa de atenção")
            VStack(spacing: 0) {
                ForEach(items) { item in
                    HStack(alignment: .top, spacing: 12) {
                        let colors = Theme.colors(item.attentionTone)
                        Icon(item.attentionTone == .danger ? "CircleAlert" : "TriangleAlert", size: 20)
                            .foregroundStyle(colors.foreground)
                        VStack(alignment: .leading, spacing: 2) {
                            Text(item.label)
                                .font(.subheadline.weight(.medium))
                                .foregroundStyle(Theme.ink900)
                            if let detail = item.detail, !detail.isEmpty {
                                Text(detail)
                                    .font(.footnote)
                                    .foregroundStyle(Theme.ink700)
                            }
                        }
                        Spacer(minLength: 8)
                        TonePill(text: "\(item.count)", tone: item.attentionTone)
                    }
                    .padding(.horizontal, 16)
                    .padding(.vertical, 12)
                    .accessibilityElement(children: .combine)
                    if item.id != items.last?.id {
                        Divider().overlay(Theme.linhaTabela)
                    }
                }
            }
            .card(padding: 0)
        }
    }

    private func kpis(_ items: [SuperadminKPI]) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(text: "Indicadores")
            VStack(spacing: 0) {
                ForEach(items) { kpi in
                    HStack(spacing: 12) {
                        VStack(alignment: .leading, spacing: 2) {
                            Text(kpi.label)
                                .font(.subheadline.weight(.medium))
                                .foregroundStyle(Theme.ink900)
                            if let detail = kpi.detail, !detail.isEmpty {
                                Text(detail)
                                    .font(.footnote)
                                    .foregroundStyle(Theme.ink700)
                            }
                        }
                        Spacer(minLength: 8)
                        Text("\(kpi.value)")
                            .font(.title3.weight(.semibold).monospacedDigit())
                            .foregroundStyle(Theme.ink900)
                    }
                    .padding(.horizontal, 16)
                    .padding(.vertical, 12)
                    .accessibilityElement(children: .combine)
                    if kpi.id != items.last?.id {
                        Divider().overlay(Theme.linhaTabela)
                    }
                }
            }
            .card(padding: 0)
        }
    }
}

/// Rótulo das linhas de atalho do painel (ícone, título, número e seta).
struct SectionLinkLabel: View {
    let title: String
    let icon: String
    let value: Int?

    var body: some View {
        HStack(spacing: 12) {
            Icon(icon, size: 20)
                .foregroundStyle(Theme.accent)
            Text(title)
                .font(.body)
                .foregroundStyle(Theme.ink900)
            Spacer(minLength: 8)
            if let value {
                Text("\(value)")
                    .font(.body.weight(.semibold).monospacedDigit())
                    .foregroundStyle(Theme.ink700)
            }
            Icon("ChevronRight", size: 18)
                .foregroundStyle(Theme.ink500)
        }
        .padding(.horizontal, 8)
        .frame(maxWidth: .infinity, minHeight: Theme.controlHeight)
    }
}

/// Número do resumo (2 colunas).
struct TotalTile: View {
    let title: String
    let value: Int
    let detail: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text("\(value)")
                .font(.title2.weight(.semibold).monospacedDigit())
                .foregroundStyle(Theme.ink900)
            Text(title)
                .font(.footnote.weight(.medium))
                .foregroundStyle(Theme.ink700)
                .lineLimit(2)
            if let detail {
                Text(detail)
                    .font(.caption)
                    .foregroundStyle(Theme.warning600)
            }
        }
        .frame(maxWidth: .infinity, alignment: .leading)
        .card(padding: 14)
        .accessibilityElement(children: .combine)
    }
}

/// Saúde do servidor: CPU, memória e disco com a barra (âmbar a partir de 80%, vermelha a partir de 90%) e as tarefas
/// da fila que falharam.
struct HealthCard: View {
    let health: ServerHealth

    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(text: "Servidor")
            VStack(alignment: .leading, spacing: 14) {
                resource("CPU", health.cpu)
                resource("Memória", health.memory)
                resource("Disco", health.disk)
                Divider().overlay(Theme.linhaTabela)
                HStack(spacing: 12) {
                    Icon("Server", size: 20)
                        .foregroundStyle(Theme.ink500)
                    Text("Tarefas com falha")
                        .font(.subheadline)
                        .foregroundStyle(Theme.ink900)
                    Spacer()
                    TonePill(text: "\(health.failedJobs)", tone: health.failedJobs > 0 ? .danger : .success)
                }
                .accessibilityElement(children: .combine)
            }
            .card()
        }
    }

    @ViewBuilder
    private func resource(_ title: String, _ resource: ServerResource?) -> some View {
        if let resource {
            let colors = Theme.colors(resource.tone)
            VStack(alignment: .leading, spacing: 6) {
                HStack(alignment: .firstTextBaseline) {
                    Text(title)
                        .font(.subheadline.weight(.medium))
                        .foregroundStyle(Theme.ink900)
                    if let detail = resource.detail {
                        Text(detail)
                            .font(.footnote)
                            .foregroundStyle(Theme.ink700)
                    }
                    Spacer()
                    Text(resource.percentText)
                        .font(.subheadline.weight(.semibold).monospacedDigit())
                        .foregroundStyle(resource.tone == .accent ? Theme.ink900 : colors.foreground)
                }
                GeometryReader { proxy in
                    ZStack(alignment: .leading) {
                        Capsule().fill(Theme.muted)
                        Capsule().fill(colors.foreground)
                            .frame(width: (resource.ratio ?? 0) * proxy.size.width)
                    }
                }
                .frame(height: 6)
            }
            .accessibilityElement(children: .ignore)
            .accessibilityLabel("\(title): \(resource.percentText)\(resource.detail.map { ", \($0)" } ?? "")")
        }
    }
}

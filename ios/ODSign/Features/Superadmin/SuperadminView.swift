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
/// (totais, indicadores, o que precisa de atenção e a saúde do servidor), na lista agrupada do sistema. Sem dinheiro,
/// planos, cobranças, integrações, equipe nem exclusão: isso fica no Superadmin do site.
struct SuperadminView: View {
    @Environment(AppModel.self) private var app
    @State private var model = SuperadminSummaryModel()

    var body: some View {
        List {
            Section {
                NavigationLink {
                    SuperadminAccountsView()
                } label: {
                    SectionLinkLabel(title: "Contas", symbol: "building.2.fill", tone: .accent, value: model.summary?.totals.accounts)
                }
                NavigationLink {
                    SuperadminUsersView()
                } label: {
                    SectionLinkLabel(title: "Usuários", symbol: "person.2.fill", tone: .info, value: model.summary?.totals.users)
                }
                NavigationLink {
                    SupportListView()
                } label: {
                    SectionLinkLabel(title: "Atendimento", symbol: "bubble.left.and.bubble.right.fill", tone: .success, value: nil)
                }
                .accessibilityIdentifier("superadmin-support")
            }
            if let error = model.error {
                NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                    Task { await model.load(app) }
                }
                .bareRow(top: 4, bottom: 4)
            }
            if let summary = model.summary {
                Section {
                    TotalsGrid(totals: summary.totals)
                        .bareRow()
                } header: {
                    SectionHeader("Resumo")
                }
                if !summary.attention.isEmpty {
                    Section {
                        ForEach(summary.attention) { item in
                            HStack(spacing: 12) {
                                Label {
                                    VStack(alignment: .leading, spacing: 2) {
                                        Text(item.label)
                                        if let detail = item.detail {
                                            Text(detail)
                                                .font(.footnote)
                                                .foregroundStyle(.secondary)
                                        }
                                    }
                                } icon: {
                                    Image(systemName: item.attentionTone == .danger ? "exclamationmark.circle.fill" : "exclamationmark.triangle.fill")
                                        .foregroundStyle(Theme.colors(item.attentionTone).foreground)
                                }
                                Spacer(minLength: 8)
                                TonePill(text: "\(item.count)", tone: item.attentionTone)
                            }
                            .accessibilityElement(children: .combine)
                        }
                    } header: {
                        SectionHeader("Precisa de atenção")
                    }
                }
                if !summary.kpis.isEmpty {
                    Section {
                        ForEach(summary.kpis) { kpi in
                            LabeledContent {
                                Text("\(kpi.value)")
                                    .font(.title3.weight(.semibold))
                                    .monospacedDigit()
                                    .foregroundStyle(.primary)
                            } label: {
                                Text(kpi.label)
                                if let detail = kpi.detail {
                                    Text(detail)
                                }
                            }
                            .accessibilityElement(children: .combine)
                        }
                    } header: {
                        SectionHeader("Indicadores")
                    }
                }
            } else if model.loading {
                ProgressView()
                    .controlSize(.large)
                    .frame(maxWidth: .infinity, minHeight: 160)
                    .bareRow()
            }
            if let health = model.health {
                HealthCard(health: health)
            }
        }
        .listStyle(.insetGrouped)
        .navigationTitle("Super Administrador")
        .navigationBarTitleDisplayMode(.inline)
        .refreshable { await model.load(app) }
        .task {
            if model.summary == nil {
                await model.load(app)
            }
        }
    }
}

/// Rótulo dos atalhos do painel: o ícone em quadrado (como nos Ajustes), o título e o número.
struct SectionLinkLabel: View {
    let title: String
    let symbol: String
    var tone: Tone = .accent
    let value: Int?

    var body: some View {
        LabeledContent {
            if let value {
                Text("\(value)")
                    .monospacedDigit()
            }
        } label: {
            Label {
                Text(title)
            } icon: {
                IconTile(symbol, tone: tone)
            }
        }
    }
}

/// Números do resumo em blocos de duas colunas.
struct TotalsGrid: View {
    let totals: SuperadminTotals

    var body: some View {
        LazyVGrid(columns: [GridItem(.flexible(), spacing: 12), GridItem(.flexible(), spacing: 12)], spacing: 12) {
            TotalTile(title: "Contas", value: totals.accounts, detail: totals.accountsSuspended > 0 ? "\(totals.accountsSuspended) suspensa\(totals.accountsSuspended == 1 ? "" : "s")" : nil)
            TotalTile(title: "Usuários", value: totals.users, detail: nil)
            TotalTile(title: "Envelopes hoje", value: totals.envelopesToday, detail: nil)
            TotalTile(title: "Envelopes no mês", value: totals.envelopesMonth, detail: nil)
            TotalTile(title: "Cadastros hoje", value: totals.signupsToday, detail: nil)
        }
    }
}

/// Número do resumo: o número em destaque, o rótulo e, se houver, o alerta embaixo.
struct TotalTile: View {
    let title: String
    let value: Int
    let detail: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text("\(value)")
                .font(.title.bold())
                .monospacedDigit()
                .contentTransition(.numericText())
            Text(title)
                .font(.subheadline.weight(.medium))
                .foregroundStyle(.secondary)
                .lineLimit(2)
            if let detail {
                Text(detail)
                    .font(.caption.weight(.semibold))
                    .foregroundStyle(Theme.warning)
            }
        }
        .padding(14)
        .frame(maxWidth: .infinity, minHeight: 92, alignment: .topLeading)
        .background(RoundedRectangle(cornerRadius: Theme.Radius.tile, style: .continuous).fill(Color(.secondarySystemGroupedBackground)))
        .accessibilityElement(children: .combine)
    }
}

/// Saúde do servidor: CPU, memória e disco com a barra (âmbar a partir de 80%, vermelho a partir de 90%) e as tarefas
/// da fila que falharam.
struct HealthCard: View {
    let health: ServerHealth

    var body: some View {
        Section {
            resource("CPU", health.cpu)
            resource("Memória", health.memory)
            resource("Disco", health.disk)
            HStack {
                Label("Tarefas com falha", systemImage: "server.rack")
                Spacer(minLength: 8)
                TonePill(text: "\(health.failedJobs)", tone: health.failedJobs > 0 ? .danger : .success)
            }
            .accessibilityElement(children: .combine)
        } header: {
            SectionHeader("Servidor")
        }
    }

    @ViewBuilder
    private func resource(_ title: String, _ resource: ServerResource?) -> some View {
        if let resource {
            let colors = Theme.colors(resource.tone)
            VStack(alignment: .leading, spacing: 8) {
                HStack(alignment: .firstTextBaseline, spacing: 8) {
                    Text(title)
                        .font(.subheadline.weight(.semibold))
                    if let detail = resource.detail {
                        Text(detail)
                            .font(.footnote)
                            .foregroundStyle(.secondary)
                    }
                    Spacer()
                    Text(resource.percentText)
                        .font(.subheadline.weight(.semibold))
                        .monospacedDigit()
                        .foregroundStyle(resource.tone == .accent ? Color.primary : colors.foreground)
                }
                ProgressView(value: min(1, max(0, resource.ratio ?? 0)))
                    .tint(resource.tone == .accent ? Theme.accent : colors.foreground)
            }
            .padding(.vertical, 4)
            .accessibilityElement(children: .ignore)
            .accessibilityLabel("\(title): \(resource.percentText)\(resource.detail.map { ", \($0)" } ?? "")")
        }
    }
}

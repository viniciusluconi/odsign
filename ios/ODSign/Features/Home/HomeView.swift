import ODSignCore
import SwiftUI

@Observable
@MainActor
final class HomeModel {
    var data: HomeData?
    var error: String?
    var loading = false

    func load(_ app: AppModel) async {
        loading = data == nil
        defer { loading = false }
        do {
            data = try await app.api.home()
            error = nil
            await app.refreshSummary()
        } catch {
            self.error = app.message(for: error)
        }
    }
}

/// Início: uso do mês (administrador com limite), saudação, o botão de envio, o que aguarda a assinatura da pessoa, os
/// últimos envelopes e a visão geral (cada número abre a lista filtrada), em cartões do M3 sobre o fundo das telas.
struct HomeView: View {
    @Environment(AppModel.self) private var app
    @State private var model = HomeModel()

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.homePath) {
            ScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    if let usage = model.data?.usage {
                        UsageCard(usage: usage)
                    }
                    greeting
                    if app.me?.user.canSend ?? false {
                        Button {
                            app.startNewEnvelope()
                        } label: {
                            Text("Enviar documento")
                        }
                        .buttonStyle(.m3(.filled, fullWidth: true))
                        .padding(.vertical, -4)
                        .accessibilityLabel("Enviar documento para assinatura")
                        .accessibilityIdentifier("home-send")
                    }
                    if let error = model.error {
                        NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                            Task { await model.load(app) }
                        }
                    }
                    if let data = model.data {
                        if !data.tasks.isEmpty {
                            tasks(data.tasks)
                        }
                        recent(data.recent)
                        overview(data.overview)
                    } else if model.loading {
                        CircularProgress()
                            .frame(maxWidth: .infinity, minHeight: 200)
                    }
                }
                .padding(Theme.margin)
            }
            .background(Theme.surface)
            .navigationTitle("Início")
            .toolbar {
                ToolbarItem(placement: .topBarLeading) {
                    BrandMark()
                }
            }
            .refreshable { await model.load(app) }
            .task {
                if model.data == nil {
                    await model.load(app)
                }
            }
            .navigationDestination(for: EnvelopeRoute.self) { route in
                EnvelopeDetailView(id: route.id)
            }
            .navigationDestination(for: AuditRoute.self) { route in
                AuditView(id: route.id)
            }
        }
    }

    private var greeting: some View {
        VStack(alignment: .leading, spacing: 4) {
            Text(greetingText)
                .textStyle(.headlineSmall)
                .foregroundStyle(Theme.onSurface)
            if let account = app.me?.account.name {
                Text(account)
                    .textStyle(.bodyMedium)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
        }
        .padding(.horizontal, 4)
    }

    private var greetingText: String {
        let first = app.me?.user.name.split(separator: " ").first.map(String.init) ?? ""
        return first.isEmpty ? "Olá" : "Olá, \(first)"
    }

    /// Visão geral: as quatro contagens do momento em itens de lista (cada um abre a lista filtrada), como o cartão do site.
    private func overview(_ overview: HomeOverview) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader("Visão geral")
            VStack(spacing: 0) {
                OverviewRow(title: "Para você assinar", value: overview.action, icon: "FilePen") {
                    app.showEnvelopes(.action)
                }
                ListDivider(inset: 56)
                OverviewRow(title: "Aguardando outras pessoas", value: overview.waiting, icon: "Hourglass") {
                    app.showEnvelopes(.waiting)
                }
                ListDivider(inset: 56)
                OverviewRow(title: "Expiram em 7 dias", value: overview.expiring, icon: "AlarmClock") {
                    app.showEnvelopes(.waiting)
                }
                ListDivider(inset: 56)
                OverviewRow(title: "Concluídos (6 meses)", value: overview.completed, icon: "CircleCheck") {
                    app.showEnvelopes(.completed)
                }
            }
            .m3Card(padding: 0)
            .clipShape(RoundedRectangle(cornerRadius: Theme.Shape.medium))
        }
    }

    private func tasks(_ rows: [EnvelopeRow]) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader("Aguardando a sua assinatura")
            envelopeCard(rows)
        }
    }

    private func recent(_ rows: [EnvelopeRow]) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader("Últimos envelopes", trailing: rows.isEmpty ? nil : "Ver todos") {
                app.showEnvelopes(.all)
            }
            if rows.isEmpty {
                EmptyStateView(icon: "FileText", title: "Nenhum envelope ainda", message: "Os envelopes que você enviar ou assinar aparecem aqui.")
                    .m3Card(padding: 0)
            } else {
                envelopeCard(rows)
            }
        }
    }

    private func envelopeCard(_ rows: [EnvelopeRow]) -> some View {
        VStack(spacing: 0) {
            ForEach(rows) { row in
                NavigationLink(value: EnvelopeRoute(id: row.id)) {
                    EnvelopeRowView(row: row)
                        .padding(.horizontal, 16)
                        .padding(.vertical, 12)
                }
                .buttonStyle(.listRow)
                if row.id != rows.last?.id {
                    ListDivider()
                }
            }
        }
        .m3Card(padding: 0)
        .clipShape(RoundedRectangle(cornerRadius: Theme.Shape.medium))
    }
}

/// Símbolo do ODSign no canto da barra de cima do Início.
struct BrandMark: View {
    var body: some View {
        Image("Symbol")
            .resizable()
            .scaledToFit()
            .frame(width: 28, height: 28)
            .accessibilityLabel("ODSign")
    }
}

/// Uso do mês no topo do Início (02/12/2026, como a faixa do plano do site, mas sem plano, data, preço nem botão de
/// contratar, pela regra das lojas): ícone no primary-container, a contagem em destaque na cor do estado e o indicador
/// linear (primária; âmbar a partir de 80%; vermelho e o cartão em âmbar claro no limite).
struct UsageCard: View {
    let usage: HomeUsage

    private var meter: Color {
        usage.isFull ? Theme.error : (usage.isNear ? Theme.warning : Theme.primary)
    }

    var body: some View {
        HStack(spacing: 16) {
            Icon(usage.isFull ? "TriangleAlert" : "Send", size: 24)
                .foregroundStyle(usage.isFull ? Theme.warning : Theme.onPrimaryContainer)
                .frame(width: 40, height: 40)
                .background(Circle().fill(usage.isFull ? Theme.surfaceContainerLowest : Theme.primaryContainer))
            VStack(alignment: .leading, spacing: 8) {
                Text("\(Text("\(usage.used)").font(.m3(.titleLarge)).foregroundStyle(meter)) de \(usage.limit) envelopes usados neste mês")
                    .textStyle(.bodyMedium)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .fixedSize(horizontal: false, vertical: true)
                LinearProgress(value: usage.used > 0 ? max(0.04, usage.ratio) : 0, color: meter)
            }
        }
        .padding(16)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background {
            if usage.isFull {
                RoundedRectangle(cornerRadius: Theme.Shape.medium).fill(Theme.warningContainer)
            } else {
                ElevatedBackground(shape: RoundedRectangle(cornerRadius: Theme.Shape.medium))
            }
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(usage.used) de \(usage.limit) envelopes usados neste mês")
        .accessibilityIdentifier("home-usage")
    }
}

/// Item da Visão geral: ícone em on-surface-variant, rótulo, o número e a seta.
struct OverviewRow: View {
    let title: String
    let value: Int
    let icon: String
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            ListItem(title, icon: icon) {
                HStack(spacing: 8) {
                    Text("\(value)")
                        .monospacedDigit()
                        .textStyle(.titleMedium)
                        .foregroundStyle(Theme.onSurface)
                    ListChevron()
                }
            }
        }
        .buttonStyle(.listRow)
        .accessibilityElement(children: .combine)
        .accessibilityLabel("\(title): \(value)")
    }
}

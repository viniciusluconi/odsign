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

/// Início: uso do mês (administrador com limite), saudação, o atalho de envio, o que aguarda a assinatura da pessoa, os
/// últimos envelopes e a visão geral (cada número abre a lista filtrada).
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
                        SendShortcut {
                            app.startNewEnvelope()
                        }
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
                        ProgressView()
                            .frame(maxWidth: .infinity, minHeight: 200)
                    }
                }
                .padding(16)
            }
            .background(Theme.background)
            .navigationTitle("Início")
            .toolbar {
                ToolbarItem(placement: .topBarLeading) {
                    HeaderBrandPill()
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
                .font(.title.weight(.semibold))
                .foregroundStyle(Theme.ink900)
            if let account = app.me?.account.name {
                Text(account)
                    .font(.subheadline)
                    .foregroundStyle(Theme.ink700)
            }
        }
    }

    private var greetingText: String {
        let first = app.me?.user.name.split(separator: " ").first.map(String.init) ?? ""
        return first.isEmpty ? "Olá" : "Olá, \(first)"
    }

    /// Visão geral: as quatro contagens do momento em linhas (cada uma abre a lista filtrada), como o cartão do site.
    private func overview(_ overview: HomeOverview) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Text("Visão geral")
                .font(.headline.weight(.semibold))
                .foregroundStyle(Theme.ink900)
                .accessibilityAddTraits(.isHeader)
                .padding(.horizontal, 8)
                .padding(.bottom, 4)
            OverviewRow(title: "Para você assinar", value: overview.action, icon: "FilePen") {
                app.showEnvelopes(.action)
            }
            Divider().overlay(Theme.linhaTabela).padding(.horizontal, 8)
            OverviewRow(title: "Aguardando outras pessoas", value: overview.waiting, icon: "Hourglass") {
                app.showEnvelopes(.waiting)
            }
            Divider().overlay(Theme.linhaTabela).padding(.horizontal, 8)
            OverviewRow(title: "Expiram em 7 dias", value: overview.expiring, icon: "AlarmClock") {
                app.showEnvelopes(.waiting)
            }
            Divider().overlay(Theme.linhaTabela).padding(.horizontal, 8)
            OverviewRow(title: "Concluídos (6 meses)", value: overview.completed, icon: "CircleCheck") {
                app.showEnvelopes(.completed)
            }
        }
        .card(padding: 8)
    }

    private func tasks(_ rows: [EnvelopeRow]) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(text: "Aguardando a sua assinatura")
            VStack(spacing: 0) {
                ForEach(rows) { row in
                    NavigationLink(value: EnvelopeRoute(id: row.id)) {
                        EnvelopeRowView(row: row)
                            .padding(.horizontal, 16)
                            .padding(.vertical, 6)
                    }
                    .buttonStyle(.plain)
                    if row.id != rows.last?.id {
                        Divider().overlay(Theme.linhaTabela)
                    }
                }
            }
            .card(padding: 0)
        }
    }

    private func recent(_ rows: [EnvelopeRow]) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            SectionTitle(text: "Últimos envelopes", trailing: rows.isEmpty ? nil : "Ver todos") {
                app.showEnvelopes(.all)
            }
            if rows.isEmpty {
                EmptyStateView(icon: "FileText", title: "Nenhum envelope ainda", message: "Os envelopes que você enviar ou assinar aparecem aqui.")
                    .card()
            } else {
                VStack(spacing: 0) {
                    ForEach(rows) { row in
                        NavigationLink(value: EnvelopeRoute(id: row.id)) {
                            EnvelopeRowView(row: row)
                                .padding(.horizontal, 16)
                                .padding(.vertical, 6)
                        }
                        .buttonStyle(.plain)
                        if row.id != rows.last?.id {
                            Divider().overlay(Theme.linhaTabela)
                        }
                    }
                }
                .card(padding: 0)
            }
        }
    }
}

/// Emblema do ODSign numa pílula à esquerda do cabeçalho. No iOS 26 a barra põe a pílula de Liquid Glass sozinha;
/// antes dele, a pílula é branca com a borda da linha.
struct HeaderBrandPill: View {
    var body: some View {
        let symbol = Image("Symbol")
            .resizable()
            .scaledToFit()
            .frame(width: 24, height: 24)
            .accessibilityLabel("ODSign")
        if #available(iOS 26.0, *) {
            symbol
                .padding(.horizontal, 4)
        } else {
            symbol
                .padding(.horizontal, 12)
                .padding(.vertical, 6)
                .background(Capsule().fill(Theme.branco))
                .overlay(Capsule().stroke(Theme.linha, lineWidth: 1))
        }
    }
}

/// Uso do mês no topo do Início (02/12/2026, como a faixa do plano do site, mas sem plano, data, preço nem botão de
/// contratar, pela regra das lojas): ícone num quadrado na primária, a contagem em destaque na cor do estado e a barra
/// (primária; âmbar a partir de 80%; vermelha e o cartão em âmbar no limite).
struct UsageCard: View {
    let usage: HomeUsage

    private var meter: Color {
        usage.isFull ? Theme.danger600 : (usage.isNear ? Theme.warning600 : Theme.accent)
    }

    var body: some View {
        HStack(spacing: 14) {
            Icon(usage.isFull ? "TriangleAlert" : "Send", size: 24)
                .foregroundStyle(.white)
                .frame(width: 48, height: 48)
                .background(RoundedRectangle(cornerRadius: Theme.radiusRow, style: .continuous).fill(usage.isFull ? Theme.warning600 : Theme.accent))
            VStack(alignment: .leading, spacing: 8) {
                Text("\(Text("\(usage.used)").font(.title3.weight(.bold)).foregroundStyle(meter)) de \(usage.limit) envelopes usados neste mês")
                    .font(.subheadline)
                    .foregroundStyle(Theme.ink700)
                    .fixedSize(horizontal: false, vertical: true)
                GeometryReader { proxy in
                    ZStack(alignment: .leading) {
                        Capsule().fill(meter.opacity(0.14))
                        Capsule().fill(meter)
                            .frame(width: usage.used > 0 ? max(0.04, usage.ratio) * proxy.size.width : 0)
                    }
                }
                .frame(height: 8)
            }
        }
        .card(padding: 14, fill: usage.isFull ? Theme.warning100 : Theme.card, stroke: usage.isFull ? Theme.warning600.opacity(0.25) : Theme.linha)
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(usage.used) de \(usage.limit) envelopes usados neste mês")
        .accessibilityIdentifier("home-usage")
    }
}

/// Atalho em destaque para enviar, no tom primary bem claro (ícone na primária e o texto).
struct SendShortcut: View {
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 12) {
                Icon("FileUp", size: 20)
                    .foregroundStyle(Theme.accent)
                    .frame(width: 40, height: 40)
                    .background(Circle().fill(Theme.card))
                Text("Enviar documento")
                    .font(.headline.weight(.medium))
                    .foregroundStyle(Theme.ink900)
                Spacer(minLength: 8)
                Icon("ChevronRight", size: 18)
                    .foregroundStyle(Theme.accent)
            }
            .padding(14)
            .frame(maxWidth: .infinity, minHeight: Theme.controlHeight)
        }
        .buttonStyle(SoftTileStyle())
        .accessibilityLabel("Enviar documento para assinatura")
        .accessibilityIdentifier("home-send")
    }
}

/// Bloco no tom primary bem claro (8%), mais forte ao tocar (14%).
struct SoftTileStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .background(
                RoundedRectangle(cornerRadius: Theme.radiusCard, style: .continuous)
                    .fill(configuration.isPressed ? Theme.accentSoftPressed : Theme.accentSoft)
            )
            .contentShape(RoundedRectangle(cornerRadius: Theme.radiusCard, style: .continuous))
    }
}

/// Linha da Visão geral: ícone em muted-foreground, rótulo, número em semibold e a seta.
struct OverviewRow: View {
    let title: String
    let value: Int
    let icon: String
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 12) {
                Icon(icon, size: 20)
                    .foregroundStyle(Theme.ink500)
                Text(title)
                    .font(.body)
                    .foregroundStyle(Theme.ink900)
                    .multilineTextAlignment(.leading)
                Spacer(minLength: 8)
                Text("\(value)")
                    .font(.body.weight(.semibold).monospacedDigit())
                    .foregroundStyle(Theme.ink900)
                Icon("ChevronRight", size: 18)
                    .foregroundStyle(Theme.ink500)
            }
            .padding(.horizontal, 8)
            .frame(maxWidth: .infinity, minHeight: Theme.controlHeight)
        }
        .buttonStyle(RowHighlightStyle())
        .accessibilityElement(children: .combine)
        .accessibilityLabel("\(title): \(value)")
    }
}

/// Linha tocável com o destaque em muted e raio 12 ao pressionar.
struct RowHighlightStyle: ButtonStyle {
    func makeBody(configuration: Configuration) -> some View {
        configuration.label
            .background(
                RoundedRectangle(cornerRadius: Theme.radiusRow, style: .continuous)
                    .fill(configuration.isPressed ? Theme.muted : Color.clear)
            )
            .contentShape(Rectangle())
    }
}

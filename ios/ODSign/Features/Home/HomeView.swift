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

/// Início: o que aguarda a assinatura da pessoa, os números do momento (cada um abre a lista filtrada) e o que mudou.
struct HomeView: View {
    @Environment(AppModel.self) private var app
    @State private var model = HomeModel()

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.homePath) {
            ScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    greeting
                    if let error = model.error {
                        NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                            Task { await model.load(app) }
                        }
                    }
                    if let data = model.data {
                        stats(data.overview)
                        if !data.tasks.isEmpty {
                            tasks(data.tasks)
                        }
                        recent(data.recent)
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
                if app.me?.user.canSend ?? false {
                    ToolbarItem(placement: .topBarTrailing) {
                        HeaderPillButton(title: "Enviar") {
                            app.startNewEnvelope()
                        }
                        .accessibilityLabel("Enviar documento para assinatura")
                        .accessibilityIdentifier("home-send")
                    }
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

    private func stats(_ overview: HomeOverview) -> some View {
        LazyVGrid(columns: [GridItem(.flexible(), spacing: 12), GridItem(.flexible(), spacing: 12)], spacing: 12) {
            StatCard(title: "Para você assinar", value: overview.action, icon: "FilePen", tone: overview.action > 0 ? .accent : .neutral) {
                app.showEnvelopes(.action)
            }
            StatCard(title: "Em curso", value: overview.waiting, icon: "Hourglass", tone: .accent) {
                app.showEnvelopes(.waiting)
            }
            StatCard(title: "Expiram em 7 dias", value: overview.expiring, icon: "AlarmClock", tone: overview.expiring > 0 ? .warning : .neutral) {
                app.showEnvelopes(.waiting)
            }
            StatCard(title: "Concluídos (6 meses)", value: overview.completed, icon: "CircleCheck", tone: .success) {
                app.showEnvelopes(.completed)
            }
        }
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
            SectionTitle(text: "Atividade recente", trailing: rows.isEmpty ? nil : "Ver todos") {
                app.showEnvelopes(.all)
            }
            if rows.isEmpty {
                EmptyStateView(icon: "FileText", title: "Nenhum envelope ainda", message: "Os envelopes que você enviar ou receber aparecem aqui.")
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

/// Botão de texto em pílula no cabeçalho, sem ícone: Liquid Glass na cor da marca no iOS 26 e, antes dele, a pílula
/// preenchida do sistema na mesma cor.
struct HeaderPillButton: View {
    let title: String
    let action: () -> Void

    var body: some View {
        if #available(iOS 26.0, *) {
            Button(action: action) {
                Text(title).fontWeight(.semibold)
            }
            .buttonStyle(.glassProminent)
            .tint(Theme.accent)
        } else {
            Button(action: action) {
                Text(title).fontWeight(.semibold)
            }
            .buttonStyle(.borderedProminent)
            .buttonBorderShape(.capsule)
            .tint(Theme.accent)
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

/// Indicador do Início (2 colunas), com o número grande em semibold.
struct StatCard: View {
    let title: String
    let value: Int
    let icon: String
    let tone: Tone
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            VStack(alignment: .leading, spacing: 10) {
                let colors = Theme.colors(tone)
                Icon(icon, size: 20)
                    .foregroundStyle(colors.foreground)
                    .frame(width: 40, height: 40)
                    .background(Circle().fill(colors.background))
                Text("\(value)")
                    .font(.title.weight(.semibold))
                    .foregroundStyle(Theme.ink900)
                Text(title)
                    .font(.footnote.weight(.medium))
                    .foregroundStyle(Theme.ink700)
                    .lineLimit(2)
                    .multilineTextAlignment(.leading)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            .card(padding: 14)
        }
        .buttonStyle(.plain)
        .accessibilityElement(children: .combine)
        .accessibilityLabel("\(title): \(value)")
    }
}

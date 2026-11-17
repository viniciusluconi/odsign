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
                    if app.me?.user.canSend ?? false {
                        Button {
                            app.startNewEnvelope()
                        } label: {
                            Label {
                                Text("Enviar documento para assinatura")
                            } icon: {
                                Icon("send", size: 20)
                            }
                        }
                        .buttonStyle(PrimaryButtonStyle())
                        .accessibilityIdentifier("home-send")
                    }
                }
                .padding(16)
            }
            .background(Theme.background)
            .navigationTitle("Início")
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
                .font(Theme.display(26))
                .foregroundStyle(Theme.ink900)
            if let account = app.me?.account.name {
                Text(account)
                    .font(Theme.body(15))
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
            StatCard(title: "Para você assinar", value: overview.action, icon: "edit_document", tone: overview.action > 0 ? .accent : .neutral) {
                app.showEnvelopes(.action)
            }
            StatCard(title: "Em curso", value: overview.waiting, icon: "hourglass_top", tone: .accent) {
                app.showEnvelopes(.waiting)
            }
            StatCard(title: "Expiram em 7 dias", value: overview.expiring, icon: "alarm", tone: overview.expiring > 0 ? .warning : .neutral) {
                app.showEnvelopes(.waiting)
            }
            StatCard(title: "Concluídos (6 meses)", value: overview.completed, icon: "check_circle", tone: .success) {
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
                EmptyStateView(symbol: "description", title: "Nenhum envelope ainda", message: "Os envelopes que você enviar ou receber aparecem aqui.")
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

/// Indicador do Início (2 colunas), com o número grande em Mona Sans SemiBold.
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
                    .font(Theme.display(28, relativeTo: .title))
                    .foregroundStyle(Theme.ink900)
                Text(title)
                    .font(Theme.label(13, relativeTo: .footnote))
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

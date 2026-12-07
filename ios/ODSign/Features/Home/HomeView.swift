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

/// Início: a faixa da marca com a saudação, o uso do mês (administrador com limite) e o botão de envio; o que aguarda a
/// assinatura da pessoa, os últimos envelopes e a Visão geral em blocos (cada número abre a lista filtrada), na lista
/// agrupada do sistema.
struct HomeView: View {
    @Environment(AppModel.self) private var app
    @State private var model = HomeModel()

    var body: some View {
        @Bindable var app = app
        NavigationStack(path: $app.homePath) {
            List {
                HomeHero(name: firstName, account: app.me?.account.name, usage: model.data?.usage, canSend: app.me?.user.canSend ?? false) {
                    app.startNewEnvelope()
                }
                .bareRow(top: 4, bottom: 4)
                if let error = model.error {
                    NoticeBanner(message: error, actionTitle: "Tentar de novo") {
                        Task { await model.load(app) }
                    }
                    .bareRow(top: 4, bottom: 4)
                }
                if let data = model.data {
                    if !data.tasks.isEmpty {
                        Section {
                            envelopeRows(data.tasks)
                        } header: {
                            SectionHeader("Aguardando a sua assinatura")
                        }
                    }
                    Section {
                        if data.recent.isEmpty {
                            VStack(spacing: 6) {
                                Image(systemName: "tray")
                                    .font(.title2)
                                    .foregroundStyle(.secondary)
                                Text("Nenhum envelope ainda")
                                    .font(.headline)
                                Text("Os envelopes que você enviar ou assinar aparecem aqui.")
                                    .font(.subheadline)
                                    .foregroundStyle(.secondary)
                                    .multilineTextAlignment(.center)
                            }
                            .frame(maxWidth: .infinity)
                            .padding(.vertical, 18)
                            .accessibilityElement(children: .combine)
                        } else {
                            envelopeRows(data.recent)
                        }
                    } header: {
                        SectionHeader("Últimos envelopes", trailing: data.recent.isEmpty ? nil : "Ver todos") {
                            app.showEnvelopes(.all)
                        }
                    }
                    Section {
                        OverviewGrid(overview: data.overview) { filter in
                            app.showEnvelopes(filter)
                        }
                        .bareRow()
                    } header: {
                        SectionHeader("Visão geral")
                    }
                } else if model.loading {
                    ProgressView()
                        .controlSize(.large)
                        .frame(maxWidth: .infinity, minHeight: 180)
                        .bareRow()
                }
            }
            .listStyle(.insetGrouped)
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

    private var firstName: String {
        app.me?.user.name.split(separator: " ").first.map(String.init) ?? ""
    }

    private func envelopeRows(_ rows: [EnvelopeRow]) -> some View {
        ForEach(rows) { row in
            NavigationLink(value: EnvelopeRoute(id: row.id)) {
                EnvelopeRowView(row: row)
            }
        }
    }
}

/// A faixa da marca no topo do Início: o ultramar com o brilho do azul claro, a saudação, a conta, o uso do mês (só o
/// número e a barra, sem plano nem preço, pela regra das lojas) e o botão Enviar documento no vidro branco.
struct HomeHero: View {
    let name: String
    let account: String?
    let usage: HomeUsage?
    let canSend: Bool
    let send: () -> Void

    var body: some View {
        VStack(alignment: .leading, spacing: 16) {
            HStack(alignment: .top) {
                VStack(alignment: .leading, spacing: 4) {
                    Text(name.isEmpty ? "Olá" : "Olá, \(name)")
                        .font(.title.bold())
                        .foregroundStyle(.white)
                        .accessibilityAddTraits(.isHeader)
                    if let account, !account.isEmpty {
                        Text(account)
                            .font(.subheadline.weight(.medium))
                            .foregroundStyle(.white.opacity(0.82))
                            .lineLimit(2)
                    }
                }
                Spacer(minLength: 12)
                Image("SymbolLuz")
                    .resizable()
                    .scaledToFit()
                    .frame(width: 34, height: 34)
                    .accessibilityHidden(true)
            }
            if let usage {
                UsageMeter(usage: usage)
            }
            if canSend {
                Button(action: send) {
                    ButtonLabel("Enviar documento", symbol: "plus")
                        .foregroundStyle(Theme.ultramarine)
                }
                .actionButton(.primary)
                .tint(.white)
                .accessibilityLabel("Enviar documento para assinatura")
                .accessibilityIdentifier("home-send")
            }
        }
        .padding(20)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background { Theme.brandDay }
        .clipShape(RoundedRectangle(cornerRadius: Theme.Radius.card, style: .continuous))
        .environment(\.colorScheme, .dark)
    }
}

/// Uso do mês dentro da faixa: a contagem e a barra (âmbar a partir de 80%; no limite, o aviso).
struct UsageMeter: View {
    let usage: HomeUsage

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            HStack(alignment: .firstTextBaseline, spacing: 6) {
                Text("\(usage.used)")
                    .font(.title3.bold())
                    .monospacedDigit()
                    .contentTransition(.numericText())
                Text("de \(usage.limit) envelopes usados neste mês")
                    .font(.subheadline)
                    .foregroundStyle(.white.opacity(0.85))
                    .fixedSize(horizontal: false, vertical: true)
            }
            .foregroundStyle(.white)
            // A faixa fica no modo escuro: o âmbar é o tom de aviso do escuro, legível sobre o ultramar.
            ProgressView(value: usage.used > 0 ? max(0.04, usage.ratio) : 0)
                .tint(usage.isFull || usage.isNear ? Theme.warning : Color.white)
            if usage.isFull {
                Label {
                    Text("Limite do mês atingido. Fale com o administrador da conta.")
                        .foregroundStyle(.white)
                } icon: {
                    Image(systemName: "exclamationmark.triangle.fill")
                        .foregroundStyle(Theme.warning)
                }
                .font(.footnote.weight(.semibold))
            }
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(usage.used) de \(usage.limit) envelopes usados neste mês")
        .accessibilityIdentifier("home-usage")
    }
}

/// Visão geral em blocos de duas colunas (como as listas inteligentes do Lembretes): o símbolo na cor, o número e o
/// rótulo; cada bloco abre a lista filtrada.
struct OverviewGrid: View {
    let overview: HomeOverview
    let open: (EnvelopeFilter) -> Void

    var body: some View {
        LazyVGrid(columns: [GridItem(.flexible(), spacing: 12), GridItem(.flexible(), spacing: 12)], spacing: 12) {
            OverviewTile(title: "Para você assinar", value: overview.action, symbol: "signature", tone: .accent) { open(.action) }
            OverviewTile(title: "Aguardando outras pessoas", value: overview.waiting, symbol: "hourglass", tone: .neutral) { open(.waiting) }
            OverviewTile(title: "Expiram em 7 dias", value: overview.expiring, symbol: "alarm", tone: .warning) { open(.waiting) }
            OverviewTile(title: "Concluídos (6 meses)", value: overview.completed, symbol: "checkmark.seal.fill", tone: .success) { open(.completed) }
        }
    }
}

struct OverviewTile: View {
    let title: String
    let value: Int
    let symbol: String
    let tone: Tone
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            VStack(alignment: .leading, spacing: 10) {
                HStack(alignment: .top) {
                    Image(systemName: symbol)
                        .font(.system(size: 15, weight: .semibold))
                        .foregroundStyle(.white)
                        .frame(width: 32, height: 32)
                        .background(Circle().fill(Theme.solid(tone)))
                    Spacer(minLength: 8)
                    Text("\(value)")
                        .font(.title.bold())
                        .monospacedDigit()
                        .foregroundStyle(Color.primary)
                        .contentTransition(.numericText())
                }
                Text(title)
                    .font(.subheadline.weight(.semibold))
                    .foregroundStyle(Color.secondary)
                    .lineLimit(2)
                    .multilineTextAlignment(.leading)
                    .fixedSize(horizontal: false, vertical: true)
            }
            .padding(14)
            .frame(maxWidth: .infinity, minHeight: 100, alignment: .topLeading)
            .background(RoundedRectangle(cornerRadius: Theme.Radius.tile, style: .continuous).fill(Color(.secondarySystemGroupedBackground)))
            .contentShape(RoundedRectangle(cornerRadius: Theme.Radius.tile, style: .continuous))
        }
        .buttonStyle(PressableStyle())
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(title): \(value)")
        .accessibilityAddTraits(.isButton)
    }
}

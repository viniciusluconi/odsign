import Charts
import ODSignCore
import SwiftUI

/// Um período das abas de Relatórios (7, 30, 90 e 365 dias).
struct ReportPeriod: Hashable, Identifiable {
    let days: Int
    var id: Int { days }

    var label: String { days == 365 ? "12 meses" : "\(days) dias" }

    static let all = Report.periods.map(ReportPeriod.init(days:))
}

/// Relatórios (o item da gaveta, os números do site): as abas do período, os números em cartões de destaque e o gráfico
/// de enviados e concluídos por dia.
struct ReportsView: View {
    @Environment(AppModel.self) private var app
    @State private var period = ReportPeriod(days: 30)
    @State private var report: Report?
    @State private var loading = false
    @State private var error: String?

    private let columns = [GridItem(.flexible(), spacing: 12), GridItem(.flexible(), spacing: 12)]

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                PageHeader("Relatórios", description: Report.description(isAdmin: app.me?.user.isAdmin ?? false))
                PageTabs(options: ReportPeriod.all, selection: $period, label: \.label)
                    .padding(.horizontal, -Theme.pageMargin)
                if let error {
                    Callout(error, actionTitle: "Tentar de novo") {
                        Task { await load() }
                    }
                }
                if let report {
                    LazyVGrid(columns: columns, spacing: 12) {
                        StatCard(title: "Enviados", value: "\(report.totals.sent)", symbol: "paperplane", identifier: "report-sent")
                        StatCard(title: "Concluídos", value: "\(report.totals.completed)", symbol: "checkmark.seal", identifier: "report-completed")
                        StatCard(title: "Em curso", value: "\(report.totals.inProgress)", symbol: "clock", identifier: "report-in-progress")
                        StatCard(title: "Taxa de conclusão", value: report.totals.completionText, symbol: "percent", identifier: "report-rate")
                        StatCard(title: "Tempo médio para concluir", value: report.totals.averageText, symbol: "timer", identifier: "report-average")
                        StatCard(title: "Recusados, anulados ou expirados", value: "\(report.totals.declined + report.totals.voided + report.totals.expired)", symbol: "xmark.circle", identifier: "report-ended")
                    }
                    ContentCard("Enviados e concluídos") {
                        ReportChart(series: report.series, days: report.days)
                    }
                    .opacity(loading ? 0.6 : 1)
                } else if error == nil {
                    LoadingView()
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .refreshable { await load() }
        .task(id: period) { await load() }
        .workspacePage()
    }

    private func load() async {
        loading = true
        defer { loading = false }
        do {
            let fresh = try await app.api.reports(days: period.days)
            if Task.isCancelled { return }
            withAnimation(.snappy(duration: 0.25)) {
                report = fresh
            }
            error = nil
        } catch is CancellationError {
            // Outro período foi escolhido antes deste chegar.
        } catch {
            self.error = app.message(for: error)
        }
    }
}

/// Número em cartão de destaque (`.ods-feature-card`, como os números de Relatórios do site): o ícone num círculo do
/// card na linha do número e o nome embaixo.
struct StatCard: View {
    let title: String
    let value: String
    let symbol: String
    var identifier: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            HStack(spacing: 10) {
                Image(systemName: symbol)
                    .font(.system(size: 15))
                    .foregroundStyle(Theme.accent)
                    .frame(width: 32, height: 32)
                    .background(Circle().fill(Theme.card))
                    .accessibilityHidden(true)
                Text(value)
                    .font(.title2.weight(.semibold))
                    .monospacedDigit()
                    .foregroundStyle(Theme.onPrimaryContainer)
                    .lineLimit(1)
                    .minimumScaleFactor(0.6)
                    .contentTransition(.numericText())
            }
            Text(title)
                .font(.caption)
                .foregroundStyle(Theme.onPrimaryContainer)
                .fixedSize(horizontal: false, vertical: true)
        }
        .padding(12)
        .frame(maxWidth: .infinity, minHeight: 92, alignment: .topLeading)
        .background(RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous).fill(Theme.primaryContainer))
        .accessibilityElement(children: .ignore)
        .accessibilityLabel("\(title): \(value)")
        .accessibilityIdentifier(identifier ?? title)
    }
}

/// O gráfico de enviados e concluídos por dia (Swift Charts), com a legenda e o eixo das datas.
struct ReportChart: View {
    let series: [ReportPoint]
    let days: Int

    private static let sent = "Enviados"
    private static let completed = "Concluídos"

    /// Um dia com a data já no calendário (o eixo é de datas).
    private struct DayPoint: Identifiable {
        let id: String
        let day: Date
        let sent: Int
        let completed: Int
    }

    private var points: [DayPoint] {
        series.compactMap { point in
            point.day.map { DayPoint(id: point.date, day: $0, sent: point.sent, completed: point.completed) }
        }
    }

    /// No período longo, só o mês; nos outros, o dia e o mês.
    private var axisFormat: Date.FormatStyle {
        days > 90 ? .dateTime.month(.abbreviated) : .dateTime.day().month(.abbreviated)
    }

    var body: some View {
        if series.allSatisfy({ $0.sent == 0 && $0.completed == 0 }) {
            EmptyState(symbol: "chart.xyaxis.line", title: "Nenhum envelope no período")
        } else {
            Chart {
                ForEach(points) { point in
                    LineMark(x: .value("Dia", point.day, unit: .day), y: .value("Envelopes", point.sent))
                        .foregroundStyle(by: .value("Série", Self.sent))
                        .interpolationMethod(.monotone)
                    LineMark(x: .value("Dia", point.day, unit: .day), y: .value("Envelopes", point.completed))
                        .foregroundStyle(by: .value("Série", Self.completed))
                        .interpolationMethod(.monotone)
                }
            }
            .chartForegroundStyleScale([Self.sent: Theme.primary, Self.completed: Theme.success])
            .chartLegend(position: .top, alignment: .leading)
            .chartXAxis {
                AxisMarks(values: .automatic(desiredCount: 4)) { _ in
                    AxisGridLine()
                    AxisValueLabel(format: axisFormat)
                }
            }
            .chartYAxis {
                AxisMarks(position: .leading) { _ in
                    AxisGridLine()
                    AxisValueLabel()
                }
            }
            .frame(height: 220)
            .environment(\.locale, Locale(identifier: "pt_BR"))
            .accessibilityLabel("Gráfico de envelopes enviados e concluídos por dia")
        }
    }
}

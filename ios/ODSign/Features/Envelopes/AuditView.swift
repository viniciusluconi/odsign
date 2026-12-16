import ODSignCore
import SwiftUI

/// Histórico (a trilha de auditoria) do envelope, num cartão: o que aconteceu, quando, quem e o IP.
struct AuditView: View {
    @Environment(AppModel.self) private var app
    let id: String
    @State private var events: [AuditEvent] = []
    @State private var error: String?
    @State private var loading = true

    init(id: String) {
        self.id = id
    }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                PageHeader("Histórico", description: "Tudo o que aconteceu no envelope, na ordem.")
                if let error {
                    Callout(error)
                }
                if loading && events.isEmpty {
                    LoadingView()
                } else if !events.isEmpty {
                    ContentCard(padded: false) {
                        VStack(spacing: 0) {
                            ForEach(Array(events.enumerated()), id: \.element.id) { index, event in
                                if index > 0 {
                                    RowDivider()
                                }
                                row(event)
                            }
                        }
                    }
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .task {
            defer { loading = false }
            do {
                events = try await app.api.auditEvents(id: id)
            } catch {
                self.error = app.message(for: error)
            }
        }
        .workspacePage()
    }

    private func row(_ event: AuditEvent) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            HStack(alignment: .firstTextBaseline) {
                Text(event.actionLabel)
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.onSurface)
                    .frame(maxWidth: .infinity, alignment: .leading)
                Text(Formatting.dateTime(event.createdAt))
                    .font(.caption)
                    .monospacedDigit()
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
            if let description = event.description {
                Text(description)
                    .font(.caption)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .fixedSize(horizontal: false, vertical: true)
            }
            HStack(spacing: 12) {
                if let actor = event.actorName {
                    Label(actor, systemImage: "person")
                        .labelStyle(.titleAndIcon)
                }
                if let ip = event.ip {
                    Text("IP \(ip)")
                        .monospacedDigit()
                }
            }
            .font(.caption)
            .foregroundStyle(Theme.onSurfaceVariant)
        }
        .padding(.horizontal, 16)
        .padding(.vertical, 12)
        .accessibilityElement(children: .combine)
    }
}

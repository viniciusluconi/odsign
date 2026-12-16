import ODSignCore
import SwiftUI

/// Busca (a lupa do cabeçalho): os envelopes de todas as situações pelo assunto ou pelo nome ou e-mail de um
/// destinatário, a partir de dois caracteres.
struct SearchView: View {
    @Environment(AppModel.self) private var app
    @State private var model = EnvelopeListModel()

    var body: some View {
        @Bindable var model = model
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                PageHeader("Pesquisar")
                SearchPill(text: $model.search, prompt: "Assunto, nome ou e-mail", identifier: "search-field", autofocus: !AppConfig.isScreenshotRun)
                if let error = model.error {
                    Callout(error)
                }
                if query.count < 2 {
                    ContentCard {
                        EmptyState(symbol: "magnifyingglass", title: "Pesquise os seus envelopes", message: "Digite o assunto ou o nome ou o e-mail de um destinatário.")
                    }
                } else if model.loading && model.items.isEmpty {
                    LoadingView()
                } else if model.items.isEmpty {
                    if model.error == nil {
                        ContentCard {
                            EmptyState(symbol: "magnifyingglass", title: "Nada encontrado para “\(query)”", message: "Confira a grafia ou busque por outro nome.")
                        }
                    }
                } else {
                    ContentCard("Envelopes", padded: false) {
                        EnvelopeList(rows: model.items) { row in
                            if row.id == model.items.last?.id {
                                Task { await model.loadMore(app, scope: .situation(.all)) }
                            }
                        }
                    }
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .scrollDismissesKeyboard(.interactively)
        .task(id: query) {
            guard query.count >= 2 else {
                model.items = []
                return
            }
            try? await Task.sleep(nanoseconds: 350_000_000)
            if Task.isCancelled { return }
            await model.reload(app, scope: .situation(.all))
        }
        .workspacePage()
    }

    private var query: String {
        model.search.trimmingCharacters(in: .whitespaces)
    }
}

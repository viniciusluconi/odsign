import ODSignCore
import SwiftUI

/// Contatos (o item da gaveta): a agenda da conta com a busca, Adicionar contato, editar e Excluir (de vez, com a
/// confirmação), com as regras do site.
struct ContactsView: View {
    @Environment(AppModel.self) private var app
    @State private var list = PagedList<Contact, String>()
    @State private var search = ""
    @State private var loading = true
    @State private var error: String?
    @State private var editing: EditingContact?

    struct EditingContact: Identifiable {
        let id = UUID()
        var contact: Contact?
    }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                PageHeader("Contatos", description: "As pessoas com quem a conta assina, para preencher os destinatários.") {
                    Button {
                        editing = EditingContact(contact: nil)
                    } label: {
                        ButtonLabel("Adicionar", symbol: "plus")
                    }
                    .pill(.filled, compact: true)
                    .accessibilityLabel("Adicionar contato")
                    .accessibilityIdentifier("contacts-add")
                }
                SearchPill(text: $search, prompt: "Nome, e-mail ou empresa", identifier: "contacts-search")
                if let error {
                    Callout(error, actionTitle: "Tentar de novo") {
                        Task { await load() }
                    }
                }
                if loading && items.isEmpty {
                    LoadingView()
                } else if items.isEmpty {
                    if error == nil {
                        ContentCard {
                            if search.isEmpty {
                                EmptyState(symbol: "person.2", title: "Nenhum contato ainda", message: "Adicione as pessoas com quem você assina com frequência.", actionTitle: "Adicionar contato") {
                                    editing = EditingContact(contact: nil)
                                }
                            } else {
                                EmptyState(symbol: "magnifyingglass", title: "Nada encontrado para “\(search)”", message: "Busque pelo nome, pelo e-mail ou pela empresa.")
                            }
                        }
                    }
                } else {
                    ContentCard(padded: false) {
                        LazyVStack(spacing: 0) {
                            ForEach(Array(items.enumerated()), id: \.element.id) { index, contact in
                                if index > 0 {
                                    RowDivider(leading: 68)
                                }
                                ContactRow(contact: contact) {
                                    editing = EditingContact(contact: contact)
                                } delete: {
                                    confirmDelete(contact)
                                }
                                .accessibilityIdentifier("contact-\(index)")
                                .onAppear {
                                    if contact.id == items.last?.id {
                                        Task { await loadMore() }
                                    }
                                }
                            }
                        }
                    }
                    if list.loadingMore {
                        ProgressView()
                            .tint(Theme.accent)
                            .frame(maxWidth: .infinity)
                    }
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .scrollDismissesKeyboard(.interactively)
        .refreshable { await load() }
        .task(id: search) {
            if !search.isEmpty {
                try? await Task.sleep(nanoseconds: 350_000_000)
                if Task.isCancelled { return }
            }
            await load()
        }
        .sheet(item: $editing) { item in
            ContactEditorView(contact: item.contact) { saved, message in
                if let index = items.firstIndex(where: { $0.id == saved.id }) {
                    list.items[index] = saved
                } else {
                    Task { await load() }
                }
                app.show(message: message ?? "Contato salvo.")
            } onDelete: {
                // A folha já pediu a confirmação.
                if let contact = item.contact {
                    Task { await delete(contact) }
                }
            }
            .environment(app)
        }
        .workspacePage()
    }

    private func confirmDelete(_ contact: Contact) {
        app.dialog = DialogRequest(title: "Excluir \(contact.name)?", message: "O contato sai da agenda da conta de vez. Os envelopes já enviados não mudam.", confirmTitle: "Excluir", destructive: true) {
            Task { await delete(contact) }
        }
    }

    private func delete(_ contact: Contact) async {
        do {
            let message = try await app.api.deleteContact(id: contact.id)
            withAnimation {
                list.items.removeAll { $0.id == contact.id }
            }
            app.show(message: message)
        } catch {
            app.show(error)
        }
    }

    private var items: [Contact] { list.items }

    private func load() async {
        let search = search
        list.want(search)
        loading = true
        // A busca de antes termina depois desta começar: só a que a tela quer desliga o carregando.
        defer { if list.wanted == search { loading = false } }
        do {
            let page = try await app.api.contacts(search: search)
            if Task.isCancelled { return }
            list.first(search, page.slice)
            error = nil
        } catch is CancellationError {
            // Outra busca começou antes desta terminar.
        } catch {
            list.fail(search)
            self.error = app.message(for: error)
        }
    }

    /// A página seguinte da busca que está na tela (a que chega depois de trocar a busca é descartada).
    private func loadMore() async {
        guard let search = list.wanted, let cursor = list.nextToAsk, let page = Int(cursor) else { return }
        list.ask(cursor)
        do {
            list.more(search, cursor, try await app.api.contacts(search: search, page: page).slice)
        } catch {
            list.fail(search)
        }
    }
}

/// Linha do contato: o avatar, o nome, o e-mail, o celular ou a empresa e o ⋮ com Editar e Excluir.
struct ContactRow: View {
    let contact: Contact
    let edit: () -> Void
    let delete: () -> Void

    var body: some View {
        HStack(spacing: 0) {
            Button(action: edit) {
                HStack(spacing: 12) {
                    Avatar(contact.name, colorIndex: Avatar.colorIndex(for: contact.name), size: 40)
                    VStack(alignment: .leading, spacing: 2) {
                        Text(contact.name)
                            .font(.subheadline.weight(.medium))
                            .foregroundStyle(Theme.onSurface)
                            .lineLimit(1)
                        if !contact.subtitle.isEmpty {
                            Text(contact.subtitle)
                                .font(.caption)
                                .foregroundStyle(Theme.onSurfaceVariant)
                                .lineLimit(2)
                        }
                    }
                    .frame(maxWidth: .infinity, alignment: .leading)
                }
                .padding(.leading, 16)
                .padding(.vertical, 12)
                .contentShape(Rectangle())
            }
            .buttonStyle(RowButtonStyle())
            .accessibilityHint("Abre o contato")
            Menu {
                Button(action: edit) {
                    Label("Editar", systemImage: "pencil")
                }
                Button(role: .destructive, action: delete) {
                    Label("Excluir", systemImage: "trash")
                }
            } label: {
                Image(systemName: "ellipsis")
                    .font(.system(size: 17, weight: .medium))
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .frame(width: 48, height: 48)
                    .contentShape(Rectangle())
            }
            .accessibilityLabel("Mais ações de \(contact.name)")
            .padding(.trailing, 4)
        }
    }
}

/// Adicionar ou editar um contato, numa folha (raio 28, no card): nome, e-mail, celular, CPF ou CNPJ e empresa; no
/// contato que já existe, Excluir.
struct ContactEditorView: View {
    @Environment(AppModel.self) private var app
    @Environment(\.dismiss) private var dismiss
    let contact: Contact?
    let onSave: (Contact, String?) -> Void
    let onDelete: () -> Void
    @State private var input: ContactInput
    @State private var errors = FieldErrors()
    @State private var attempted = false
    @State private var saving = false
    @State private var confirmDelete = false

    init(contact: Contact?, onSave: @escaping (Contact, String?) -> Void, onDelete: @escaping () -> Void) {
        self.contact = contact
        self.onSave = onSave
        self.onDelete = onDelete
        _input = State(initialValue: contact.map { ContactInput(contact: $0) } ?? ContactInput())
    }

    private var problems: [String] { attempted ? input.problems : [] }

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: 16) {
                    if let message = errors.general {
                        Callout(message)
                    } else if !problems.isEmpty {
                        Callout(problems.joined(separator: "\n"), title: "Falta acertar")
                    }
                    OutlinedField("Nome", text: $input.name, error: errors["name"], content: .name, capitalization: .words, identifier: "contact-name")
                    OutlinedField("E-mail (opcional)", text: $input.email, error: errors["email"], keyboard: .emailAddress, content: .emailAddress, capitalization: .never, identifier: "contact-email")
                    OutlinedField("Celular com DDD (opcional)", text: Binding(get: { input.phone }, set: { input.phone = PhoneNumber.typing($0) }), error: errors["phone"], keyboard: .phonePad, content: .telephoneNumber, identifier: "contact-phone")
                    OutlinedField("CPF ou CNPJ (opcional)", text: $input.taxId, error: errors["tax_id"], keyboard: .numbersAndPunctuation, capitalization: .characters, identifier: "contact-tax-id")
                    OutlinedField("Empresa (opcional)", text: $input.company, error: errors["company"], content: .organizationName, capitalization: .words, identifier: "contact-company")
                    if contact != nil {
                        Button {
                            confirmDelete = true
                        } label: {
                            ButtonLabel("Excluir contato", symbol: "trash")
                        }
                        .pill(.dangerText)
                        .padding(.leading, -12)
                        .accessibilityIdentifier("contact-delete")
                    }
                }
                .padding(.horizontal, 24)
                .padding(.top, 8)
                .padding(.bottom, 32)
            }
            .scrollDismissesKeyboard(.interactively)
            .background(Theme.card)
            .navigationTitle(contact == nil ? "Novo contato" : "Contato")
            .navigationBarTitleDisplayMode(.inline)
            .toolbarBackground(Theme.card, for: .navigationBar)
            .confirmationDialog("Excluir \(contact?.name ?? "este contato")?", isPresented: $confirmDelete, titleVisibility: .visible) {
                Button("Excluir", role: .destructive) {
                    onDelete()
                    dismiss()
                }
                Button("Cancelar", role: .cancel) {}
            } message: {
                Text("O contato sai da agenda da conta de vez. Os envelopes já enviados não mudam.")
            }
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button {
                        dismiss()
                    } label: {
                        Image(systemName: "xmark")
                    }
                    .accessibilityLabel("Cancelar")
                }
                ToolbarItem(placement: .confirmationAction) {
                    if saving {
                        ProgressView()
                    } else {
                        Button("Salvar") {
                            Task { await save() }
                        }
                        .fontWeight(.semibold)
                        .accessibilityIdentifier("contact-save")
                    }
                }
            }
        }
        .tint(Theme.accent)
        .interactiveDismissDisabled(saving)
        .presentationCornerRadius(Theme.Radius.xl)
        .presentationBackground(Theme.card)
    }

    private func save() async {
        attempted = true
        errors = FieldErrors()
        guard input.problems.isEmpty else { return }
        saving = true
        defer { saving = false }
        do {
            let result: ContactResult
            if let contact {
                result = try await app.api.updateContact(id: contact.id, input)
            } else {
                result = try await app.api.createContact(input)
            }
            onSave(result.data, result.message)
            dismiss()
        } catch {
            app.message(for: error)
            errors = FieldErrors(error)
        }
    }
}

import ContactsUI
import ODSignCore
import SwiftUI
import UIKit

/// As sugestões do campo Nome: os contatos da conta com o que a pessoa digitou, até ela escolher um ou seguir para o e-mail ou
/// o celular.
@Observable
@MainActor
final class NameSuggestions {
    private(set) var items: [Contact] = []
    /// O nome que não pede sugestão: o que já estava, o do contato escolhido e o de quem seguiu adiante.
    @ObservationIgnored private var settled: String

    init(name: String) {
        settled = name
    }

    func settle(_ name: String) {
        settled = name
        items = []
    }

    /// O nome mudou. As que já estão na tela e ainda servem ficam enquanto as novas não chegam.
    func typed(_ name: String, suggest: (String) async -> [Contact]) async {
        guard name != settled, name.trimmingCharacters(in: .whitespaces).count >= 2 else {
            items = []
            return
        }
        settled = ""
        items = ContactSuggestions.best(items, for: name)
        try? await Task.sleep(nanoseconds: 250_000_000)
        if Task.isCancelled { return }
        let found = await suggest(name)
        if !Task.isCancelled, name != settled {
            items = found
        }
    }
}

/// Um destinatário de Preparar, numa folha (raio 28, no card): Nome; Forma de envio em botões segmentados; e-mail ou
/// celular; Papel; Forma de autenticação em lista com uma escolha (as indisponíveis ficam fora); Pedir CPF/CNPJ; os
/// contatos e os recentes para preencher; Remover. No Aceite via WhatsApp, só o nome e o celular (a pessoa assina pelo
/// WhatsApp e confirma com o CPF).
struct RecipientEditorView: View {
    @Environment(\.dismiss) private var dismiss
    @State private var recipient: DraftRecipient
    @State private var attempted = false
    @State private var confirmRemove = false
    @State private var suggestions: NameSuggestions
    let isNew: Bool
    let capabilities: Capabilities?
    let recent: [RecentRecipient]
    let whatsappOnly: Bool
    let roles: [SignRole]
    let suggest: (String) async -> [Contact]
    let onSave: (DraftRecipient) -> Void
    let onDelete: () -> Void

    init(recipient: DraftRecipient, isNew: Bool, capabilities: Capabilities?, recent: [RecentRecipient], whatsappOnly: Bool = false, roles: [SignRole] = [], suggest: @escaping (String) async -> [Contact] = { _ in [] }, onSave: @escaping (DraftRecipient) -> Void, onDelete: @escaping () -> Void) {
        _recipient = State(initialValue: recipient)
        _suggestions = State(initialValue: NameSuggestions(name: recipient.name))
        self.isNew = isNew
        self.capabilities = capabilities
        self.recent = whatsappOnly ? recent.filter { $0.phone != nil } : recent
        self.whatsappOnly = whatsappOnly
        self.roles = roles
        self.suggest = suggest
        self.onSave = onSave
        self.onDelete = onDelete
    }

    private var problems: [String] {
        guard attempted else { return [] }
        return whatsappOnly ? recipient.whatsappProblems() : recipient.problems(capabilities: capabilities)
    }

    private var channels: [Channel] {
        Channel.allCases.filter { capabilities?.isAvailable(channel: $0) ?? ($0 == .email) }
    }

    // Em partes pequenas: junto, o compilador não termina de analisar os tipos.
    var body: some View {
        NavigationStack {
            page
                .confirmationDialog("Remover este destinatário?", isPresented: $confirmRemove, titleVisibility: .visible) {
                    Button("Remover", role: .destructive) {
                        onDelete()
                        dismiss()
                    }
                    Button("Cancelar", role: .cancel) {}
                }
                .sensoryFeedback(.error, trigger: problems.count) { old, new in new > old }
                .task(id: recipient.name) {
                    await suggestions.typed(recipient.name, suggest: suggest)
                }
                .onChange(of: contactText) { _, _ in
                    suggestions.settle(recipient.name)
                }
                .onChange(of: recipient.channel) { _, channel in
                    // O código por e-mail só vale com o envio por e-mail.
                    if channel != .email && recipient.authMethod == .email {
                        recipient.authMethod = .link
                    }
                }
        }
        .tint(Theme.accent)
        .presentationCornerRadius(Theme.Radius.xl)
        .presentationBackground(Theme.card)
    }

    private var contactText: String { recipient.email + "\n" + recipient.phone }

    private var title: String {
        guard isNew else { return "Destinatário" }
        return whatsappOnly ? "Quem vai aceitar" : "Novo destinatário"
    }

    /// A folha rolável, com o título e os botões da barra.
    private var page: some View {
        ScrollView {
            fields
                .padding(.horizontal, 24)
                .padding(.top, 8)
                .padding(.bottom, 32)
        }
        .scrollDismissesKeyboard(.interactively)
        .background(Theme.card)
        .navigationTitle(title)
        .navigationBarTitleDisplayMode(.inline)
        .toolbarBackground(Theme.card, for: .navigationBar)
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
                Button("Salvar") {
                    save()
                }
                .fontWeight(.semibold)
                .accessibilityIdentifier("save-recipient")
            }
        }
    }

    private var fields: some View {
        VStack(alignment: .leading, spacing: 24) {
            if isNew {
                fill
            }
            notices
            nameField
            if whatsappOnly {
                whatsappFields
            } else {
                standardFields
            }
            if !isNew {
                removeButton
            }
        }
    }

    /// O que falta acertar e o que a IA leu do documento.
    @ViewBuilder
    private var notices: some View {
        if !problems.isEmpty {
            Callout(problems.joined(separator: "\n"), title: "Falta acertar")
        }
        if let note = recipient.ai {
            AiNoteCard(note: note)
        }
    }

    private var nameField: some View {
        VStack(spacing: 8) {
            OutlinedField("Nome completo", text: $recipient.name, supporting: check("name"), content: .name, capitalization: .words, identifier: "recipient-name")
            if !suggested.isEmpty {
                suggestionList
            }
        }
    }

    private var removeButton: some View {
        Button {
            confirmRemove = true
        } label: {
            ButtonLabel("Remover destinatário", symbol: "trash")
        }
        .pill(.dangerText)
        .padding(.leading, -12)
        .accessibilityIdentifier("remove-recipient")
    }

    /// No Aceite via WhatsApp, só quem tem celular.
    private var suggested: [Contact] {
        whatsappOnly ? suggestions.items.filter { $0.phone != nil } : suggestions.items
    }

    /// Os contatos com o nome digitado: o nome e, embaixo, o e-mail e o celular, que distinguem homônimos.
    private var suggestionList: some View {
        VStack(spacing: 0) {
            ForEach(suggested) { contact in
                if contact.id != suggested.first?.id {
                    RowDivider(leading: 60)
                }
                Button {
                    recipient.fill(with: contact, capabilities: capabilities)
                    suggestions.settle(contact.name)
                } label: {
                    HStack(spacing: 12) {
                        Avatar(contact.name, colorIndex: Avatar.colorIndex(for: contact.name), size: 32)
                        VStack(alignment: .leading, spacing: 2) {
                            Text(contact.name)
                                .font(.subheadline.weight(.medium))
                                .foregroundStyle(Theme.onSurface)
                            if !contact.subtitle.isEmpty {
                                Text(contact.subtitle)
                                    .font(.caption)
                                    .foregroundStyle(Theme.onSurfaceVariant)
                                    .lineLimit(2)
                            }
                        }
                        .multilineTextAlignment(.leading)
                        .frame(maxWidth: .infinity, alignment: .leading)
                    }
                    .padding(.horizontal, 16)
                    .padding(.vertical, 8)
                    .frame(minHeight: 48)
                    .contentShape(Rectangle())
                }
                .buttonStyle(RowButtonStyle())
                .accessibilityElement(children: .combine)
                .accessibilityIdentifier("suggestion-\(contact.id)")
            }
        }
        .overlay(
            RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous)
                .strokeBorder(Theme.outlineVariant, lineWidth: 1)
        )
    }

    /// No Aceite via WhatsApp: o celular e o papel.
    @ViewBuilder
    private var whatsappFields: some View {
        OutlinedField("Celular com DDD", text: typedPhone, supporting: check("phone") ?? "O documento chega no WhatsApp deste número.", keyboard: .phonePad, content: .telephoneNumber, identifier: "recipient-phone")
        if !roles.isEmpty {
            section("Assina como") {
                SignRolesField(recipient: $recipient, roles: roles, attempted: attempted)
            }
        }
    }

    /// O envio padrão: a forma de envio, o e-mail e o celular, o papel, a forma de autenticação e o CPF.
    @ViewBuilder
    private var standardFields: some View {
        channelSection
        VStack(spacing: 16) {
            OutlinedField(recipient.channel == .email ? "E-mail" : "E-mail (opcional)", text: $recipient.email, supporting: check("email"), keyboard: .emailAddress, content: .emailAddress, capitalization: .never, identifier: "recipient-email")
            OutlinedField(recipient.channel == .email ? "Celular com DDD (opcional)" : "Celular com DDD", text: typedPhone, supporting: check("phone"), keyboard: .phonePad, content: .telephoneNumber, identifier: "recipient-phone")
        }
        section("Papel") {
            VStack(spacing: 0) {
                ForEach(RecipientKind.allCases) { kind in
                    ChoiceRow(kind.label, selected: recipient.kind == kind, identifier: "kind-\(kind.rawValue)") {
                        recipient.kind = kind
                    }
                }
            }
            .padding(.horizontal, -16)
        }
        if recipient.kind.signs {
            if !roles.isEmpty {
                section("Assina como") {
                    SignRolesField(recipient: $recipient, roles: roles, attempted: attempted)
                }
            }
            section("Forma de autenticação") {
                VStack(spacing: 0) {
                    ForEach(methods) { method in
                        let reason = unavailableReason(method)
                        ChoiceRow(method.label, detail: reason ?? method.detail, symbol: method.symbol, selected: recipient.authMethod == method, identifier: "auth-\(method.rawValue)") {
                            recipient.authMethod = method
                        }
                        .disabled(reason != nil)
                        .opacity(reason == nil ? 1 : 0.38)
                    }
                }
                .padding(.horizontal, -16)
            }
            .sensoryFeedback(.selection, trigger: recipient.authMethod)
            SwitchRow("Pedir CPF ou CNPJ antes de assinar", detail: "O número digitado vai para a trilha de assinaturas.", symbol: "person.text.rectangle", isOn: $recipient.requireTaxId, identifier: "require-tax-id")
                .padding(.horizontal, -16)
        }
    }

    /// O celular, com a máscara enquanto a pessoa digita.
    private var typedPhone: Binding<String> {
        Binding(get: { recipient.phone }, set: { recipient.phone = PhoneNumber.typing($0, previous: recipient.phone) })
    }

    /// O campo que a IA leu com dúvida, até a pessoa mudá-lo.
    private func check(_ field: String) -> String? {
        recipient.needsCheck(field) ? "Confira este campo." : nil
    }

    /// Título de grupo dentro da folha (14/20 500) e o conteúdo.
    private func section<Content: View>(_ title: String, @ViewBuilder content: () -> Content) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            Text(title)
                .font(.subheadline.weight(.medium))
                .foregroundStyle(Theme.onSurface)
                .accessibilityAddTraits(.isHeader)
            content()
        }
    }

    /// Forma de envio em botões segmentados (só as disponíveis para a conta).
    @ViewBuilder
    private var channelSection: some View {
        section("Forma de envio") {
            if channels.count > 1 {
                SegmentedButtons(options: channels, selection: $recipient.channel, label: \.label) { channel in
                    "channel-\(channel.rawValue)"
                }
            } else {
                Label(recipient.channel.label, symbol: recipient.channel.symbol)
                    .font(.body)
                    .foregroundStyle(Theme.onSurface)
            }
            Text(channelFooter)
                .font(.caption)
                .foregroundStyle(Theme.onSurfaceVariant)
                .fixedSize(horizontal: false, vertical: true)
        }
    }

    private func save() {
        attempted = true
        if whatsappOnly {
            recipient.channel = .whatsapp
            recipient.kind = .signer
        }
        if problems.isEmpty {
            onSave(recipient)
            dismiss()
        }
    }

    private var channelFooter: String {
        let missing = Channel.allCases.filter { !channels.contains($0) }
        let base = recipient.channel == .email ? "O convite vai para o e-mail." : "O convite vai pelo \(recipient.channel.label) para o celular informado."
        return missing.isEmpty ? base : base + " " + missing.map(\.label).joined(separator: " e ") + ": indisponível para esta conta."
    }

    /// Preencher pela agenda (o seletor do sistema, sem pedir acesso aos contatos) ou por um dos últimos destinatários.
    private var fill: some View {
        section(recent.isEmpty ? "Preencher" : "Preencher com um contato ou recente") {
            VStack(alignment: .leading, spacing: 8) {
                Button {
                    ContactPicker.present { picked in
                        guard let picked else { return }
                        recipient.name = picked.name
                        suggestions.settle(picked.name)
                        if let email = picked.email {
                            recipient.email = email
                        }
                        if let phone = picked.phone, let normalized = PhoneNumber.normalize(phone) {
                            recipient.phone = PhoneNumber.editable(normalized)
                        }
                        // Contato só com e-mail: o convite vai pelo e-mail.
                        if recipient.channel.needsPhone && recipient.phone.isEmpty && picked.email != nil {
                            recipient.channel = .email
                        }
                    }
                } label: {
                    ButtonLabel("Escolher dos contatos", symbol: "person.crop.circle.badge.plus")
                }
                .pill(.outlined)
                .accessibilityIdentifier("pick-contact")
                if !recent.isEmpty {
                    ScrollView(.horizontal, showsIndicators: false) {
                        HStack(spacing: 8) {
                            ForEach(recent.prefix(6)) { item in
                                Button {
                                    recipient.fill(with: item)
                                    suggestions.settle(recipient.name)
                                } label: {
                                    HStack(spacing: 8) {
                                        Avatar(item.name, colorIndex: Avatar.colorIndex(for: item.name), size: 24)
                                        Text(item.name)
                                            .font(.subheadline.weight(.medium))
                                            .lineLimit(1)
                                        if recipient.name == item.name {
                                            Image(systemName: "checkmark")
                                                .font(.system(size: 12, weight: .semibold))
                                        }
                                    }
                                    .foregroundStyle(recipient.name == item.name ? Theme.onPrimaryContainer : Theme.onSurface)
                                    .padding(.leading, 4)
                                    .padding(.trailing, 12)
                                    .frame(minHeight: 32)
                                    .background(Capsule().fill(recipient.name == item.name ? Theme.primaryContainer : Color.clear))
                                    .overlay(Capsule().strokeBorder(recipient.name == item.name ? Color.clear : Theme.outlineControl, lineWidth: 1))
                                    .contentShape(Capsule())
                                }
                                .buttonStyle(.plain)
                                .accessibilityLabel("\(item.name), \(item.subtitle)")
                            }
                        }
                        .padding(.vertical, 2)
                    }
                }
            }
        }
    }

    private var methods: [AuthMethod] {
        capabilities?.visibleMethods(channel: recipient.channel, selected: recipient.authMethod)
            ?? AuthMethod.allCases.filter { $0 != .email || recipient.channel == .email }
    }

    private func unavailableReason(_ method: AuthMethod) -> String? {
        if let capabilities, !capabilities.isAvailable(method: method) {
            return capabilities.option(method: method)?.reason ?? "Indisponível para esta conta."
        }
        if method == .email && recipient.channel != .email {
            return "Só com o envio por e-mail."
        }
        return nil
    }
}

/// Seletor de contatos do sistema, apresentado pelo UIKit (dentro de uma folha do SwiftUI ele não abre direito).
/// Não pede acesso aos contatos: a pessoa escolhe e só o contato escolhido chega ao app.
@MainActor
enum ContactPicker {
    private static var coordinator: Coordinator?

    struct Picked {
        let name: String
        let email: String?
        let phone: String?
    }

    static func present(onPick: @escaping (Picked?) -> Void) {
        guard let presenter = topViewController() else { return }
        let picker = CNContactPickerViewController()
        let coordinator = Coordinator { picked in
            onPick(picked)
            ContactPicker.coordinator = nil
        }
        self.coordinator = coordinator
        picker.delegate = coordinator
        picker.displayedPropertyKeys = [CNContactEmailAddressesKey, CNContactPhoneNumbersKey]
        presenter.present(picker, animated: true)
    }

    private static func topViewController() -> UIViewController? {
        let scenes = UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }
        let window = scenes.flatMap(\.windows).first { $0.isKeyWindow } ?? scenes.first?.windows.first
        var top = window?.rootViewController
        while let presented = top?.presentedViewController {
            top = presented
        }
        return top
    }

    final class Coordinator: NSObject, CNContactPickerDelegate {
        let onPick: (Picked?) -> Void

        init(onPick: @escaping (Picked?) -> Void) {
            self.onPick = onPick
        }

        func contactPicker(_ picker: CNContactPickerViewController, didSelect contact: CNContact) {
            let name = CNContactFormatter.string(from: contact, style: .fullName) ?? [contact.givenName, contact.familyName].filter { !$0.isEmpty }.joined(separator: " ")
            let mobile = contact.phoneNumbers.first { $0.label == CNLabelPhoneNumberMobile || $0.label == CNLabelPhoneNumberiPhone } ?? contact.phoneNumbers.first
            // O seletor chama o delegate na thread principal.
            onPick(Picked(name: name, email: contact.emailAddresses.first.map { String($0.value) }, phone: mobile?.value.stringValue))
        }

        func contactPickerDidCancel(_ picker: CNContactPickerViewController) {
            onPick(nil)
        }
    }
}

import ContactsUI
import ODSignCore
import SwiftUI
import UIKit

/// Um destinatário do envio, no formulário do sistema: preencher pela agenda ou pelos recentes, nome e contato, papel,
/// forma de envio e, para quem assina, a forma de autenticação e o pedido de CPF ou CNPJ. As formas indisponíveis para a
/// conta não aparecem.
struct RecipientEditorView: View {
    @Environment(\.dismiss) private var dismiss
    @State private var recipient: DraftRecipient
    @State private var attempted = false
    @State private var confirmRemove = false
    let isNew: Bool
    let capabilities: Capabilities?
    let recent: [RecentRecipient]
    let onSave: (DraftRecipient) -> Void
    let onDelete: () -> Void

    init(recipient: DraftRecipient, isNew: Bool, capabilities: Capabilities?, recent: [RecentRecipient], onSave: @escaping (DraftRecipient) -> Void, onDelete: @escaping () -> Void) {
        _recipient = State(initialValue: recipient)
        self.isNew = isNew
        self.capabilities = capabilities
        self.recent = recent
        self.onSave = onSave
        self.onDelete = onDelete
    }

    private var problems: [String] { attempted ? recipient.problems(capabilities: capabilities) : [] }

    private var channels: [Channel] {
        Channel.allCases.filter { capabilities?.isAvailable(channel: $0) ?? ($0 == .email) }
    }

    var body: some View {
        NavigationStack {
            Form {
                if isNew {
                    fillSection
                }
                Section {
                    TextField("Nome completo", text: $recipient.name)
                        .textContentType(.name)
                        .textInputAutocapitalization(.words)
                        .submitLabel(.next)
                        .accessibilityIdentifier("recipient-name")
                    TextField(recipient.channel == .email ? "E-mail" : "E-mail (opcional)", text: $recipient.email)
                        .keyboardType(.emailAddress)
                        .textContentType(.emailAddress)
                        .textInputAutocapitalization(.never)
                        .autocorrectionDisabled()
                        .accessibilityIdentifier("recipient-email")
                    TextField(recipient.channel == .email ? "Celular com DDD (opcional)" : "Celular com DDD", text: Binding(get: { recipient.phone }, set: { recipient.phone = PhoneNumber.typing($0) }))
                        .keyboardType(.phonePad)
                        .textContentType(.telephoneNumber)
                        .accessibilityIdentifier("recipient-phone")
                } header: {
                    SectionHeader("Destinatário")
                }
                Section {
                    Picker("Papel", selection: $recipient.kind) {
                        ForEach(RecipientKind.allCases) { kind in
                            Text(kind.label).tag(kind)
                        }
                    }
                    .pickerStyle(.inline)
                    .labelsHidden()
                } header: {
                    SectionHeader("Papel")
                }
                Section {
                    if channels.count > 1 {
                        Picker("Forma de envio", selection: $recipient.channel) {
                            ForEach(channels) { channel in
                                Text(channel.label).tag(channel)
                            }
                        }
                        .pickerStyle(.segmented)
                        .listRowBackground(Color.clear)
                        .listRowInsets(EdgeInsets())
                    } else {
                        Label(recipient.channel.label, symbol: recipient.channel.symbol)
                    }
                } header: {
                    SectionHeader("Forma de envio")
                } footer: {
                    Text(channelFooter)
                }
                if recipient.kind.signs {
                    authSection
                    Section {
                        Toggle(isOn: $recipient.requireTaxId) {
                            Label("Pedir CPF ou CNPJ antes de assinar", symbol: "person.text.rectangle")
                        }
                        .accessibilityIdentifier("require-tax-id")
                    } footer: {
                        Text("O número digitado vai para a trilha de assinaturas.")
                    }
                }
                if !problems.isEmpty {
                    Section {
                        ForEach(problems, id: \.self) { problem in
                            Label {
                                Text(problem)
                                    .font(.subheadline)
                            } icon: {
                                Image(systemName: "exclamationmark.circle")
                                    .foregroundStyle(Theme.danger)
                            }
                        }
                    } header: {
                        SectionHeader("Falta acertar")
                    }
                }
                if !isNew {
                    Section {
                        Button(role: .destructive) {
                            confirmRemove = true
                        } label: {
                            Label("Remover destinatário", systemImage: "trash")
                                .foregroundStyle(Theme.danger)
                        }
                        .accessibilityIdentifier("remove-recipient")
                    }
                }
            }
            .scrollDismissesKeyboard(.interactively)
            .navigationTitle(isNew ? "Novo destinatário" : "Destinatário")
            .navigationBarTitleDisplayMode(.inline)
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
                    .toolbarProminent()
                    .accessibilityIdentifier("save-recipient")
                }
            }
            .confirmationDialog("Remover este destinatário?", isPresented: $confirmRemove, titleVisibility: .visible) {
                Button("Remover", role: .destructive) {
                    onDelete()
                    dismiss()
                }
                Button("Cancelar", role: .cancel) {}
            }
            .sensoryFeedback(.error, trigger: problems.count) { old, new in new > old }
            .onChange(of: recipient.channel) { _, channel in
                // O código por e-mail só vale com o envio por e-mail.
                if channel != .email && recipient.authMethod == .email {
                    recipient.authMethod = .link
                }
            }
        }
    }

    private func save() {
        attempted = true
        if recipient.problems(capabilities: capabilities).isEmpty {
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
    private var fillSection: some View {
        Section {
            Button {
                ContactPicker.present { picked in
                    guard let picked else { return }
                    recipient.name = picked.name
                    if let email = picked.email {
                        recipient.email = email
                    }
                    if let phone = picked.phone, let normalized = PhoneNumber.normalize(phone) {
                        recipient.phone = normalized.hasPrefix("55") ? PhoneNumber.typing(String(normalized.dropFirst(2))) : "+" + normalized
                    }
                    // Contato só com e-mail: o convite vai pelo e-mail.
                    if recipient.channel.needsPhone && recipient.phone.isEmpty && picked.email != nil {
                        recipient.channel = .email
                    }
                }
            } label: {
                Label("Escolher dos contatos", systemImage: "person.crop.circle.badge.plus")
            }
            .accessibilityIdentifier("pick-contact")
            ForEach(recent.prefix(5)) { item in
                Button {
                    let filled = DraftRecipient(recent: item)
                    recipient = DraftRecipient(id: recipient.id, name: filled.name, email: filled.email, phone: filled.phone, kind: recipient.kind, channel: filled.channel, authMethod: filled.authMethod, requireTaxId: recipient.requireTaxId)
                } label: {
                    HStack(spacing: 12) {
                        AvatarView(name: item.name, colorIndex: item.name.count, size: 34)
                        VStack(alignment: .leading, spacing: 1) {
                            Text(item.name)
                                .foregroundStyle(Color.primary)
                                .lineLimit(1)
                            Text(item.subtitle)
                                .font(.footnote)
                                .foregroundStyle(Color.secondary)
                                .lineLimit(1)
                        }
                        .alignmentGuide(.listRowSeparatorLeading) { $0[.leading] }
                        Spacer(minLength: 0)
                        if recipient.name == item.name {
                            Image(systemName: "checkmark")
                                .fontWeight(.semibold)
                                .foregroundStyle(Theme.accent)
                        }
                    }
                    .contentShape(Rectangle())
                }
            }
        } header: {
            SectionHeader(recent.isEmpty ? "Preencher" : "Preencher com um contato ou recente")
        }
    }

    /// Forma de autenticação como lista de opção única: o símbolo, o nome e a explicação, com o visto na
    /// escolhida. As indisponíveis não aparecem; a já escolhida que deixou de valer fica, com o motivo.
    private var authSection: some View {
        Section {
            ForEach(methods) { method in
                let reason = unavailableReason(method)
                let selected = recipient.authMethod == method
                Button {
                    recipient.authMethod = method
                } label: {
                    HStack(spacing: 12) {
                        IconTile(method.symbol, color: reason == nil ? Theme.accent : Color(.systemGray3))
                        VStack(alignment: .leading, spacing: 2) {
                            Text(method.label)
                                .foregroundStyle(reason == nil ? Color.primary : Color.secondary)
                            Text(reason ?? method.detail)
                                .font(.footnote)
                                .foregroundStyle(Color.secondary)
                                .multilineTextAlignment(.leading)
                                .fixedSize(horizontal: false, vertical: true)
                        }
                        Spacer(minLength: 0)
                        if selected {
                            Image(systemName: "checkmark")
                                .fontWeight(.semibold)
                                .foregroundStyle(Theme.accent)
                        }
                    }
                    .contentShape(Rectangle())
                }
                .disabled(reason != nil)
                .accessibilityAddTraits(selected ? .isSelected : [])
            }
        } header: {
            SectionHeader("Forma de autenticação")
        }
        .sensoryFeedback(.selection, trigger: recipient.authMethod)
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

/// Seletor de contatos do sistema, apresentado pelo UIKit (dentro de uma sheet do SwiftUI ele não abre direito).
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

import ContactsUI
import ODSignCore
import SwiftUI
import UIKit

/// Um destinatário do envio: nome e contato (da agenda ou dos recentes), papel, forma de envio e, para quem assina,
/// a forma de autenticação e o pedido de CPF ou CNPJ. As opções indisponíveis para a conta aparecem desligadas.
struct RecipientEditorView: View {
    @Environment(\.dismiss) private var dismiss
    @State private var recipient: DraftRecipient
    @State private var attempted = false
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
                        .font(Theme.body(16))
                        .accessibilityIdentifier("recipient-name")
                    TextField(recipient.channel == .email ? "E-mail" : "E-mail (opcional)", text: $recipient.email)
                        .keyboardType(.emailAddress)
                        .textContentType(.emailAddress)
                        .textInputAutocapitalization(.never)
                        .autocorrectionDisabled()
                        .font(Theme.body(16))
                        .accessibilityIdentifier("recipient-email")
                    TextField(recipient.channel == .email ? "Celular com DDD (opcional)" : "Celular com DDD", text: Binding(get: { recipient.phone }, set: { recipient.phone = PhoneNumber.typing($0) }))
                        .keyboardType(.phonePad)
                        .textContentType(.telephoneNumber)
                        .font(Theme.body(16))
                } header: {
                    Text("Destinatário")
                }
                Section {
                    Picker("Papel", selection: $recipient.kind) {
                        ForEach(RecipientKind.allCases) { kind in
                            Text(kind.label).tag(kind)
                        }
                    }
                    .font(Theme.body(16))
                }
                Section {
                    Picker("Forma de envio", selection: $recipient.channel) {
                        ForEach(channels) { channel in
                            Text(channel.label).tag(channel)
                        }
                    }
                    .pickerStyle(.segmented)
                } header: {
                    Text("Forma de envio")
                } footer: {
                    Text(channelFooter)
                }
                if recipient.kind.signs {
                    authSection
                    Section {
                        Toggle("Pedir CPF ou CNPJ antes de assinar", isOn: $recipient.requireTaxId)
                            .font(Theme.body(16))
                    } footer: {
                        Text("O número digitado vai para a trilha de assinaturas.")
                    }
                }
                if !problems.isEmpty {
                    Section {
                        ForEach(problems, id: \.self) { problem in
                            Text(problem)
                                .font(Theme.body(14))
                                .foregroundStyle(Theme.danger600)
                        }
                    }
                }
                if !isNew {
                    Section {
                        Button("Remover destinatário", role: .destructive) {
                            onDelete()
                            dismiss()
                        }
                    }
                }
            }
            .navigationTitle(isNew ? "Novo destinatário" : "Destinatário")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button("Cancelar") { dismiss() }
                }
                ToolbarItem(placement: .confirmationAction) {
                    Button("Salvar") {
                        attempted = true
                        if recipient.problems(capabilities: capabilities).isEmpty {
                            onSave(recipient)
                            dismiss()
                        }
                    }
                    .font(Theme.strong(16))
                    .accessibilityIdentifier("save-recipient")
                }
            }
            .onChange(of: recipient.channel) { _, channel in
                // O código por e-mail só vale com o envio por e-mail.
                if channel != .email && recipient.authMethod == .email {
                    recipient.authMethod = .link
                }
            }
        }
    }

    private var channelFooter: String {
        let missing = Channel.allCases.filter { !channels.contains($0) }
        let base = recipient.channel == .email ? "O convite vai para o e-mail." : "O convite vai pelo \(recipient.channel.label) para o celular informado."
        return missing.isEmpty ? base : base + " " + missing.map(\.label).joined(separator: " e ") + ": indisponível para esta conta."
    }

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
                }
            } label: {
                Label {
                    Text("Escolher dos contatos")
                        .font(Theme.strong(16))
                } icon: {
                    Icon("contact_mail", size: 20)
                }
                .foregroundStyle(Theme.accent)
            }
            ForEach(recent.prefix(5)) { item in
                Button {
                    let filled = DraftRecipient(recent: item)
                    recipient = DraftRecipient(id: recipient.id, name: filled.name, email: filled.email, phone: filled.phone, kind: recipient.kind, channel: filled.channel, authMethod: filled.authMethod, requireTaxId: recipient.requireTaxId)
                } label: {
                    VStack(alignment: .leading, spacing: 2) {
                        Text(item.name)
                            .font(Theme.label(15))
                            .foregroundStyle(Theme.ink900)
                        Text(item.subtitle)
                            .font(Theme.body(13))
                            .foregroundStyle(Theme.ink700)
                    }
                }
            }
        } header: {
            Text(recent.isEmpty ? "Preencher" : "Preencher com um contato ou recente")
        }
    }

    private var authSection: some View {
        Section {
            ForEach(AuthMethod.allCases) { method in
                let reason = unavailableReason(method)
                Button {
                    recipient.authMethod = method
                } label: {
                    HStack(alignment: .top, spacing: 12) {
                        Icon(method.symbol, size: 20)
                            .foregroundStyle(reason == nil ? Theme.accent : Theme.ink300)
                            .padding(.top, 2)
                        VStack(alignment: .leading, spacing: 2) {
                            Text(method.label)
                                .font(Theme.label(15))
                                .foregroundStyle(reason == nil ? Theme.ink900 : Theme.ink500)
                            Text(reason ?? method.detail)
                                .font(Theme.body(13))
                                .foregroundStyle(Theme.ink700)
                                .multilineTextAlignment(.leading)
                        }
                        Spacer(minLength: 0)
                        if recipient.authMethod == method {
                            Icon("check_circle-fill", size: 20)
                                .foregroundStyle(Theme.accent)
                        }
                    }
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .disabled(reason != nil)
                .accessibilityAddTraits(recipient.authMethod == method ? .isSelected : [])
            }
        } header: {
            Text("Forma de autenticação")
        }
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
            let picked = Picked(name: name, email: contact.emailAddresses.first.map { String($0.value) }, phone: mobile?.value.stringValue)
            DispatchQueue.main.async { self.onPick(picked) }
        }

        func contactPickerDidCancel(_ picker: CNContactPickerViewController) {
            DispatchQueue.main.async { self.onPick(nil) }
        }
    }
}

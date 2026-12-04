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
            ScrollView {
                VStack(alignment: .leading, spacing: 24) {
                    if isNew {
                        fillSection
                    }
                    VStack(alignment: .leading, spacing: 16) {
                        SectionHeader("Destinatário")
                        OutlinedTextField("Nome completo", text: $recipient.name, content: .name, capitalization: .words, identifier: "recipient-name")
                        OutlinedTextField(recipient.channel == .email ? "E-mail" : "E-mail (opcional)", text: $recipient.email, keyboard: .emailAddress, content: .emailAddress, capitalization: .never, identifier: "recipient-email")
                        OutlinedTextField(recipient.channel == .email ? "Celular com DDD (opcional)" : "Celular com DDD", text: Binding(get: { recipient.phone }, set: { recipient.phone = PhoneNumber.typing($0) }), keyboard: .phonePad, content: .telephoneNumber, identifier: "recipient-phone")
                    }
                    VStack(alignment: .leading, spacing: 8) {
                        SectionHeader("Papel")
                        VStack(spacing: 0) {
                            ForEach(RecipientKind.allCases) { kind in
                                Button {
                                    recipient.kind = kind
                                } label: {
                                    HStack(spacing: 4) {
                                        RadioMark(selected: recipient.kind == kind)
                                        Text(kind.label)
                                            .textStyle(.bodyLarge)
                                            .foregroundStyle(Theme.onSurface)
                                        Spacer(minLength: 0)
                                    }
                                    .padding(.horizontal, 6)
                                    .frame(minHeight: 56)
                                    .contentShape(Rectangle())
                                }
                                .buttonStyle(.listRow)
                                .accessibilityAddTraits(recipient.kind == kind ? .isSelected : [])
                            }
                        }
                        .m3Card(padding: 0)
                        .clipShape(RoundedRectangle(cornerRadius: Theme.Shape.medium))
                    }
                    VStack(alignment: .leading, spacing: 8) {
                        SectionHeader("Forma de envio")
                        SegmentedButtons(options: channels, selection: $recipient.channel) { $0.label }
                        Text(channelFooter)
                            .textStyle(.bodySmall)
                            .foregroundStyle(Theme.onSurfaceVariant)
                            .padding(.horizontal, 16)
                    }
                    if recipient.kind.signs {
                        authSection
                        VStack(alignment: .leading, spacing: 8) {
                            Toggle(isOn: $recipient.requireTaxId) {
                                Text("Pedir CPF ou CNPJ antes de assinar")
                                    .textStyle(.bodyLarge)
                                    .foregroundStyle(Theme.onSurface)
                            }
                            .toggleStyle(.m3)
                            .padding(.horizontal, 16)
                            .frame(minHeight: 56)
                            .m3Card(padding: 0)
                            Text("O número digitado vai para a trilha de assinaturas.")
                                .textStyle(.bodySmall)
                                .foregroundStyle(Theme.onSurfaceVariant)
                                .padding(.horizontal, 16)
                        }
                    }
                    if !problems.isEmpty {
                        VStack(alignment: .leading, spacing: 8) {
                            ForEach(problems, id: \.self) { problem in
                                HStack(alignment: .top, spacing: 12) {
                                    Icon("CircleAlert", size: 20)
                                        .foregroundStyle(Theme.error)
                                    Text(problem)
                                        .textStyle(.bodyMedium)
                                        .foregroundStyle(Theme.onSurface)
                                        .frame(maxWidth: .infinity, alignment: .leading)
                                }
                            }
                        }
                        .padding(16)
                        .background(RoundedRectangle(cornerRadius: Theme.Shape.small).fill(Theme.errorContainer))
                    }
                    if !isNew {
                        Button {
                            onDelete()
                            dismiss()
                        } label: {
                            ButtonLabel("Remover destinatário", icon: "Trash2")
                        }
                        .buttonStyle(.m3(.outlined, fullWidth: true, destructive: true))
                    }
                }
                .padding(Theme.margin)
            }
            .scrollDismissesKeyboard(.interactively)
            .background(Theme.surface)
            .environment(\.fieldContainer, Theme.surface)
            .navigationTitle(isNew ? "Novo destinatário" : "Destinatário")
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    IconButton("X", label: "Cancelar", target: 40) { dismiss() }
                }
                ToolbarItem(placement: .confirmationAction) {
                    Button {
                        attempted = true
                        if recipient.problems(capabilities: capabilities).isEmpty {
                            onSave(recipient)
                            dismiss()
                        }
                    } label: {
                        Text("Salvar")
                            .textStyle(.labelLarge)
                            .foregroundStyle(Theme.primary)
                    }
                    .accessibilityLabel("Salvar")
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
        .font(.m3(.bodyLarge))
    }

    private var channelFooter: String {
        let missing = Channel.allCases.filter { !channels.contains($0) }
        let base = recipient.channel == .email ? "O convite vai para o e-mail." : "O convite vai pelo \(recipient.channel.label) para o celular informado."
        return missing.isEmpty ? base : base + " " + missing.map(\.label).joined(separator: " e ") + ": indisponível para esta conta."
    }

    private var fillSection: some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader(recent.isEmpty ? "Preencher" : "Preencher com um contato ou recente")
            VStack(spacing: 0) {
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
                    ListItem("Escolher dos contatos", icon: "Contact", iconTint: Theme.primary, headlineColor: Theme.primary)
                }
                .buttonStyle(.listRow)
                ForEach(recent.prefix(5)) { item in
                    ListDivider(inset: 56)
                    Button {
                        let filled = DraftRecipient(recent: item)
                        recipient = DraftRecipient(id: recipient.id, name: filled.name, email: filled.email, phone: filled.phone, kind: recipient.kind, channel: filled.channel, authMethod: filled.authMethod, requireTaxId: recipient.requireTaxId)
                    } label: {
                        ListItem(item.name, supporting: item.subtitle, headlineColor: Theme.onSurface, leading: {
                            AvatarView(name: item.name, colorIndex: item.name.count, size: 40)
                        }, trailing: { EmptyView() })
                    }
                    .buttonStyle(.listRow)
                }
            }
            .m3Card(padding: 0)
            .clipShape(RoundedRectangle(cornerRadius: Theme.Shape.medium))
        }
    }

    /// Forma de autenticação como lista de opção única do M3: a opção, o ícone, o nome e a explicação (ou por que está
    /// indisponível).
    private var authSection: some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeader("Forma de autenticação")
            VStack(spacing: 0) {
                ForEach(AuthMethod.allCases) { method in
                    let reason = unavailableReason(method)
                    let selected = recipient.authMethod == method
                    Button {
                        recipient.authMethod = method
                    } label: {
                        HStack(alignment: .top, spacing: 4) {
                            RadioMark(selected: selected, enabled: reason == nil)
                                .padding(.top, -2)
                            VStack(alignment: .leading, spacing: 2) {
                                HStack(spacing: 8) {
                                    Icon(method.icon, size: 20)
                                        .foregroundStyle(reason == nil ? Theme.onSurfaceVariant : Theme.disabledContent)
                                    Text(method.label)
                                        .textStyle(.bodyLarge)
                                        .foregroundStyle(reason == nil ? Theme.onSurface : Theme.disabledContent)
                                }
                                Text(reason ?? method.detail)
                                    .textStyle(.bodyMedium)
                                    .foregroundStyle(Theme.onSurfaceVariant)
                                    .multilineTextAlignment(.leading)
                            }
                            .padding(.top, 8)
                            Spacer(minLength: 0)
                        }
                        .padding(.horizontal, 6)
                        .padding(.trailing, 10)
                        .padding(.bottom, 12)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.listRow)
                    .disabled(reason != nil)
                    .accessibilityAddTraits(selected ? .isSelected : [])
                    if method != AuthMethod.allCases.last {
                        ListDivider(inset: 50)
                    }
                }
            }
            .m3Card(padding: 0)
            .clipShape(RoundedRectangle(cornerRadius: Theme.Shape.medium))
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
            // O seletor chama o delegate na thread principal.
            onPick(Picked(name: name, email: contact.emailAddresses.first.map { String($0.value) }, phone: mobile?.value.stringValue))
        }

        func contactPickerDidCancel(_ picker: CNContactPickerViewController) {
            onPick(nil)
        }
    }
}

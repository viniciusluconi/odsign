import Foundation

/// As sugestões da IA na lista de destinatários, com as regras de Preparar no site (`applyAi`): quem já está na lista ganha só o
/// motivo, você mesmo vira o Incluir-me, os demais entram com a forma de envio do preenchimento manual, e nada do que a pessoa digitou
/// é apagado nem trocado.
public enum AiFill {
    /// O envelope vai até 50 pessoas (o limite do servidor).
    public static let maxRecipients = 50
    public static let failed = "Não consegui ler os destinatários deste documento. Preencha abaixo."
    public static let nobody = "A IA não encontrou quem assina neste documento. Preencha abaixo."

    /// Etapas mostradas enquanto a IA lê, por tempo; a última espera o resultado, para nunca parecer pronto antes da hora.
    public static let steps = ["Abrindo o documento", "Entendendo o tipo de documento", "Encontrando quem assina", "Preenchendo nome, CPF e contato", "Escolhendo a forma de envio"]
    public static let stepSeconds = 2.5
    public static let pollSeconds = 1.5
    /// Quanto a tela espera a IA antes de cair no manual (o servidor desiste em 60 s).
    public static let timeoutSeconds = 75.0

    public static func step(after elapsed: Double) -> Int {
        min(steps.count - 1, max(0, Int(elapsed / stepSeconds)))
    }

    /// A lista com esta sugestão; nil quando a pessoa não cabe no envelope.
    public static func adding(_ s: AiSuggestion, to people: [DraftRecipient], me: MeUser?, capabilities: Capabilities?, whatsapp: Bool = false) -> [DraftRecipient]? {
        var reason = s.reason
        if let represents = s.represents, !reason.contains(represents) {
            reason += " · Representa \(represents)"
        }
        var note = AiNote(reason: reason, excerpt: s.excerpt, page: s.page, taxId: s.taxIdFormatted, check: s.check)
        var list = people
        let existing = people.firstIndex { samePerson($0.name, s.name) && !conflicts($0, s) }
            ?? people.firstIndex { isBlank($0.name) && (sameEmail($0, s) || samePhone($0, s)) }
        if let existing {
            list[existing].ai = note
            return list
        }
        guard people.count < maxRecipients else { return nil }

        var person: DraftRecipient
        if let me, !whatsapp, s.email?.lowercased() == me.email.lowercased() || (s.email == nil && s.phone == nil && samePerson(me.name, s.name)) {
            person = DraftRecipient(name: me.name, email: me.email, channel: .email)
            // Você mesmo entra com os seus dados: não há campo da IA a conferir, só o papel.
            note.check = note.check.filter { $0 == "roles" }
        } else {
            person = DraftRecipient(name: s.name ?? "", email: whatsapp ? "" : s.email ?? "", phone: PhoneNumber.editable(s.phone), channel: channel(for: s, capabilities: capabilities, whatsapp: whatsapp))
        }
        person.signAs = Array(s.roles.prefix(DraftRecipient.maxRoles))
        person.signAsLabel = s.roleLabel ?? ""
        note.name = person.name
        note.email = person.email
        note.phone = person.phone
        note.signAs = person.signAs
        person.ai = note
        list.append(person)
        return list
    }

    /// Citado que a IA deixou de fora: Adicionar traz a pessoa para a lista, só com o nome; nil quando não cabe.
    public static func adding(_ mention: AiMention, to people: [DraftRecipient], capabilities: Capabilities?, whatsapp: Bool = false) -> [DraftRecipient]? {
        guard people.count < maxRecipients else { return nil }
        return people + [DraftRecipient(name: mention.name, channel: whatsapp ? .whatsapp : capabilities?.defaultChannel ?? .email)]
    }

    public static func omittedTitle(_ count: Int) -> String {
        count == 1 ? "Falta 1 pessoa que assina este documento" : "Faltam \(count) pessoas que assinam este documento"
    }

    /// Com celular, a forma padrão pelo celular (WhatsApp, quando disponível; senão, SMS); só com e-mail, ou com a forma padrão por
    /// e-mail, o e-mail.
    private static func channel(for s: AiSuggestion, capabilities: Capabilities?, whatsapp: Bool) -> Channel {
        if whatsapp { return .whatsapp }
        let byEmail = s.email != nil && capabilities?.defaultChannel ?? .email == .email
        if s.phone == nil || byEmail { return .email }
        return [Channel.whatsapp, .sms].first { capabilities?.isAvailable(channel: $0) ?? false } ?? .email
    }

    private static func isBlank(_ text: String) -> Bool {
        text.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty
    }

    private static func samePerson(_ a: String?, _ b: String?) -> Bool {
        guard let a, let b, !isBlank(a), !isBlank(b) else { return false }
        return ContactSuggestions.simple(a) == ContactSuggestions.simple(b)
    }

    /// O mesmo nome com outro e-mail ou celular é outra pessoa.
    private static func conflicts(_ r: DraftRecipient, _ s: AiSuggestion) -> Bool {
        (s.email != nil && !isBlank(r.email) && !sameEmail(r, s)) || (s.phone != nil && !isBlank(r.phone) && !samePhone(r, s))
    }

    private static func sameEmail(_ r: DraftRecipient, _ s: AiSuggestion) -> Bool {
        s.email != nil && r.email.trimmingCharacters(in: .whitespaces).lowercased() == s.email?.lowercased()
    }

    private static func samePhone(_ r: DraftRecipient, _ s: AiSuggestion) -> Bool {
        s.phone != nil && r.normalizedPhone == PhoneNumber.normalize(PhoneNumber.editable(s.phone))
    }
}

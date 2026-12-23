import Foundation

/// Arquivo escolhido para o envelope (PDF, imagem ou Word, como no site).
public struct UploadFile: Hashable, Identifiable, Sendable {
    public let id: UUID
    public var filename: String
    public var mimeType: String
    public var data: Data
    public var pages: Int?

    public init(id: UUID = UUID(), filename: String, mimeType: String, data: Data, pages: Int? = nil) {
        self.id = id
        self.filename = PlainText.composed(filename)
        self.mimeType = mimeType
        self.data = data
        self.pages = pages
    }

    public var fileExtension: String { (filename as NSString).pathExtension.lowercased() }

    /// Nome sem a extensão, para sugerir o assunto do envelope.
    public var baseName: String { (filename as NSString).deletingPathExtension }

    public static func mimeType(forExtension ext: String) -> String {
        switch ext.lowercased() {
        case "pdf": return "application/pdf"
        case "jpg", "jpeg": return "image/jpeg"
        case "png": return "image/png"
        case "doc": return "application/msword"
        case "docx": return "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
        default: return "application/octet-stream"
        }
    }
}

/// Destinatário do novo envelope.
public struct DraftRecipient: Hashable, Identifiable, Sendable {
    public let id: UUID
    public var name: String
    public var email: String
    public var phone: String
    public var kind: RecipientKind
    public var channel: Channel
    public var authMethod: AuthMethod
    public var requireTaxId: Bool

    public init(id: UUID = UUID(), name: String = "", email: String = "", phone: String = "", kind: RecipientKind = .signer, channel: Channel = .email, authMethod: AuthMethod = .link, requireTaxId: Bool = true) {
        self.id = id
        self.name = name
        self.email = email
        self.phone = phone
        self.kind = kind
        self.channel = channel
        self.authMethod = authMethod
        self.requireTaxId = requireTaxId
    }

    public init(recent: RecentRecipient) {
        let channel = Channel(rawValue: recent.channel ?? "email") ?? .email
        self.init(name: recent.name, email: recent.email ?? "", phone: PhoneNumber.editable(recent.phone), channel: channel, authMethod: AuthMethod(rawValue: recent.authMethod ?? "link") ?? .link)
    }

    /// O contato escolhido nas sugestões troca a pessoa toda. Com celular, o convite vai pelo WhatsApp ou SMS já escolhido ou
    /// pelo disponível; sem celular, ou com o código por e-mail, pelo e-mail. O contato só com o nome não muda a forma de envio.
    public mutating func fill(with contact: Contact, capabilities: Capabilities?) {
        name = contact.name
        email = contact.email ?? ""
        phone = PhoneNumber.editable(contact.phone)
        guard !email.isEmpty || !phone.isEmpty else { return }
        let keepsEmail = !email.isEmpty && (authMethod == .email || (channel == .email && capabilities?.defaultChannel ?? .email == .email))
        let byPhone = channel != .email ? channel : [Channel.whatsapp, .sms].first { capabilities?.isAvailable(channel: $0) ?? false }
        channel = phone.isEmpty || keepsEmail ? .email : byPhone ?? .email
        if channel != .email && authMethod == .email {
            authMethod = .link
        }
    }

    public var normalizedPhone: String? { PhoneNumber.normalize(phone) }

    /// No Aceite via WhatsApp, só o nome e o celular (a pessoa confirma com o CPF na conversa).
    public func whatsappProblems() -> [String] {
        var problems: [String] = []
        let blank = name.trimmingCharacters(in: .whitespaces).isEmpty
        if blank {
            problems.append("Informe o nome de quem vai aceitar.")
        }
        if normalizedPhone == nil {
            problems.append("Informe o celular com DDD de \(blank ? "quem vai aceitar" : name).")
        }
        return problems
    }

    /// Problemas deste destinatário, com as mesmas regras do servidor (o servidor confere de novo).
    public func problems(capabilities: Capabilities?) -> [String] {
        var problems: [String] = []
        let who = name.trimmingCharacters(in: .whitespaces).isEmpty ? "o destinatário" : name
        if name.trimmingCharacters(in: .whitespaces).isEmpty {
            problems.append("Informe o nome do destinatário.")
        }
        if channel == .email || !email.trimmingCharacters(in: .whitespaces).isEmpty {
            if !EmailAddress.isValid(email) {
                problems.append(channel == .email ? "Informe um e-mail válido para \(who)." : "Confira o e-mail de \(who).")
            }
        }
        if normalizedPhone == nil {
            if channel.needsPhone || (kind.signs && (authMethod == .sms || authMethod == .whatsapp)) {
                problems.append("Informe um celular válido com DDD para \(who).")
            } else if !phone.trimmingCharacters(in: .whitespaces).isEmpty {
                problems.append("Confira o celular de \(who), com o DDD.")
            }
        }
        if let capabilities, !capabilities.isAvailable(channel: channel) {
            problems.append(capabilities.option(channel: channel)?.reason ?? "O envio por \(channel.label) não está disponível.")
        }
        if kind.signs {
            if let problem = authMethod.problem(channel: channel, hasPhone: normalizedPhone != nil) {
                problems.append(problem)
            }
            if let capabilities, !capabilities.isAvailable(method: authMethod) {
                problems.append("\(authMethod.label): \(capabilities.option(method: authMethod)?.reason ?? "indisponível.")")
            }
        }
        return problems
    }
}

/// Como o envelope é assinado: o envio padrão (o convite com o link) ou o Aceite via WhatsApp (16/12/2026, o item do
/// menu: um documento só, cada pessoa pelo WhatsApp, com a assinatura pelo WhatsApp e, se pedido, a foto do documento).
public enum SendMode: String, Hashable, Sendable {
    case standard
    case whatsapp
}

/// Novo envelope montado no app: documentos, destinatários e mensagem (sem campos, como a tela Preparar do site).
public struct EnvelopeDraft: Hashable, Sendable {
    public var subject: String
    public var message: String
    public var signingOrder: Bool
    public var files: [UploadFile]
    public var recipients: [DraftRecipient]
    public var mode: SendMode
    /// No Aceite via WhatsApp: "CPF e foto do documento" (o documento pessoal junto da assinatura pelo WhatsApp); senão,
    /// "Só o CPF".
    public var requiresDocumentPhoto: Bool

    /// Forma de autenticação do Aceite via WhatsApp (fora do `AuthMethod`, que lista as formas do envio padrão).
    public static let whatsappSignMethod = "whatsapp_sign"

    public init(subject: String = "", message: String = "", signingOrder: Bool = false, files: [UploadFile] = [], recipients: [DraftRecipient] = [], mode: SendMode = .standard, requiresDocumentPhoto: Bool = false) {
        self.subject = subject
        self.message = message
        self.signingOrder = signingOrder
        self.files = files
        self.recipients = recipients
        self.mode = mode
        self.requiresDocumentPhoto = requiresDocumentPhoto
    }

    public var isWhatsApp: Bool { mode == .whatsapp }

    /// As formas de autenticação de cada pessoa no Aceite via WhatsApp.
    public var whatsappAuthMethods: [String] {
        requiresDocumentPhoto ? [Self.whatsappSignMethod, AuthMethod.document.rawValue] : [Self.whatsappSignMethod]
    }

    /// Problemas do envelope inteiro (vazio = pronto para enviar).
    public func problems(capabilities: Capabilities?) -> [String] {
        if isWhatsApp {
            return whatsappProblems(capabilities: capabilities)
        }
        var problems: [String] = []
        if files.isEmpty {
            problems.append("Adicione pelo menos um documento.")
        }
        if let capabilities {
            if files.count > capabilities.maxFiles {
                problems.append("Envie até \(capabilities.maxFiles) documentos por envelope.")
            }
            for file in files where file.data.count > capabilities.maxFileBytes {
                problems.append("\(file.filename) passa de \(capabilities.maxFileMb) MB.")
            }
            if files.reduce(0, { $0 + $1.data.count }) > capabilities.maxTotalBytes {
                problems.append("Os documentos somam mais de \(capabilities.totalMb) MB. Envie arquivos menores ou em envelopes separados.")
            }
            for file in files where !capabilities.fileTypes.contains(file.fileExtension) {
                problems.append("\(file.filename): formato não aceito (\(capabilities.fileTypes.map { $0.uppercased() }.joined(separator: ", "))).")
            }
        }
        if subject.trimmingCharacters(in: .whitespaces).isEmpty {
            problems.append("Dê um assunto ao envelope.")
        } else if PlainText.count(subject) > PlainText.subject {
            problems.append("O assunto pode ter até 100 caracteres.")
        }
        if recipients.isEmpty {
            problems.append("Adicione pelo menos um destinatário.")
        } else if !recipients.contains(where: { $0.kind.signs }) {
            problems.append("Adicione pelo menos uma pessoa que assina.")
        }
        for recipient in recipients {
            problems.append(contentsOf: recipient.problems(capabilities: capabilities))
        }
        return problems
    }

    /// Aceite via WhatsApp: um documento só, o assunto e, de cada pessoa, o nome e o celular.
    func whatsappProblems(capabilities: Capabilities?) -> [String] {
        var problems: [String] = []
        if files.isEmpty {
            problems.append("Adicione o documento.")
        } else if files.count > 1 {
            problems.append("O aceite via WhatsApp vale para um documento por vez. Deixe um arquivo só.")
        }
        if let capabilities {
            for file in files where file.data.count > capabilities.maxFileBytes {
                problems.append("\(file.filename) passa de \(capabilities.maxFileMb) MB.")
            }
            for file in files where !capabilities.fileTypes.contains(file.fileExtension) {
                problems.append("\(file.filename): formato não aceito (\(capabilities.fileTypes.map { $0.uppercased() }.joined(separator: ", "))).")
            }
        }
        if subject.trimmingCharacters(in: .whitespaces).isEmpty {
            problems.append("Dê um assunto ao envelope.")
        } else if PlainText.count(subject) > PlainText.subject {
            problems.append("O assunto pode ter até 100 caracteres.")
        }
        if recipients.isEmpty {
            problems.append("Adicione quem vai aceitar.")
        }
        for recipient in recipients {
            problems.append(contentsOf: recipient.whatsappProblems())
        }
        return problems
    }

    /// Formulário do POST /api/app/envelopes (o envio sai junto: send=1). No Aceite via WhatsApp, `mode=whatsapp` e cada
    /// pessoa assina pelo WhatsApp (`auth_methods[]`), sem e-mail.
    public func multipartForm(boundary: String = "ODSign-\(UUID().uuidString)") -> MultipartForm {
        var form = MultipartForm(boundary: boundary)
        if isWhatsApp {
            return whatsappForm(form)
        }
        form.add("subject", subject.trimmingCharacters(in: .whitespacesAndNewlines))
        let text = message.trimmingCharacters(in: .whitespacesAndNewlines)
        if !text.isEmpty {
            form.add("message", text)
        }
        form.add("signing_order", signingOrder ? "1" : "0")
        form.add("send", "1")
        for (index, recipient) in recipients.enumerated() {
            let prefix = "recipients[\(index)]"
            form.add("\(prefix)[name]", recipient.name.trimmingCharacters(in: .whitespacesAndNewlines))
            form.add("\(prefix)[type]", recipient.kind.rawValue)
            form.add("\(prefix)[channel]", recipient.channel.rawValue)
            form.add("\(prefix)[routing_order]", String(signingOrder ? index + 1 : 1))
            let email = recipient.email.trimmingCharacters(in: .whitespacesAndNewlines)
            if !email.isEmpty {
                form.add("\(prefix)[email]", email)
            }
            if let phone = PhoneNumber.sendable(recipient.phone) {
                form.add("\(prefix)[phone]", phone)
            }
            if recipient.kind.signs {
                form.add("\(prefix)[auth_method]", recipient.authMethod.rawValue)
                form.add("\(prefix)[require_tax_id]", recipient.requireTaxId ? "1" : "0")
            }
        }
        for (index, file) in files.enumerated() {
            form.add("files[\(index)]", file: file.data, filename: file.filename, mimeType: file.mimeType)
        }
        return form
    }

    func whatsappForm(_ start: MultipartForm) -> MultipartForm {
        var form = start
        form.add("mode", SendMode.whatsapp.rawValue)
        form.add("subject", subject.trimmingCharacters(in: .whitespacesAndNewlines))
        let text = message.trimmingCharacters(in: .whitespacesAndNewlines)
        if !text.isEmpty {
            form.add("message", text)
        }
        form.add("signing_order", "0")
        form.add("send", "1")
        for (index, recipient) in recipients.enumerated() {
            let prefix = "recipients[\(index)]"
            form.add("\(prefix)[name]", recipient.name.trimmingCharacters(in: .whitespacesAndNewlines))
            form.add("\(prefix)[type]", RecipientKind.signer.rawValue)
            form.add("\(prefix)[channel]", Channel.whatsapp.rawValue)
            form.add("\(prefix)[routing_order]", "1")
            if let phone = PhoneNumber.sendable(recipient.phone) {
                form.add("\(prefix)[phone]", phone)
            }
            for method in whatsappAuthMethods {
                form.add("\(prefix)[auth_methods][]", method)
            }
            // O CPF é sempre pedido na assinatura pelo WhatsApp (como no site).
            form.add("\(prefix)[require_tax_id]", "1")
        }
        if let file = files.first {
            form.add("files[0]", file: file.data, filename: file.filename, mimeType: file.mimeType)
        }
        return form
    }
}

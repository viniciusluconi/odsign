import Foundation

/// Tom de cor de uma situação ou aviso (as cores de feedback do app: success, danger, warning, info; accent é o ultramar).
public enum Tone: String, Sendable {
    case accent
    case success
    case danger
    case warning
    case info
    case neutral
}

/// Situação do envelope, com os nomes da tela do site (pílula: Concluído em Selo, Rascunho/Anulado em cinza, em curso em névoa).
public enum EnvelopeStatus: String, CaseIterable, Sendable {
    case created
    case sent
    case delivered
    case correct
    case completed
    case declined
    case voided
    case expired
    case unknown

    public var label: String {
        switch self {
        case .created: return "Rascunho"
        case .sent, .delivered: return "Em curso"
        case .correct: return "A corrigir"
        case .completed: return "Concluído"
        case .declined: return "Recusado"
        case .voided: return "Anulado"
        case .expired: return "Expirado"
        case .unknown: return "—"
        }
    }

    public var tone: Tone {
        switch self {
        case .completed: return .success
        case .sent, .delivered, .correct: return .accent
        case .declined: return .danger
        case .expired: return .warning
        case .created, .voided, .unknown: return .neutral
        }
    }

    /// Material Symbol da situação.
    public var symbol: String {
        switch self {
        case .completed: return "check_circle-fill"
        case .sent, .delivered, .correct: return "hourglass_top"
        case .declined: return "cancel-fill"
        case .voided: return "block-fill"
        case .expired: return "schedule-fill"
        case .created: return "drafts"
        case .unknown: return "description"
        }
    }

    public var isInProgress: Bool { [.sent, .delivered, .correct].contains(self) }
}

/// Situação de cada destinatário.
public enum RecipientStatus: String, CaseIterable, Sendable {
    case created
    case sent
    case delivered
    case signed
    case completed
    case declined

    public var label: String {
        switch self {
        case .created: return "Aguardando"
        case .sent: return "Enviado"
        case .delivered: return "Visualizou"
        case .signed: return "Assinou"
        case .completed: return "Concluído"
        case .declined: return "Recusou"
        }
    }

    public var tone: Tone {
        switch self {
        case .signed, .completed: return .success
        case .declined: return .danger
        case .delivered: return .accent
        case .created, .sent: return .neutral
        }
    }

    public var symbol: String {
        switch self {
        case .signed, .completed: return "check_circle-fill"
        case .declined: return "cancel-fill"
        case .delivered: return "visibility"
        case .sent: return "send"
        case .created: return "schedule"
        }
    }

    public var isDone: Bool { self == .signed || self == .completed }
}

/// Papel do destinatário no envio pelo app (o site tem também a assinatura presencial, que fica fora do app).
public enum RecipientKind: String, CaseIterable, Identifiable, Codable, Sendable {
    case signer
    case viewer
    case cc

    public var id: String { rawValue }

    public var label: String {
        switch self {
        case .signer: return "Assina"
        case .viewer: return "Só visualiza"
        case .cc: return "Recebe uma cópia"
        }
    }

    public var signs: Bool { self == .signer }
}

/// Forma de envio do convite.
public enum Channel: String, CaseIterable, Identifiable, Codable, Sendable {
    case email
    case whatsapp
    case sms

    public var id: String { rawValue }

    public var label: String {
        switch self {
        case .email: return "E-mail"
        case .whatsapp: return "WhatsApp"
        case .sms: return "SMS"
        }
    }

    /// Ícone: Material Symbol ou o glifo do WhatsApp (marca de terceiro).
    public var symbol: String {
        switch self {
        case .email: return "mail"
        case .whatsapp: return "brand-whatsapp"
        case .sms: return "sms"
        }
    }

    public var needsPhone: Bool { self != .email }
}

/// Forma de autenticação do signatário (`recipients.auth_method`), como na tela Preparar do site.
public enum AuthMethod: String, CaseIterable, Identifiable, Codable, Sendable {
    case link
    case signature
    case email
    case sms
    case whatsapp
    case document
    case selfie

    public var id: String { rawValue }

    public var label: String {
        switch self {
        case .link: return "Link pessoal"
        case .signature: return "Assinatura manuscrita"
        case .email: return "Código por e-mail"
        case .sms: return "Código por SMS"
        case .whatsapp: return "Código pelo WhatsApp"
        case .document: return "Documento pessoal"
        case .selfie: return "Selfie com documento"
        }
    }

    public var detail: String {
        switch self {
        case .link: return "Abre o link pessoal e confirma a assinatura."
        case .signature: return "Desenha a assinatura na tela."
        case .email: return "Digita um código de 6 dígitos enviado por e-mail."
        case .sms: return "Digita um código de 6 dígitos enviado por SMS."
        case .whatsapp: return "Digita um código de 6 dígitos enviado pelo WhatsApp."
        case .document: return "Fotografa a frente e o verso do documento."
        case .selfie: return "Tira uma selfie segurando o documento."
        }
    }

    public var symbol: String {
        switch self {
        case .link: return "link"
        case .signature: return "draw"
        case .email: return "mail"
        case .sms: return "sms"
        case .whatsapp: return "brand-whatsapp"
        case .document: return "id_card"
        case .selfie: return "familiar_face_and_zone"
        }
    }

    /// Por que a forma não serve para este destinatário (regras do site), ou nil.
    public func problem(channel: Channel, hasPhone: Bool) -> String? {
        switch self {
        case .email where channel != .email:
            return "O código por e-mail só funciona com o envio por e-mail."
        case .sms where !hasPhone, .whatsapp where !hasPhone:
            return "Informe o celular para enviar o código."
        default:
            return nil
        }
    }
}

/// Filtros da tela Envelopes (`?filter=` da API do app).
public enum EnvelopeFilter: String, CaseIterable, Identifiable, Sendable {
    case all
    case action
    case waiting
    case completed
    case drafts
    case ended

    public var id: String { rawValue }

    public var label: String {
        switch self {
        case .all: return "Todos"
        case .action: return "Para você"
        case .waiting: return "Em curso"
        case .completed: return "Concluídos"
        case .drafts: return "Rascunhos"
        case .ended: return "Encerrados"
        }
    }

    public var emptyMessage: String {
        switch self {
        case .all: return "Nenhum envelope por aqui ainda."
        case .action: return "Nada aguardando a sua assinatura."
        case .waiting: return "Nenhum envelope em curso."
        case .completed: return "Nenhum envelope concluído."
        case .drafts: return "Nenhum rascunho."
        case .ended: return "Nenhum envelope recusado, anulado ou expirado."
        }
    }
}

/// Arquivos da conclusão (`GET /api/app/envelopes/{id}/files/{kind}`).
public enum EnvelopeFile: String, CaseIterable, Identifiable, Sendable {
    case signed
    case original
    case package

    public var id: String { rawValue }

    public var label: String {
        switch self {
        case .signed: return "Documento assinado"
        case .original: return "Documento original"
        case .package: return "Pacote com as provas (.zip)"
        }
    }

    public var detail: String {
        switch self {
        case .signed: return "O documento com a trilha de assinaturas."
        case .original: return "O documento como foi enviado."
        case .package: return "Trilha completa, documentos e provas de integridade."
        }
    }

    public var symbol: String {
        switch self {
        case .signed: return "verified"
        case .original: return "description"
        case .package: return "archive"
        }
    }
}

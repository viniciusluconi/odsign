import Foundation

/// Em que ponto está a sessão para o que chega de fora do app: um arquivo do Compartilhar, um link ou um aviso tocado.
public enum SessionStage: CaseIterable, Sendable {
    /// Abrindo: a conta ainda está sendo conferida.
    case starting
    case signedOut
    /// Conta ou usuário parado, ou app desatualizado: volta quando a conta for reativada ou o app, atualizado.
    case suspended
    /// Entrou sem rede: as telas abrem, mas a conta ainda não carregou.
    case withoutAccount
    case ready
}

/// Em que ponto está Preparar.
public enum DraftStage: CaseIterable, Sendable {
    /// Fechado, ou já na confirmação do envio.
    case none
    /// Aberto, sem nada escolhido.
    case empty
    case editing
    case sending
}

/// O que fazer com o que chega de fora do app: nada se perde enquanto a conta carrega, a pessoa entra ou um envio termina,
/// e nada apaga o envelope em montagem sem perguntar.
public enum Arrivals {
    /// O destino de um arquivo.
    public enum File: Equatable, Sendable {
        /// Abre Preparar com ele.
        case start
        /// Entra no envelope em montagem.
        case add
        case wait
        case waitForConnection
        case waitForSending
        case signIn
        case refuse

        /// O arquivo fica guardado até a conta carregar, a pessoa entrar ou o envelope em envio sair ou fechar.
        public var waits: Bool { [.wait, .waitForConnection, .waitForSending, .signIn].contains(self) }

        /// O aviso, quando a pessoa precisa saber onde o arquivo está.
        public var message: String? {
            switch self {
            case .start, .wait: return nil
            case .add: return "Documento adicionado ao envelope."
            case .waitForConnection: return "Sem conexão com a internet. O documento abre quando a conta carregar."
            case .waitForSending: return "O documento abre depois deste envio."
            case .signIn: return "Entre na sua conta para enviar o documento."
            case .refuse: return "O seu perfil não envia envelopes. Fale com o administrador da conta."
            }
        }
    }

    public enum Link: Equatable, Sendable {
        case open
        case wait
        /// Pergunta antes de descartar o envelope em montagem.
        case ask
    }

    public static func file(session: SessionStage, draft: DraftStage, canSend: Bool) -> File {
        switch session {
        case .starting, .suspended: return .wait
        case .signedOut: return .signIn
        case .withoutAccount: return .waitForConnection
        case .ready:
            guard canSend else { return .refuse }
            switch draft {
            case .none: return .start
            case .empty, .editing: return .add
            case .sending: return .waitForSending
            }
        }
    }

    /// O que está guardado, em Preparar: sem isso, quem não acha o documento compartilha de novo.
    public static func waitingNotice(_ filenames: [String]) -> String? {
        guard let first = filenames.first else { return nil }
        switch filenames.count {
        case 1: return "“\(first)” abre depois deste envelope."
        case 2: return "“\(first)” e mais 1 documento abrem depois deste envelope."
        default: return "“\(first)” e mais \(filenames.count - 1) documentos abrem depois deste envelope."
        }
    }

    public static func link(session: SessionStage, draft: DraftStage) -> Link {
        switch session {
        case .starting, .signedOut, .suspended: return .wait
        case .withoutAccount, .ready:
            switch draft {
            case .none, .empty: return .open
            case .editing: return .ask
            case .sending: return .wait
            }
        }
    }
}

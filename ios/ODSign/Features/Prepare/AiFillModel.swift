import ODSignCore
import SwiftUI

/// Preencher com IA em Preparar (24/12/2026, docs/integracoes/anthropic.md), como no site: a cada documento adicionado, a pergunta; com o
/// sim, os documentos vão só para a leitura, e as pessoas entram uma a uma para conferir. Falhou, demorou ou a pessoa cancelou, a
/// tela segue no preenchimento manual.
@Observable
@MainActor
final class AiFillModel {
    enum Status {
        case idle, reading, done, failed
    }

    private(set) var status: Status = .idle
    private(set) var error: String?
    private(set) var documentType: String?
    /// Quem assina e não coube no envelope.
    private(set) var omitted = 0
    private(set) var mentioned: [AiMention] = []
    private(set) var step = 0
    /// Entrou um documento e a pergunta ainda não teve resposta; a que chega com a IA lendo espera ela terminar.
    private var asking = false
    /// As pessoas estão entrando na lista, uma a uma: Enviar espera a última.
    private(set) var applying = false
    @ObservationIgnored private var task: Task<Void, Never>?
    /// O relógio da espera, em segundos (os testes o adiantam).
    @ObservationIgnored var now: () -> TimeInterval = { ProcessInfo.processInfo.systemUptime }
    /// O envelope em montagem, que é o dono deste modelo.
    @ObservationIgnored weak var prepare: NewEnvelopeModel?

    func documentAdded() {
        asking = true
    }

    /// A janela está aberta: há o que perguntar, a IA está disponível, todas as fotos escolhidas já entraram e o servidor aceita todos
    /// os arquivos.
    func isAsking(_ app: AppModel) -> Bool {
        guard asking, status != .reading, !applying, let prepare, app.me?.features?.aiRecipients?.available ?? false else { return false }
        return !prepare.readingPhotos && !prepare.sending && prepare.created == nil && prepare.draft.canBeRead(capabilities: app.me?.capabilities)
    }

    /// Preencher manualmente, na pergunta: ela não volta até entrar outro documento.
    func decline() {
        asking = false
    }

    /// Preencher com IA. A leitura para se este envelope sair da tela.
    func accept(_ app: AppModel) {
        guard status != .reading, !applying else { return }
        asking = false
        error = nil
        step = 0
        status = .reading
        task = Task { await read(app) }
    }

    /// Preencher manualmente durante a leitura, ou o envelope saiu: o que chegar depois é descartado.
    func cancel() {
        guard status == .reading else { return }
        status = .idle
        task?.cancel()
    }

    func add(_ mention: AiMention, _ app: AppModel) {
        guard let prepare, let people = AiFill.adding(mention, to: prepare.draft.recipients, capabilities: app.me?.capabilities, whatsapp: prepare.draft.isWhatsApp) else { return }
        withAnimation {
            prepare.draft.recipients = people
            mentioned.removeAll { $0 == mention }
        }
    }

    private func read(_ app: AppModel) async {
        guard let prepare else { return }
        var id: Int?
        do {
            let started = try await app.api.startAiReading(prepare.draft)
            id = started.id
            if let reading = try await wait(for: started, app) {
                if reading.isDone {
                    await apply(reading, app)
                } else {
                    fail(reading.error)
                }
            }
        } catch {
            // Cancelada: a tela já é a do preenchimento manual.
            if !Task.isCancelled {
                refused(error, app)
            }
        }
        // Fora desta tarefa, que pode estar cancelada: nada da leitura fica no servidor, e as leituras que restam no mês decidem se a
        // próxima pergunta aparece.
        Task { [id] in
            if let id {
                try? await app.api.deleteAiReading(id: id)
            }
            await app.refreshAccount()
        }
    }

    private func refused(_ error: Error, _ app: AppModel) {
        if case .validation? = error as? APIError {
            // O arquivo não se lê ou as leituras do mês acabaram: perguntar de novo daria no mesmo.
            fail(app.message(for: error))
        } else {
            // Sem rede ou sem resposta: a pergunta volta, para tentar de novo.
            status = .idle
            asking = true
            app.show(error)
        }
    }

    /// Consulta até a resposta; nil quando o envelope saiu da tela. O tempo máximo conta também o das consultas, que na rede ruim demoram.
    private func wait(for started: AiReading, _ app: AppModel) async throws -> AiReading? {
        var reading = started
        let start = now()
        while reading.isReading {
            try await Task.sleep(nanoseconds: UInt64(AiFill.pollSeconds * 1_000_000_000))
            guard app.newEnvelope?.model === prepare else {
                status = .idle
                return nil
            }
            let elapsed = now() - start
            if elapsed >= AiFill.timeoutSeconds {
                return AiReading(id: started.id, status: "failed")
            }
            step = AiFill.step(after: elapsed)
            do {
                reading = try await app.api.aiReading(id: started.id, timeout: min(30, max(1, AiFill.timeoutSeconds - elapsed)))
            } catch APIError.offline, APIError.noAnswer {
                // Falha de rede passageira: tenta de novo na próxima vez (o tempo máximo ainda vale).
            }
        }
        // O pedido que já saiu vai até o fim, mesmo com a leitura cancelada: a resposta dele não vale mais.
        try Task.checkCancellation()
        return reading
    }

    private func apply(_ reading: AiReading, _ app: AppModel) async {
        guard let prepare else { return }
        applying = true
        defer { applying = false }
        status = .done
        documentType = reading.documentType
        omitted = reading.omitted
        mentioned = reading.mentioned
        error = reading.recipients.isEmpty ? AiFill.nobody : nil
        for suggestion in reading.recipients {
            if let people = AiFill.adding(suggestion, to: prepare.draft.recipients, me: app.me?.user, capabilities: app.me?.capabilities, whatsapp: prepare.draft.isWhatsApp) {
                withAnimation { prepare.draft.recipients = people }
            } else {
                omitted += 1
            }
            // Uma pessoa por vez, para dar para acompanhar.
            try? await Task.sleep(nanoseconds: 150_000_000)
        }
    }

    private func fail(_ message: String?) {
        status = .failed
        error = message ?? AiFill.failed
    }
}

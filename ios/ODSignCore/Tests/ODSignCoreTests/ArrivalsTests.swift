import XCTest
@testable import ODSignCore

/// O que chega de fora do app (arquivo, link, aviso tocado) em cada momento da sessão e de Preparar.
final class ArrivalsTests: XCTestCase {
    func testFileOpensPrepareOrWaits() {
        func file(_ session: SessionStage, _ draft: DraftStage = .none, canSend: Bool = true) -> Arrivals.File {
            Arrivals.file(session: session, draft: draft, canSend: canSend)
        }
        XCTAssertEqual(file(.ready), .start)
        XCTAssertEqual(file(.ready, .editing), .add, "entra no envelope que já está aberto")
        XCTAssertEqual(file(.ready, .empty), .add, "também no Preparar vazio, no modo dele")
        XCTAssertEqual(file(.ready, .sending), .waitForSending)
        XCTAssertEqual(file(.ready, canSend: false), .refuse)
        XCTAssertEqual(file(.starting, canSend: false), .wait, "o app abriu pelo Compartilhar: espera a conta, sem pedir login")
        XCTAssertEqual(file(.suspended, canSend: false), .wait)
        XCTAssertEqual(file(.signedOut, canSend: false), .signIn)
        XCTAssertEqual(file(.withoutAccount, canSend: false), .waitForConnection, "sem a conta carregada, o aviso é o da rede, não o do perfil")
        // Só o recusado se perde; o que espera fica guardado.
        let waiting: [Arrivals.File] = [.wait, .waitForConnection, .waitForSending, .signIn]
        XCTAssertTrue(waiting.allSatisfy(\.waits))
        XCTAssertFalse([Arrivals.File.start, .add, .refuse].contains(where: \.waits))
        XCTAssertNil(Arrivals.File.wait.message)
        XCTAssertEqual(Arrivals.File.signIn.message, "Entre na sua conta para enviar o documento.")
        XCTAssertEqual(Arrivals.File.waitForConnection.message?.contains("administrador"), false)
    }

    func testLinkNeverDiscardsTheEnvelopeWithoutAsking() {
        XCTAssertEqual(Arrivals.link(session: .ready, draft: .none), .open)
        XCTAssertEqual(Arrivals.link(session: .ready, draft: .empty), .open, "nada escolhido, nada a perder")
        XCTAssertEqual(Arrivals.link(session: .ready, draft: .editing), .ask)
        XCTAssertEqual(Arrivals.link(session: .ready, draft: .sending), .wait, "espera o envio terminar")
        XCTAssertEqual(Arrivals.link(session: .withoutAccount, draft: .none), .open, "sem rede, a tela abre com o Tentar de novo")
        for session in [SessionStage.starting, .signedOut, .suspended] {
            for draft in DraftStage.allCases {
                XCTAssertEqual(Arrivals.link(session: session, draft: draft), .wait, "\(session), \(draft)")
            }
        }
    }
}

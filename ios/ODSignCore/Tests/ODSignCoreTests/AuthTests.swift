import Foundation
import XCTest
@testable import ODSignCore

/// Login do app: PKCE igual ao do servidor (AppLogins::challengeFor), endereços e a volta por odsign://.
final class AuthTests: XCTestCase {
    func testSHA256() {
        XCTAssertEqual(SHA256.hex(Array("abc".utf8)), "ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad")
        XCTAssertEqual(SHA256.hex([]), "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855")
        XCTAssertEqual(SHA256.hex(Array(String(repeating: "a", count: 1000).utf8)), "41edece42d63e8d9bf515a9ba6932e1c20cbc9f5a5d134645adb5db1b9737ea3")
    }

    func testChallengeMatchesTheRFCAndTheServer() {
        XCTAssertEqual(PKCE.challenge(for: "dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk"), "E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM")
        XCTAssertEqual(PKCE.challenge(for: "odsign-verificador-de-teste-com-64-caracteres-0123456789-abcdef"), "pJ4qtrKnaRmtkC4jIiyPLJtPHoC7Q35PYWHWxbRNSCM")
    }

    func testRandomVerifierFollowsTheRules() {
        let pkce = PKCE()
        XCTAssertEqual(pkce.verifier.count, 64)
        XCTAssertTrue(pkce.verifier.allSatisfy { PKCE.unreserved.contains($0) })
        XCTAssertEqual(pkce.challenge.count, 43)
        XCTAssertNotEqual(PKCE().verifier, pkce.verifier)
    }

    func testStartURL() throws {
        let pkce = PKCE(verifier: "dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk")
        let url = AppLogin.startURL(base: URL(string: "https://app.odsign.com.br")!, pkce: pkce, deviceName: "iPhone de Carla")
        let components = try XCTUnwrap(URLComponents(url: url, resolvingAgainstBaseURL: false))
        XCTAssertEqual(components.path, "/app/entrar")
        XCTAssertEqual(components.queryItems?.first { $0.name == "challenge" }?.value, "E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM")
        XCTAssertEqual(components.queryItems?.first { $0.name == "method" }?.value, "S256")
        XCTAssertEqual(components.queryItems?.first { $0.name == "aparelho" }?.value, "iPhone de Carla")
    }

    func testCallback() {
        let code = String(repeating: "aB3", count: 16)
        XCTAssertEqual(AppLogin.parse(URL(string: "odsign://entrar?code=\(code)")!), .code(code))
        XCTAssertEqual(AppLogin.parse(URL(string: "odsign://entrar?erro=plano")!), .refused(reason: "plano"))
        XCTAssertEqual(AppLogin.parse(URL(string: "odsign://entrar?code=curto")!), .invalid)
        XCTAssertEqual(AppLogin.parse(URL(string: "https://app.odsign.com.br/entrar?code=\(code)")!), .invalid)
        XCTAssertFalse(AppLogin.refusalMessage("plano").lowercased().contains("contrat"))
    }

    func testDeepLinks() {
        let id = "0b9c6a52-1f0e-4f6d-9a77-3c2b8d1e5a01"
        XCTAssertEqual(DeepLink.from(url: URL(string: "https://app.odsign.com.br/envelopes/\(id)")!), .envelope(id))
        XCTAssertEqual(DeepLink.from(url: URL(string: "https://app.odsign.com.br/envelopes/\(id.uppercased())?x=1")!), .envelope(id))
        XCTAssertNil(DeepLink.from(url: URL(string: "https://app.odsign.com.br/envelopes/\(id)/baixar/signed")!))
        XCTAssertNil(DeepLink.from(url: URL(string: "https://app.odsign.com.br/envelopes/123")!))
        XCTAssertEqual(DeepLink.from(url: URL(string: "https://app.odsign.com.br/notificacoes")!), .notifications)
        XCTAssertEqual(DeepLink.from(push: ["envelope_id": id, "type": "envelope.signed"]), .envelope(id))
        XCTAssertEqual(DeepLink.from(push: ["type": "envelope.signed"]), .notifications)
        XCTAssertEqual(DeepLink.from(push: ["type": "platform.whatsapp_support", "conversation_id": 7, "envelope_id": NSNull()]), .supportConversation(7))
        XCTAssertEqual(DeepLink.from(push: ["type": "platform.whatsapp_support", "conversation_id": "8"]), .supportConversation(8))
        XCTAssertEqual(DeepLink.from(push: ["type": "platform.whatsapp_support"]), .notifications)
    }
}

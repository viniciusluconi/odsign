import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif
import XCTest
@testable import ODSignCore

/// Responde por caminho, em ordem (o último se repete), e guarda as requisições.
final class ScriptedTransport: HTTPTransport, @unchecked Sendable {
    private let lock = NSLock()
    private var _requests: [URLRequest] = []
    private var used: [String: Int] = [:]
    let script: [String: [(Int, String)]]

    init(_ script: [String: [(Int, String)]]) {
        self.script = script
    }

    var requests: [URLRequest] {
        lock.withLock { _requests }
    }

    func to(_ path: String) -> [URLRequest] {
        requests.filter { $0.url?.path == "/api/app/\(path)" }
    }

    func send(_ request: URLRequest) async throws -> (Data, HTTPURLResponse) {
        let path = String((request.url?.path ?? "").dropFirst("/api/app/".count))
        let answer: (Int, String) = lock.withLock {
            _requests.append(request)
            guard let answers = script[path] else { return (404, #"{"message":"sem roteiro"}"#) }
            let index = used[path, default: 0]
            used[path] = index + 1
            return answers[min(index, answers.count - 1)]
        }
        return (Data(answer.1.utf8), HTTPURLResponse(url: request.url!, statusCode: answer.0, httpVersion: nil, headerFields: ["Content-Type": "application/json"])!)
    }
}

/// Sessão do Firebase do aparelho (Fase 3, docs/integracoes/firebase-auth.md), com as respostas reais do servidor
/// (Fixtures do MobileAppFixturesTest): guarda a sessão do login, manda o ID token, renova antes de vencer e quando o
/// servidor pede, liga a sessão de um aparelho já conectado e esquece a sessão quando o servidor a desliga.
final class FirebaseSessionTests: XCTestCase {
    let base = URL(string: "https://app.odsign.com.br")!
    let now = Date(timeIntervalSince1970: 1_000_000)
    let required = (401, #"{"message":"Sua sessão precisa ser renovada.","code":"firebase_session"}"#)
    let summary = (200, #"{"data":{"unseen":0,"unread":2}}"#)

    func fixture(_ name: String) throws -> String {
        let url = try XCTUnwrap(Bundle.module.url(forResource: name, withExtension: "json", subdirectory: "Fixtures"))
        return try String(contentsOf: url, encoding: .utf8)
    }

    func client(_ transport: HTTPTransport, _ store: FirebaseSessionStoring?, token: String? = "ods_token") -> APIClient {
        let now = self.now
        return APIClient(baseURL: base, transport: transport, userAgent: "ODSign-iOS/1.4.0", firebase: store, clock: { now }, token: { token })
    }

    /// Encerrar depois a sessão que já saiu do aparelho: com o token e a sessão do Firebase dela, sem mexer na de agora.
    func testEndedSessionIsClosedWithItsOwnTokens() async {
        let now = FirebaseSession(idToken: "id-de-agora", refreshToken: "rt", expiresAt: self.now.addingTimeInterval(3000))
        let left = EndedSession(token: "ods_que_saiu", firebase: FirebaseSession(idToken: "id-que-saiu", refreshToken: "rt-que-saiu", expiresAt: self.now.addingTimeInterval(3000)))
        let store = MemoryFirebaseSessionStore(now)
        for (status, done) in [(204, true), (401, true), (404, true), (403, false), (429, false), (503, false)] {
            let transport = ScriptedTransport(["sessions/current": [(status, "{}")]])
            let ended = await client(transport, store).end(left)
            XCTAssertEqual(ended, done, "\(status)")
            let request = transport.to("sessions/current").first
            XCTAssertEqual(request?.httpMethod, "DELETE")
            XCTAssertEqual(request?.value(forHTTPHeaderField: "Authorization"), "Bearer ods_que_saiu")
            XCTAssertEqual(request?.value(forHTTPHeaderField: APIClient.firebaseTokenHeader), "id-que-saiu")
        }
        let offline = await client(FailingTransport(error: URLError(.notConnectedToInternet)), store).end(left)
        XCTAssertFalse(offline, "sem rede, tenta de novo depois")
        XCTAssertEqual(store.loadFirebase(), now)
        XCTAssertEqual(client(ScriptedTransport([:]), store).currentSession, EndedSession(token: "ods_token", firebase: now))
        XCTAssertNil(client(ScriptedTransport([:]), store, token: nil).currentSession)
    }

    func testWithoutTheStoreTheAppIsTheOldOne() async throws {
        let transport = ScriptedTransport(["notifications/summary": [summary]])
        _ = try await client(transport, nil).notificationSummary()
        XCTAssertNil(transport.requests.first?.value(forHTTPHeaderField: APIClient.firebaseCapableHeader))
    }

    func testLoginKeepsTheFirebaseSessionAndRequestsCarryTheIdToken() async throws {
        let store = MemoryFirebaseSessionStore()
        let transport = ScriptedTransport(["auth/login": [(200, try fixture("auth-signed-in-firebase"))], "notifications/summary": [summary]])
        let result = try await client(transport, store, token: nil).login(email: "fabio@empresa.test", password: "password", device: DeviceUpdate())
        XCTAssertNotNil(result.session)
        XCTAssertEqual(transport.requests.first?.value(forHTTPHeaderField: APIClient.firebaseCapableHeader), "firebase")
        let session = try XCTUnwrap(store.loadFirebase())
        XCTAssertEqual(session.expiresAt, now.addingTimeInterval(3600))

        _ = try await client(transport, store).notificationSummary()
        XCTAssertEqual(transport.to("notifications/summary").first?.value(forHTTPHeaderField: APIClient.firebaseTokenHeader), session.idToken)
    }

    func testServerAskingForARenewedSessionRefreshesAndRepeats() async throws {
        let store = MemoryFirebaseSessionStore(FirebaseSession(idToken: "id-velho", refreshToken: "rt-velho", expiresAt: now.addingTimeInterval(600)))
        let transport = ScriptedTransport(["notifications/summary": [required, summary], "auth/firebase/refresh": [(200, try fixture("firebase-refreshed"))]])
        let result = try await client(transport, store).notificationSummary()
        XCTAssertEqual(result.unread, 2)
        let refresh = try XCTUnwrap(transport.to("auth/firebase/refresh").first)
        XCTAssertEqual(refresh.value(forHTTPHeaderField: "Authorization"), "Bearer ods_token")
        XCTAssertNil(refresh.value(forHTTPHeaderField: APIClient.firebaseTokenHeader))
        let body = try XCTUnwrap(refresh.httpBody.flatMap { try JSONSerialization.jsonObject(with: $0) as? [String: Any] })
        XCTAssertEqual(body["refresh_token"] as? String, "rt-velho")
        let renewed = try XCTUnwrap(store.loadFirebase())
        XCTAssertNotEqual(renewed.idToken, "id-velho")
        XCTAssertEqual(transport.to("notifications/summary").last?.value(forHTTPHeaderField: APIClient.firebaseTokenHeader), renewed.idToken)
    }

    func testExpiringSessionIsRenewedBeforeTheRequest() async throws {
        let store = MemoryFirebaseSessionStore(FirebaseSession(idToken: "id-velho", refreshToken: "rt-velho", expiresAt: now.addingTimeInterval(30)))
        let transport = ScriptedTransport(["notifications/summary": [summary], "auth/firebase/refresh": [(200, try fixture("firebase-refreshed"))]])
        _ = try await client(transport, store).notificationSummary()
        XCTAssertEqual(transport.requests.first?.url?.path, "/api/app/auth/firebase/refresh")
        XCTAssertNotEqual(transport.to("notifications/summary").first?.value(forHTTPHeaderField: APIClient.firebaseTokenHeader), "id-velho")
    }

    func testLegacyAnswerForgetsTheSessionAndKeepsTheDeviceToken() async throws {
        let store = MemoryFirebaseSessionStore(FirebaseSession(idToken: "id-velho", refreshToken: "rt-velho", expiresAt: now.addingTimeInterval(600)))
        let transport = ScriptedTransport(["notifications/summary": [required, summary], "auth/firebase/refresh": [(200, try fixture("firebase-legacy"))]])
        _ = try await client(transport, store).notificationSummary()
        XCTAssertNil(store.loadFirebase())
        XCTAssertNil(transport.to("notifications/summary").last?.value(forHTTPHeaderField: APIClient.firebaseTokenHeader))
    }

    /// Muitos pedidos, o servidor fora ou uma resposta estranha na renovação passam: a sessão continua guardada, e a renovação
    /// vale na tentativa seguinte.
    func testRefreshThatFailsForAWhileKeepsTheSession() async throws {
        let session = FirebaseSession(idToken: "id-velho", refreshToken: "rt-velho", expiresAt: now.addingTimeInterval(600))
        let expiring = FirebaseSession(idToken: "id-velho", refreshToken: "rt-velho", expiresAt: now.addingTimeInterval(30))
        let failures: [((Int, String), APIError)] = [
            ((429, #"{"message":"Muitas tentativas. Aguarde um minuto."}"#), .rateLimited("Muitas tentativas. Aguarde um minuto.")),
            ((503, #"{"message":"Em manutenção."}"#), .server(503, "O servidor não respondeu como esperado. Tente de novo em instantes.")),
            ((403, #"{"message":"Acesso suspenso.","code":"inactive"}"#), .inactive("Acesso suspenso.")),
            ((200, "<html></html>"), .decoding("auth/firebase/refresh")),
        ]
        for (answer, expected) in failures {
            for stored in [session, expiring] {
                let store = MemoryFirebaseSessionStore(stored)
                let transport = ScriptedTransport(["notifications/summary": [stored == session ? required : summary, summary], "auth/firebase/refresh": [answer, (200, try fixture("firebase-refreshed"))]])
                let api = client(transport, store)
                do {
                    _ = try await api.notificationSummary()
                    XCTFail("\(answer.0): devia mostrar o erro")
                } catch let error as APIError {
                    XCTAssertEqual(error, expected)
                }
                XCTAssertEqual(store.loadFirebase(), stored, "\(answer.0)")
                let later = try await api.notificationSummary()
                XCTAssertEqual(later.unread, 2)
            }
        }
    }

    func testRefusedRefreshEndsTheSession() async throws {
        let store = MemoryFirebaseSessionStore(FirebaseSession(idToken: "id-velho", refreshToken: "rt-velho", expiresAt: now.addingTimeInterval(600)))
        let transport = ScriptedTransport(["notifications/summary": [required], "auth/firebase/refresh": [(401, #"{"message":"Sua sessão terminou. Entre de novo.","code":"firebase_session"}"#)]])
        do {
            _ = try await client(transport, store).notificationSummary()
            XCTFail("devia pedir o login")
        } catch let error as APIError {
            XCTAssertEqual(error, .unauthorized)
        }
        XCTAssertNil(store.loadFirebase())
    }

    func testConnectedDeviceTurnsTheSessionOnAndOffFollowingTheServer() async throws {
        let store = MemoryFirebaseSessionStore()
        let me = try fixture("me-firebase")
        let available = ScriptedTransport(["me": [(200, me.replacingOccurrences(of: "\"active\"", with: "\"available\""))], "auth/firebase/session": [(200, try fixture("firebase-session-active"))]])
        let result = try await client(available, store).me()
        XCTAssertEqual(result.firebaseSession, "available")
        XCTAssertNotNil(store.loadFirebase())

        let off = ScriptedTransport(["me": [(200, me.replacingOccurrences(of: "\"active\"", with: "\"off\""))]])
        _ = try await client(off, store).me()
        XCTAssertNil(store.loadFirebase())
    }

    func testLogoutForgetsTheSession() async throws {
        let store = MemoryFirebaseSessionStore(FirebaseSession(idToken: "id", refreshToken: "rt", expiresAt: now.addingTimeInterval(600)))
        try await client(ScriptedTransport(["sessions/current": [(204, "")]]), store).logout()
        XCTAssertNil(store.loadFirebase())
    }

    func testMeWithTheFirebaseStateDecodes() throws {
        let me = try JSONCoding.decoder().decode(DataEnvelope<Me>.self, from: Data(try fixture("me-firebase").utf8)).data
        XCTAssertEqual(me.firebaseSession, "active")
    }
}

import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif
import XCTest
@testable import ODSignCore

/// Login, cadastro e nova senha nas telas do app (docs/modulos/app-login.md), com as respostas reais do servidor
/// (Fixtures, gravadas por tests/Feature/MobileAppFixturesTest.php).
final class NativeAuthTests: XCTestCase {
    let base = URL(string: "https://app.odsign.com.br")!

    func fixture(_ name: String) throws -> String {
        let url = try XCTUnwrap(Bundle.module.url(forResource: name, withExtension: "json", subdirectory: "Fixtures"))
        return try String(contentsOf: url, encoding: .utf8)
    }

    func client(status: Int = 200, fixture name: String) throws -> (APIClient, RecordingTransport) {
        let transport = RecordingTransport(status: status, body: try fixture(name))
        return (APIClient(baseURL: base, transport: transport, token: { nil }), transport)
    }

    func testOptionsDecode() async throws {
        let (api, transport) = try client(fixture: "auth-options")
        let options = try await api.authOptions()
        XCTAssertTrue(options.signup)
        XCTAssertTrue(options.passwordReset)
        XCTAssertEqual(options.passwordMin, 6)
        XCTAssertNil(options.phone)
        XCTAssertFalse(options.acceptsPhone)
        XCTAssertEqual(transport.requests.first?.url?.absoluteString, "https://app.odsign.com.br/api/app/auth/options?platform=ios")
    }

    func testLoginSendsTheDeviceAndDecodesTheSession() async throws {
        let (api, transport) = try client(fixture: "auth-signed-in")
        let result = try await api.login(email: "carla@empresa.test", password: "segredo", device: DeviceUpdate(name: "iPhone"))
        // O token da fixture muda a cada geração (MobileAppFixturesTest): basta o formato do token do aparelho.
        XCTAssertTrue(result.session?.token.hasPrefix("ods_") ?? false)
        XCTAssertEqual(result.session?.data.user.email, "carla@empresa.test")
        let body = try XCTUnwrap(transport.requests.first?.httpBody)
        let json = try XCTUnwrap(JSONSerialization.jsonObject(with: body) as? [String: Any])
        XCTAssertEqual(json["email"] as? String, "carla@empresa.test")
        XCTAssertEqual((json["device"] as? [String: Any])?["name"] as? String, "iPhone")
    }

    // MARK: - Número de telefone

    func testOptionsSayWhenTheFieldTakesAPhone() async throws {
        let (api, _) = try client(fixture: "auth-options-phone")
        let options = try await api.authOptions()
        XCTAssertEqual(options.phone?.channels, [.whatsapp, .sms])
        XCTAssertTrue(options.acceptsPhone)
        // Um canal que esta versão não conhece fica de fora.
        let other = RecordingTransport(body: #"{"data": {"signup": false, "password_reset": true, "apple": false, "password_min": 6, "phone": {"channels": ["telegrama"]}}}"#)
        let unknown = try await APIClient(baseURL: base, transport: other, token: { nil }).authOptions()
        XCTAssertFalse(unknown.acceptsPhone)
    }

    func testPhoneCodeIsAskedByWhatsAppOrSms() async throws {
        let (api, transport) = try client(fixture: "auth-phone-code")
        let sent = try await api.requestPhoneCode(phone: "+5511987654321", channel: .sms)
        XCTAssertEqual(sent.phone, "+55 11 •••••-4321")
        XCTAssertEqual(sent.channel, .whatsapp)
        XCTAssertEqual(sent.other, .sms)
        XCTAssertEqual(sent.resendIn, 60)
        XCTAssertEqual(sent.message, "Se o número +55 11 •••••-4321 estiver confirmado numa conta, o código chega pelo WhatsApp em instantes e vale por 10 minutos.")
        XCTAssertEqual(PhoneCodeSent(phone: "x", channel: .sms, channels: [.sms]).other, nil)
        XCTAssertTrue(PhoneCodeSent(phone: "x", channel: .whatsapp, smsReserve: true).message.contains("pelo WhatsApp ou, se ele estiver fora do ar, por SMS"))
        XCTAssertEqual(transport.requests.first?.url?.absoluteString, "https://app.odsign.com.br/api/app/auth/phone/code")
        let body = try XCTUnwrap(transport.requests.first?.httpBody)
        XCTAssertEqual(try JSONSerialization.jsonObject(with: body) as? [String: String], ["phone": "+5511987654321", "channel": "sms"])
    }

    func testPhoneCodeSignsInOrAsksForTheSecondStep() async throws {
        let device = DeviceUpdate(name: "iPhone")
        let (api, transport) = try client(fixture: "auth-signed-in")
        let result = try await api.verifyPhoneCode(phone: "+5511987654321", code: "123456", device: device)
        XCTAssertNotNil(result.session)
        XCTAssertEqual(transport.requests.first?.url?.absoluteString, "https://app.odsign.com.br/api/app/auth/phone/verify")
        let (second, _) = try client(status: 403, fixture: "auth-two-factor")
        if case .twoFactor = try await second.verifyPhoneCode(phone: "+5511987654321", code: "123456", device: device) {} else { XCTFail("duas etapas") }
        let (wrong, _) = try client(status: 422, fixture: "auth-phone-invalid")
        do {
            _ = try await wrong.verifyPhoneCode(phone: "+5511987654321", code: "000000", device: device)
            XCTFail("deveria falhar")
        } catch let error as APIError {
            XCTAssertEqual(error.errors(for: "code"), ["Código incorreto ou expirado. Confira o código ou peça um novo."])
        }
    }

    func testTheFieldTellsAPhoneFromAnEmail() {
        for phone in ["11", "(11) 98765-4321", "+351 912 345 678", "11.98765-4321"] { XCTAssertTrue(LoginIdentifier.isPhone(phone), phone) }
        for email in ["", "a", "11a", "2024@empresa.com", "11_", "+", "()"] { XCTAssertFalse(LoginIdentifier.isPhone(email), email) }
        XCTAssertNil(LoginIdentifier.problem("(11) 98765-4321", phones: true))
        XCTAssertNil(LoginIdentifier.problem(" ana@empresa.com ", phones: true))
        XCTAssertEqual(LoginIdentifier.problem("(11) 9876", phones: true), "Informe um número de telefone válido, com DDD.")
        XCTAssertEqual(LoginIdentifier.problem("ana", phones: true), "Informe um e-mail ou um número de telefone com DDD.")
        XCTAssertEqual(LoginIdentifier.problem("(11) 98765-4321", phones: false), "Informe um e-mail válido.")
    }

    /// Tecla a tecla, a máscara entra no telefone e sai do e-mail que começa com números.
    func testTheMaskNeverChangesAnEmail() {
        func type(_ text: String) -> String { text.reduce("") { LoginIdentifier.typing($0 + String($1), previous: $0) } }
        XCTAssertEqual(type("11987654321"), "(11) 98765-4321")
        XCTAssertEqual(type("1133334444"), "(11) 3333-4444")
        XCTAssertEqual(type("+5511987654321"), "+5511987654321")
        XCTAssertEqual(type("5511987654321"), "5511987654321")
        for email in ["ana@empresa.com", "2024ana@empresa.com", "11987654321@empresa.com", "2024-ana@empresa.com", "20.24@empresa.com", "5511987654321@empresa.com", "123456789012@empresa.com", "11987654-x@empresa.com"] {
            XCTAssertEqual(type(email), email)
        }
        XCTAssertEqual(LoginIdentifier.typing("+55 11 98765-4321", previous: ""), "+5511987654321", "colou")
        XCTAssertEqual(LoginIdentifier.typing("ana@empresa.com", previous: "(11) 98765-4321"), "ana@empresa.com", "trocou")
        XCTAssertEqual(LoginIdentifier.typing("(11) 9865-4321", previous: "(11) 98765-4321"), "(11) 9865-4321", "apagou no meio")
    }

    func testWrongPasswordIsAFieldError() async throws {
        let (api, _) = try client(status: 422, fixture: "auth-invalid")
        do {
            _ = try await api.login(email: "carla@empresa.test", password: "x", device: DeviceUpdate())
            XCTFail("deveria falhar")
        } catch let error as APIError {
            XCTAssertEqual(error.errors(for: "email"), ["E-mail ou senha incorretos."])
            XCTAssertNil(error.code)
        }
    }

    // MARK: - Verificação em duas etapas

    func testTwoFactorChallengeComesBackAsAResult() async throws {
        let (api, _) = try client(status: 403, fixture: "auth-two-factor")
        let result = try await api.login(email: "carla@empresa.test", password: "segredo", device: DeviceUpdate())
        guard case .twoFactor(let challenge) = result else {
            return XCTFail("deveria pedir o código: \(result)")
        }
        XCTAssertEqual(challenge.challenge, "Njnybiksl04kpnqPTjY889lvDz6nZNNdDkm5m94hPDpjTo70")
        XCTAssertEqual(challenge.expiresIn, 600)
        XCTAssertNil(result.session)
    }

    func testEveryEntryCanAskForTheCode() async throws {
        let device = DeviceUpdate()
        let (google, _) = try client(status: 403, fixture: "auth-two-factor")
        if case .twoFactor = try await google.google(idToken: "x", device: device) {} else { XCTFail("Google") }
        let (apple, _) = try client(status: 403, fixture: "auth-two-factor")
        if case .twoFactor = try await apple.apple(identityToken: "x", authorizationCode: nil, firstName: nil, lastName: nil, device: device) {} else { XCTFail("Apple") }
        let (reset, _) = try client(status: 403, fixture: "auth-two-factor")
        if case .twoFactor = try await reset.resetPassword(email: "carla@empresa.test", code: "123456", password: "123456", device: device) {} else { XCTFail("nova senha") }
    }

    func testOtherForbiddenAnswersStayErrors() async throws {
        let transport = RecordingTransport(status: 403, body: #"{"message": "Esta conta está suspensa.", "code": "suspensa"}"#)
        let api = APIClient(baseURL: base, transport: transport, token: { nil })
        do {
            _ = try await api.login(email: "carla@empresa.test", password: "segredo", device: DeviceUpdate())
            XCTFail("deveria falhar")
        } catch let error as APIError {
            XCTAssertEqual(error, .forbidden("Esta conta está suspensa."))
        }
    }

    func testChallengeDefaults() throws {
        let challenge = try JSONCoding.decoder().decode(TwoFactorChallenge.self, from: Data(#"{"challenge": "c"}"#.utf8))
        XCTAssertEqual(challenge, TwoFactorChallenge(challenge: "c", expiresIn: 600))
        XCTAssertEqual(challenge.method, .totp)
        // Forma desconhecida (de um servidor mais novo): o app autenticador.
        let other = try JSONCoding.decoder().decode(TwoFactorChallenge.self, from: Data(#"{"challenge": "c", "method": "outra"}"#.utf8))
        XCTAssertEqual(other.method, .totp)
    }

    func testTheAuthenticatorFixtureHasNoWhatsApp() async throws {
        let (api, _) = try client(status: 403, fixture: "auth-two-factor")
        guard case .twoFactor(let challenge) = try await api.login(email: "carla@empresa.test", password: "segredo", device: DeviceUpdate()) else {
            return XCTFail("deveria pedir o código")
        }
        XCTAssertEqual(challenge.method, .totp)
        XCTAssertNil(challenge.phone)
    }

    func testWhatsAppChallengeCarriesThePhoneAndTheResendWait() async throws {
        let (api, _) = try client(status: 403, fixture: "auth-two-factor-whatsapp")
        guard case .twoFactor(let challenge) = try await api.login(email: "elisa@empresa.test", password: "segredo", device: DeviceUpdate()) else {
            return XCTFail("deveria pedir o código")
        }
        XCTAssertEqual(challenge.method, .whatsapp)
        XCTAssertEqual(challenge.phone, "+55 11 •••••-4321")
        XCTAssertEqual(challenge.resendIn, 60)
        XCTAssertNil(challenge.sendError)
        XCTAssertTrue(challenge.message.contains("WhatsApp"))
    }

    func testResendTwoFactorWhatsAppPostsTheChallenge() async throws {
        let (api, transport) = try client(fixture: "two-factor-whatsapp-sent")
        let sent = try await api.resendTwoFactorWhatsApp(challenge: "c")
        XCTAssertEqual(sent, TwoFactorCodeSent(status: "sent", phone: "+55 11 •••••-4321", resendIn: 60))
        let request = try XCTUnwrap(transport.requests.first)
        XCTAssertEqual(request.url?.absoluteString, "https://app.odsign.com.br/api/app/auth/two-factor/whatsapp")
        let json = try XCTUnwrap(JSONSerialization.jsonObject(with: try XCTUnwrap(request.httpBody)) as? [String: Any])
        XCTAssertEqual(json["challenge"] as? String, "c")
    }

    func testVerifyTwoFactorSendsTheChallengeAndSignsIn() async throws {
        let (api, transport) = try client(fixture: "auth-signed-in")
        let result = try await api.verifyTwoFactor(challenge: "c", code: "123456", device: DeviceUpdate(name: "iPhone"))
        XCTAssertTrue(result.session?.token.hasPrefix("ods_") ?? false)
        let request = try XCTUnwrap(transport.requests.first)
        XCTAssertEqual(request.url?.absoluteString, "https://app.odsign.com.br/api/app/auth/two-factor")
        let json = try XCTUnwrap(JSONSerialization.jsonObject(with: try XCTUnwrap(request.httpBody)) as? [String: Any])
        XCTAssertEqual(json["challenge"] as? String, "c")
        XCTAssertEqual(json["code"] as? String, "123456")
        XCTAssertEqual((json["device"] as? [String: Any])?["name"] as? String, "iPhone")
    }

    func testWrongTwoFactorCodeIsAFieldError() async throws {
        let transport = RecordingTransport(status: 422, body: #"{"message": "Código inválido.", "errors": {"code": ["Código inválido."]}}"#)
        let api = APIClient(baseURL: base, transport: transport, token: { nil })
        do {
            _ = try await api.verifyTwoFactor(challenge: "c", code: "000000", device: DeviceUpdate())
            XCTFail("deveria falhar")
        } catch let error as APIError {
            XCTAssertEqual(error.errors(for: "code"), ["Código inválido."])
        }
    }

    func testMockDemonstratesTheTwoFactorFlow() async throws {
        let api = APIClient(baseURL: base, transport: MockTransport(latency: 0), token: { nil })
        let result = try await api.login(email: "voce@empresa.com.br", password: "duas-etapas", device: DeviceUpdate())
        guard case .twoFactor(let challenge) = result else {
            return XCTFail("deveria pedir o código: \(result)")
        }
        let signedIn = try await api.verifyTwoFactor(challenge: challenge.challenge, code: "123456", device: DeviceUpdate())
        XCTAssertNotNil(signedIn.session)
    }

    func testMockDemonstratesTheWhatsAppFlow() async throws {
        let api = APIClient(baseURL: base, transport: MockTransport(latency: 0), token: { nil })
        guard case .twoFactor(let challenge) = try await api.login(email: "voce@empresa.com.br", password: "duas-etapas-whatsapp", device: DeviceUpdate()) else {
            return XCTFail("deveria pedir o código")
        }
        XCTAssertEqual(challenge.method, .whatsapp)
        let sent = try await api.resendTwoFactorWhatsApp(challenge: challenge.challenge)
        XCTAssertEqual(sent.resendIn, 60)
        let signedIn = try await api.verifyTwoFactor(challenge: challenge.challenge, code: "123456", device: DeviceUpdate())
        XCTAssertNotNil(signedIn.session)
    }

    func testSignupCodesTravelWithTheError() async throws {
        let (api, _) = try client(status: 422, fixture: "signup-exists")
        do {
            _ = try await api.startSignup(email: "carla@empresa.test")
            XCTFail("deveria falhar")
        } catch let error as APIError {
            XCTAssertEqual(error.code, "exists")
            XCTAssertEqual(error.message, "Este e-mail já tem conta no ODSign. Entre com ele.")
        }
        let (expired, _) = try client(status: 422, fixture: "signup-expired")
        do {
            _ = try await expired.verifySignup(signup: "x", code: "123456", device: DeviceUpdate())
            XCTFail("deveria falhar")
        } catch let error as APIError {
            XCTAssertEqual(error.code, "expired")
        }
    }

    func testSignupStepsDecode() async throws {
        let (start, _) = try client(fixture: "signup-start")
        let started = try await start.startSignup(email: "bia@empresa.test")
        XCTAssertEqual(started.email, "bia@empresa.test")
        XCTAssertFalse(started.identity)
        let (details, transport) = try client(fixture: "signup-code")
        let bia = SignupDetails(firstName: "Bia", lastName: "Souza", company: nil, password: "123456")
        guard case .code(let sent) = try await details.signupDetails(signup: started.signup, details: bia, device: DeviceUpdate(name: "iPhone")) else {
            return XCTFail("esperava o código")
        }
        XCTAssertEqual(sent.ttl, 10)
        XCTAssertEqual(sent.masked, "bia@empresa.test")
        let body = try XCTUnwrap(transport.requests.first?.httpBody)
        let json = try XCTUnwrap(JSONSerialization.jsonObject(with: body) as? [String: Any])
        XCTAssertEqual(json["first_name"] as? String, "Bia")
        XCTAssertNil(json["phone"], "o cadastro não tem celular")
        XCTAssertEqual((json["device"] as? [String: Any])?["name"] as? String, "iPhone")
        // Pelo Google ou pela Apple, a conta já nasce com os dados.
        let (identity, _) = try client(fixture: "auth-signed-in")
        guard case .signedIn(let session) = try await identity.signupDetails(signup: "x", details: SignupDetails(firstName: "Bia", lastName: "Souza", company: nil, password: nil), device: DeviceUpdate()) else {
            return XCTFail("esperava entrar")
        }
        XCTAssertTrue(session.token.hasPrefix("ods_"))
        let (code, _) = try client(fixture: "password-code")
        let reset = try await code.requestPasswordCode(email: "carla@empresa.test")
        XCTAssertEqual(reset.resendIn, 60)
    }

    func testConfirmAndSignupResults() throws {
        let decoder = JSONCoding.decoder()
        let confirm = try decoder.decode(AuthResult.self, from: Data(#"{"status":"confirm","email":"ana@empresa.com","message":"Digite a senha."}"#.utf8))
        XCTAssertEqual(confirm, .confirm(email: "ana@empresa.com", message: "Digite a senha."))
        let signup = try decoder.decode(AuthResult.self, from: Data(#"{"status":"signup","identity":"abc","email":"nova@empresa.com","first_name":"Ana","last_name":"Lima"}"#.utf8))
        XCTAssertEqual(signup, .signup(SignupIdentity(identity: "abc", email: "nova@empresa.com", firstName: "Ana", lastName: "Lima")))
    }

    func testGoogleOAuthWithTheIOSClient() throws {
        let google = GoogleAuth(clientId: "123-abc.apps.googleusercontent.com")
        XCTAssertEqual(google.callbackScheme, "com.googleusercontent.apps.123-abc")
        XCTAssertEqual(google.redirectURI, "com.googleusercontent.apps.123-abc:/oauth2redirect")
        let pkce = PKCE(verifier: String(repeating: "a", count: 43))
        let url = google.authorizationURL(pkce: pkce, state: "estado")
        let items = URLComponents(url: url, resolvingAgainstBaseURL: false)?.queryItems ?? []
        XCTAssertEqual(items.first { $0.name == "code_challenge" }?.value, pkce.challenge)
        XCTAssertEqual(items.first { $0.name == "scope" }?.value, "openid email profile")
        XCTAssertEqual(google.code(from: URL(string: "com.googleusercontent.apps.123-abc:/oauth2redirect?state=estado&code=4/xyz")!, state: "estado"), "4/xyz")
        XCTAssertNil(google.code(from: URL(string: "com.googleusercontent.apps.123-abc:/oauth2redirect?state=outro&code=4/xyz")!, state: "estado"))
        XCTAssertNil(google.code(from: URL(string: "com.googleusercontent.apps.123-abc:/oauth2redirect?state=estado&error=access_denied")!, state: "estado"))
        let body = String(data: google.tokenRequest(code: "4/x+y", verifier: pkce.verifier).httpBody ?? Data(), encoding: .utf8) ?? ""
        XCTAssertTrue(body.contains("code=4/x%2By"))
        XCTAssertTrue(body.contains("grant_type=authorization_code"))
        XCTAssertEqual(GoogleAuth.idToken(from: Data(#"{"id_token":"eyJ.a.b"}"#.utf8)), "eyJ.a.b")
    }

    func testMockServerAnswersTheAuthScreens() async throws {
        let api = APIClient(baseURL: base, transport: MockTransport(latency: 0), token: { nil })
        let options = try await api.authOptions()
        XCTAssertTrue(options.apple)
        let result = try await api.login(email: "a@b.com", password: "123456", device: DeviceUpdate())
        XCTAssertNotNil(result.session)
        let started = try await api.startSignup(email: "a@b.com")
        guard case .code(let sent) = try await api.signupDetails(signup: started.signup, details: SignupDetails(firstName: "A", lastName: "B", company: nil, password: "123456"), device: DeviceUpdate()) else {
            return XCTFail("esperava o código")
        }
        XCTAssertNotNil(sent.masked)
        let verified = try await api.verifySignup(signup: started.signup, code: "123456", device: DeviceUpdate())
        XCTAssertNotNil(verified.session)
    }
}

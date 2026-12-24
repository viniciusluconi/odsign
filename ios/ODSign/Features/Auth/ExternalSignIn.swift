import AuthenticationServices
import ODSignCore
import SwiftUI

/// Continuar com o Google e com a Apple, no painel das boas-vindas e acima do campo da entrada: o pedido ao provedor, a
/// conferência no servidor e a senha que liga a uma conta que já existe. O cadastro e o código da verificação em duas
/// etapas ficam com a tela que chamou (`route`).
@MainActor
@Observable
final class ExternalSignIn {
    typealias Route = (AuthResult) -> Void

    /// O provedor em andamento ("google" ou "apple").
    private(set) var busy: String?
    var error: String?
    /// A conta já existe com este e-mail: falta a senha dela.
    var confirm: LinkConfirmation?

    @ObservationIgnored private let appleSheet = AppleAuthorization()
    @ObservationIgnored private var afterSheet: (() -> Void)?

    func google(clientId: String, app: AppModel, session: WebAuthenticationSession, route: @escaping Route) async {
        error = nil
        busy = "google"
        defer { busy = nil }
        do {
            guard let token = try await app.googleIdToken(clientId: clientId, session: session) else { return }
            let device = AppConfig.deviceUpdate
            let api = app.api
            await handle(try await api.google(idToken: token, device: device), app: app, route: route, retry: { password in
                try await api.google(idToken: token, password: password, device: device)
            })
        } catch {
            self.error = FieldErrors(error).general ?? "Não foi possível entrar com o Google. Tente de novo."
        }
    }

    func apple(app: AppModel, route: @escaping Route) async {
        error = nil
        let authorization: ASAuthorization
        do {
            authorization = try await appleSheet.request()
        } catch {
            if (error as? ASAuthorizationError)?.code != .canceled {
                self.error = "A Apple não confirmou a entrada. Tente de novo."
            }
            return
        }
        guard let credential = authorization.credential as? ASAuthorizationAppleIDCredential,
              let tokenData = credential.identityToken, let token = String(data: tokenData, encoding: .utf8) else {
            error = "A Apple não confirmou a entrada. Tente de novo."
            return
        }
        let code = credential.authorizationCode.flatMap { String(data: $0, encoding: .utf8) }
        let first = credential.fullName?.givenName
        let last = credential.fullName?.familyName
        let device = AppConfig.deviceUpdate
        let api = app.api
        busy = "apple"
        defer { busy = nil }
        do {
            await handle(try await api.apple(identityToken: token, authorizationCode: code, firstName: first, lastName: last, device: device), app: app, route: route, retry: { password in
                try await api.apple(identityToken: token, authorizationCode: code, firstName: first, lastName: last, password: password, device: device)
            })
        } catch {
            self.error = FieldErrors(error).general ?? "Não foi possível entrar com a Apple. Tente de novo."
        }
    }

    /// A senha da conta foi aceita: o que vem depois abre quando a janela dela terminar de fechar.
    func confirmed(_ result: AuthResult, app: AppModel, route: @escaping Route) {
        afterSheet = { Task { await self.handle(result, app: app, route: route) } }
        confirm = nil
    }

    func sheetClosed() {
        let next = afterSheet
        afterSheet = nil
        busy = nil
        next?()
    }

    /// O que o servidor respondeu: entra, pede a senha da conta para ligar ou segue para o cadastro ou o código.
    private func handle(_ result: AuthResult, app: AppModel, route: Route, retry: (@Sendable (String) async throws -> AuthResult)? = nil) async {
        switch result {
        case .signedIn(let session):
            await app.finishSignIn(session)
        case .confirm(let email, let message):
            guard let retry else { return }
            confirm = LinkConfirmation(email: email, message: message, retry: retry)
        case .signup, .twoFactor:
            route(result)
        }
    }
}

/// Continuar com o Google e com a Apple (quando o servidor oferece) nas linhas da entrada do web, de borda a borda.
struct ExternalOptionRows: View {
    let options: AuthOptions
    let busy: String?
    let google: (String) -> Void
    let apple: () -> Void

    var body: some View {
        if let client = options.google {
            AuthOptionRow(title: "Continuar com o Google", loading: busy == "google", identifier: "google-button") {
                google(client.clientId)
            } mark: {
                Image("GoogleLogo").resizable().scaledToFit()
            }
            RowDivider(leading: 0)
        }
        if options.apple {
            AuthOptionRow(title: "Continuar com a Apple", loading: busy == "apple", identifier: "apple-button") {
                apple()
            } mark: {
                Image(systemName: "apple.logo")
                    .resizable()
                    .scaledToFit()
                    .foregroundStyle(Theme.onSurface)
            }
            RowDivider(leading: 0)
        }
    }
}

import AuthenticationServices
import Foundation
import LocalAuthentication
import ODSignCore
import Observation
import SwiftUI
import UIKit
import UserNotifications

enum SessionState: Equatable {
    case launching
    case signedOut
    case signedIn
    /// Conta ou usuário parado: o aparelho continua conectado e volta quando a conta for reativada.
    case inactive(String)
}

/// Abas do app (a barra de abas do sistema, no vidro no iOS 26). Enviar documento é um botão (no Início e em Envelopes),
/// não uma aba.
enum AppTab: Hashable {
    case home
    case envelopes
    case notifications
    case account
}

struct EnvelopeRoute: Hashable {
    let id: String
}

struct AuditRoute: Hashable {
    let id: String
}

/// Telas do painel Super Administrador abertas por um push (Conta › Super Administrador › Atendimento › conversa).
enum SuperadminRoute: Hashable {
    case panel
    case support
    case conversation(Int)
}

/// Pedido para abrir a tela de envio (com o arquivo que veio do "Compartilhar", quando houver).
struct NewEnvelopeRequest: Identifiable {
    let id = UUID()
    var file: UploadFile?
}

struct Toast: Identifiable, Equatable {
    let id = UUID()
    let message: String
    var isError = false
    /// SF Symbol do aviso que não é de sucesso nem de erro (o padrão é o check verde ou o alerta vermelho).
    var symbol: String?
}

/// Estado do app: sessão, quem está logado, contadores, navegação entre abas e links que abrem uma tela.
@Observable
@MainActor
final class AppModel {
    var state: SessionState = .launching
    var me: Me?
    var summary: NotificationSummary = .zero

    var selectedTab: AppTab = .home
    var homePath = NavigationPath()
    var envelopesPath = NavigationPath()
    var notificationsPath = NavigationPath()
    var accountPath = NavigationPath()
    /// Conversa do Atendimento na tela agora (o push dela não mostra o banner: a conversa recarrega).
    @ObservationIgnored var visibleSupportConversation: Int?
    /// Muda quando chega mensagem nova da conversa aberta, para a tela dela recarregar.
    var supportPushTick = 0
    /// O filtro da lista de envelopes fica guardado ao trocar de aba ou voltar de um envelope.
    var envelopesFilter: EnvelopeFilter = .all
    var newEnvelope: NewEnvelopeRequest?

    var signingIn = false
    var loginError: String?
    var authOptions: AuthOptions = .fallback
    var toast: Toast?
    /// Confirmação no alerta do sistema, mostrada por cima de todo o app (RootView).
    var dialog: DialogRequest?

    var isLocked = false
    var lockEnabled: Bool {
        didSet { UserDefaults.standard.set(lockEnabled, forKey: Self.lockKey) }
    }

    /// Envelopes enviados pelo app (para pedir a avaliação na App Store só depois de alguns sucessos).
    var sentCount: Int {
        didSet { UserDefaults.standard.set(sentCount, forKey: Self.sentKey) }
    }

    let api: APIClient
    let isMock: Bool
    private let tokens: TokenBox
    private let keychain = KeychainStore()
    @ObservationIgnored private var pendingLink: DeepLink?
    @ObservationIgnored private var backgroundedAt: Date?

    static let lockKey = "appLockEnabled"
    static let sentKey = "sentFromApp"
    static let installedKey = "installedBefore"

    init(mock: Bool) {
        isMock = mock
        lockEnabled = mock ? false : UserDefaults.standard.bool(forKey: Self.lockKey)
        sentCount = UserDefaults.standard.integer(forKey: Self.sentKey)
        let tokens = TokenBox()
        self.tokens = tokens
        if mock {
            // A demonstração mostra o painel Super Administrador; as capturas da loja, não (conta comum).
            let store = MockStore(superadmin: !AppConfig.isScreenshotRun)
            api = APIClient(baseURL: AppConfig.baseURL, transport: MockTransport(store: store, latency: AppConfig.isScreenshotRun ? 0 : 250), userAgent: "ODSign-iOS/demo") { "ods_exemplo_do_app" }
        } else {
            api = APIClient(baseURL: AppConfig.baseURL, userAgent: AppConfig.userAgent) { tokens.value }
        }
    }

    // MARK: - Sessão

    /// Abertura do app: com o token guardado, confere a conta; sem ele, a tela de login.
    func start() async {
        guard state == .launching else { return }
        if isMock {
            if AppConfig.startsSignedOut {
                state = .signedOut
                return
            }
            me = (try? await api.me()) ?? SampleData.me
            summary = me?.notifications ?? SampleData.me.notifications
            state = .signedIn
            return
        }
        // O Keychain sobrevive à reinstalação do app: na primeira abertura depois de instalar, começa sem login.
        if !UserDefaults.standard.bool(forKey: Self.installedKey) {
            keychain.delete()
            UserDefaults.standard.set(true, forKey: Self.installedKey)
        }
        guard let token = keychain.read() else {
            state = .signedOut
            return
        }
        tokens.set(token)
        isLocked = lockEnabled
        do {
            try await loadMe()
            state = .signedIn
            consumePendingLink()
            await registerForPushIfAllowed()
        } catch APIError.unauthorized {
            forgetSession()
        } catch APIError.inactive(let message) {
            state = .inactive(message)
        } catch {
            // Sem rede: entra com o que der; as telas mostram o erro e tentam de novo.
            state = .signedIn
        }
    }

    /// O que a tela de login mostra (Google, Apple, cadastro), lido do servidor ao abrir o login.
    func loadAuthOptions() async {
        if let options = try? await api.authOptions(platform: "ios") {
            authOptions = options
        }
    }

    /// Entrada concluída nas telas do app (login, Google, Apple, nova senha ou cadastro): guarda o token e abre o app.
    func finishSignIn(_ session: SessionResponse) async {
        keychain.save(session.token)
        tokens.set(session.token)
        me = session.data
        summary = session.data.notifications
        loginError = nil
        state = .signedIn
        consumePendingLink()
        await requestPushPermission()
    }

    /// E-mail e senha.
    func login(email: String, password: String) async throws -> AuthResult {
        try await api.login(email: email.trimmingCharacters(in: .whitespaces), password: password, device: AppConfig.deviceUpdate)
    }

    /// Continuar com o Google: OAuth com PKCE no navegador do sistema (Client ID do tipo iOS) e o id_token ao ODSign.
    func googleIdToken(clientId: String, session: WebAuthenticationSession) async throws -> String? {
        let google = GoogleAuth(clientId: clientId)
        let pkce = PKCE()
        let state = GoogleAuth.randomState()
        do {
            let callback = try await session.authenticate(using: google.authorizationURL(pkce: pkce, state: state), callbackURLScheme: google.callbackScheme, preferredBrowserSession: .shared)
            guard let code = google.code(from: callback, state: state) else { return nil }
            return try await google.idToken(code: code, verifier: pkce.verifier)
        } catch let error as ASWebAuthenticationSessionError where error.code == .canceledLogin {
            return nil
        }
    }

    func signOut() async {
        if !isMock {
            try? await api.logout()
        }
        forgetSession()
    }

    private func forgetSession() {
        keychain.delete()
        tokens.set(nil)
        me = nil
        summary = .zero
        homePath = NavigationPath()
        envelopesPath = NavigationPath()
        notificationsPath = NavigationPath()
        accountPath = NavigationPath()
        selectedTab = .home
        isLocked = false
        state = .signedOut
        Task { try? await UNUserNotificationCenter.current().setBadgeCount(0) }
    }

    func loadMe() async throws {
        let fresh = try await api.me()
        me = fresh
        summary = fresh.notifications
        await updateBadge()
    }

    /// Tela de conta parada: tenta de novo.
    func retryInactive() async {
        do {
            try await loadMe()
            state = .signedIn
        } catch APIError.unauthorized {
            forgetSession()
        } catch APIError.inactive(let message) {
            state = .inactive(message)
        } catch {
            show(error)
        }
    }

    /// Texto do erro para a tela; token revogado leva ao login e conta parada, ao aviso.
    @discardableResult
    func message(for error: Error) -> String {
        if let error = error as? APIError {
            switch error {
            case .unauthorized:
                forgetSession()
            case .inactive(let message):
                state = .inactive(message)
            default:
                break
            }
            return error.message
        }
        return "Algo deu errado. Tente de novo."
    }

    func show(_ error: Error) {
        toast = Toast(message: message(for: error), isError: true)
    }

    func show(message: String) {
        toast = Toast(message: message)
    }

    // MARK: - Contadores e push

    func refreshSummary() async {
        guard state == .signedIn, let fresh = try? await api.notificationSummary() else { return }
        summary = fresh
        await updateBadge()
    }

    func updateBadge() async {
        try? await UNUserNotificationCenter.current().setBadgeCount(summary.unread)
    }

    /// Pede a permissão das notificações (uma vez; o push nunca é obrigatório para usar o app).
    func requestPushPermission() async {
        guard !isMock, !AppConfig.isScreenshotRun else { return }
        let granted = (try? await UNUserNotificationCenter.current().requestAuthorization(options: [.alert, .badge, .sound])) ?? false
        if granted {
            UIApplication.shared.registerForRemoteNotifications()
        }
        _ = try? await api.updateDevice(DeviceUpdate(pushEnabled: granted))
    }

    func registerForPushIfAllowed() async {
        guard !isMock else { return }
        let settings = await UNUserNotificationCenter.current().notificationSettings()
        if settings.authorizationStatus == .authorized || settings.authorizationStatus == .provisional {
            UIApplication.shared.registerForRemoteNotifications()
        }
    }

    func registerPushToken(_ token: Data) {
        let hex = token.map { String(format: "%02x", $0) }.joined()
        var update = AppConfig.deviceUpdate
        update.pushToken = hex
        update.pushEnvironment = AppConfig.pushEnvironment
        update.pushEnabled = true
        Task { _ = try? await api.updateDevice(update) }
    }

    /// Chegou um push com o app aberto: os contadores mudam na hora.
    func notificationArrived() {
        Task { await refreshSummary() }
    }

    // MARK: - Navegação

    func open(_ link: DeepLink) {
        guard state == .signedIn else {
            pendingLink = link
            return
        }
        switch link {
        case .envelope(let id):
            selectedTab = .envelopes
            var path = NavigationPath()
            path.append(EnvelopeRoute(id: id))
            envelopesPath = path
        case .notifications:
            selectedTab = .notifications
            notificationsPath = NavigationPath()
        case .home:
            selectedTab = .home
        case .supportConversation(let id):
            // Só o Superadmin completo abre o painel; para os outros, o toque só abre o app.
            guard me?.user.superadmin == true else { return }
            selectedTab = .account
            var path = NavigationPath()
            path.append(SuperadminRoute.panel)
            path.append(SuperadminRoute.support)
            path.append(SuperadminRoute.conversation(id))
            accountPath = path
        }
    }

    /// Push com o app aberto: falso quando é da conversa que já está na tela (ela recarrega e o banner não aparece).
    func shouldPresent(_ link: DeepLink) -> Bool {
        if case .supportConversation(let id) = link, state == .signedIn, visibleSupportConversation == id {
            supportPushTick += 1
            return false
        }
        notificationArrived()
        return true
    }

    private func consumePendingLink() {
        if let link = pendingLink {
            pendingLink = nil
            open(link)
        }
    }

    /// Endereço aberto pelo sistema: Universal Link do app.odsign.com.br ou arquivo do "Compartilhar"/"Abrir com".
    func handleOpenURL(_ url: URL) {
        if url.isFileURL {
            guard let file = Self.uploadFile(from: url) else {
                toast = Toast(message: "Não foi possível abrir o arquivo.", isError: true)
                return
            }
            if state == .signedIn {
                newEnvelope = NewEnvelopeRequest(file: file)
            } else {
                toast = Toast(message: "Entre na sua conta para enviar o documento.", symbol: "person.crop.circle")
            }
            return
        }
        if let link = DeepLink.from(url: url) {
            open(link)
        }
    }

    func startNewEnvelope(file: UploadFile? = nil) {
        guard me?.user.canSend ?? false else {
            toast = Toast(message: "O seu perfil não envia envelopes. Fale com o administrador da conta.", isError: true)
            return
        }
        newEnvelope = NewEnvelopeRequest(file: file)
    }

    func showEnvelopes(_ filter: EnvelopeFilter) {
        envelopesFilter = filter
        envelopesPath = NavigationPath()
        selectedTab = .envelopes
    }

    /// Lê um arquivo do sistema (com o acesso temporário do "Abrir com" ou do seletor de arquivos).
    static func uploadFile(from url: URL) -> UploadFile? {
        let scoped = url.startAccessingSecurityScopedResource()
        defer {
            if scoped {
                url.stopAccessingSecurityScopedResource()
            }
        }
        guard let data = try? Data(contentsOf: url) else { return nil }
        let ext = url.pathExtension.lowercased()
        return UploadFile(filename: url.lastPathComponent, mimeType: UploadFile.mimeType(forExtension: ext), data: data, pages: ext == "pdf" ? PDFPages.count(data) : nil)
    }

    // MARK: - Bloqueio com Face ID

    func scenePhaseChanged(_ phase: ScenePhase) {
        switch phase {
        case .background:
            backgroundedAt = Date()
        case .active:
            if lockEnabled, state == .signedIn, let since = backgroundedAt, Date().timeIntervalSince(since) > 30 {
                isLocked = true
            }
            backgroundedAt = nil
            Task { await refreshSummary() }
        default:
            break
        }
    }

    func unlock() async {
        let context = LAContext()
        var error: NSError?
        guard context.canEvaluatePolicy(.deviceOwnerAuthentication, error: &error) else {
            // Sem Face ID nem código no aparelho: o bloqueio não vale.
            isLocked = false
            return
        }
        if (try? await context.evaluatePolicy(.deviceOwnerAuthentication, localizedReason: "Desbloqueie para ver os seus envelopes.")) == true {
            isLocked = false
        }
    }

    /// Nome da biometria do aparelho, para a tela de ajustes.
    var biometryName: String {
        let context = LAContext()
        _ = context.canEvaluatePolicy(.deviceOwnerAuthenticationWithBiometrics, error: nil)
        switch context.biometryType {
        case .faceID: return "Face ID"
        case .touchID: return "Touch ID"
        case .opticID: return "Optic ID"
        default: return "código do iPhone"
        }
    }

    /// Símbolo da biometria do aparelho (o cadeado quando só há o código).
    var biometrySymbol: String {
        switch biometryName {
        case "Face ID": return "faceid"
        case "Touch ID": return "touchid"
        case "Optic ID": return "opticid"
        default: return "lock.fill"
        }
    }
}

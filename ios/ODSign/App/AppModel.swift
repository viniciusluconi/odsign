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
    /// O app está abaixo da versão mínima: só atualizando na loja.
    case updateRequired(String)
}

/// Páginas da gaveta lateral (o menu lateral do web, 16/12/2026): Início, Envelopes (com a situação ou a pasta),
/// Aceite via WhatsApp, Modelos, Contatos, Relatórios e Configurações. Enviar documento abre Preparar por cima; nada do
/// Superadmin, e nada de plano, preço ou compra (regra 3.1.3 da App Store).
enum AppDestination: Hashable {
    case home
    case envelopes
    case whatsapp
    case templates
    case contacts
    case reports
    case settings
}

/// Seções de Configurações (as do web que a API do app tem).
enum SettingsSection: String, Hashable, CaseIterable, Identifiable {
    case profile
    case security
    case notifications
    case help
    case deletion

    var id: String { rawValue }
}

/// Telas empilhadas sobre a página da gaveta (a seta Voltar do cabeçalho no lugar do Menu).
enum AppRoute: Hashable {
    case envelope(String)
    case audit(String)
    case notifications
    case search
    case settings(SettingsSection)
    /// O modelo (documentos e papéis) e o Usar modelo.
    case template(String)
    case useTemplate(String)
}

/// Pedido para abrir Preparar (com os arquivos escolhidos no Início ou o que veio do "Compartilhar", quando houver), no
/// envio padrão ou no Aceite via WhatsApp. O envelope em montagem mora aqui, no estado do app, e não na tela.
struct NewEnvelopeRequest: Identifiable {
    let id = UUID()
    var model: NewEnvelopeModel

    @MainActor
    init(files: [UploadFile] = [], mode: SendMode = .standard) {
        model = NewEnvelopeModel(files: files, mode: mode)
    }

    @MainActor var files: [UploadFile] { model.draft.files }
}

struct Toast: Identifiable, Equatable {
    let id = UUID()
    let message: String
    var isError = false
    /// SF Symbol do aviso que não é de sucesso nem de erro (o padrão é o check verde ou o alerta vermelho).
    var symbol: String?
}

/// Estado do app: sessão, quem está logado, contadores, a página da gaveta, as telas empilhadas e os links que abrem uma
/// tela.
@Observable
@MainActor
final class AppModel {
    var state: SessionState = .launching {
        didSet { updateLockWindow() }
    }
    var me: Me?
    var summary: NotificationSummary = .zero

    /// A página escolhida na gaveta e as telas empilhadas sobre ela.
    var destination: AppDestination = .home
    var path: [AppRoute] = []
    var isDrawerOpen = false {
        didSet {
            // Abriu de novo antes de terminar de fechar: a escolha anterior não vale mais.
            if isDrawerOpen { afterDrawerCloses = nil }
        }
    }
    /// A situação ou a pasta da lista de envelopes fica guardada ao trocar de página ou voltar de um envelope.
    var envelopesScope: EnvelopeScope = .situation(.all)
    /// As pastas da pessoa no submenu de Envelopes da gaveta.
    var folders: [Folder] = []
    var newEnvelope: NewEnvelopeRequest?
    /// Início (números e o que aguarda a pessoa), também lido pela gaveta (o número de Rascunhos).
    var home: HomeData?
    var homeError: String?

    var signingIn = false
    var loginError: String?
    var authOptions: AuthOptions = .fallback
    var toast: Toast?
    /// Confirmação no alerta do sistema, mostrada por cima de todo o app (RootView).
    var dialog: DialogRequest?
    /// Página da web no Safari do app (ajuda, termos, privacidade, o perfil e a segurança no site).
    var webPage: WebPage?

    var isLocked = false {
        didSet { updateLockWindow() }
    }
    @ObservationIgnored let lockWindow = LockWindow()
    @ObservationIgnored private var unlocking = false
    var lockEnabled: Bool {
        didSet { UserDefaults.standard.set(lockEnabled, forKey: Self.lockKey) }
    }

    /// Envelopes enviados pelo app (para pedir a avaliação na App Store só depois de alguns sucessos).
    var sentCount: Int {
        didSet { UserDefaults.standard.set(sentCount, forKey: Self.sentKey) }
    }

    let api: APIClient
    let isMock: Bool
    private let usesSystemPush: Bool
    private let tokens: TokenBox
    private let keychain = KeychainStore()
    /// Sessão do Firebase do aparelho (Fase 3): o cliente da API guarda e renova; sair ou perder a sessão apaga.
    private let firebaseSession: FirebaseKeychainStore
    private let endedSessions = EndedSessionsStore()
    @ObservationIgnored private var finishingLogouts = false
    /// O que chegou de fora do app e ainda não pôde abrir (`Arrivals`).
    @ObservationIgnored private var waitingLink: DeepLink?
    private var waitingFiles: [UploadFile] = []

    /// Os documentos que abrem depois do envelope em montagem.
    var waitingNotice: String? { Arrivals.waitingNotice(waitingFiles.map(\.filename)) }

    /// Os envelopes abertos neste aparelho e a última mudança de cada um: a linha antiga deles numa lista não vale mais.
    @ObservationIgnored private var seen: [String: Date] = [:]

    func saw(_ envelope: EnvelopeDetail) {
        seen[envelope.id] = envelope.updatedAt
    }

    func isStale(_ row: EnvelopeRow) -> Bool {
        guard let listed = row.updatedAt, let current = seen[row.id] else { return false }
        return listed < current
    }

    /// Link ou aviso tocado com um envelope em montagem: Preparar pergunta antes de descartar.
    var linkToConfirm: DeepLink?
    /// O envelope em montagem quando a sessão caiu, com o usuário dele: volta se a mesma pessoa entrar de novo.
    @ObservationIgnored private var keptEnvelope: (person: Int, request: NewEnvelopeRequest)?
    /// Os arquivos que esperavam quando a sessão caiu, com o dono: o que chega depois, na entrada, é de quem entrar.
    @ObservationIgnored private var keptFiles: (person: Int, files: [UploadFile])?
    @ObservationIgnored private var loadingAccount = false
    /// O que a escolha na gaveta faz depois que ela termina de fechar (a página nunca troca no meio da animação).
    @ObservationIgnored private var afterDrawerCloses: (() -> Void)?
    @ObservationIgnored private var backgroundedAt: Date?

    static let lockKey = "appLockEnabled"
    static let sentKey = "sentFromApp"
    static let installedKey = "installedBefore"
    /// Quem usou o app por último, para o que chega antes de a conta carregar.
    static let personKey = "lastPerson"

    /// `transport` troca a rede de verdade por um servidor falso nos testes, sem as notificações do sistema.
    init(mock: Bool, transport: HTTPTransport? = nil) {
        isMock = mock
        usesSystemPush = !mock && transport == nil
        lockEnabled = mock ? false : UserDefaults.standard.bool(forKey: Self.lockKey)
        sentCount = UserDefaults.standard.integer(forKey: Self.sentKey)
        let tokens = TokenBox()
        self.tokens = tokens
        let firebaseSession = FirebaseKeychainStore()
        self.firebaseSession = firebaseSession
        if mock {
            api = APIClient(baseURL: AppConfig.baseURL, transport: MockTransport(store: MockStore(ai: AppConfig.showsAi), latency: AppConfig.isScreenshotRun ? 0 : 250), userAgent: "ODSign-iOS/demo") { "ods_exemplo_do_app" }
        } else {
            api = APIClient(baseURL: AppConfig.baseURL, transport: transport ?? URLSessionTransport(), userAgent: AppConfig.userAgent, firebase: firebaseSession) { tokens.value }
        }
    }

    // MARK: - Sessão

    /// Abertura do app: com o token guardado, confere a conta; sem ele, a tela de login.
    func start() async {
        guard state == .launching else { return }
        TemporaryFiles.clear()
        if isMock {
            if AppConfig.startsSignedOut {
                state = .signedOut
                return
            }
            me = (try? await api.me()) ?? SampleData.me
            summary = me?.notifications ?? SampleData.me.notifications
            state = .signedIn
            openWaiting()
            if AppConfig.startsWithFile {
                startNewEnvelope(files: [UploadFile(filename: "Contrato de prestação de serviços.pdf", mimeType: "application/pdf", data: SampleData.pdf, pages: 1)])
            }
            return
        }
        // O Keychain sobrevive à reinstalação do app: na primeira abertura depois de instalar, começa sem login.
        if !UserDefaults.standard.bool(forKey: Self.installedKey) {
            keychain.delete()
            firebaseSession.saveFirebase(nil)
            endedSessions.save([])
            UserDefaults.standard.set(true, forKey: Self.installedKey)
        }
        Task { await finishLogouts() }
        guard let token = keychain.read() else {
            state = .signedOut
            return
        }
        tokens.set(token)
        isLocked = lockEnabled
        do {
            try await loadMe()
            state = .signedIn
            openWaiting()
            await registerForPushIfAllowed()
        } catch APIError.unauthorized {
            sessionEnded()
        } catch {
            guard !stopped(by: error) else { return }
            // Sem rede: entra com o que der; as telas mostram o erro e tentam de novo, e a conta também (ensureAccount).
            state = .signedIn
            openWaiting()
        }
    }

    /// Entrou sem rede: carrega a conta que faltou e abre o que esperava por ela. Chamado ao carregar o Início (também ao
    /// puxar para atualizar), ao abrir a gaveta e ao voltar para o app; com a conta carregada, não faz nada.
    func ensureAccount() async {
        guard state == .signedIn, me == nil, !loadingAccount else { return }
        loadingAccount = true
        defer { loadingAccount = false }
        do {
            try await loadMe()
            openWaiting()
            await registerForPushIfAllowed()
        } catch {
            message(for: error)
        }
    }

    /// O que a tela de login mostra (Google, Apple, cadastro), lido do servidor ao abrir o login.
    func loadAuthOptions() async {
        do {
            authOptions = try await api.authOptions(platform: "ios")
        } catch {
            // Sem elas, valem as que já estavam; o app desatualizado não entra, e a tela já é a de atualizar.
            stopped(by: error)
        }
    }

    /// Entrada concluída nas telas do app (login, Google, Apple, nova senha ou cadastro): guarda o token e abre o app.
    func finishSignIn(_ session: SessionResponse) async {
        keychain.save(session.token)
        tokens.set(session.token)
        me = session.data
        remember(session.data)
        summary = session.data.notifications
        loginError = nil
        state = .signedIn
        let kept = keptEnvelope
        keptEnvelope = nil
        if let files = keptFiles, files.person == session.data.user.id {
            waitingFiles = files.files + waitingFiles
        }
        keptFiles = nil
        if kept != nil || !waitingFiles.isEmpty {
            // A tela de entrada termina de fechar antes de Preparar abrir por cima.
            try? await Task.sleep(nanoseconds: 600_000_000)
        }
        if let kept, kept.person == session.data.user.id {
            kept.request.model.error = nil
            newEnvelope = kept.request
        }
        openWaiting()
        Task { await finishLogouts() }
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

    /// Sair vale na hora, com ou sem rede: o aparelho esquece a conta e deixa de receber os avisos; o servidor fica sabendo
    /// em seguida.
    func signOut() async {
        if !isMock, let session = api.currentSession {
            endedSessions.save(endedSessions.load() + [session])
        }
        waitingLink = nil
        waitingFiles = []
        keptEnvelope = nil
        keptFiles = nil
        forgetSession()
        await finishLogouts()
    }

    /// Encerra no servidor as sessões que já saíram deste aparelho; a que ficou sem rede tenta de novo ao abrir e ao voltar ao
    /// app.
    private func finishLogouts() async {
        guard !isMock, !finishingLogouts else { return }
        finishingLogouts = true
        defer { finishingLogouts = false }
        for session in endedSessions.load() where await api.end(session) {
            endedSessions.save(endedSessions.load().filter { $0 != session })
        }
    }

    /// A sessão terminou no servidor: a entrada diz o motivo, e o envelope em montagem espera a mesma pessoa voltar.
    private func sessionEnded() {
        guard state != .signedOut else { return }
        // Aberto sem rede, a conta não carregou: o que chegou é de quem usou o app por último.
        let person = me?.user.id ?? UserDefaults.standard.integer(forKey: Self.personKey)
        if let open = newEnvelope, [.editing, .sending].contains(open.model.stage) {
            keptEnvelope = (person, open)
        }
        if !waitingFiles.isEmpty {
            keptFiles = (person, waitingFiles)
            waitingFiles = []
        }
        forgetSession()
        loginError = APIError.unauthorized.message
    }

    private func forgetSession() {
        keychain.delete()
        firebaseSession.saveFirebase(nil)
        tokens.set(nil)
        me = nil
        seen = [:]
        summary = .zero
        home = nil
        homeError = nil
        path = []
        destination = .home
        envelopesScope = .situation(.all)
        folders = []
        isDrawerOpen = false
        newEnvelope = nil
        linkToConfirm = nil
        webPage = nil
        isLocked = false
        state = .signedOut
        // Os avisos param no próprio aparelho, mesmo que o servidor ainda não saiba; entrar de novo registra outra vez.
        UIApplication.shared.unregisterForRemoteNotifications()
        UNUserNotificationCenter.current().removeAllDeliveredNotifications()
        Task { try? await UNUserNotificationCenter.current().setBadgeCount(0) }
        TemporaryFiles.clear(received: true)
        // As respostas que as versões anteriores deixaram no cache do sistema.
        URLCache.shared.removeAllCachedResponses()
    }

    func loadMe() async throws {
        let fresh = try await api.me()
        me = fresh
        remember(fresh)
        summary = fresh.notifications
        await updateBadge()
    }

    /// Relê a conta sem incomodar a pessoa: sem resposta, fica o que já estava.
    func refreshAccount() async {
        guard state == .signedIn else { return }
        try? await loadMe()
    }

    private func remember(_ person: Me) {
        UserDefaults.standard.set(person.user.id, forKey: Self.personKey)
    }

    /// Conta parada e app desatualizado trocam de tela, já com o motivo.
    @discardableResult
    private func stopped(by error: Error) -> Bool {
        switch error as? APIError {
        case .inactive(let message)?: state = .inactive(message)
        case .updateRequired(let message)?: state = .updateRequired(message)
        default: return false
        }
        return true
    }

    /// Tela de conta parada ou de atualização: tenta de novo.
    func retryInactive() async {
        do {
            if isMock || tokens.value != nil {
                try await loadMe()
                state = .signedIn
                openWaiting()
            } else {
                // Sem conta no aparelho, a versão é conferida nas opções de entrar.
                authOptions = try await api.authOptions(platform: "ios")
                state = .signedOut
            }
        } catch {
            show(error)
        }
    }

    /// Texto do erro para a tela; token revogado leva ao login e conta parada, ao aviso.
    @discardableResult
    func message(for error: Error) -> String {
        if let error = error as? APIError {
            if error == .unauthorized {
                sessionEnded()
            } else {
                stopped(by: error)
            }
            return error.message
        }
        return "Algo deu errado. Tente de novo."
    }

    /// O texto do erro ao enviar um envelope: sem a resposta do servidor, ele pode ter saído.
    func sendingMessage(for error: Error) -> String {
        let text = message(for: error)
        return (error as? APIError)?.sendingMessage ?? text
    }

    func show(_ error: Error) {
        let text = message(for: error)
        switch error as? APIError {
        case .unauthorized?, .inactive?, .updateRequired?: break // Trocam de tela, já com o motivo.
        default: toast = Toast(message: text, isError: true)
        }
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
        guard usesSystemPush, !AppConfig.isScreenshotRun else { return }
        let granted = (try? await UNUserNotificationCenter.current().requestAuthorization(options: [.alert, .badge, .sound])) ?? false
        if granted {
            UIApplication.shared.registerForRemoteNotifications()
        }
        _ = try? await api.updateDevice(DeviceUpdate(pushEnabled: granted))
    }

    func registerForPushIfAllowed() async {
        guard usesSystemPush else { return }
        let settings = await UNUserNotificationCenter.current().notificationSettings()
        if settings.authorizationStatus == .authorized || settings.authorizationStatus == .provisional {
            UIApplication.shared.registerForRemoteNotifications()
        }
    }

    func registerPushToken(_ token: Data) {
        guard tokens.value != nil else { return }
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

    // MARK: - Início

    /// Início e a gaveta: os números, o que aguarda a pessoa e os últimos envelopes.
    func loadHome() async {
        if me == nil {
            Task { await ensureAccount() }
        }
        do {
            home = try await api.home()
            homeError = nil
        } catch {
            homeError = message(for: error)
        }
    }

    /// As pastas da gaveta (só com a funcionalidade; sem rede, ficam as de antes).
    func loadFolders() async {
        guard me?.features?.folders.available ?? true else {
            folders = []
            return
        }
        if let fresh = try? await api.folders() {
            folders = fresh
        }
    }

    // MARK: - Navegação

    /// Uma escolha na gaveta: com ela aberta, fecha primeiro e só depois troca a página (`drawerDidClose`, chamado pelo
    /// `DrawerContainer` no fim da animação); fechada, faz na hora.
    func fromDrawer(_ action: @escaping () -> Void) {
        guard isDrawerOpen else {
            action()
            return
        }
        isDrawerOpen = false
        afterDrawerCloses = action
    }

    /// A gaveta terminou de fechar: a escolha que esperava acontece agora.
    func drawerDidClose() {
        guard !isDrawerOpen else { return }
        let next = afterDrawerCloses
        afterDrawerCloses = nil
        next?()
    }

    /// Uma página da gaveta: as telas empilhadas saem e a gaveta fecha.
    func navigate(to destination: AppDestination) {
        self.destination = destination
        path = []
        isDrawerOpen = false
    }

    /// Uma tela empilhada (a mesma duas vezes seguidas não empilha de novo).
    func push(_ route: AppRoute) {
        if path.last != route {
            path.append(route)
        }
        isDrawerOpen = false
    }

    /// A seta Voltar do cabeçalho.
    func goBack() {
        if !path.isEmpty {
            path.removeLast()
        }
    }

    func showEnvelopes(_ filter: EnvelopeFilter) {
        envelopesScope = .situation(filter)
        navigate(to: .envelopes)
    }

    /// A lista de uma pasta.
    func showFolder(_ folder: Folder) {
        envelopesScope = EnvelopeScope(folder: folder)
        navigate(to: .envelopes)
    }

    /// O que a conta não tem, sem falar em plano; quem não administra a conta sabe com quem falar.
    func askingTheAdmin(_ message: String) -> String {
        me?.user.isAdmin ?? false ? message : message + " Fale com o administrador da conta."
    }

    /// Item que a conta não tem (o cadeado da gaveta).
    func explainLocked(_ name: String) {
        toast = Toast(message: askingTheAdmin("\(name): não disponível para esta conta."), symbol: "lock")
    }

    /// Abre um endereço da web no Safari do app.
    func openWeb(_ address: String?) {
        guard let address, let url = URL(string: address) else { return }
        isDrawerOpen = false
        webPage = WebPage(url: url)
    }

    /// Sair, com a confirmação antes (menu do perfil e Configurações).
    func confirmSignOut() {
        dialog = DialogRequest(title: "Sair do ODSign neste iPhone?", message: "O aparelho é desconectado e deixa de receber as notificações.", confirmTitle: "Sair", destructive: true) { [weak self] in
            Task { await self?.signOut() }
        }
    }

    func openNotifications() {
        push(.notifications)
    }

    /// Configurações, numa seção (pelo menu do perfil) ou na lista delas (pela gaveta).
    func openSettings(_ section: SettingsSection? = nil) {
        destination = .settings
        path = section.map { [.settings($0)] } ?? []
        isDrawerOpen = false
    }

    private var sessionStage: SessionStage {
        switch state {
        case .launching: return .starting
        case .signedOut: return .signedOut
        case .inactive, .updateRequired: return .suspended
        case .signedIn: return me == nil ? .withoutAccount : .ready
        }
    }

    private var draftStage: DraftStage { newEnvelope?.model.stage ?? .none }

    func open(_ link: DeepLink) {
        switch Arrivals.link(session: sessionStage, draft: draftStage) {
        case .open: show(link)
        case .wait: waitingLink = link
        case .ask: linkToConfirm = link
        }
    }

    /// A pessoa escolheu descartar o envelope em montagem para abrir o que tocou.
    func discardAndOpen(_ link: DeepLink) {
        linkToConfirm = nil
        newEnvelope = nil
        open(link)
    }

    private func show(_ link: DeepLink) {
        newEnvelope = nil
        isDrawerOpen = false
        switch link {
        case .envelope(let id):
            // A lista fica embaixo: Voltar leva a Envelopes.
            destination = .envelopes
            path = [.envelope(id)]
        case .notifications:
            path = [.notifications]
        case .home:
            navigate(to: .home)
        }
    }

    /// Abre o link e os arquivos que esperavam a conta, a entrada ou o fim de um envio.
    private func openWaiting() {
        if let link = waitingLink {
            waitingLink = nil
            open(link)
        }
        // Com um envelope em montagem na tela (o envio dele falhou, ou ele voltou com a sessão), o arquivo que chegou depois é
        // de outro envio: espera este sair ou fechar.
        guard ![.editing, .sending].contains(draftStage) else { return }
        let files = waitingFiles
        waitingFiles = []
        for file in files {
            received(file)
        }
    }

    /// Preparar fechou, com o envelope enviado ou descartado: abre o que esperava por isso.
    func envelopeClosed() {
        if state == .signedIn {
            openWaiting()
        }
    }

    /// Um envio terminou: abre o que chegou no meio dele, e a confirmação do envio vira um aviso. Se ele falhou, os arquivos
    /// esperam.
    func sendingFinished(_ model: NewEnvelopeModel) {
        guard waitingLink != nil || !waitingFiles.isEmpty else { return }
        if model.created != nil {
            show(message: "Envelope enviado.")
        }
        openWaiting()
    }

    /// Endereço aberto pelo sistema: Universal Link do app.odsign.com.br ou arquivo do "Compartilhar"/"Abrir com".
    func handleOpenURL(_ url: URL) {
        if url.isFileURL {
            let file = Self.uploadFile(from: url)
            TemporaryFiles.discardReceived(url)
            guard let file else {
                toast = Toast(message: "Não foi possível abrir o arquivo.", isError: true)
                return
            }
            received(file)
            return
        }
        if let link = DeepLink.from(url: url) {
            open(link)
        }
    }

    /// Um arquivo do "Compartilhar"/"Abrir com": abre Preparar, entra no envelope que já está aberto ou espera a vez dele.
    func received(_ file: UploadFile) {
        // Compartilhou de novo o que já está esperando: ele não entra no envelope aberto, que é de outra pessoa.
        if draftStage != .none, let notice = waitingNotice, waitingFiles.contains(where: { $0.filename == file.filename && $0.data == file.data }) {
            show(message: notice)
            return
        }
        let step = Arrivals.file(session: sessionStage, draft: draftStage, canSend: me?.user.canSend ?? false)
        switch step {
        case .start: startNewEnvelope(files: [file])
        case .add: newEnvelope?.model.add(file)
        case .refuse: break
        case .wait, .waitForConnection, .waitForSending, .signIn: waitingFiles.append(file)
        }
        if let message = step.message {
            toast = Toast(message: message, isError: step == .refuse, symbol: step == .signIn ? "person.crop.circle" : nil)
        }
        if step == .waitForConnection {
            Task { await ensureAccount() }
        }
    }

    /// Enviar documento (gaveta, Início e Envelopes): Preparar em tela cheia, com os arquivos já escolhidos; no Aceite via
    /// WhatsApp, com o documento e no modo WhatsApp.
    func startNewEnvelope(files: [UploadFile] = [], mode: SendMode = .standard) {
        guard me?.user.canSend ?? false else {
            toast = Toast(message: me == nil ? APIError.offline.message : (Arrivals.File.refuse.message ?? ""), isError: true)
            return
        }
        isDrawerOpen = false
        newEnvelope = NewEnvelopeRequest(files: files, mode: mode)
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

    private func updateLockWindow() {
        if isLocked && state == .signedIn {
            lockWindow.showLock(self)
        } else {
            lockWindow.hide()
        }
    }

    /// O app saiu da tela: com o bloqueio ligado, a miniatura dos apps recentes não mostra o conteúdo. Chamado dentro do
    /// aviso do sistema, que fotografa a tela logo depois.
    func coverForAppSwitcher() {
        if lockEnabled && state == .signedIn {
            lockWindow.showCover()
        }
    }

    func scenePhaseChanged(_ phase: ScenePhase) {
        switch phase {
        case .background:
            backgroundedAt = Date()
        case .active:
            if lockEnabled, state == .signedIn, let since = backgroundedAt, Date().timeIntervalSince(since) > 30 {
                isLocked = true
            }
            // No lugar da capa: o bloqueio ou a tela.
            updateLockWindow()
            backgroundedAt = nil
            Task {
                await ensureAccount()
                await refreshSummary()
                await finishLogouts()
            }
        default:
            break
        }
    }

    func unlock() async {
        guard !unlocking else { return }
        unlocking = true
        defer { unlocking = false }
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
        default: return "lock"
        }
    }
}

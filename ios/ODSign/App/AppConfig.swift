import Foundation
import ODSignCore
import UIKit

/// Configuração do app: endereço do servidor, modo de demonstração (testes e capturas) e dados do aparelho.
enum AppConfig {
    /// Servidor (chave ODSignBaseURL do Info.plist; o padrão é a produção).
    static let baseURL: URL = {
        if let text = Bundle.main.object(forInfoDictionaryKey: "ODSignBaseURL") as? String, !text.isEmpty, let url = URL(string: text) {
            return url
        }
        return URL(string: "https://app.odsign.com.br")!
    }()

    /// Verificação pública dos documentos assinados (Acesso rápido do Início).
    static let verifyURL = URL(string: "https://verificar.odsign.com.br")!

    /// A página do ODSign na App Store (o Apple ID do app no App Store Connect).
    static let storeURL = URL(string: "https://apps.apple.com/app/id6840188723")!

    /// `-ODSignMock`: dados de exemplo, sem rede nem login (testes de interface e capturas da App Store).
    static var isMock: Bool { ProcessInfo.processInfo.arguments.contains("-ODSignMock") }

    /// `-ODSignScreenshots`: esconde o que muda a cada execução (horário relativo do topo, avisos de permissão).
    static var isScreenshotRun: Bool { ProcessInfo.processInfo.arguments.contains("-ODSignScreenshots") }

    /// `-ODSignWelcome` (com `-ODSignMock`): começa sem login, nas boas-vindas (capturas de revisão do desenho).
    static var startsSignedOut: Bool { ProcessInfo.processInfo.arguments.contains("-ODSignWelcome") }

    /// `-ODSignDark`: abre no modo escuro, qualquer que seja o do aparelho (capturas de revisão do desenho).
    static var forcesDarkMode: Bool { ProcessInfo.processInfo.arguments.contains("-ODSignDark") }

    /// `-ODSignAi` (com `-ODSignMock`): a conta com o Preencher com IA, que pergunta a cada documento adicionado.
    static var showsAi: Bool { ProcessInfo.processInfo.arguments.contains("-ODSignAi") }

    /// `-ODSignFile` (com `-ODSignMock`): abre Preparar com o documento de exemplo, como o que chega pelo Compartilhar.
    static var startsWithFile: Bool { ProcessInfo.processInfo.arguments.contains("-ODSignFile") }

    static var version: String { Bundle.main.object(forInfoDictionaryKey: "CFBundleShortVersionString") as? String ?? "1.0" }
    static var build: String { Bundle.main.object(forInfoDictionaryKey: "CFBundleVersion") as? String ?? "1" }

    @MainActor static var userAgent: String { "ODSign-iOS/\(version) (\(build); iOS \(UIDevice.current.systemVersion))" }

    /// Ambiente do push: o build de desenvolvimento usa o sandbox da Apple; TestFlight e App Store, a produção.
    static var pushEnvironment: String {
        #if DEBUG
        return "sandbox"
        #else
        return "production"
        #endif
    }

    @MainActor static var deviceName: String { UIDevice.current.name }

    @MainActor static var deviceUpdate: DeviceUpdate {
        DeviceUpdate(name: deviceName, model: modelIdentifier, osVersion: UIDevice.current.systemVersion, appVersion: "\(version) (\(build))")
    }

    /// Identificador do modelo (iPhone17,2), para o suporte entender problemas de um aparelho.
    static var modelIdentifier: String {
        var info = utsname()
        uname(&info)
        return withUnsafeBytes(of: &info.machine) { buffer in
            String(decoding: buffer.prefix(while: { $0 != 0 }), as: UTF8.self)
        }
    }
}

/// Token do aparelho em memória, lido pelo cliente da API em qualquer thread.
final class TokenBox: @unchecked Sendable {
    private let lock = NSLock()
    private var token: String?

    var value: String? {
        lock.lock()
        defer { lock.unlock() }
        return token
    }

    func set(_ value: String?) {
        lock.lock()
        token = value
        lock.unlock()
    }
}

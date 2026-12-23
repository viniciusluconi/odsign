import SwiftUI
import UIKit

/// O bloqueio numa janela própria, acima de tudo o que o app apresenta: Preparar, folhas, alertas e a prévia do documento
/// ficam por cima da tela principal, e portanto por cima de um bloqueio desenhado nela.
@MainActor
final class LockWindow {
    private enum Content {
        case lock, cover
    }

    private var window: UIWindow?
    private var content: Content?
    private weak var main: UIWindow?

    var isVisible: Bool { window != nil }

    /// O bloqueio, com o Desbloquear. Com ele já na tela não faz nada: o próprio Face ID tira e devolve o app ao primeiro
    /// plano, e um bloqueio novo pediria a biometria de novo.
    func showLock(_ app: AppModel) {
        guard content != .lock else { return }
        show(.lock, UIHostingController(rootView: LockView().environment(app).tint(Theme.accent)))
        // O teclado fica acima das janelas do app.
        main?.endEditing(true)
    }

    /// Só o fundo, para a miniatura dos apps recentes não mostrar a tela.
    func showCover() {
        let cover = UIViewController()
        cover.view.backgroundColor = Theme.canvasUIColor
        show(.cover, cover)
    }

    func hide() {
        guard let window else { return }
        window.isHidden = true
        window.rootViewController = nil
        self.window = nil
        content = nil
        main?.makeKey()
    }

    private func show(_ content: Content, _ controller: UIViewController) {
        if window == nil {
            guard let scene = UIApplication.shared.connectedScenes.compactMap({ $0 as? UIWindowScene }).first else { return }
            main = scene.windows.first { $0.isKeyWindow }
            let window = UIWindow(windowScene: scene)
            window.windowLevel = .alert + 1
            window.accessibilityViewIsModal = true
            self.window = window
        }
        self.content = content
        window?.rootViewController = controller
        window?.makeKeyAndVisible()
    }
}

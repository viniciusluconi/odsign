import ODSignCore
import UIKit
import UserNotifications

/// Push: o token do aparelho vai ao servidor; o toque no aviso abre o envelope, a conversa do Atendimento (Superadmin) ou a
/// aba Notificações.
final class AppDelegate: NSObject, UIApplicationDelegate, UNUserNotificationCenterDelegate {
    /// Aviso tocado com o app fechado: chega antes do estado do app existir e abre quando ele aparece.
    private var pendingLink: DeepLink?

    weak var model: AppModel? {
        didSet {
            if let model, let link = pendingLink {
                pendingLink = nil
                model.open(link)
            }
        }
    }

    func application(_ application: UIApplication, didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]? = nil) -> Bool {
        UNUserNotificationCenter.current().delegate = self
        return true
    }

    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        model?.registerPushToken(deviceToken)
    }

    func application(_ application: UIApplication, didFailToRegisterForRemoteNotificationsWithError error: Error) {
        // Sem push (simulador, rede): o app segue normal; a lista atualiza ao abrir.
    }

    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, willPresent notification: UNNotification, withCompletionHandler completionHandler: @escaping (UNNotificationPresentationOptions) -> Void) {
        let link = DeepLink.from(push: notification.request.content.userInfo)
        Task { @MainActor in
            // Mensagem nova da conversa do Atendimento que já está na tela: sem banner, a conversa recarrega.
            let present = self.model?.shouldPresent(link) ?? true
            completionHandler(present ? [.banner, .list, .sound, .badge] : [])
        }
    }

    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, didReceive response: UNNotificationResponse, withCompletionHandler completionHandler: @escaping () -> Void) {
        let link = DeepLink.from(push: response.notification.request.content.userInfo)
        Task { @MainActor in
            if let model = self.model {
                model.open(link)
            } else {
                self.pendingLink = link
            }
            completionHandler()
        }
    }
}

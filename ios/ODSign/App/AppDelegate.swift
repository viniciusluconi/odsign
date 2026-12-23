import ODSignCore
import UIKit
import UserNotifications

/// Push: o token do aparelho vai ao servidor; o toque no aviso abre o envelope ou a página Notificações.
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
        NotificationCenter.default.addObserver(forName: UIApplication.didEnterBackgroundNotification, object: nil, queue: nil) { [weak self] _ in
            MainActor.assumeIsolated {
                self?.model?.coverForAppSwitcher()
            }
        }
        return true
    }

    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        model?.registerPushToken(deviceToken)
    }

    func application(_ application: UIApplication, didFailToRegisterForRemoteNotificationsWithError error: Error) {
        // Sem push (simulador, rede): o app segue normal; a lista atualiza ao abrir.
    }

    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, willPresent notification: UNNotification, withCompletionHandler completionHandler: @escaping (UNNotificationPresentationOptions) -> Void) {
        Task { @MainActor in
            self.model?.notificationArrived()
            completionHandler([.banner, .list, .sound, .badge])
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

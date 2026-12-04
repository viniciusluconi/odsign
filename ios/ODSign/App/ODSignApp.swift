import ODSignCore
import SwiftUI

@main
struct ODSignApp: App {
    @UIApplicationDelegateAdaptor(AppDelegate.self) private var delegate
    @Environment(\.scenePhase) private var scenePhase
    @State private var model = AppModel(mock: AppConfig.isMock)

    init() {
        Theme.configureAppearance()
    }

    var body: some Scene {
        WindowGroup {
            RootView()
                .environment(model)
                .tint(Theme.primary)
                .font(.m3(.bodyLarge))
                .task {
                    delegate.model = model
                    await model.start()
                }
                .onOpenURL { url in
                    model.handleOpenURL(url)
                }
        }
        .onChange(of: scenePhase) { _, phase in
            model.scenePhaseChanged(phase)
        }
    }
}

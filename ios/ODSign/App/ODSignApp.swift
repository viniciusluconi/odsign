import ODSignCore
import SwiftUI

@main
struct ODSignApp: App {
    @UIApplicationDelegateAdaptor(AppDelegate.self) private var delegate
    @Environment(\.scenePhase) private var scenePhase
    @State private var model = AppModel(mock: AppConfig.isMock)

    var body: some Scene {
        WindowGroup {
            RootView()
                .environment(model)
                .tint(Theme.accent)
                .modifier(ForcedColorScheme())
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

/// O modo escuro forçado das capturas de revisão (`-ODSignDark`); fora delas, a aparência do iPhone.
private struct ForcedColorScheme: ViewModifier {
    @ViewBuilder
    func body(content: Content) -> some View {
        if AppConfig.forcesDarkMode {
            content.preferredColorScheme(.dark)
        } else {
            content
        }
    }
}

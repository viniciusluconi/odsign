import ODSignCore
import SwiftUI
import UIKit

/// Identidade visual v2 no app: só a paleta oficial (mais as cores de feedback), tipografia do sistema (semibold nos títulos
/// e números grandes), raio 8 em botões e campos, 10 em cartões. Mesmas regras do site (tokens.json).
enum Theme {
    // Paleta oficial
    static let branco = Color.white
    static let nanquim = Color(hex: 0x0E132F)
    static let ultramar = Color(hex: 0x2F4BE3)
    static let luz = Color(hex: 0x8EA5FD)
    static let nevoa = Color(hex: 0xE9EEFF)
    static let grafite = Color(hex: 0x575D6F)
    static let selo = Color(hex: 0x098356)
    static let linha = Color(hex: 0xE4E3E4)
    // Cores de apoio do handoff
    static let linhaTabela = Color(hex: 0xF0EEF4)
    static let rascunho = Color(hex: 0xF0EFF0)
    static let surfaceMuted = Color(hex: 0xF4F7FF)

    // Papéis
    static let accent = ultramar
    static let ink900 = nanquim
    static let ink700 = grafite
    static let ink500 = grafite.opacity(0.7)
    static let ink300 = grafite.opacity(0.35)
    static let background = surfaceMuted

    // Feedback (alertas, avisos, situação)
    static let success600 = Color(hex: 0x00875C)
    static let success100 = Color(hex: 0xE1F5EC)
    static let danger600 = Color(hex: 0xEC004C)
    static let danger100 = Color(hex: 0xFDE6EE)
    static let warning600 = Color(hex: 0xB25E00)
    static let warning100 = Color(hex: 0xFFF2DF)
    static let info600 = Color(hex: 0x2463D1)
    static let info100 = Color(hex: 0xE7EEFB)

    static let radiusControl: CGFloat = 8
    static let radiusCard: CGFloat = 10

    /// Cores de um tom (texto/ícone e fundo).
    static func colors(_ tone: Tone) -> (foreground: Color, background: Color) {
        switch tone {
        case .accent: return (ultramar, nevoa)
        case .success: return (success600, success100)
        case .danger: return (danger600, danger100)
        case .warning: return (warning600, warning100)
        case .info: return (info600, info100)
        case .neutral: return (grafite, rascunho)
        }
    }

    /// Cor do título na barra de navegação (UIKit).
    @MainActor
    static func configureAppearance() {
        let ink = UIColor(red: 0x0E / 255, green: 0x13 / 255, blue: 0x2F / 255, alpha: 1)
        UINavigationBar.appearance().largeTitleTextAttributes = [.foregroundColor: ink]
        UINavigationBar.appearance().titleTextAttributes = [.foregroundColor: ink]
    }
}

extension Color {
    init(hex: UInt32, opacity: Double = 1) {
        self.init(
            .sRGB,
            red: Double((hex >> 16) & 0xFF) / 255,
            green: Double((hex >> 8) & 0xFF) / 255,
            blue: Double(hex & 0xFF) / 255,
            opacity: opacity
        )
    }
}

/// Bootstrap Icons do catálogo, com nomes e tamanhos compartilhados com o app web.
struct Icon: View {
    let name: String
    var size: CGFloat = 20

    init(_ name: String, size: CGFloat = 20) {
        self.name = name
        self.size = size
    }

    var body: some View {
        Self.image(name, size: size)
            .resizable()
            .scaledToFit()
            .frame(width: size, height: size)
            .accessibilityHidden(true)
    }

    /// A imagem do catálogo, no tamanho natural do imageset (barra de abas e menus usam o de 24).
    static func image(_ name: String, size: CGFloat = 24) -> Image {
        Image(asset(name, size: size)).renderingMode(.template)
    }

    private static let scale = [16, 18, 20, 24, 28, 32, 40, 48]

    /// Imageset do tamanho pedido ou, se o map.json não gera esse tamanho para o ícone, o do tamanho mais próximo: o
    /// mesmo desenho no tamanho natural mais próximo.
    static func asset(_ name: String, size: CGFloat) -> String {
        if name.hasPrefix("brand-") { return name }
        let wanted = Int(size.rounded())
        let sizes = ([wanted] + scale.sorted { abs($0 - wanted) < abs($1 - wanted) }).map { "\(name)-\($0)" }
        return sizes.first { UIImage(named: $0) != nil } ?? sizes[0]
    }
}

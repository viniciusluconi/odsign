import ODSignCore
import SwiftUI
import UIKit

/// Design system do app, alinhado ao preset shadcn-vue "Luma" do app web (docs/design-system.md, 01/12/2026 e
/// 02/12/2026): primária ultramar do logotipo, neutros do preset (foreground #0A0A0A, muted-foreground #737373, borda
/// #E5E5E5, muted #F5F5F5, secundária #F4F4F5, fundo #FAFAFA, cartões brancos), botões e campos em pílula, cartões com
/// raio 20, borda de 1 px e sombra leve. Os nomes antigos (nanquim, grafite, linha...) seguem valendo, com os valores
/// novos, para todas as telas mudarem juntas. Fonte do sistema com Dynamic Type. Sem modo escuro (o app é só claro).
enum Theme {
    // Paleta (nomes da identidade, valores do preset)
    static let branco = Color.white
    /// foreground
    static let nanquim = Color(hex: 0x0A0A0A)
    /// primary (ultramar do logotipo)
    static let ultramar = Color(hex: 0x2F4BE3)
    static let luz = Color(hex: 0x8EA5FD)
    /// Primária a 8% sobre o branco: destaques, atalhos e o fundo do tom accent.
    static let nevoa = Color(hex: 0xEEF1FD)
    /// muted-foreground
    static let grafite = Color(hex: 0x737373)
    static let selo = Color(hex: 0x098356)
    /// border / input
    static let linha = Color(hex: 0xE5E5E5)
    static let linhaTabela = Color(hex: 0xE5E5E5)
    /// muted: trilhas, chips, ícone de estado vazio, fundo neutro
    static let muted = Color(hex: 0xF5F5F5)
    static let rascunho = muted
    /// secondary (botão secundário)
    static let secondary = Color(hex: 0xF4F4F5)
    /// background das telas
    static let surfaceMuted = Color(hex: 0xFAFAFA)
    /// Campo preenchido: muted a 50% sobre o branco (opaco, para o halo do foco ficar só por fora).
    static let field = Color(hex: 0xFAFAFA)

    // Papéis
    static let accent = ultramar
    /// Primary bem claro (destaques e atalhos) e o mesmo pressionado (14%).
    static let accentSoft = nevoa
    static let accentSoftPressed = Color(hex: 0xE2E6FB)
    static let ink900 = nanquim
    static let ink700 = grafite
    static let ink500 = grafite
    static let ink300 = grafite.opacity(0.5)
    static let background = surfaceMuted
    static let card = Color.white

    // Feedback (alertas, avisos, situação)
    static let success600 = Color(hex: 0x00875C)
    static let success100 = Color(hex: 0xE1F5EC)
    static let danger600 = Color(hex: 0xEC004C)
    static let danger100 = Color(hex: 0xFDE6EE)
    static let warning600 = Color(hex: 0xB25E00)
    static let warning100 = Color(hex: 0xFFF2DF)
    static let info600 = Color(hex: 0x2463D1)
    static let info100 = Color(hex: 0xE7EEFB)

    /// Raio dos controles que não são pílula (caixas de seleção pequenas, miniaturas).
    static let radiusControl: CGFloat = 8
    /// Linhas de lista em destaque e blocos dentro de um cartão.
    static let radiusRow: CGFloat = 12
    /// Cartões e painéis.
    static let radiusCard: CGFloat = 20
    /// Altura mínima de toque dos botões e campos.
    static let controlHeight: CGFloat = 44

    /// Sombra leve dos cartões (como o shadow-md do preset: y 4, desfoque 6, preto a 8%).
    static let shadowColor = Color.black.opacity(0.08)
    static let shadowRadius: CGFloat = 3
    static let shadowY: CGFloat = 4

    /// Primária no UIKit (barra do Safari dentro do app).
    static let accentUIColor = UIColor(red: 0x2F / 255, green: 0x4B / 255, blue: 0xE3 / 255, alpha: 1)

    // Conversa do Atendimento, nas cores do WhatsApp no iPhone (só nessa tela)
    static let chatWallpaper = Color(hex: 0xEFEAE2)
    static let chatDoodle = Color(hex: 0xD9D0C1)
    static let chatOutgoing = Color(hex: 0xD9FDD3)
    static let chatIncoming = Color.white
    static let chatText = Color(hex: 0x111B21)
    static let chatMeta = Color(hex: 0x667781)
    static let chatRead = Color(hex: 0x53BDEB)
    static let chatGreen = Color(hex: 0x00A884)
    static let chatSystem = Color(hex: 0xFFF5C4)
    static let chatSystemText = Color(hex: 0x54656F)
    static let chatBar = Color(hex: 0xF6F6F6)
    static let chatError = Color(hex: 0xEA0038)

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
        let ink = UIColor(red: 0x0A / 255, green: 0x0A / 255, blue: 0x0A / 255, alpha: 1)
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

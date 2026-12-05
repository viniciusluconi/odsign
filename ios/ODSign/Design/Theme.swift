import ODSignCore
import SwiftUI
import UIKit

/// Design system do app do iPhone no Liquid Glass do iOS 26 (docs/design-system.md › App do iPhone, 05/12/2026).
///
/// Barras, abas, botões da barra, menus, alertas, buscas e painéis são os componentes do sistema, que no iOS 26 ganham o
/// vidro sozinhos (no iOS 17 e 18 ficam com os materiais translúcidos de sempre). O vidro fica na camada de navegação e
/// nos controles que flutuam sobre o conteúdo; o conteúdo (listas e cartões) fica em superfícies sólidas, como pede a
/// Apple. Texto em SF Pro com Dynamic Type, ícones SF Symbols, modo claro e escuro.
///
/// Cores: da paleta do ODSign (resources/css/palette.css) vêm a primária ultramar (o tint do app; no escuro, misturada
/// meio a meio com o azul claro da marca para manter o contraste), o azul claro, o escuro da marca e as cores de
/// situação (no escuro, clareadas com o texto do escuro). Fundos, textos, separadores e preenchimentos são os neutros
/// do sistema, que acompanham o modo escuro e o contraste aumentado. Nada de hex solto nas telas: só aqui.
enum Theme {
    // MARK: Paleta do ODSign

    /// Primária: o ultramar do logotipo.
    static let primaryHex: UInt32 = 0x2F4BE3
    /// O azul claro da marca (Luz).
    static let lightHex: UInt32 = 0x8EA5FD
    /// O escuro da marca (Nanquim).
    static let inkHex: UInt32 = 0x0A0A0A
    /// O texto do escuro.
    static let paperHex: UInt32 = 0xFAFAFA
    /// Cartões do escuro.
    static let darkCardHex: UInt32 = 0x171717

    static let successHex: UInt32 = 0x00875C
    static let warningHex: UInt32 = 0xB25E00
    static let dangerHex: UInt32 = 0xEC004C
    static let infoHex: UInt32 = 0x2463D1
    /// Verde do selo (Concluído).
    static let sealHex: UInt32 = 0x098356

    /// O ultramar, igual nos dois modos: fundos de marca (faixa do Início, boas-vindas).
    static let ultramarine = Color(hex: primaryHex)
    static let light = Color(hex: lightHex)
    static let ink = Color(hex: inkHex)

    /// Tint do app: o ultramar no claro e, no escuro, o ultramar com o azul claro meio a meio (#5F78F0, o AccentColor
    /// do catálogo).
    static let accentDarkHex = mixHex(primaryHex, lightHex, 0.5)
    static let accent = dynamic(light: primaryHex, dark: accentDarkHex)
    static let accentUIColor = UIColor(light: primaryHex, dark: accentDarkHex)

    // MARK: Situações (a cor do texto ou do ícone e o fundo claro; no escuro, clareadas e o fundo sobre o cartão escuro)

    static let success = tone(successHex, darkMix: 0.62)
    static let warning = tone(warningHex, darkMix: 0.62)
    static let danger = tone(dangerHex, darkMix: 0.72)
    static let info = tone(infoHex, darkMix: 0.6)
    static let seal = tone(sealHex, darkMix: 0.62)

    static let successContainer = container(light: 0xE1F5EC, color: successHex)
    static let warningContainer = container(light: 0xFFF2DF, color: warningHex)
    static let dangerContainer = container(light: 0xFDE6EE, color: dangerHex)
    static let infoContainer = container(light: 0xE7EEFB, color: infoHex)
    /// A primária a 12% sobre o branco (no escuro, a 32% sobre o cartão), como o primary-container do site.
    static let accentContainer = dynamic(light: mixHex(primaryHex, 0xFFFFFF, 0.12), dark: mixHex(primaryHex, darkCardHex, 0.32))

    /// Cores de um tom: a do texto ou do ícone e o fundo claro.
    static func colors(_ tone: Tone) -> (foreground: Color, background: Color) {
        switch tone {
        case .accent: return (accent, accentContainer)
        case .success: return (success, successContainer)
        case .danger: return (danger, dangerContainer)
        case .warning: return (warning, warningContainer)
        case .info: return (info, infoContainer)
        case .neutral: return (Color.secondary, Color(.tertiarySystemFill))
        }
    }

    /// Cor cheia de um tom, para ícones brancos em quadrado ou círculo (como os dos Ajustes do iPhone).
    static func solid(_ tone: Tone) -> Color {
        switch tone {
        case .accent: return accent
        case .success: return seal
        case .danger: return danger
        case .warning: return dynamic(light: warningHex, dark: mixHex(warningHex, 0xFFFFFF, 0.8))
        case .info: return info
        case .neutral: return Color(.systemGray)
        }
    }

    // MARK: Formas (cantos contínuos, como os do sistema)

    enum Radius {
        /// Campos, caixas do código e botões de arquivo.
        static let field: CGFloat = 14
        /// Blocos da Visão geral e do Resumo.
        static let tile: CGFloat = 22
        /// Faixas de marca e cartões soltos.
        static let card: CGFloat = 26
    }

    /// Margem das telas no celular.
    static let margin: CGFloat = 20

    // MARK: Fundos de marca (o topo do site, `.s-hero-dark`)

    /// O escuro da marca com o brilho ultramar no canto de cima e o azul claro embaixo (boas-vindas).
    static func brandNight(_ size: CGSize) -> some View {
        ZStack {
            ink
            RadialGradient(colors: [ultramarine.opacity(0.75), ultramarine.opacity(0)], center: UnitPoint(x: 1, y: -0.04), startRadius: 0, endRadius: max(size.width, 360) * 0.95)
            RadialGradient(colors: [light.opacity(0.35), light.opacity(0)], center: UnitPoint(x: -0.12, y: 1.04), startRadius: 0, endRadius: max(size.width, 360) * 0.8)
        }
    }

    /// O ultramar com o brilho do azul claro no canto de cima (faixa do Início): igual nos dois modos.
    static var brandDay: some View {
        ZStack {
            ultramarine
            RadialGradient(colors: [light.opacity(0.75), light.opacity(0)], center: UnitPoint(x: 1.05, y: -0.15), startRadius: 0, endRadius: 340)
            LinearGradient(colors: [ink.opacity(0), ink.opacity(0.3)], startPoint: .top, endPoint: .bottom)
        }
    }

    // MARK: Conversa do Atendimento, nas cores do WhatsApp do iPhone (claro e escuro; só nessa tela)

    static let chatWallpaper = dynamic(light: 0xEFEAE2, dark: 0x0B141A)
    static let chatDoodle = dynamic(light: 0xD9D0C1, dark: 0x1F2C33)
    static let chatOutgoing = dynamic(light: 0xD9FDD3, dark: 0x005C4B)
    static let chatIncoming = dynamic(light: 0xFFFFFF, dark: 0x202C33)
    static let chatText = dynamic(light: 0x111B21, dark: 0xE9EDEF)
    static let chatMeta = dynamic(light: 0x667781, dark: 0x8696A0)
    static let chatRead = Color(hex: 0x53BDEB)
    static let chatGreen = Color(hex: 0x00A884)
    static let chatSystem = dynamic(light: 0xFFF5C4, dark: 0x182229)
    static let chatSystemText = dynamic(light: 0x54656F, dark: 0x8696A0)
    static let chatPill = dynamic(light: 0xFFFFFF, dark: 0x182229)
    static let chatError = Color(hex: 0xEA0038)

    // MARK: Misturas

    /// Mistura de duas cores da paleta em sRGB: `amount` da primeira sobre a segunda.
    static func mixHex(_ color: UInt32, _ base: UInt32, _ amount: Double) -> UInt32 {
        func channel(_ value: UInt32, _ shift: UInt32) -> Double {
            Double((value >> shift) & 0xFF)
        }
        func mixed(_ shift: UInt32) -> UInt32 {
            UInt32((channel(color, shift) * amount + channel(base, shift) * (1 - amount)).rounded())
        }
        return (mixed(16) << 16) | (mixed(8) << 8) | mixed(0)
    }

    /// Cor que muda com o modo claro ou escuro.
    static func dynamic(light: UInt32, dark: UInt32) -> Color {
        Color(uiColor: UIColor(light: light, dark: dark))
    }

    /// Cor de situação: a da paleta no claro e, no escuro, clareada com o texto do escuro.
    private static func tone(_ hex: UInt32, darkMix: Double) -> Color {
        dynamic(light: hex, dark: mixHex(hex, paperHex, darkMix))
    }

    /// Fundo claro da situação: o da paleta no claro e, no escuro, a cor a 24% sobre o cartão escuro.
    private static func container(light: UInt32, color: UInt32) -> Color {
        dynamic(light: light, dark: mixHex(color, darkCardHex, 0.24))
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

extension UIColor {
    convenience init(hex: UInt32) {
        self.init(red: CGFloat((hex >> 16) & 0xFF) / 255, green: CGFloat((hex >> 8) & 0xFF) / 255, blue: CGFloat(hex & 0xFF) / 255, alpha: 1)
    }

    /// Cor dinâmica do UIKit: uma no claro e outra no escuro.
    convenience init(light: UInt32, dark: UInt32) {
        let lightColor = UIColor(hex: light)
        let darkColor = UIColor(hex: dark)
        self.init { traits in
            traits.userInterfaceStyle == .dark ? darkColor : lightColor
        }
    }
}

// MARK: - Ícones: SF Symbols e as marcas de terceiros

/// SF Symbol pelo nome ou a marca do catálogo (prefixo `brand-`, como o WhatsApp, que não tem SF Symbol), no tamanho do
/// texto em volta.
struct SymbolImage: View {
    let name: String
    @ScaledMetric(relativeTo: .body) private var brandSize: CGFloat = 18

    init(_ name: String) {
        self.name = name
    }

    var body: some View {
        if name.hasPrefix("brand-") {
            Image(name)
                .renderingMode(.template)
                .resizable()
                .scaledToFit()
                .frame(width: brandSize, height: brandSize)
                .accessibilityHidden(true)
        } else {
            Image(systemName: name)
                .accessibilityHidden(true)
        }
    }
}

extension Label where Title == Text, Icon == SymbolImage {
    /// Rótulo com um SF Symbol ou a marca do catálogo: `Label("WhatsApp", symbol: "brand-whatsapp")`.
    init(_ title: String, symbol: String) {
        self.init {
            Text(title)
        } icon: {
            SymbolImage(symbol)
        }
    }
}

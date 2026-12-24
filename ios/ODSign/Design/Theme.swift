import ODSignCore
import SwiftUI
import UIKit

/// Design do app do iPhone no layout do app web (16/12/2026, docs/design-system.md › Apps do celular): os papéis de cor
/// de `resources/css/palette.css`, claro e escuro pela aparência do iPhone, com a composição do SwiftUI (SF Pro com
/// Dynamic Type, SF Symbols em contorno). É o único lugar com cores em hexadecimal: as telas usam só os nomes daqui.
enum Theme {
    // MARK: Papéis de cor (claro | escuro)

    /// Primary: o ultramar do logotipo nos dois temas (no escuro, só como fundo).
    static let primary = color(0x2F4BE3, 0x2F4BE3)
    static let onPrimary = color(0xFFFFFF, 0xFFFFFF)
    static let primaryContainer = color(0xD2E4FF, 0x1B4975)
    static let onPrimaryContainer = color(0x1B4975, 0xD2E4FF)
    /// Texto, ícone, foco e traços finos no primary (`--accent-600`): o ultramar no claro e o azul claro no escuro.
    static let accent = color(0x2F4BE3, 0xA1C9FD)
    static let accentUIColor = uiColor(0x2F4BE3, 0xA1C9FD)
    /// `--accent-300`: o azul médio (avatar e trilho dos indicadores).
    static let accent300 = color(0xA1C9FD, 0x5179A9)

    /// Fundo das telas e da barra superior.
    static let canvas = color(0xF7F9FD, 0x101416)
    static let canvasUIColor = uiColor(0xF7F9FD, 0x101416)
    /// Cartões, gaveta, folhas e janelas.
    static let card = color(0xFFFFFF, 0x181C1F)
    static let surfaceLow = color(0xF1F4F7, 0x1C2023)
    static let surface = color(0xECEEF1, 0x272A2D)
    static let surfaceHigh = color(0xE6E8EC, 0x323538)
    static let surfaceHighest = color(0xE0E3E6, 0x363A3C)
    static let onSurface = color(0x181C1F, 0xE0E3E6)
    static let onSurfaceVariant = color(0x41484D, 0xC0C7CD)
    /// Contorno dos campos.
    static let outline = color(0x71787E, 0x8B9297)
    /// Contorno do botão contornado, do chip e da área de envio.
    static let outlineControl = color(0xC0C7CD, 0x41484D)
    /// Linhas e listas dentro de um bloco branco. Os cartões não têm borda.
    static let outlineVariant = color(0xE6E8EC, 0x41484D)
    static let inverseSurface = color(0x2D3134, 0xE0E3E6)
    static let inverseOnSurface = color(0xEFF1F4, 0x2D3134)
    static let inversePrimary = color(0xA1C9FD, 0x2F4BE3)

    // MARK: Situações (a cor, o texto sobre ela, o contêiner e o texto no contêiner)

    static let danger = color(0xBA1A1A, 0xFFB4AB)
    static let onDanger = color(0xFFFFFF, 0x690005)
    static let dangerContainer = color(0xFFDAD6, 0x93000A)
    static let dangerInk = color(0x93000A, 0xFFDAD6)
    static let success = color(0x236A4C, 0x8ED5B0)
    static let successContainer = color(0xAAF2CB, 0x005236)
    static let successInk = color(0x005236, 0xAAF2CB)
    static let warning = color(0x825500, 0xFFB94E)
    static let warningContainer = color(0xFFDDB2, 0x624000)
    static let warningInk = color(0x624000, 0xFFDDB2)
    static let info = color(0x0B61A4, 0xA0C9FF)
    static let infoContainer = color(0xD2E4FF, 0x00497F)
    static let infoInk = color(0x00497F, 0xD2E4FF)
    /// O fim do degradê do ícone da IA: o azul da informação do claro nos dois temas, para as faíscas em branco aparecerem.
    static let sparkEnd = color(0x0B61A4, 0x0B61A4)

    /// Véu sobre a página com a gaveta aberta (o scrim do Material, preto a 32%).
    static let scrim = Color.black.opacity(0.32)

    /// As cores de um tom do núcleo (situação do envelope, do destinatário e dos avisos).
    struct ToneColors {
        let color: Color
        let container: Color
        let ink: Color
    }

    static func tone(_ tone: Tone) -> ToneColors {
        switch tone {
        case .accent: return ToneColors(color: accent, container: primaryContainer, ink: onPrimaryContainer)
        case .success: return ToneColors(color: success, container: successContainer, ink: successInk)
        case .danger: return ToneColors(color: danger, container: dangerContainer, ink: dangerInk)
        case .warning: return ToneColors(color: warning, container: warningContainer, ink: warningInk)
        case .info: return ToneColors(color: info, container: infoContainer, ink: infoInk)
        case .neutral: return ToneColors(color: onSurfaceVariant, container: surfaceHigh, ink: onSurfaceVariant)
        }
    }

    /// As quatro cores dos avatares do web (`.ods-avatar[data-color]`): o contêiner do primary, o verde, o azul médio e o
    /// neutro.
    static let avatars: [(background: Color, ink: Color)] = [
        (primaryContainer, onPrimaryContainer),
        (color(0xD5F9E5, 0x0C372B), successInk),
        (color(0xA1C9FD, 0x3A5472), onPrimaryContainer),
        (surfaceHighest, onSurfaceVariant),
    ]

    // MARK: Formas do M3 (`--shape-*`)

    enum Radius {
        /// Campos.
        static let xs: CGFloat = 4
        /// Avisos (callouts).
        static let sm: CGFloat = 8
        /// Cartões.
        static let md: CGFloat = 12
        /// Área de envio e gaveta.
        static let lg: CGFloat = 16
        /// Folhas e janelas.
        static let xl: CGFloat = 28
    }

    /// Respiro lateral das páginas no celular.
    static let pageMargin: CGFloat = 16

    // MARK: Cores dinâmicas

    private static func color(_ light: UInt32, _ dark: UInt32) -> Color {
        Color(uiColor: uiColor(light, dark))
    }

    private static func uiColor(_ light: UInt32, _ dark: UInt32) -> UIColor {
        let lightColor = UIColor(themeHex: light)
        let darkColor = UIColor(themeHex: dark)
        return UIColor { traits in
            traits.userInterfaceStyle == .dark ? darkColor : lightColor
        }
    }
}

private extension UIColor {
    convenience init(themeHex hex: UInt32) {
        self.init(red: CGFloat((hex >> 16) & 0xFF) / 255, green: CGFloat((hex >> 8) & 0xFF) / 255, blue: CGFloat(hex & 0xFF) / 255, alpha: 1)
    }
}

// MARK: - Ícones: SF Symbols e a marca do WhatsApp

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

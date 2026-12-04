import CoreText
import ODSignCore
import SwiftUI
import UIKit

/// Design system do app no Material Design 3 espelhado no console do Firebase (docs/design-system.md, 04/12/2026).
/// Do design anterior ficam só as cores do ODSign (primária ultramar `#2F4BE3`, texto `#0A0A0A`, secundário `#737373`,
/// bordas `#E5E5E5`, muted `#F5F5F5`, fundo das telas `#FAFAFA`, cartões brancos e as cores de situação), aqui
/// organizadas nos papéis do M3. Os papéis que o M3 pede e a paleta não tem saem de misturas das cores da paleta
/// (`Theme.mix`, como o `color-mix` do app web), sem matiz novo. Sem modo escuro: o app é só claro (o escuro aparece
/// só no fundo das boas-vindas).
enum Theme {
    // MARK: Paleta (os valores de antes, sem mudança)

    static let whiteHex: UInt32 = 0xFFFFFF
    /// Texto (foreground).
    static let inkHex: UInt32 = 0x0A0A0A
    /// Primária: o ultramar do logotipo.
    static let primaryHex: UInt32 = 0x2F4BE3
    /// O azul claro da marca (fundo das boas-vindas e primária inversa).
    static let lightHex: UInt32 = 0x8EA5FD
    /// Secundário (muted-foreground).
    static let secondaryHex: UInt32 = 0x737373
    /// Bordas.
    static let borderHex: UInt32 = 0xE5E5E5
    /// Muted.
    static let mutedHex: UInt32 = 0xF5F5F5
    /// Fundo das telas.
    static let canvasHex: UInt32 = 0xFAFAFA

    /// Verde do selo (Concluído).
    static let seal = Color(hex: 0x098356)
    static let success = Color(hex: 0x00875C)
    static let successContainer = Color(hex: 0xE1F5EC)
    static let warning = Color(hex: 0xB25E00)
    static let warningContainer = Color(hex: 0xFFF2DF)
    static let info = Color(hex: 0x2463D1)
    static let infoContainer = Color(hex: 0xE7EEFB)
    /// O escuro da marca (fundo das boas-vindas).
    static let ink = Color(hex: inkHex)
    static let light = Color(hex: lightHex)

    // MARK: Papéis do M3

    static let primary = Color(hex: primaryHex)
    static let onPrimary = Color.white
    /// Primária a 12% sobre o fundo das telas.
    static let primaryContainer = mix(primaryHex, over: canvasHex, 0.12)
    /// O primary-container mais forte, no toque dos blocos tonais.
    static let primaryContainerPressed = mix(primaryHex, over: canvasHex, 0.20)
    static let onPrimaryContainer = mix(primaryHex, over: inkHex, 0.70)
    static let inversePrimary = light

    /// Fundo das telas e das barras (o canvas do Firebase).
    static let surface = Color(hex: canvasHex)
    /// Cartões, janelas, campos e painéis de baixo.
    static let surfaceContainerLowest = Color.white
    static let surfaceContainerLow = mix(mutedHex, over: whiteHex, 0.35)
    static let surfaceContainer = mix(mutedHex, over: whiteHex, 0.70)
    static let surfaceContainerHigh = Color(hex: mutedHex)
    static let surfaceContainerHighest = mix(inkHex, over: whiteHex, 0.08)
    static let onSurface = Color(hex: inkHex)
    static let onSurfaceVariant = Color(hex: secondaryHex)
    /// Contorno dos campos, caixas de seleção e do interruptor desligado (3:1 sobre o branco).
    static let outline = mix(inkHex, over: whiteHex, 0.44)
    /// Divisórias e contorno dos botões e chips.
    static let outlineVariant = Color(hex: borderHex)
    /// Contorno dos cartões do console do Firebase: o texto a 10%.
    static let cardOutline = Color(hex: inkHex).opacity(0.10)
    static let inverseSurface = mix(inkHex, over: whiteHex, 0.92)
    static let inverseOnSurface = Color.white
    static let scrim = Color.black.opacity(0.32)

    static let error = Color(hex: 0xEC004C)
    static let onError = Color.white
    static let errorContainer = Color(hex: 0xFDE6EE)
    static let onErrorContainer = Color(hex: 0xEC004C)

    /// Primária no UIKit (barra do Safari dentro do app).
    static let primaryUIColor = UIColor(hex: primaryHex)

    // MARK: Estados (camadas do M3)

    /// Pressionado: 10% da cor do conteúdo por cima do fundo.
    static let statePressed = 0.10
    /// Desativado como no Firebase: fundo a 6% e conteúdo a 30% da cor do texto.
    static let disabledContainer = onSurface.opacity(0.06)
    static let disabledContent = onSurface.opacity(0.30)

    // MARK: Forma (escala do M3)

    enum Shape {
        /// Campos, menus, dicas e o aviso rápido.
        static let extraSmall: CGFloat = 4
        /// Avisos, chips de filtro, caixas do código e blocos dentro de cartões.
        static let small: CGFloat = 8
        /// Cartões.
        static let medium: CGFloat = 12
        /// Painéis.
        static let large: CGFloat = 16
        /// Janelas e painéis de baixo.
        static let extraLarge: CGFloat = 28
    }

    // MARK: Medidas

    /// Botões em pílula de 40 pt, com o alvo de toque de 48.
    static let buttonHeight: CGFloat = 40
    static let touchTarget: CGFloat = 48
    /// Campo contornado do M3.
    static let fieldHeight: CGFloat = 56
    /// Barra de navegação de baixo.
    static let navigationBarHeight: CGFloat = 80
    /// Margem das telas no celular.
    static let margin: CGFloat = 16

    // MARK: Movimento

    static let motionStandard = Animation.timingCurve(0.2, 0, 0, 1, duration: 0.2)
    static let motionEmphasized = Animation.timingCurve(0.05, 0.7, 0.1, 1, duration: 0.4)
    static let motionExit = Animation.timingCurve(0.3, 0, 1, 1, duration: 0.15)

    // MARK: Conversa do Atendimento, nas cores do WhatsApp no iPhone (só nessa tela)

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

    /// Cores de um tom (texto ou ícone e o fundo claro).
    static func colors(_ tone: Tone) -> (foreground: Color, background: Color) {
        switch tone {
        case .accent: return (primary, primaryContainer)
        case .success: return (success, successContainer)
        case .danger: return (error, errorContainer)
        case .warning: return (warning, warningContainer)
        case .info: return (info, infoContainer)
        case .neutral: return (onSurfaceVariant, surfaceContainerHigh)
        }
    }

    /// Mistura de duas cores da paleta em sRGB: `amount` da primeira sobre a segunda.
    static func mix(_ color: UInt32, over base: UInt32, _ amount: Double) -> Color {
        func channel(_ value: UInt32, _ shift: UInt32) -> Double {
            Double((value >> shift) & 0xFF) / 255
        }
        func mixed(_ shift: UInt32) -> Double {
            channel(color, shift) * amount + channel(base, shift) * (1 - amount)
        }
        return Color(.sRGB, red: mixed(16), green: mixed(8), blue: mixed(0), opacity: 1)
    }

    /// Barras do UIKit no desenho do M3: a barra de cima no fundo das telas, sem a linha de baixo (ao rolar, o
    /// surface-container-high), título em Google Sans Flex (title-large 22 na barra pequena, headline-medium 28 no
    /// título grande das abas), voltar com a seta do Material sem o texto, e a mesma fonte na busca e nos botões.
    @MainActor
    static func configureAppearance() {
        let ink = UIColor(hex: inkHex)
        let title = TypeRole.titleLarge.uiFont
        let large = TypeRole.headlineMedium.uiFont
        let action = TypeRole.labelLarge.uiFont(size: 16)
        let hidden: [NSAttributedString.Key: Any] = [.foregroundColor: UIColor.clear, .font: UIFont.systemFont(ofSize: 0.1)]
        let back = UIImage(named: Icon.asset("ArrowLeft", size: 24))?.withRenderingMode(.alwaysTemplate)

        func appearance(_ background: UIColor) -> UINavigationBarAppearance {
            let appearance = UINavigationBarAppearance()
            appearance.configureWithOpaqueBackground()
            appearance.backgroundColor = background
            appearance.shadowColor = .clear
            appearance.titleTextAttributes = [.foregroundColor: ink, .font: title]
            appearance.largeTitleTextAttributes = [.foregroundColor: ink, .font: large]
            if let back {
                appearance.setBackIndicatorImage(back, transitionMaskImage: back)
            }
            let backButton = UIBarButtonItemAppearance(style: .plain)
            backButton.normal.titleTextAttributes = hidden
            backButton.highlighted.titleTextAttributes = hidden
            appearance.backButtonAppearance = backButton
            let button = UIBarButtonItemAppearance(style: .plain)
            button.normal.titleTextAttributes = [.font: action]
            appearance.buttonAppearance = button
            let done = UIBarButtonItemAppearance(style: .done)
            done.normal.titleTextAttributes = [.font: action]
            appearance.doneButtonAppearance = done
            return appearance
        }

        let bar = UINavigationBar.appearance()
        bar.scrollEdgeAppearance = appearance(UIColor(hex: canvasHex))
        bar.compactScrollEdgeAppearance = appearance(UIColor(hex: canvasHex))
        bar.standardAppearance = appearance(UIColor(hex: mutedHex))
        bar.compactAppearance = appearance(UIColor(hex: mutedHex))
        bar.tintColor = UIColor(hex: secondaryHex)

        UITextField.appearance(whenContainedInInstancesOf: [UISearchBar.self]).font = TypeRole.bodyLarge.uiFont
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
}

// MARK: - Elevação (sombra dupla do Material: a de chave e a de ambiente, na cor do texto)

enum Elevation: Int {
    case level0 = 0, level1, level2, level3

    /// (desfoque, deslocamento) da sombra de chave e da de ambiente, como no M3 (`0 1px 2px 0 / 30%`,
    /// `0 1px 3px 1px / 15%` no nível 1). O SwiftUI usa o raio como metade do desfoque e não tem o espalhamento.
    var key: (radius: CGFloat, y: CGFloat) {
        switch self {
        case .level0: return (0, 0)
        case .level1, .level2: return (1, 1)
        case .level3: return (1.5, 1)
        }
    }

    var ambient: (radius: CGFloat, y: CGFloat) {
        switch self {
        case .level0: return (0, 0)
        case .level1: return (2, 1)
        case .level2: return (4, 2)
        case .level3: return (5.5, 4)
        }
    }
}

/// Fundo com a forma, o preenchimento e as duas sombras do nível (cada sombra numa camada, para uma não sombrear a
/// outra).
struct ElevatedBackground<S: InsettableShape>: View {
    let shape: S
    var fill: Color = Theme.surfaceContainerLowest
    var elevation: Elevation = .level1

    var body: some View {
        ZStack {
            if elevation != .level0 {
                shape.fill(fill)
                    .shadow(color: Theme.ink.opacity(0.15), radius: elevation.ambient.radius, x: 0, y: elevation.ambient.y)
                shape.fill(fill)
                    .shadow(color: Theme.ink.opacity(0.30), radius: elevation.key.radius, x: 0, y: elevation.key.y)
            } else {
                shape.fill(fill)
            }
        }
    }
}

extension View {
    /// Fundo elevado do M3: `.elevated(RoundedRectangle(cornerRadius: 12), .level1)`.
    func elevated<S: InsettableShape>(_ shape: S, _ elevation: Elevation = .level1, fill: Color = Theme.surfaceContainerLowest) -> some View {
        background(ElevatedBackground(shape: shape, fill: fill, elevation: elevation))
    }
}

// MARK: - Tipografia: Google Sans Flex na escala do M3, com Dynamic Type

/// Escala de tipos do M3 (tamanho/linha em pt, peso 400 ou 500). A fonte é a Google Sans Flex variável oficial
/// (`Resources/Fonts/GoogleSansFlex.ttf`, OFL 1.1, registrada em `UIAppFonts` pelo `project.yml`); o tamanho acompanha
/// o Dynamic Type pelo estilo do sistema de cada papel (`relativeTo`). Sem a fonte, o iOS cai na fonte do sistema.
enum TypeRole: CaseIterable {
    case displaySmall
    case headlineMedium
    case headlineSmall
    case titleLarge
    case titleMedium
    case titleSmall
    case bodyLarge
    case bodyMedium
    case bodySmall
    case labelLarge
    case labelMedium
    case labelSmall

    /// Nome PostScript da instância padrão da fonte variável (família "Google Sans Flex", conferido com `fc-scan`).
    static let fontName = "GoogleSansFlex-Regular"

    var size: CGFloat {
        switch self {
        case .displaySmall: return 36
        case .headlineMedium: return 28
        case .headlineSmall: return 24
        case .titleLarge: return 22
        case .titleMedium, .bodyLarge: return 16
        case .titleSmall, .bodyMedium, .labelLarge: return 14
        case .bodySmall, .labelMedium: return 12
        case .labelSmall: return 11
        }
    }

    var lineHeight: CGFloat {
        switch self {
        case .displaySmall: return 44
        case .headlineMedium: return 36
        case .headlineSmall: return 32
        case .titleLarge: return 28
        case .titleMedium, .bodyLarge: return 24
        case .titleSmall, .bodyMedium, .labelLarge: return 20
        case .bodySmall, .labelMedium, .labelSmall: return 16
        }
    }

    var weight: Font.Weight {
        switch self {
        case .titleMedium, .titleSmall, .labelLarge, .labelMedium, .labelSmall: return .medium
        default: return .regular
        }
    }

    /// Espaço entre letras do M3, em pt.
    var tracking: CGFloat {
        switch self {
        case .titleMedium: return 0.15
        case .titleSmall, .labelLarge: return 0.1
        case .bodyLarge: return 0.5
        case .bodyMedium: return 0.25
        case .bodySmall: return 0.4
        case .labelMedium, .labelSmall: return 0.5
        default: return 0
        }
    }

    /// Estilo do sistema que dita a escala do Dynamic Type.
    var textStyle: Font.TextStyle {
        switch self {
        case .displaySmall: return .largeTitle
        case .headlineMedium: return .title
        case .headlineSmall: return .title2
        case .titleLarge: return .title3
        case .titleMedium, .bodyLarge: return .body
        case .titleSmall, .bodyMedium, .labelLarge: return .subheadline
        case .bodySmall, .labelMedium: return .caption
        case .labelSmall: return .caption2
        }
    }

    var uiTextStyle: UIFont.TextStyle {
        switch self {
        case .displaySmall: return .largeTitle
        case .headlineMedium: return .title1
        case .headlineSmall: return .title2
        case .titleLarge: return .title3
        case .titleMedium, .bodyLarge: return .body
        case .titleSmall, .bodyMedium, .labelLarge: return .subheadline
        case .bodySmall, .labelMedium: return .caption1
        case .labelSmall: return .caption2
        }
    }

    /// Entrelinha que falta para chegar à linha do M3 (a linha natural da Google Sans Flex é 1,252 × o tamanho:
    /// ascendente 1932 e descendente 572 em 2000 unidades).
    var extraLeading: CGFloat {
        max(0, lineHeight - size * 1.252)
    }

    var font: Font {
        Font.custom(Self.fontName, size: size, relativeTo: textStyle).weight(weight)
    }

    /// A mesma fonte no UIKit (barras), no tamanho do Dynamic Type da abertura do app.
    var uiFont: UIFont { uiFont(size: size) }

    func uiFont(size: CGFloat) -> UIFont {
        let medium = weight == .medium
        guard let base = UIFont(name: Self.fontName, size: size) else {
            return UIFontMetrics(forTextStyle: uiTextStyle).scaledFont(for: UIFont.systemFont(ofSize: size, weight: medium ? .medium : .regular))
        }
        // A instância padrão é a 400; o 500 sai do eixo wght ('wght' = 0x77676874) da fonte variável.
        let variation = UIFontDescriptor.AttributeName(rawValue: kCTFontVariationAttribute as String)
        let descriptor = base.fontDescriptor.addingAttributes([variation: [0x7767_6874: medium ? 500 : 400]])
        return UIFontMetrics(forTextStyle: uiTextStyle).scaledFont(for: UIFont(descriptor: descriptor, size: size))
    }
}

extension Font {
    /// Um papel da escala do M3 em Google Sans Flex (com Dynamic Type): `.font(.m3(.labelLarge))`.
    static func m3(_ role: TypeRole) -> Font { role.font }
}

/// Fonte, entrelinha e espaço entre letras de um papel do M3 (a entrelinha cresce junto com o Dynamic Type).
struct TextStyleModifier: ViewModifier {
    let role: TypeRole
    @ScaledMetric private var leading: CGFloat

    init(role: TypeRole) {
        self.role = role
        _leading = ScaledMetric(wrappedValue: role.extraLeading, relativeTo: role.textStyle)
    }

    func body(content: Content) -> some View {
        content
            .font(role.font)
            .lineSpacing(leading)
            .tracking(role.tracking)
    }
}

extension View {
    /// Aplica um papel da escala do M3 (fonte, entrelinha e espaço entre letras): `.textStyle(.bodyMedium)`.
    func textStyle(_ role: TypeRole) -> some View {
        modifier(TextStyleModifier(role: role))
    }
}

// MARK: - Ícones

/// Material Symbols Outlined do catálogo (`Assets.xcassets/Icons`, gerados por `node scripts/icons/build.mjs`), com os
/// nomes do app web (`Bell`, `FileText`…) e um imageset por tamanho. Marcas (Apple, WhatsApp) seguem no Bootstrap
/// Icons. Nunca SF Symbols.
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

    /// A imagem do catálogo, no tamanho natural do imageset.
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

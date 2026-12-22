import Foundation

/// Página digitalizada pela câmera: o tamanho em pixels com que ela entra no PDF.
public enum ScanPage {
    /// A4 a 200 pontos por polegada, que mantém a leitura da letra miúda.
    static let shortSide = 1654.0
    static let longSide = 2339.0

    /// O tamanho reduzido para caber numa A4 a 200 dpi, de pé ou deitada, na mesma proporção; nunca aumenta.
    public static func pixels(width: Double, height: Double) -> (width: Double, height: Double) {
        guard width > 0, height > 0 else { return (1, 1) }
        let upright = height >= width
        let scale = min((upright ? shortSide : longSide) / width, (upright ? longSide : shortSide) / height, 1)
        return ((width * scale).rounded(), (height * scale).rounded())
    }
}

import Foundation

/// O nome do arquivo que a prévia e o compartilhar gravam no aparelho; na tela, o documento segue com o nome inteiro.
public enum FileNames {
    /// O sistema aceita 255 bytes, e a letra com acento ocupa 2; a folga é do que outros apps acrescentam ao nome.
    private static let limit = 200

    /// Sem os sinais que o sistema não aceita e cortado para caber, sempre com a extensão.
    public static func onDisk(_ filename: String) -> String {
        var scalars = String.UnicodeScalarView()
        for scalar in filename.unicodeScalars {
            let refused = scalar == "/" || scalar == "\\" || scalar == ":" || scalar.properties.generalCategory == .control
            scalars.append(refused ? "-" : scalar)
        }
        let clean = String(scalars).trimmingCharacters(in: .whitespacesAndNewlines)
        var name = Substring(clean)
        var ending = ""
        if let dot = clean.lastIndex(of: "."), (2...11).contains(clean.distance(from: dot, to: clean.endIndex)) {
            name = clean[..<dot]
            ending = String(clean[dot...])
        }
        if name.allSatisfy({ $0 == "." }) {
            return "documento" + (ending.isEmpty ? ".pdf" : ending)
        }

        var room = limit - ending.utf8.count
        var fits = String.UnicodeScalarView()
        for scalar in name.unicodeScalars {
            room -= String(scalar).utf8.count
            if room < 0 { break }
            fits.append(scalar)
        }
        return String(fits).trimmingCharacters(in: .whitespaces) + ending
    }
}

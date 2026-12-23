import Foundation

/// O texto como o servidor guarda e conta: o acento junto da letra (o nome de um arquivo do iPhone ou do Mac vem com ele separado,
/// e a busca não o acharia) e o limite em caracteres Unicode, dos quais um emoji pode usar vários.
public enum PlainText {
    /// O limite do assunto de um envelope.
    public static let subject = 100

    public static func composed(_ text: String) -> String { text.precomposedStringWithCanonicalMapping }

    public static func count(_ text: String) -> Int { composed(text).unicodeScalars.count }

    /// O começo do texto que cabe no limite, sem partir uma letra nem um emoji.
    public static func limited(_ text: String, to limit: Int) -> String {
        guard count(text) > limit else { return text }
        var fits = ""
        var used = 0
        for letter in text {
            used += count(String(letter))
            if used > limit { break }
            fits.append(letter)
        }
        return fits
    }

    /// As mensagens do servidor são as do site, que falam no plano da conta; o app do iPhone não fala (regra 3.1.3 da App
    /// Store). Um arquivo ou um assunto com "plano" no nome fica como está.
    public static func withoutPlan(_ text: String) -> String {
        [
            (#" ?Veja em Configurações › Plano e cobrança\."#, ""),
            (#"\bfazem parte do plano [^.]+\."#, "não estão disponíveis para esta conta."),
            (#"\bfaz parte do plano [^.]+\."#, "não está disponível para esta conta."),
            (#"\b(inclu[ií]d|liberad)[oa]s? no (seu )?plano\b"#, "disponível para esta conta"),
            (#"\bno seu plano\b"#, "para esta conta"),
            (#" do (seu )?plano (?=(foi atingido|atingido|acabou|não comporta)\b)"#, " "),
        ].reduce(text) { $0.replacingOccurrences(of: $1.0, with: $1.1, options: [.regularExpression, .caseInsensitive]) }
    }
}

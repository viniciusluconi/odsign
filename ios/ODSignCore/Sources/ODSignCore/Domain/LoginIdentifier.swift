import Foundation

/// Campo único da entrada: e-mail ou número de telefone (docs/modulos/login-telefone.md), com as regras do site
/// (`resources/js/lib/loginId.ts`).
public enum LoginIdentifier {
    /// Telefone é o que só tem números e a pontuação deles; qualquer outra coisa (letra, "@", "_") é e-mail.
    public static func isPhone(_ value: String) -> Bool {
        value.contains(where: \.isASCIIDigit) && value.allSatisfy { $0.isASCIIDigit || $0.isWhitespace || "()+.-".contains($0) }
    }

    /// O que falta no campo, ou nulo.
    public static func problem(_ value: String, phones: Bool) -> String? {
        if phones && isPhone(value) {
            return PhoneNumber.normalize(value) == nil ? "Informe um número de telefone válido, com DDD." : nil
        }
        if EmailAddress.isValid(value) { return nil }
        return phones ? "Informe um e-mail ou um número de telefone com DDD." : "Informe um e-mail válido."
    }

    /// Máscara de telefone enquanto só há números, sem atrapalhar o e-mail que começa com eles: na primeira letra (ou no ponto
    /// e no hífen que a pessoa digita), a máscara sai e o texto fica como foi digitado ("(20) 24" + "-" vira "2024-").
    public static func typing(_ next: String, previous: String) -> String {
        // Só a máscara abre parênteses no começo.
        let masked = previous.hasPrefix("(")
        guard isPhone(next) else {
            guard masked, next.contains("(") else { return next }
            let plain = next.filter { !$0.isWhitespace && $0 != "(" && $0 != ")" }
            return previous.contains("-") ? withoutMaskDash(plain) : plain
        }
        if next.trimmingCharacters(in: .whitespaces).hasPrefix("+") { return PhoneNumber.typing(next, previous: previous) }
        if next.count > previous.count, let last = next.last, last == "." || last == "-" {
            return (masked ? next.filter(\.isASCIIDigit) : String(next.dropLast())) + String(last)
        }
        if !masked && previous.contains(where: { $0 == "." || $0 == "-" }) { return next }
        // Mais de 11 números ficam como foram digitados, também com o 55 na frente (que vale como telefone): ainda pode ser o
        // começo de um e-mail, e a máscara tiraria o 55 dele.
        let digits = next.filter(\.isASCIIDigit)
        return digits.count > 11 ? digits : PhoneNumber.typing(next, previous: previous)
    }

    /// Tira o traço que a máscara pôs entre dois números; o que a pessoa digitou depois dele fica.
    private static func withoutMaskDash(_ text: String) -> String {
        let chars = Array(text)
        guard let index = chars.indices.first(where: { chars[$0] == "-" && $0 > 0 && $0 + 1 < chars.count && chars[$0 - 1].isASCIIDigit && chars[$0 + 1].isASCIIDigit }) else { return text }
        return String(chars[..<index] + chars[(index + 1)...])
    }
}

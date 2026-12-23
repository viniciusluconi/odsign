import Foundation

/// Celular como o servidor guarda (`App\Support\Phone`): só dígitos com o código do país. Sem "+" na frente, o número é
/// tratado como brasileiro (DDD + 8 ou 9 dígitos ganham o 55).
public enum PhoneNumber {
    /// Dígitos com DDI ou nil quando o número não é válido.
    public static func normalize(_ input: String?) -> String? {
        let raw = (input ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
        guard !raw.isEmpty else { return nil }
        let international = raw.hasPrefix("+") || raw.hasPrefix("00")
        var digits = raw.filter(\.isASCIIDigit)
        if raw.hasPrefix("00") {
            digits = String(digits.dropFirst(2))
        }
        if !international {
            while digits.hasPrefix("0") {
                digits.removeFirst()
            }
            if digits.count == 10 || digits.count == 11 {
                digits = "55" + digits
            }
        }
        if digits.hasPrefix("55") && digits.count >= 12 {
            let national = String(digits.dropFirst(2))
            return isBrazilian(national) ? digits : nil
        }
        guard international, let first = digits.first, first != "0", (8...15).contains(digits.count) else {
            return nil
        }
        return digits
    }

    /// DDD de 11 a 99 + 8 dígitos (fixo ou celular antigo) ou 9 dígitos começando com 9 (celular).
    static func isBrazilian(_ national: String) -> Bool {
        let chars = Array(national)
        guard chars.count == 10 || chars.count == 11, chars.allSatisfy(\.isASCIIDigit) else { return false }
        guard chars[0] != "0", chars[1] != "0" else { return false }
        return chars.count == 10 || chars[2] == "9"
    }

    /// +55 11 98765-4321 (outros países: +DDI e o restante).
    public static func format(_ digits: String?) -> String {
        let d = (digits ?? "").filter(\.isASCIIDigit)
        guard !d.isEmpty else { return "" }
        if d.hasPrefix("55") && (d.count == 12 || d.count == 13) {
            let ddd = d.dropFirst(2).prefix(2)
            let local = d.dropFirst(4)
            return "+55 \(ddd) \(local.dropLast(4))-\(local.suffix(4))"
        }
        return "+" + d
    }

    /// O número guardado (dígitos com o código do país) no campo: o brasileiro com a máscara e o de outro país com o "+",
    /// senão ele seria lido como brasileiro ao salvar ou enviar (o phoneFieldValue do site).
    public static func editable(_ stored: String?) -> String {
        let d = (stored ?? "").filter(\.isASCIIDigit)
        guard !d.isEmpty else { return "" }
        if d.hasPrefix("55") && (d.count == 12 || d.count == 13) {
            return typing(String(d.dropFirst(2)))
        }
        return "+" + d
    }

    /// O que vai ao servidor, com o "+" e o código do país. O que não é válido vai como está: ele recusa, em vez de sumir.
    public static func sendable(_ typed: String) -> String? {
        if let digits = normalize(typed) {
            return "+" + digits
        }
        let text = typed.trimmingCharacters(in: .whitespacesAndNewlines)
        return text.isEmpty ? nil : text
    }

    /// A máscara enquanto a pessoa corrige o número. No fim dele, a de sempre. No meio, o que ela digitou fica como está: trocar o
    /// texto levaria o cursor do iPhone para o fim, e a tecla seguinte cairia lá. Com o celular completo, o algarismo a mais no
    /// meio é ignorado, sem empurrar o último para fora.
    public static func typing(_ input: String, previous: String) -> String {
        let digits = input.filter(\.isASCIIDigit), before = previous.filter(\.isASCIIDigit)
        let atTheEnd = input.hasPrefix(previous) || previous.hasPrefix(input)
        let keepsTheEnd = input.last?.isASCIIDigit ?? false && input.last == previous.last
        guard !atTheEnd, keepsTheEnd, input.allSatisfy({ $0.isASCIIDigit || "() -".contains($0) }) else { return typing(input) }
        if digits.count <= 11 { return input }
        return digits.count == 12 && before.count == 11 ? previous : typing(input)
    }

    /// Máscara enquanto a pessoa digita: (11) 98765-4321; com "+" na frente (outro país), só os dígitos.
    public static func typing(_ input: String) -> String {
        let digits = input.filter(\.isASCIIDigit)
        if input.trimmingCharacters(in: .whitespaces).hasPrefix("+") {
            return "+" + digits
        }
        // Colou com o 55 na frente (5511987654321): fica no formato nacional, como no site. No campo já com a máscara,
        // "(55) 99123-4567" é o DDD 55: o dígito a mais é só ignorado, em vez de virar outro número. Tecla a tecla, 5511987654321
        // também passa por essa máscara, mas não como celular: "(55) 1198", ou "(55) 9198" nos DDDs de 91 a 99.
        let masked = input.range(of: #"^\(55\) 9[0-9][0-8][0-9]"#, options: .regularExpression) != nil
        let d = String((digits.count > 11 && digits.hasPrefix("55") && !masked ? String(digits.dropFirst(2)) : digits).prefix(11))
        switch d.count {
        case 0: return ""
        case 1...2: return "(\(d)"
        case 3...6: return "(\(d.prefix(2))) \(d.dropFirst(2))"
        case 7...10: return "(\(d.prefix(2))) \(d.dropFirst(2).prefix(4))-\(d.dropFirst(6))"
        default: return "(\(d.prefix(2))) \(d.dropFirst(2).prefix(5))-\(d.dropFirst(7))"
        }
    }
}

extension Character {
    var isASCIIDigit: Bool { ("0"..."9").contains(self) }
}

/// Validação simples de e-mail (a definitiva é a do servidor).
public enum EmailAddress {
    public static func isValid(_ input: String?) -> Bool {
        let text = (input ?? "").trimmingCharacters(in: .whitespacesAndNewlines)
        guard text.count <= 190, !text.contains(" ") else { return false }
        let parts = text.split(separator: "@", omittingEmptySubsequences: false)
        guard parts.count == 2, !parts[0].isEmpty else { return false }
        let domain = parts[1]
        guard let dot = domain.lastIndex(of: "."), dot != domain.startIndex else { return false }
        return domain[domain.index(after: dot)...].count >= 2
    }
}

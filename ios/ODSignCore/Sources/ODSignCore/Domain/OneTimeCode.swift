import Foundation

/// O código digitado nas caixas. O cursor não aparece nelas, então cada algarismo entra no fim e apagar tira o último, também
/// depois de um toque no meio; colar um código inteiro troca o que havia.
public enum OneTimeCode {
    public static func typed(_ input: String, previous: String, length: Int) -> String {
        let digits = Array(input.filter(\.isASCIIDigit)), before = Array(previous)
        let start = zip(digits, before).prefix { $0 == $1 }.count
        let end = zip(digits.dropFirst(start).reversed(), before.dropFirst(start).reversed()).prefix { $0 == $1 }.count
        let added = digits[start..<(digits.count - end)]
        let removed = before.count - start - end
        if added.count >= length { return String(added.prefix(length)) }
        if added.isEmpty { return String(before.dropLast(removed)) }
        return String((removed > 0 ? digits : before + added).prefix(length))
    }
}

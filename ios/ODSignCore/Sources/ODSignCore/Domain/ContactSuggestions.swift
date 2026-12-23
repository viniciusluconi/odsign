import Foundation

/// Os contatos da conta sugeridos ao digitar o nome em Preparar, com as regras do site (docs/modulos/contacts.md): todas as
/// palavras digitadas no nome, em qualquer ordem e sem diferença de acentos, e antes os que começam com o texto.
public enum ContactSuggestions {
    public static let limit = 5

    /// Dos contatos que a busca trouxe, os que servem para este texto. Com número, @, ponto ou _, vale o que a busca achou pelo
    /// e-mail ou pelo celular.
    public static func best(_ contacts: [Contact], for text: String) -> [Contact] {
        let typed = simple(text)
        guard typed.count >= 2 else { return [] }
        let byName = !typed.contains { $0.isNumber || "@._".contains($0) }
        let words = typed.split(separator: " ")
        let found = contacts.map { ($0, simple($0.name)) }.filter { _, name in !byName || words.allSatisfy(name.contains) }
        let ranked = found.enumerated().sorted { a, b in
            (rank(a.element.1, typed), a.offset) < (rank(b.element.1, typed), b.offset)
        }
        return ranked.prefix(limit).map(\.element.0)
    }

    private static func rank(_ name: String, _ typed: String) -> Int {
        name.hasPrefix(typed) ? 0 : (name.contains(" " + typed) ? 1 : 2)
    }

    /// Em minúsculas, sem acentos e com um espaço só entre as palavras.
    private static func simple(_ text: String) -> String {
        text.folding(options: [.diacriticInsensitive, .caseInsensitive], locale: Locale(identifier: "pt_BR"))
            .split(whereSeparator: \.isWhitespace).joined(separator: " ")
    }
}

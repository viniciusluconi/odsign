import Foundation

/// Datas e tamanhos em português do Brasil, no fuso de Brasília por padrão (como o site).
public enum Formatting {
    public static var timeZone = TimeZone(identifier: "America/Sao_Paulo") ?? .current

    static var calendar: Calendar {
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = timeZone
        calendar.locale = Locale(identifier: "pt_BR")
        return calendar
    }

    static func formatter(_ format: String) -> DateFormatter {
        let formatter = DateFormatter()
        formatter.locale = Locale(identifier: "pt_BR")
        formatter.timeZone = timeZone
        formatter.dateFormat = format
        return formatter
    }

    /// 13/11/2026
    public static func date(_ date: Date?) -> String {
        guard let date else { return "—" }
        return formatter("dd/MM/yyyy").string(from: date)
    }

    /// 13/11/2026 às 14:05
    public static func dateTime(_ date: Date?) -> String {
        guard let date else { return "—" }
        return formatter("dd/MM/yyyy 'às' HH:mm").string(from: date)
    }

    /// agora, há 5 min, há 3 h, ontem, há 3 dias e, depois de uma semana, a data.
    public static func relative(_ date: Date?, now: Date = Date()) -> String {
        guard let date else { return "" }
        let seconds = now.timeIntervalSince(date)
        if seconds < 60 {
            return "agora"
        }
        if seconds < 3600 {
            return "há \(Int(seconds / 60)) min"
        }
        let days = calendar.dateComponents([.day], from: calendar.startOfDay(for: date), to: calendar.startOfDay(for: now)).day ?? 0
        if days == 0 {
            return "há \(Int(seconds / 3600)) h"
        }
        if days == 1 {
            return "ontem"
        }
        if days < 7 {
            return "há \(days) dias"
        }
        return self.date(date)
    }

    /// Prazo do envelope: "Expira hoje", "Expira amanhã", "Expira em 3 dias", "Expira em 20/12/2026" ou "Expirou".
    public static func expiry(_ date: Date?, now: Date = Date()) -> String? {
        guard let date else { return nil }
        if date < now {
            return "Expirou em \(self.date(date))"
        }
        let days = calendar.dateComponents([.day], from: calendar.startOfDay(for: now), to: calendar.startOfDay(for: date)).day ?? 0
        switch days {
        case 0: return "Expira hoje"
        case 1: return "Expira amanhã"
        case 2...7: return "Expira em \(days) dias"
        default: return "Expira em \(self.date(date))"
        }
    }

    /// Prazo curto, para destacar: verdadeiro se expira em até 7 dias.
    public static func isExpiringSoon(_ date: Date?, now: Date = Date()) -> Bool {
        guard let date, date >= now else { return false }
        return date.timeIntervalSince(now) <= 7 * 24 * 3600
    }

    /// 850 KB, 1,2 MB
    public static func fileSize(_ bytes: Int?) -> String {
        guard let bytes, bytes > 0 else { return "" }
        if bytes < 1024 * 1024 {
            return "\(max(1, bytes / 1024)) KB"
        }
        let mb = Double(bytes) / 1024 / 1024
        let text = String(format: "%.1f", mb).replacingOccurrences(of: ".", with: ",")
        return "\(text) MB"
    }

    /// "1 página", "3 páginas"
    public static func pages(_ count: Int?) -> String {
        guard let count, count > 0 else { return "" }
        return count == 1 ? "1 página" : "\(count) páginas"
    }

    /// 14:05
    public static func time(_ date: Date?) -> String {
        guard let date else { return "" }
        return formatter("HH:mm").string(from: date)
    }

    /// Chave do dia no fuso de Brasília (2026-12-02), para agrupar as mensagens por dia.
    public static func dayKey(_ date: Date?) -> String {
        guard let date else { return "" }
        return formatter("yyyy-MM-dd").string(from: date)
    }

    /// Separador de dia da conversa, como o do WhatsApp: "Hoje", "Ontem", o dia da semana nos últimos 7 dias e, antes, a data.
    public static func chatDay(_ date: Date?, now: Date = Date()) -> String {
        guard let date else { return "" }
        let days = calendar.dateComponents([.day], from: calendar.startOfDay(for: date), to: calendar.startOfDay(for: now)).day ?? 0
        switch days {
        case 0: return "Hoje"
        case 1: return "Ontem"
        case 2...6: return formatter("EEEE").string(from: date).capitalized(with: Locale(identifier: "pt_BR"))
        default: return self.date(date)
        }
    }

    /// Duração de áudio: 0:07, 1:32, 12:05.
    public static func duration(_ seconds: Double) -> String {
        let total = max(0, Int(seconds.rounded(.down)))
        return "\(total / 60):" + String(format: "%02d", total % 60)
    }

    /// Número com uma casa decimal e vírgula, sem o ",0": 43,9; 7; 192,7.
    public static func decimal(_ value: Double) -> String {
        let rounded = (value * 10).rounded() / 10
        if rounded == rounded.rounded() {
            return String(Int(rounded))
        }
        return String(format: "%.1f", rounded).replacingOccurrences(of: ".", with: ",")
    }

    /// Número no ícone da aba e do app: até 99, depois "99+".
    public static func badge(_ count: Int) -> String? {
        count <= 0 ? nil : (count > 99 ? "99+" : String(count))
    }
}

import ODSignCore
import SwiftUI
import UIKit

// Conversa do Atendimento no visual do WhatsApp do iPhone: fundo bege com desenhos sutis, balões com cauda no primeiro de
// uma sequência, hora e checks dentro do balão, separadores de dia e registros do atendimento em pílulas.

/// Linha da conversa: separador de dia, registro do atendimento ou mensagem (com a cauda quando abre uma sequência).
enum SupportChatRow: Identifiable {
    case day(key: String, label: String)
    case event(SupportItem)
    case message(SupportItem, tail: Bool)

    var id: String {
        switch self {
        case .day(let key, _): return "day-\(key)"
        case .event(let item): return item.key
        case .message(let item, _): return item.key
        }
    }

    /// Agrupa as mensagens por dia (no fuso de Brasília) e marca a cauda no primeiro balão de cada lado.
    static func rows(_ items: [SupportItem], now: Date = Date()) -> [SupportChatRow] {
        var rows: [SupportChatRow] = []
        var lastDay: String?
        var lastSide: SupportItem.Kind?
        for item in items {
            let day = Formatting.dayKey(item.at)
            if !day.isEmpty, day != lastDay {
                rows.append(.day(key: day, label: Formatting.chatDay(item.at, now: now)))
                lastDay = day
                lastSide = nil
            }
            switch item.itemKind {
            case .event:
                rows.append(.event(item))
                lastSide = nil
            case .received, .sent:
                rows.append(.message(item, tail: lastSide != item.itemKind))
                lastSide = item.itemKind
            }
        }
        return rows
    }
}

/// Fundo da conversa: o bege do WhatsApp com desenhos pequenos em linha fina (feitos aqui, sem imagem de terceiros).
struct ChatWallpaper: View {
    var body: some View {
        Canvas { context, size in
            context.fill(Path(CGRect(origin: .zero, size: size)), with: .color(Theme.chatWallpaper))
            let step: CGFloat = 54
            var row = 0
            var y: CGFloat = 14
            while y < size.height + step {
                var x: CGFloat = row.isMultiple(of: 2) ? 14 : 41
                var column = 0
                while x < size.width + step {
                    let shape = Self.doodle((row * 3 + column) % 5, at: CGPoint(x: x, y: y))
                    context.stroke(shape, with: .color(Theme.chatDoodle.opacity(0.55)), style: StrokeStyle(lineWidth: 1.1, lineCap: .round, lineJoin: .round))
                    x += step
                    column += 1
                }
                y += step
                row += 1
            }
        }
        .accessibilityHidden(true)
    }

    /// Cinco desenhos: círculo, balãozinho, estrela de quatro pontas, coração e um traço ondulado.
    static func doodle(_ kind: Int, at p: CGPoint) -> Path {
        var path = Path()
        switch kind {
        case 0:
            path.addEllipse(in: CGRect(x: p.x - 5, y: p.y - 5, width: 10, height: 10))
        case 1:
            path.addRoundedRect(in: CGRect(x: p.x - 7, y: p.y - 5, width: 14, height: 9), cornerSize: CGSize(width: 3, height: 3))
            path.move(to: CGPoint(x: p.x - 3, y: p.y + 4))
            path.addLine(to: CGPoint(x: p.x - 5, y: p.y + 7))
            path.addLine(to: CGPoint(x: p.x, y: p.y + 4))
        case 2:
            path.move(to: CGPoint(x: p.x, y: p.y - 6))
            path.addQuadCurve(to: CGPoint(x: p.x + 6, y: p.y), control: CGPoint(x: p.x + 1, y: p.y - 1))
            path.addQuadCurve(to: CGPoint(x: p.x, y: p.y + 6), control: CGPoint(x: p.x + 1, y: p.y + 1))
            path.addQuadCurve(to: CGPoint(x: p.x - 6, y: p.y), control: CGPoint(x: p.x - 1, y: p.y + 1))
            path.addQuadCurve(to: CGPoint(x: p.x, y: p.y - 6), control: CGPoint(x: p.x - 1, y: p.y - 1))
        case 3:
            path.move(to: CGPoint(x: p.x, y: p.y + 5))
            path.addCurve(to: CGPoint(x: p.x, y: p.y - 3), control1: CGPoint(x: p.x - 8, y: p.y), control2: CGPoint(x: p.x - 4, y: p.y - 7))
            path.addCurve(to: CGPoint(x: p.x, y: p.y + 5), control1: CGPoint(x: p.x + 4, y: p.y - 7), control2: CGPoint(x: p.x + 8, y: p.y))
        default:
            path.move(to: CGPoint(x: p.x - 7, y: p.y))
            path.addQuadCurve(to: CGPoint(x: p.x, y: p.y), control: CGPoint(x: p.x - 3.5, y: p.y - 5))
            path.addQuadCurve(to: CGPoint(x: p.x + 7, y: p.y), control: CGPoint(x: p.x + 3.5, y: p.y + 5))
        }
        return path
    }
}

/// Cauda do balão, para fora do canto de cima (à direita nas enviadas, à esquerda nas recebidas).
struct BubbleTail: Shape {
    let outgoing: Bool

    func path(in rect: CGRect) -> Path {
        var path = Path()
        if outgoing {
            path.move(to: CGPoint(x: rect.maxX - 6, y: rect.minY))
            path.addLine(to: CGPoint(x: rect.maxX + 7, y: rect.minY))
            path.addQuadCurve(to: CGPoint(x: rect.maxX, y: rect.minY + 11), control: CGPoint(x: rect.maxX + 1.5, y: rect.minY + 2.5))
            path.addLine(to: CGPoint(x: rect.maxX, y: rect.minY + 8))
        } else {
            path.move(to: CGPoint(x: rect.minX + 6, y: rect.minY))
            path.addLine(to: CGPoint(x: rect.minX - 7, y: rect.minY))
            path.addQuadCurve(to: CGPoint(x: rect.minX, y: rect.minY + 11), control: CGPoint(x: rect.minX - 1.5, y: rect.minY + 2.5))
            path.addLine(to: CGPoint(x: rect.minX, y: rect.minY + 8))
        }
        path.closeSubpath()
        return path
    }
}

/// Fundo do balão: cantos de 8 (o de cima, reto quando tem a cauda) e sombra bem leve.
struct BubbleBackground: View {
    let outgoing: Bool
    let tail: Bool
    let fill: Color

    var body: some View {
        ZStack {
            UnevenRoundedRectangle(
                topLeadingRadius: tail && !outgoing ? 0 : 8,
                bottomLeadingRadius: 8,
                bottomTrailingRadius: 8,
                topTrailingRadius: tail && outgoing ? 0 : 8,
                style: .continuous
            )
            .fill(fill)
            if tail {
                BubbleTail(outgoing: outgoing).fill(fill)
            }
        }
        .compositingGroup()
        .shadow(color: Color.black.opacity(0.13), radius: 0.5, x: 0, y: 1)
    }
}

/// Um check do WhatsApp (traço fino com as pontas arredondadas).
struct CheckmarkShape: Shape {
    func path(in rect: CGRect) -> Path {
        var path = Path()
        path.move(to: CGPoint(x: rect.minX, y: rect.minY + rect.height * 0.55))
        path.addLine(to: CGPoint(x: rect.minX + rect.width * 0.34, y: rect.maxY))
        path.addLine(to: CGPoint(x: rect.maxX, y: rect.minY))
        return path
    }
}

/// Checks do envio: relógio na fila, um check cinza enviado, dois cinza entregue, dois azuis lido, erro vermelho na falha.
struct DeliveryTicks: View {
    let delivery: SupportDelivery

    var body: some View {
        Group {
            switch delivery {
            case .pending:
                Image(systemName: "clock").font(.system(size: 10, weight: .semibold))
                    .foregroundStyle(Theme.chatMeta)
            case .sent:
                CheckmarkShape()
                    .stroke(Theme.chatMeta, style: StrokeStyle(lineWidth: 1.4, lineCap: .round, lineJoin: .round))
                    .frame(width: 10, height: 8)
                    .frame(width: 16, alignment: .leading)
            case .delivered, .read:
                let color = delivery == .read ? Theme.chatRead : Theme.chatMeta
                ZStack(alignment: .leading) {
                    CheckmarkShape()
                        .stroke(color, style: StrokeStyle(lineWidth: 1.4, lineCap: .round, lineJoin: .round))
                        .frame(width: 10, height: 8)
                    CheckmarkShape()
                        .stroke(color, style: StrokeStyle(lineWidth: 1.4, lineCap: .round, lineJoin: .round))
                        .frame(width: 10, height: 8)
                        .offset(x: 5)
                }
                .frame(width: 16, alignment: .leading)
            case .failed:
                Image(systemName: "exclamationmark.circle.fill").font(.system(size: 12))
                    .foregroundStyle(Theme.chatError)
            }
        }
        .accessibilityElement()
        .accessibilityLabel(Self.label(delivery))
    }

    static func label(_ delivery: SupportDelivery) -> String {
        switch delivery {
        case .pending: return "Na fila"
        case .sent: return "Enviada"
        case .delivered: return "Entregue"
        case .read: return "Lida"
        case .failed: return "Falhou"
        }
    }
}

/// Separador de dia ("Hoje", "Ontem", a data) em pílula clara (escura no modo escuro) no centro.
struct ChatDayPill: View {
    let label: String

    var body: some View {
        Text(label)
            .font(.caption.weight(.medium))
            .foregroundStyle(Theme.chatSystemText)
            .padding(.horizontal, 12)
            .padding(.vertical, 5)
            .background(Capsule().fill(Theme.chatPill))
            .shadow(color: Color.black.opacity(0.08), radius: 0.5, x: 0, y: 1)
            .frame(maxWidth: .infinity)
            .padding(.vertical, 6)
            .accessibilityAddTraits(.isHeader)
    }
}

/// Registro do atendimento (assumiu, devolveu...) e avisos da conversa, em amarelo claro no centro.
struct ChatSystemPill: View {
    let text: String
    var time: Date?

    var body: some View {
        Text(text)
            .font(.footnote)
            .foregroundStyle(Theme.chatSystemText)
            .multilineTextAlignment(.center)
            .padding(.horizontal, 12)
            .padding(.vertical, 6)
            .background(RoundedRectangle(cornerRadius: 8, style: .continuous).fill(Theme.chatSystem))
            .shadow(color: Color.black.opacity(0.06), radius: 0.5, x: 0, y: 1)
            .frame(maxWidth: .infinity)
            .padding(.horizontal, 24)
            .padding(.vertical, 2)
            .accessibilityLabel(time.map { "\(text), \(Formatting.dateTime($0))" } ?? text)
    }
}

/// Balão de mensagem: recebida branca à esquerda; da equipe, automática ou aviso em verde-claro à direita (as que não são
/// da equipe com o rótulo pequeno). Hora e checks dentro do balão, embaixo à direita.
struct SupportMessageBubble: View {
    let item: SupportItem
    let tail: Bool
    let store: SupportMediaStore
    /// Nome de quem usa o app: a mensagem da equipe mostra o nome só quando é de outra pessoa.
    let myName: String?

    private var outgoing: Bool { item.itemKind == .sent }

    var body: some View {
        HStack(spacing: 0) {
            if outgoing { Spacer(minLength: 56) }
            content
                .padding(.horizontal, 8)
                .padding(.top, 6)
                .padding(.bottom, 6)
                .background(BubbleBackground(outgoing: outgoing, tail: tail, fill: outgoing ? Theme.chatOutgoing : Theme.chatIncoming))
            if !outgoing { Spacer(minLength: 56) }
        }
        .padding(.horizontal, 8)
        .padding(.top, tail ? 6 : 0)
    }

    /// Rótulo pequeno acima do texto: "Resposta automática" e os avisos; o nome de outro membro da equipe.
    private var caption: String? {
        guard outgoing else { return nil }
        if item.source == "team" {
            guard let label = item.label, !label.isEmpty, label != myName else { return nil }
            return label
        }
        if let label = item.label, !label.isEmpty { return label }
        return "Resposta automática"
    }

    @ViewBuilder
    private var content: some View {
        VStack(alignment: .leading, spacing: 4) {
            if let caption {
                Text(caption)
                    .font(.caption.weight(.medium))
                    .foregroundStyle(item.source == "team" ? Theme.chatGreen : Theme.chatMeta)
            }
            if let media = item.media {
                SupportMediaView(item: item, media: media, store: store, outgoing: outgoing)
            }
            if let text = item.caption {
                // O espaço invisível no fim guarda o lugar da hora na última linha, como no WhatsApp.
                Text("\(text)\(Text(metaSpacer).font(.caption2))")
                    .font(.body)
                    .foregroundStyle(Theme.chatText)
                    .fixedSize(horizontal: false, vertical: true)
                    .textSelection(.enabled)
                    .overlay(alignment: .bottomTrailing) { meta }
            } else if item.media == nil {
                Text("\(item.displayText)\(Text(metaSpacer).font(.caption2))")
                    .font(.body.italic())
                    .foregroundStyle(Theme.chatMeta)
                    .overlay(alignment: .bottomTrailing) { meta }
            } else {
                HStack {
                    Spacer(minLength: 0)
                    meta
                }
            }
            if item.failed {
                Text(item.error.flatMap { $0.isEmpty ? nil : $0 } ?? "A mensagem não foi enviada.")
                    .font(.footnote)
                    .foregroundStyle(Theme.chatError)
                    .fixedSize(horizontal: false, vertical: true)
            }
        }
        .accessibilityElement(children: .combine)
    }

    /// Espaços sem quebra do tamanho da hora (e dos checks, nas enviadas).
    private var metaSpacer: String {
        String(repeating: "\u{00A0}", count: outgoing ? 22 : 16)
    }

    private var meta: some View {
        HStack(spacing: 3) {
            Text(Formatting.time(item.at))
                .font(Font.caption2)
                .foregroundStyle(Theme.chatMeta)
            if outgoing {
                DeliveryTicks(delivery: item.delivery)
            }
        }
        .padding(.bottom, -2)
    }
}

/// Arquivo dentro do balão: player da mensagem de voz, miniatura da imagem, documento ou vídeo, localização ou o erro.
struct SupportMediaView: View {
    let item: SupportItem
    let media: SupportMedia
    let store: SupportMediaStore
    let outgoing: Bool
    @Environment(AppModel.self) private var app
    @Environment(\.openURL) private var openURL

    var body: some View {
        if let error = media.error, !error.isEmpty, media.kind != .location {
            HStack(alignment: .top, spacing: 8) {
                Image(systemName: "exclamationmark.circle").font(.subheadline)
                    .foregroundStyle(Theme.chatMeta)
                Text("\(media.displayName): \(error)")
                    .font(.footnote)
                    .foregroundStyle(Theme.chatMeta)
                    .fixedSize(horizontal: false, vertical: true)
            }
            .frame(maxWidth: 260, alignment: .leading)
        } else {
            switch media.kind {
            case .audio:
                SupportAudioView(item: item, media: media, store: store, outgoing: outgoing)
            case .image:
                SupportImageView(item: item, store: store)
            case .location:
                Button {
                    if let url = media.locationURL { openURL(url) }
                } label: {
                    fileRow(symbol: "mappin.circle.fill", title: "Localização", detail: "Abrir no mapa")
                }
                .buttonStyle(.plain)
            case .video, .document, .other:
                Button {
                    guard media.isAvailable else { return }
                    Task {
                        if let message = await store.open(key: item.key, fallbackName: media.displayName, api: app.api) {
                            app.toast = Toast(message: message, isError: true)
                        }
                    }
                } label: {
                    fileRow(symbol: media.kind == .video ? "play.rectangle.fill" : "doc.text.fill", title: media.displayName, detail: [media.kind == .video ? "Vídeo" : nil, Formatting.fileSize(media.size).isEmpty ? nil : Formatting.fileSize(media.size)].compactMap { $0 }.joined(separator: " · "))
                }
                .buttonStyle(.plain)
                .disabled(!media.isAvailable)
            }
        }
    }

    private func fileRow(symbol: String, title: String, detail: String) -> some View {
        HStack(spacing: 10) {
            ZStack {
                if store.loadingKey == item.key {
                    ProgressView().tint(Theme.chatMeta)
                } else {
                    Image(systemName: symbol)
                        .font(.title3)
                        .foregroundStyle(Theme.chatMeta)
                }
            }
            .frame(width: 40, height: 40)
            .background(RoundedRectangle(cornerRadius: 6, style: .continuous).fill(Color.primary.opacity(0.06)))
            VStack(alignment: .leading, spacing: 2) {
                Text(title)
                    .font(.subheadline.weight(.semibold))
                    .foregroundStyle(Theme.chatText)
                    .lineLimit(2)
                if !detail.isEmpty {
                    Text(detail)
                        .font(.footnote)
                        .foregroundStyle(Theme.chatMeta)
                }
            }
            Spacer(minLength: 0)
        }
        .padding(6)
        .frame(width: 240)
        .background(RoundedRectangle(cornerRadius: 6, style: .continuous).fill(Color.primary.opacity(0.05)))
        .contentShape(Rectangle())
    }
}

/// Player do WhatsApp: botão redondo de play/pausa, onda com o andamento e a duração; na mensagem de voz, o microfone
/// verde ao lado.
struct SupportAudioView: View {
    let item: SupportItem
    let media: SupportMedia
    let store: SupportMediaStore
    let outgoing: Bool
    @Environment(AppModel.self) private var app

    private var isCurrent: Bool { store.playingKey == item.key }

    var body: some View {
        HStack(spacing: 10) {
            if media.voice {
                ZStack(alignment: .bottomTrailing) {
                    Circle()
                        .fill(outgoing ? Theme.chatGreen.opacity(0.18) : Theme.chatMeta.opacity(0.15))
                        .frame(width: 40, height: 40)
                    Image(systemName: "mic.fill").font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(Theme.chatGreen)
                        .padding(2)
                }
                .accessibilityHidden(true)
            }
            Button {
                Task {
                    if let message = await store.toggle(key: item.key, api: app.api) {
                        app.toast = Toast(message: message, isError: true)
                    }
                }
            } label: {
                ZStack {
                    if store.loadingKey == item.key {
                        ProgressView().tint(Theme.chatMeta)
                    } else {
                        Image(systemName: isCurrent && store.isPlaying ? "pause.fill" : "play.fill").font(.system(size: 26))
                            .foregroundStyle(Theme.chatMeta)
                    }
                }
                .frame(width: 36, height: 36)
                .contentShape(Circle())
            }
            .buttonStyle(.plain)
            .disabled(!media.isAvailable)
            .accessibilityLabel(isCurrent && store.isPlaying ? "Pausar" : "Ouvir \(media.displayName.lowercased())")
            VStack(alignment: .leading, spacing: 4) {
                Waveform(seed: item.key, progress: isCurrent ? store.progress : 0, played: outgoing ? Theme.chatGreen : Theme.chatRead)
                    .frame(height: 22)
                Text(durationText)
                    .font(Font.caption2.monospacedDigit())
                    .foregroundStyle(Theme.chatMeta)
            }
        }
        .frame(width: media.voice ? 250 : 210)
        .task(id: item.key) {
            await store.prepareAudio(key: item.key, size: media.size, api: app.api)
        }
    }

    private var durationText: String {
        guard let total = store.durations[item.key] else {
            return Formatting.fileSize(media.size)
        }
        return Formatting.duration(isCurrent && store.progress > 0 ? total * store.progress : total)
    }
}

/// Onda do áudio (desenho fixo por mensagem, como a do WhatsApp), preenchida até o andamento.
struct Waveform: View {
    let seed: String
    let progress: Double
    let played: Color

    private var heights: [CGFloat] {
        var value = UInt64(5381)
        for byte in seed.utf8 {
            value = (value &* 33) &+ UInt64(byte)
        }
        return (0..<28).map { _ in
            value = value &* 6364136223846793005 &+ 1442695040888963407
            return 0.25 + CGFloat((value >> 33) % 75) / 100
        }
    }

    var body: some View {
        GeometryReader { proxy in
            let bars = heights
            let width = proxy.size.width / CGFloat(bars.count)
            HStack(alignment: .center, spacing: 0) {
                ForEach(Array(bars.enumerated()), id: \.offset) { index, height in
                    Capsule()
                        .fill(Double(index) / Double(bars.count) < progress ? played : Theme.chatMeta.opacity(0.45))
                        .frame(width: max(1.5, width - 2), height: max(3, proxy.size.height * height))
                        .frame(width: width)
                }
            }
            .frame(maxHeight: .infinity)
        }
        .accessibilityElement()
        .accessibilityLabel("Andamento")
        .accessibilityValue("\(Int((progress * 100).rounded())) por cento")
    }
}

/// Miniatura da imagem no balão (baixada pela rota do app), que abre em tela cheia.
struct SupportImageView: View {
    let item: SupportItem
    let store: SupportMediaStore
    @Environment(AppModel.self) private var app
    @State private var image: UIImage?
    @State private var failed = false
    @State private var fullScreen = false

    var body: some View {
        Button {
            if image != nil { fullScreen = true }
        } label: {
            ZStack {
                Rectangle().fill(Color.primary.opacity(0.06))
                if let image {
                    Image(uiImage: image)
                        .resizable()
                        .scaledToFill()
                } else if failed {
                    Text("Não foi possível carregar a imagem.")
                        .font(.footnote)
                        .foregroundStyle(Theme.chatMeta)
                        .multilineTextAlignment(.center)
                        .padding(12)
                } else {
                    ProgressView().tint(Theme.chatMeta)
                }
            }
            .frame(width: 240, height: 240)
            .clipShape(RoundedRectangle(cornerRadius: 6, style: .continuous))
        }
        .buttonStyle(.plain)
        .accessibilityLabel("Imagem")
        .accessibilityHint(image != nil ? "Abre em tela cheia" : "")
        .task(id: item.key) {
            guard image == nil else { return }
            if let data = try? await store.data(for: item.key, api: app.api), let loaded = UIImage(data: data) {
                image = loaded
            } else {
                failed = true
            }
        }
        .fullScreenCover(isPresented: $fullScreen) {
            if let image {
                ImageViewer(image: image)
            }
        }
    }
}

/// Imagem em tela cheia, com zoom por pinça e o compartilhar.
struct ImageViewer: View {
    let image: UIImage
    @Environment(\.dismiss) private var dismiss
    @State private var scale: CGFloat = 1
    @State private var sharing = false

    var body: some View {
        NavigationStack {
            GeometryReader { proxy in
                ScrollView([.horizontal, .vertical], showsIndicators: false) {
                    Image(uiImage: image)
                        .resizable()
                        .scaledToFit()
                        .frame(width: proxy.size.width * scale, height: proxy.size.height * scale)
                }
                .gesture(MagnifyGesture().onChanged { value in
                    scale = min(4, max(1, value.magnification))
                })
                .onTapGesture(count: 2) {
                    withAnimation { scale = scale > 1 ? 1 : 2 }
                }
            }
            .background(Color.black.ignoresSafeArea())
            .toolbar {
                ToolbarItem(placement: .topBarLeading) {
                    Button {
                        dismiss()
                    } label: {
                        Image(systemName: "xmark")
                    }
                    .accessibilityLabel("Fechar")
                }
                ToolbarItem(placement: .topBarTrailing) {
                    Button {
                        sharing = true
                    } label: {
                        Image(systemName: "square.and.arrow.up")
                    }
                    .accessibilityLabel("Compartilhar")
                }
            }
            .sheet(isPresented: $sharing) {
                ShareSheet(items: [image])
            }
        }
        .preferredColorScheme(.dark)
    }
}

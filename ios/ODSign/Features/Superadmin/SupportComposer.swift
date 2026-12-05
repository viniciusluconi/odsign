import AVFoundation
import ODSignCore
import SwiftUI
import UIKit

/// Gravação da mensagem de voz: AAC mono a 22,05 kHz num .m4a (audio/mp4, que o WhatsApp aceita), até 15 minutos
/// (bem abaixo dos 16 MB do WhatsApp).
@Observable
@MainActor
final class VoiceRecorder {
    enum Failure: Error {
        case denied
        case unavailable
    }

    static let maxDuration: TimeInterval = 15 * 60
    static let maxBytes = 16 * 1024 * 1024

    private(set) var isRecording = false
    private(set) var elapsed: TimeInterval = 0

    @ObservationIgnored private var recorder: AVAudioRecorder?
    @ObservationIgnored private var ticker: Task<Void, Never>?
    /// Chamado quando a gravação chega ao limite de tempo (a tela envia o que foi gravado).
    @ObservationIgnored var onLimit: (() -> Void)?

    /// Pede a permissão do microfone (uma vez) e começa a gravar.
    func start() async throws {
        switch AVAudioApplication.shared.recordPermission {
        case .denied:
            throw Failure.denied
        case .undetermined:
            guard await AVAudioApplication.requestRecordPermission() else { throw Failure.denied }
        default:
            break
        }
        let session = AVAudioSession.sharedInstance()
        do {
            try session.setCategory(.playAndRecord, mode: .spokenAudio, options: [.defaultToSpeaker])
            try session.setActive(true)
        } catch {
            throw Failure.unavailable
        }
        let url = FileManager.default.temporaryDirectory.appendingPathComponent("mensagem-de-voz-\(UUID().uuidString).m4a")
        let settings: [String: Any] = [
            AVFormatIDKey: Int(kAudioFormatMPEG4AAC),
            AVSampleRateKey: 22_050,
            AVNumberOfChannelsKey: 1,
            AVEncoderBitRateKey: 32_000,
            AVEncoderAudioQualityKey: AVAudioQuality.medium.rawValue,
        ]
        guard let next = try? AVAudioRecorder(url: url, settings: settings), next.record(forDuration: Self.maxDuration) else {
            throw Failure.unavailable
        }
        recorder = next
        elapsed = 0
        isRecording = true
        UIImpactFeedbackGenerator(style: .medium).impactOccurred()
        ticker = Task { [weak self] in
            while !Task.isCancelled {
                try? await Task.sleep(nanoseconds: 200_000_000)
                guard let self, let recorder = self.recorder else { return }
                if recorder.isRecording {
                    self.elapsed = recorder.currentTime
                } else if self.isRecording {
                    // Parou sozinho no limite de tempo.
                    self.onLimit?()
                    return
                }
            }
        }
    }

    /// Para e devolve o arquivo gravado (nil se ficou curto demais para valer a pena).
    func finish() -> URL? {
        guard let recorder else { return nil }
        let duration = max(recorder.currentTime, elapsed)
        recorder.stop()
        let url = recorder.url
        reset()
        guard duration >= 0.6 else {
            try? FileManager.default.removeItem(at: url)
            return nil
        }
        return url
    }

    /// Descarta a gravação.
    func cancel() {
        guard let recorder else { return }
        recorder.stop()
        recorder.deleteRecording()
        reset()
    }

    private func reset() {
        ticker?.cancel()
        ticker = nil
        recorder = nil
        isRecording = false
        elapsed = 0
        try? AVAudioSession.sharedInstance().setActive(false, options: .notifyOthersOnDeactivation)
    }
}

/// Campo de digitação como o do WhatsApp, no vidro (iOS 26): o botão de emoji dentro do campo em pílula (que cresce até
/// 5 linhas) e, à direita, o botão verde redondo: microfone com o campo vazio e enviar com texto. Gravando: lixeira para
/// cancelar, ponto vermelho, o tempo correndo e o enviar.
struct SupportComposer: View {
    @Binding var draft: String
    let recorder: VoiceRecorder
    let busy: Bool
    let onSend: () -> Void
    let onRecord: () -> Void
    let onSendVoice: () -> Void
    @FocusState private var focused: Bool
    @State private var showEmoji = false
    @State private var pulse = false

    private var hasText: Bool { !draft.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty }

    var body: some View {
        GlassGroup(spacing: 10) {
            HStack(alignment: .bottom, spacing: 8) {
                Group {
                    if recorder.isRecording {
                        recording
                    } else {
                        field
                    }
                }
                .glass(in: RoundedRectangle(cornerRadius: 22, style: .continuous))
                actionButton
            }
        }
        .padding(.horizontal, 10)
        .padding(.top, 6)
        .padding(.bottom, 8)
        .animation(.snappy(duration: 0.25), value: recorder.isRecording)
        .sheet(isPresented: $showEmoji) {
            EmojiPicker { emoji in
                draft += emoji
            }
            .presentationDetents([.height(340), .large])
            .presentationDragIndicator(.visible)
        }
    }

    private var field: some View {
        HStack(alignment: .bottom, spacing: 2) {
            Button {
                showEmoji = true
            } label: {
                Image(systemName: "face.smiling")
                    .font(.title3)
                    .foregroundStyle(.secondary)
                    .frame(width: 40, height: 44)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Emojis")
            TextField("Mensagem", text: $draft, axis: .vertical)
                .lineLimit(1...5)
                .font(.body)
                .tint(Theme.chatGreen)
                .focused($focused)
                .padding(.vertical, 11)
                .padding(.trailing, 14)
                .accessibilityIdentifier("support-reply")
        }
        .padding(.leading, 2)
        .frame(minHeight: 44)
    }

    private var recording: some View {
        HStack(spacing: 12) {
            Button {
                recorder.cancel()
            } label: {
                Image(systemName: "trash")
                    .font(.body.weight(.medium))
                    .foregroundStyle(.secondary)
                    .frame(width: 40, height: 44)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Cancelar a gravação")
            Circle()
                .fill(Theme.chatError)
                .frame(width: 10, height: 10)
                .opacity(pulse ? 0.25 : 1)
                .animation(.easeInOut(duration: 0.7).repeatForever(autoreverses: true), value: pulse)
                .onAppear { pulse = true }
                .onDisappear { pulse = false }
                .accessibilityHidden(true)
            Text(Formatting.duration(recorder.elapsed))
                .font(.body.monospacedDigit())
                .foregroundStyle(.primary)
            Text("Gravando…")
                .font(.subheadline)
                .foregroundStyle(.secondary)
                .lineLimit(1)
            Spacer(minLength: 0)
        }
        .padding(.leading, 2)
        .frame(minHeight: 44)
        .accessibilityElement(children: .contain)
        .accessibilityLabel("Gravando mensagem de voz, \(Formatting.duration(recorder.elapsed))")
    }

    private var actionButton: some View {
        Button {
            if recorder.isRecording {
                onSendVoice()
            } else if hasText {
                onSend()
            } else {
                focused = false
                onRecord()
            }
        } label: {
            ZStack {
                if busy {
                    ProgressView()
                        .tint(.white)
                } else {
                    Image(systemName: recorder.isRecording || hasText ? "paperplane.fill" : "mic.fill")
                        .font(.system(size: 18, weight: .semibold))
                        .foregroundStyle(.white)
                        .contentTransition(.symbolEffect(.replace))
                }
            }
            .frame(width: 44, height: 44)
            .contentShape(Circle())
        }
        .buttonStyle(.plain)
        .glass(in: Circle(), tint: Theme.chatGreen, interactive: true)
        .disabled(busy)
        .accessibilityLabel(recorder.isRecording ? "Enviar a mensagem de voz" : (hasText ? "Enviar" : "Gravar mensagem de voz"))
        .accessibilityIdentifier("support-send")
    }
}

/// Seletor de emojis: as categorias mais usadas no controle segmentado do sistema e a grade; cada toque insere no campo
/// (o teclado do sistema continua aceitando emoji).
struct EmojiPicker: View {
    let onPick: (String) -> Void
    @State private var category = 0

    struct Category {
        let title: String
        let symbol: String
        let emojis: [String]
    }

    static let categories: [Category] = [
        Category(title: "Sorrisos", symbol: "😀", emojis: Self.split("😀😃😄😁😆😅😂🤣🙂🙃😉😊😇🥰😍🤩😘😗😚😋😛😜🤪😝🤗🤭🤫🤔🤐🤨😐😑😶😏😒🙄😬😌😔😪😴😷🤒🤕🥵🥶😵🤯🤠🥳😎🤓🧐😕😟🙁😮😯😲😳🥺😦😧😨😰😥😢😭😱😖😣😞😓😩😫🥱😤😡😠")),
        Category(title: "Gestos", symbol: "👍", emojis: Self.split("👍👎👌🤌🤏✌️🤞🤟🤘🤙👈👉👆👇☝️👋🤚🖐️✋🖖👏🙌👐🤲🤝🙏✍️💪🦾🫶🫡🫠🙋🙆🙅🤷🤦💁🙇")),
        Category(title: "Corações", symbol: "❤️", emojis: Self.split("❤️🧡💛💚💙💜🖤🤍🤎💔❣️💕💞💓💗💖💘💝💟❤️‍🔥🫶😍🥰😘💌🌹🌷🌸💐")),
        Category(title: "Objetos", symbol: "📄", emojis: Self.split("📄📃📑📝✏️🖊️🖋️✒️📎🖇️📌📍📂📁🗂️📅📆🗓️📇📈📉📊📋💼🗃️🔒🔓🔑🗝️💻🖥️📱☎️📞📧📨📩📤📥📦⏰⌛⏳💡🔎🎉🎁☕")),
        Category(title: "Símbolos", symbol: "✅", emojis: Self.split("✅☑️✔️❌❎⭕🚫⚠️❗❓❕❔‼️⁉️💯🔴🟠🟡🟢🔵🟣⚫⚪⭐🌟✨⚡🔥💥🆗🆕🆓🔝🔜➡️⬅️⬆️⬇️↩️🔄➕➖✖️➗")),
    ]

    static func split(_ text: String) -> [String] {
        text.map { String($0) }
    }

    var body: some View {
        VStack(spacing: 0) {
            Picker("Categoria", selection: $category) {
                ForEach(Self.categories.indices, id: \.self) { index in
                    Text(Self.categories[index].symbol)
                        .accessibilityLabel(Self.categories[index].title)
                        .tag(index)
                }
            }
            .pickerStyle(.segmented)
            .padding(.horizontal, 16)
            .padding(.top, 20)
            Text(Self.categories[category].title)
                .font(.caption.weight(.medium))
                .foregroundStyle(.secondary)
                .frame(maxWidth: .infinity, alignment: .leading)
                .padding(.horizontal, 16)
                .padding(.top, 8)
                .padding(.bottom, 4)
            ScrollView {
                LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 4), count: 8), spacing: 6) {
                    ForEach(Self.categories[category].emojis, id: \.self) { emoji in
                        Button {
                            onPick(emoji)
                        } label: {
                            Text(emoji)
                                .font(.system(size: 30))
                                .frame(maxWidth: .infinity, minHeight: 40)
                                .contentShape(Rectangle())
                        }
                        .buttonStyle(PressableStyle())
                    }
                }
                .padding(.horizontal, 12)
                .padding(.bottom, 16)
            }
        }
        .sensoryFeedback(.selection, trigger: category)
    }
}

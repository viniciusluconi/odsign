import AVFoundation
import ODSignCore
import SwiftUI

/// Arquivos das mensagens do Atendimento: baixa pela rota do app (com o token do aparelho, nunca a `url` do site),
/// guarda na memória enquanto a conversa está aberta, toca um áudio de cada vez e abre documentos e vídeos no Quick Look.
@Observable
@MainActor
final class SupportMediaStore {
    let conversationId: Int

    /// Áudio em reprodução (ou pausado) e o andamento de 0 a 1.
    private(set) var playingKey: String?
    private(set) var isPlaying = false
    private(set) var progress: Double = 0
    private(set) var loadingKey: String?
    /// Duração de cada áudio já baixado.
    private(set) var durations: [String: TimeInterval] = [:]
    /// Documento ou vídeo baixado para o Quick Look.
    var previewURL: URL?

    @ObservationIgnored private var cache: [String: Data] = [:]
    @ObservationIgnored private var player: AVAudioPlayer?
    @ObservationIgnored private var ticker: Task<Void, Never>?

    init(conversationId: Int) {
        self.conversationId = conversationId
    }

    /// Os bytes do arquivo da mensagem (do cache ou do servidor).
    func data(for key: String, api: APIClient) async throws -> Data {
        try await file(for: key, api: api).data
    }

    func file(for key: String, api: APIClient) async throws -> (data: Data, filename: String) {
        if let data = cache[key] {
            return (data, filenames[key] ?? "arquivo")
        }
        let file = try await api.supportFile(conversationId: conversationId, key: key)
        cache[key] = file.data
        filenames[key] = file.filename
        return (file.data, file.filename)
    }

    @ObservationIgnored private var filenames: [String: String] = [:]

    /// Baixa o áudio antes do play para mostrar a duração (só os pequenos, como as mensagens de voz).
    func prepareAudio(key: String, size: Int?, api: APIClient) async {
        guard durations[key] == nil, (size ?? 0) <= 2_000_000 else { return }
        guard let data = try? await data(for: key, api: api), let probe = try? AVAudioPlayer(data: data) else { return }
        durations[key] = probe.duration
    }

    /// Play ou pausa; outro áudio para o que estava tocando. Devolve a mensagem de erro para a pessoa, se houver.
    func toggle(key: String, api: APIClient) async -> String? {
        if playingKey == key, let player {
            if player.isPlaying {
                player.pause()
                isPlaying = false
            } else {
                activateSession()
                player.play()
                isPlaying = true
                startTicker()
            }
            return nil
        }
        stop()
        loadingKey = key
        defer { loadingKey = nil }
        let data: Data
        do {
            data = try await self.data(for: key, api: api)
        } catch let error as APIError {
            return error.message
        } catch {
            return "Não foi possível baixar o áudio. Tente de novo."
        }
        guard let next = try? AVAudioPlayer(data: data) else {
            return "Este áudio não toca no iPhone. Abra a conversa no Atendimento do site para ouvir."
        }
        activateSession()
        next.prepareToPlay()
        durations[key] = next.duration
        player = next
        playingKey = key
        progress = 0
        isPlaying = next.play()
        startTicker()
        return nil
    }

    /// Para o áudio (ao sair da conversa ou ao tocar outro).
    func stop() {
        ticker?.cancel()
        ticker = nil
        player?.stop()
        player = nil
        playingKey = nil
        isPlaying = false
        progress = 0
    }

    /// Lê o andamento enquanto toca; no fim, volta ao começo.
    private func startTicker() {
        ticker?.cancel()
        ticker = Task { [weak self] in
            while !Task.isCancelled {
                guard let self, let player = self.player else { return }
                if player.isPlaying {
                    self.progress = player.duration > 0 ? min(1, player.currentTime / player.duration) : 0
                } else {
                    if self.isPlaying {
                        // Terminou sozinho (a pausa da pessoa já marca isPlaying = false antes).
                        self.isPlaying = false
                        self.progress = 0
                        self.playingKey = nil
                        self.player = nil
                    }
                    return
                }
                try? await Task.sleep(nanoseconds: 100_000_000)
            }
        }
    }

    private func activateSession() {
        let session = AVAudioSession.sharedInstance()
        try? session.setCategory(.playback, mode: .default, options: [.duckOthers])
        try? session.setActive(true)
    }

    /// Baixa o documento ou o vídeo e abre no Quick Look (que também compartilha e salva).
    func open(key: String, fallbackName: String, api: APIClient) async -> String? {
        loadingKey = key
        defer { loadingKey = nil }
        do {
            let file = try await file(for: key, api: api)
            let name = file.filename == "arquivo" ? fallbackName : file.filename
            previewURL = try TemporaryFiles.write(file.data, named: name)
            return nil
        } catch let error as APIError {
            return error.message
        } catch {
            return "Não foi possível abrir o arquivo. Tente de novo."
        }
    }
}

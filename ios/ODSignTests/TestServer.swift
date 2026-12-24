import Foundation
import ODSignCore

/// Servidor de exemplo com a rede ligada ou não, um portão por caminho e respostas trocadas na mão.
final class TestServer: HTTPTransport, @unchecked Sendable {
    private let lock = NSLock()
    private var _failure: URLError.Code?
    private var _calls: [String] = []
    private var _answers: [String: (Int, String)] = [:]
    private var _failures: [String: URLError.Code] = [:]
    private var _closed: Set<String> = []
    private var _pages: [String] = []
    private let mock: MockTransport
    private let total: Int
    /// Como o `URLSession` do app: o pedido cancelado vai até o fim.
    var finishesCancelled = false

    /// `ai`: a conta com o Preencher com IA.
    init(total: Int = 0, ai: Bool = false) {
        self.total = total
        mock = MockTransport(store: MockStore(ai: ai))
    }

    /// A falha da rede em todos os pedidos (`timedOut`: o pedido pode ter chegado).
    var failure: URLError.Code? {
        get { lock.withLock { _failure } }
        set { lock.withLock { _failure = newValue } }
    }

    var offline: Bool {
        get { failure == .notConnectedToInternet }
        set { failure = newValue ? .notConnectedToInternet : nil }
    }

    var calls: [String] { lock.withLock { _calls } }

    func answer(_ call: String, _ status: Int, _ body: String) {
        lock.withLock { _answers[call] = (status, body) }
    }

    func clearAnswers() {
        lock.withLock { _answers = [:] }
    }

    /// Segura as respostas de um caminho até `open`; "GET envelopes#2", só a do segundo pedido dele.
    func close(_ call: String) {
        lock.withLock { _ = _closed.insert(call) }
    }

    func open(_ call: String) {
        lock.withLock { _ = _closed.remove(call) }
    }

    /// A falha da rede só nestes pedidos ("GET envelopes#2").
    func fail(_ call: String, _ code: URLError.Code) {
        lock.withLock { _failures[call] = code }
    }

    func send(_ request: URLRequest) async throws -> (Data, HTTPURLResponse) {
        let call = "\(request.httpMethod ?? "GET") \((request.url?.path ?? "").dropFirst("/api/app/".count))"
        let nth = lock.withLock {
            _calls.append(call)
            return "\(call)#\(_calls.filter { $0 == call }.count)"
        }
        while lock.withLock({ _closed.contains(call) || _closed.contains(nth) }) {
            if finishesCancelled {
                await Task.detached { try? await Task.sleep(nanoseconds: 5_000_000) }.value
            } else {
                try await Task.sleep(nanoseconds: 5_000_000)
            }
        }
        let answer = lock.withLock { _answers[call] }
        if let failure = failure ?? lock.withLock({ _failures[nth] }) { throw URLError(failure) }
        if let answer {
            return json(answer.1, answer.0, request)
        }
        if let page = try page(of: call, request) {
            return json(page, 200, request)
        }
        return try await mock.send(request)
    }

    private func json(_ text: String, _ status: Int, _ request: URLRequest) -> (Data, HTTPURLResponse) {
        (Data(text.utf8), HTTPURLResponse(url: request.url!, statusCode: status, httpVersion: nil, headerFields: ["Content-Type": "application/json"])!)
    }

    /// Com `total`, a lista de envelopes tem esse número de linhas em cada situação, em páginas de 20: "sent 21" é a 21ª de
    /// Em curso.
    private func page(of call: String, _ request: URLRequest) throws -> String? {
        guard total > 0, call == "GET envelopes" else { return nil }
        let query = URLComponents(url: request.url!, resolvingAgainstBaseURL: false)?.queryItems ?? []
        let filter = query.first { $0.name == "filter" }?.value ?? "all"
        let page = query.first { $0.name == "page" }?.value.flatMap(Int.init) ?? 1
        lock.withLock { _pages.append("\(filter) \(page)") }
        let sample = try JSONSerialization.jsonObject(with: JSONCoding.encoder().encode(SampleData.rows()[0])) as? [String: Any] ?? [:]
        let rows = (((page - 1) * 20 + 1)...min(page * 20, total)).map { number in
            sample.merging(["id": "\(filter)-\(number)", "subject": "\(filter) \(number)"]) { $1 }
        }
        let body: [String: Any] = ["data": rows, "meta": ["page": page, "per_page": 20, "total": total, "last_page": (total + 19) / 20]]
        return String(decoding: try JSONSerialization.data(withJSONObject: body), as: UTF8.self)
    }

    /// As páginas pedidas da lista de envelopes: "all 2".
    var pages: [String] { lock.withLock { _pages } }
}

import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif
import XCTest
@testable import ODSignCore

/// Central de notificações do app: lida, não lida e excluir (de vez), sem Arquivar nem a aba Arquivadas (02/12/2026).
final class NotificationsTests: XCTestCase {
    let base = URL(string: "https://app.odsign.com.br")!
    let items = SampleData.notifications()

    func testNoArchiveInTheApp() {
        XCTAssertEqual(NotificationFilter.allCases.map(\.rawValue), ["all", "unread"])
        XCTAssertNil(NotificationFilter(rawValue: "archived"), "filtro antigo dos apps das lojas")
        XCTAssertEqual(NotificationAction(rawValue: "delete"), .delete)
        XCTAssertNil(NotificationAction(rawValue: "archive"))
        XCTAssertNil(NotificationAction(rawValue: "unarchive"))
    }

    func testDeleteLeavesTheListAtOnce() {
        let after = NotificationAction.delete.applied(to: items, ids: [6], filter: .all)
        XCTAssertEqual(after.map(\.id), [5, 4, 3, 2, 1])
        // Excluir lidas (sem ids): só as lidas saem, como no servidor.
        let read = NotificationAction.delete.applied(to: items, ids: nil, filter: .all)
        XCTAssertEqual(read.map(\.id), [6, 5, 4])
        XCTAssertTrue(read.allSatisfy { !$0.read })
    }

    func testReadAndUnreadMarkTheItems() {
        let read = NotificationAction.read.applied(to: items, ids: [6], filter: .all)
        XCTAssertEqual(read.first { $0.id == 6 }?.read, true)
        XCTAssertEqual(read.count, 6)
        let unreadTab = items.filter { !$0.read }
        XCTAssertEqual(NotificationAction.read.applied(to: unreadTab, ids: [6], filter: .unread).map(\.id), [5, 4], "lida sai da aba Não lidas")
        XCTAssertTrue(NotificationAction.read.applied(to: items, ids: nil, filter: .all).allSatisfy(\.read), "sem ids: todas lidas")
        XCTAssertEqual(NotificationAction.unread.applied(to: items, ids: [3], filter: .all).first { $0.id == 3 }?.read, false)
    }

    func testDeleteSendsTheIdsOrAll() async throws {
        let transport = RecordingTransport(body: #"{"ids":[3],"data":{"unseen":0,"unread":1}}"#)
        let client = APIClient(baseURL: base, transport: transport, token: { "t" })
        let update = try await client.updateNotifications(.delete, ids: [3])
        XCTAssertEqual(update.ids, [3])
        try await client.updateNotifications(.delete)
        let requests = transport.requests
        XCTAssertEqual(requests.count, 2)
        XCTAssertEqual(requests[0].httpMethod, "POST")
        XCTAssertEqual(requests[0].url?.absoluteString, "https://app.odsign.com.br/api/app/notifications/update")
        let single = try XCTUnwrap(JSONSerialization.jsonObject(with: XCTUnwrap(requests[0].httpBody)) as? [String: Any])
        XCTAssertEqual(single["action"] as? String, "delete")
        XCTAssertEqual(single["ids"] as? [Int], [3])
        XCTAssertNil(single["all"])
        let readOnes = try XCTUnwrap(JSONSerialization.jsonObject(with: XCTUnwrap(requests[1].httpBody)) as? [String: Any])
        XCTAssertEqual(readOnes["action"] as? String, "delete")
        XCTAssertEqual(readOnes["all"] as? Bool, true)
        XCTAssertNil(readOnes["ids"])
    }

    func testMockServerDeletesForGood() async throws {
        let client = APIClient(baseURL: base, transport: MockTransport(), token: { "ods_exemplo_do_app" })
        let deleted = try await client.updateNotifications(.delete, ids: [6])
        XCTAssertEqual(deleted.ids, [6])
        XCTAssertEqual(deleted.data.unread, 2)
        let all = try await client.notifications(filter: .all)
        XCTAssertFalse(all.data.contains { $0.id == 6 })

        let readOnes = try await client.updateNotifications(.delete)
        XCTAssertEqual(Set(readOnes.ids), [3, 2, 1])
        XCTAssertEqual(readOnes.data.unread, 2)
        let left = try await client.notifications(filter: .all)
        XCTAssertEqual(left.data.map(\.id), [5, 4])
    }

    /// O servidor ainda manda `archived` (pelos apps antigos): o app ignora o campo.
    func testArchivedFieldFromTheServerIsIgnored() throws {
        let url = try XCTUnwrap(Bundle.module.url(forResource: "notifications", withExtension: "json", subdirectory: "Fixtures"))
        let page = try JSONCoding.decoder().decode(NotificationPage.self, from: Data(contentsOf: url))
        XCTAssertEqual(page.data.count, 2)
    }
}

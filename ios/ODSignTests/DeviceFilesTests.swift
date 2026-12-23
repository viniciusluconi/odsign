@testable import ODSign
import ODSignCore
import UIKit
import XCTest

/// O que o app deixa no aparelho: os documentos da prévia e do compartilhar, os recebidos de outros apps e o que a pessoa copia.
@MainActor
final class DeviceFilesTests: XCTestCase {
    private let files = FileManager.default

    private func inboxFile(_ name: String) throws -> URL {
        let inbox = files.urls(for: .documentDirectory, in: .userDomainMask)[0].appendingPathComponent("Inbox", isDirectory: true)
        try files.createDirectory(at: inbox, withIntermediateDirectories: true)
        let url = inbox.appendingPathComponent(name)
        try SampleData.pdf.write(to: url)
        return url
    }

    func testDocumentsLeaveTheDeviceWhenSigningOut() async throws {
        let app = AppModel(mock: true)
        await app.start()
        let preview = try TemporaryFiles.write(Data("um".utf8), named: "Contrato.pdf")
        let left = try inboxFile("De antes.pdf")
        XCTAssertTrue(files.fileExists(atPath: preview.path))
        await app.signOut()
        XCTAssertFalse(files.fileExists(atPath: preview.path))
        XCTAssertFalse(files.fileExists(atPath: left.path))
    }

    /// O arquivo aberto de outro app chega numa cópia: depois de lida, ela sai. O arquivo de outro lugar é o da pessoa.
    func testReceivedCopyIsRemovedAfterReading() async throws {
        let app = AppModel(mock: true)
        await app.start()
        let copy = try inboxFile("Proposta.pdf")
        app.handleOpenURL(copy)
        XCTAssertEqual(app.newEnvelope?.model.draft.files.map(\.filename), ["Proposta.pdf"])
        XCTAssertFalse(files.fileExists(atPath: copy.path))

        let own = files.temporaryDirectory.appendingPathComponent("Da pessoa.pdf")
        try SampleData.pdf.write(to: own)
        defer { try? files.removeItem(at: own) }
        app.handleOpenURL(own)
        XCTAssertEqual(app.newEnvelope?.model.draft.files.count, 2)
        XCTAssertTrue(files.fileExists(atPath: own.path))
    }

    func testLongNamesCanBeSaved() async throws {
        for name in [String(repeating: "a", count: 300), String(repeating: "Locação ", count: 40)] {
            let url = try TemporaryFiles.write(Data("um".utf8), named: name + ".pdf")
            XCTAssertEqual(try String(contentsOf: url, encoding: .utf8), "um")
            XCTAssertEqual(url.pathExtension, "pdf")
        }
    }

    func testCopiedSecretCanBePasted() {
        SecretClipboard.copy("JBSWY3DPEHPK3PXP")
        XCTAssertEqual(UIPasteboard.general.string, "JBSWY3DPEHPK3PXP")
    }
}

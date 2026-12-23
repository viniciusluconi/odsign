import ODSignCore
import PDFKit
import SafariServices
import SwiftUI
import UIKit
import UniformTypeIdentifiers
import VisionKit

/// Página da web dentro do app (assinatura da própria pessoa, central de ajuda, termos).
struct SafariView: UIViewControllerRepresentable {
    let url: URL
    var onDismiss: (() -> Void)?

    func makeCoordinator() -> Coordinator {
        Coordinator(onDismiss: onDismiss)
    }

    func makeUIViewController(context: Context) -> SFSafariViewController {
        let controller = SFSafariViewController(url: url)
        controller.preferredControlTintColor = Theme.accentUIColor
        controller.dismissButtonStyle = .close
        controller.delegate = context.coordinator
        return controller
    }

    func updateUIViewController(_ controller: SFSafariViewController, context: Context) {}

    final class Coordinator: NSObject, SFSafariViewControllerDelegate {
        let onDismiss: (() -> Void)?

        init(onDismiss: (() -> Void)?) {
            self.onDismiss = onDismiss
        }

        func safariViewControllerDidFinish(_ controller: SFSafariViewController) {
            onDismiss?()
        }
    }
}

struct WebPage: Identifiable {
    let id = UUID()
    let url: URL
}

/// Compartilhar ou salvar um arquivo (documento assinado, original, pacote .zip).
struct ShareSheet: UIViewControllerRepresentable {
    let items: [Any]

    func makeUIViewController(context: Context) -> UIActivityViewController {
        UIActivityViewController(activityItems: items, applicationActivities: nil)
    }

    func updateUIViewController(_ controller: UIActivityViewController, context: Context) {}
}

struct SharedFile: Identifiable {
    let id = UUID()
    let url: URL
}

/// Digitalização de documentos em papel pela câmera (VisionKit), entregue como um PDF.
struct DocumentScannerView: UIViewControllerRepresentable {
    let onFinish: (Data?) -> Void

    static var isSupported: Bool { VNDocumentCameraViewController.isSupported }

    func makeCoordinator() -> Coordinator {
        Coordinator(onFinish: onFinish)
    }

    func makeUIViewController(context: Context) -> VNDocumentCameraViewController {
        let controller = VNDocumentCameraViewController()
        controller.delegate = context.coordinator
        return controller
    }

    func updateUIViewController(_ controller: VNDocumentCameraViewController, context: Context) {}

    final class Coordinator: NSObject, VNDocumentCameraViewControllerDelegate {
        let onFinish: (Data?) -> Void

        init(onFinish: @escaping (Data?) -> Void) {
            self.onFinish = onFinish
        }

        func documentCameraViewController(_ controller: VNDocumentCameraViewController, didFinishWith scan: VNDocumentCameraScan) {
            onFinish(Self.pdf(from: scan))
        }

        func documentCameraViewControllerDidCancel(_ controller: VNDocumentCameraViewController) {
            onFinish(nil)
        }

        func documentCameraViewController(_ controller: VNDocumentCameraViewController, didFailWithError error: Error) {
            onFinish(nil)
        }

        /// Cada página digitalizada vira uma página A4 do PDF, com a imagem inteira centralizada, a 200 dpi e em JPEG: a da
        /// câmera entraria sem perda, com mais de 10 MB por página.
        static func pdf(from scan: VNDocumentCameraScan) -> Data? {
            guard scan.pageCount > 0 else { return nil }
            let page = CGRect(x: 0, y: 0, width: 595, height: 842)
            let renderer = UIGraphicsPDFRenderer(bounds: page)
            return renderer.pdfData { context in
                for index in 0..<scan.pageCount {
                    autoreleasepool {
                        let image = compact(scan.imageOfPage(at: index))
                        context.beginPage()
                        let scale = min(page.width / image.size.width, page.height / image.size.height)
                        let size = CGSize(width: image.size.width * scale, height: image.size.height * scale)
                        image.draw(in: CGRect(x: (page.width - size.width) / 2, y: (page.height - size.height) / 2, width: size.width, height: size.height))
                    }
                }
            }
        }

        private static func compact(_ image: UIImage) -> UIImage {
            let pixels = ScanPage.pixels(width: image.size.width * image.scale, height: image.size.height * image.scale)
            let size = CGSize(width: pixels.width, height: pixels.height)
            let format = UIGraphicsImageRendererFormat.default()
            format.scale = 1
            format.opaque = true
            let reduced = UIGraphicsImageRenderer(size: size, format: format).image { _ in
                image.draw(in: CGRect(origin: .zero, size: size))
            }
            // Só a imagem lida de um JPEG entra no PDF como JPEG.
            return reduced.jpegData(compressionQuality: 0.7).flatMap { UIImage(data: $0) } ?? reduced
        }
    }
}

enum PDFPages {
    static func count(_ data: Data) -> Int? {
        PDFDocument(data: data)?.pageCount
    }
}

/// Arquivo temporário para a prévia (Quick Look) ou para compartilhar, com um nome legível; sai do aparelho ao sair da conta e
/// ao abrir o app.
enum TemporaryFiles {
    private static var folder: URL { FileManager.default.temporaryDirectory.appendingPathComponent("odsign", isDirectory: true) }

    /// Onde o sistema copia o arquivo que a pessoa abre no ODSign a partir de outro app.
    private static var inbox: URL { FileManager.default.urls(for: .documentDirectory, in: .userDomainMask)[0].appendingPathComponent("Inbox", isDirectory: true) }

    /// Os arquivos da prévia e do compartilhar; ao sair da conta, também os recebidos de outros apps.
    static func clear(received: Bool = false) {
        try? FileManager.default.removeItem(at: folder)
        if received {
            try? FileManager.default.removeItem(at: inbox)
        }
    }

    /// Depois de lida, a cópia do arquivo recebido não precisa ficar. O arquivo de outro lugar é o da pessoa, e não muda.
    static func discardReceived(_ url: URL) {
        guard url.resolvingSymlinksInPath().path.hasPrefix(inbox.resolvingSymlinksInPath().path + "/") else { return }
        try? FileManager.default.removeItem(at: url)
    }

    static func write(_ data: Data, named filename: String) throws -> URL {
        let folder = Self.folder
        try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
        let safe = filename.replacingOccurrences(of: "/", with: "-").replacingOccurrences(of: ":", with: "-")
        let url = folder.appendingPathComponent(safe.isEmpty ? "documento.pdf" : safe)
        try? FileManager.default.removeItem(at: url)
        try data.write(to: url, options: [.atomic, .completeFileProtection])
        return url
    }
}

/// Copia uma chave ou códigos: só neste aparelho e por 2 minutos.
enum SecretClipboard {
    static func copy(_ text: String) {
        UIPasteboard.general.setItems([[UTType.utf8PlainText.identifier: text]], options: [.localOnly: true, .expirationDate: Date().addingTimeInterval(120)])
    }
}

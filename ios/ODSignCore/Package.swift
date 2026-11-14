// swift-tools-version: 5.10
//
// Núcleo do app do iPhone: modelos da API do app, cliente HTTP, login com PKCE, formatação e dados de exemplo.
// Só Foundation, para compilar e testar também no Linux (docker run swift:6.2, ver ios/README.md); as telas ficam
// no app (ios/ODSign), que só compila no macOS.
import PackageDescription

let package = Package(
    name: "ODSignCore",
    defaultLocalization: "pt-BR",
    platforms: [.iOS(.v17), .macOS(.v14)],
    products: [
        .library(name: "ODSignCore", targets: ["ODSignCore"]),
    ],
    targets: [
        .target(name: "ODSignCore"),
        .testTarget(name: "ODSignCoreTests", dependencies: ["ODSignCore"], resources: [.copy("Fixtures")]),
    ]
)

import ODSignCore
import SwiftUI

/// Aceite via WhatsApp (o item da gaveta, como a página do site): a apresentação, a área de envio de um documento e
/// "Como funciona". O documento abre Preparar no modo WhatsApp (cada pessoa pelo celular, com "Só o CPF" ou "CPF e foto
/// do documento"). Indisponível para a conta, a área fica desativada e o aviso diz o motivo.
struct WhatsAppAcceptView: View {
    @Environment(AppModel.self) private var app
    @State private var showImporter = false

    private var state: FeatureState? { app.me?.features?.whatsappSigning }
    private var ready: Bool { (state?.available ?? false) && (app.me?.user.canSend ?? false) }
    private var maxMb: Int { app.me?.capabilities.maxFileMb ?? 25 }

    static let benefits = [
        "Quem aceita não precisa abrir link, criar conta nem instalar nada.",
        "A confirmação é feita com o CPF e, se você quiser, com a foto do documento pessoal.",
        "O documento assinado volta para a pessoa na mesma conversa e fica guardado no envelope.",
    ]

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 24) {
                PageHeader("Aceite via WhatsApp", description: "Para os acordos do dia a dia: o documento chega no WhatsApp de quem precisa aceitar.")
                notice
                ContentCard {
                    VStack(alignment: .leading, spacing: 16) {
                        Text("Feche acordos sem tirar ninguém do WhatsApp")
                            .font(.title3)
                            .foregroundStyle(Theme.onSurface)
                            .fixedSize(horizontal: false, vertical: true)
                            .accessibilityAddTraits(.isHeader)
                        Text("Contratos rápidos, propostas, termos e autorizações: a pessoa lê o documento e aceita ali mesmo, na conversa, e você acompanha tudo pelo ODSign.")
                            .font(.subheadline)
                            .foregroundStyle(Theme.onSurfaceVariant)
                            .fixedSize(horizontal: false, vertical: true)
                        VStack(alignment: .leading, spacing: 10) {
                            ForEach(Self.benefits, id: \.self) { benefit in
                                HStack(alignment: .top, spacing: 10) {
                                    Image(systemName: "checkmark.circle")
                                        .font(.system(size: 18))
                                        .foregroundStyle(Theme.accent)
                                        .accessibilityHidden(true)
                                    Text(benefit)
                                        .font(.subheadline)
                                        .foregroundStyle(Theme.onSurface)
                                        .fixedSize(horizontal: false, vertical: true)
                                }
                            }
                        }
                        DropZone(title: "Enviar documento", subtitle: "Toque para escolher o documento", identifier: "whatsapp-send") {
                            showImporter = true
                        }
                        .disabled(!ready)
                        .opacity(ready ? 1 : 0.5)
                    }
                }
                VStack(alignment: .leading, spacing: 12) {
                    SectionTitle("Como funciona", symbol: "questionmark.circle")
                    StepCard(number: 1, title: "Envie o documento", text: "Escolha o arquivo (um por envio, até \(maxMb) MB) e informe o nome e o celular de quem vai aceitar.", symbol: "doc.text")
                    StepCard(number: 2, title: "A pessoa aceita na conversa", text: "Ela recebe o PDF no WhatsApp do ODSign, lê com calma e toca em Assinar, ou em Recusar, com o motivo.", symbol: "brand-whatsapp")
                    StepCard(number: 3, title: "Tudo fica comprovado", text: "O envelope guarda a trilha de assinaturas com o CPF, a hora e o número, e qualquer pessoa confere o documento na verificação pública.", symbol: "checkmark.shield")
                }
            }
            .padding(.horizontal, Theme.pageMargin)
            .padding(.top, 8)
            .padding(.bottom, 32)
        }
        .fileImporter(isPresented: $showImporter, allowedContentTypes: UploadTypes.allowed(app.me?.capabilities), allowsMultipleSelection: false) { result in
            guard case .success(let urls) = result, let url = urls.first else { return }
            guard let file = AppModel.uploadFile(from: url) else {
                app.show(message: "Não foi possível ler \(url.lastPathComponent).")
                return
            }
            if file.data.count > maxMb * 1024 * 1024 {
                app.toast = Toast(message: "\(file.filename): no WhatsApp, o documento pode ter até \(maxMb) MB.", isError: true)
                return
            }
            app.startNewEnvelope(files: [file], mode: .whatsapp)
        }
        .workspacePage()
    }

    /// O motivo do servidor, sem falar em plano: o da conta e o do limite são uma frase inteira; os outros dizem o que falta
    /// depois de "O aceite via WhatsApp".
    static func why(_ state: FeatureState) -> String {
        if state.isLocked {
            return "O aceite via WhatsApp não está disponível para esta conta."
        }
        let reason = PlainText.withoutPlan(state.reason ?? "não está disponível agora.")
        return ofTheAccount(state) ? reason.prefix(1).uppercased() + reason.dropFirst() : "O aceite via WhatsApp \(reason)"
    }

    /// Depende da conta (o que ela tem e o limite do mês), e não do ODSign.
    static func ofTheAccount(_ state: FeatureState) -> Bool {
        state.isLocked || state.code == "plan" || state.code == "quota"
    }

    /// Por que não dá para enviar.
    @ViewBuilder
    private var notice: some View {
        if let state, !state.available {
            Callout(Self.ofTheAccount(state) ? app.askingTheAdmin(Self.why(state)) : Self.why(state), title: "O aceite via WhatsApp está indisponível", tone: state.code == "quota" ? .warning : .info)
        }
    }
}

/// Um passo do "Como funciona" no cartão de destaque (`.ods-feature-card`): o ícone num círculo do card, o título 14/20
/// 600 e o texto 12/16.
struct StepCard: View {
    let number: Int
    let title: String
    let text: String
    let symbol: String

    var body: some View {
        HStack(alignment: .top, spacing: 12) {
            SymbolImage(symbol)
                .font(.system(size: 17))
                .foregroundStyle(Theme.accent)
                .frame(width: 40, height: 40)
                .background(Circle().fill(Theme.card))
            VStack(alignment: .leading, spacing: 4) {
                Text(title)
                    .font(.subheadline.weight(.semibold))
                    .foregroundStyle(Theme.onPrimaryContainer)
                Text(text)
                    .font(.caption)
                    .foregroundStyle(Theme.onPrimaryContainer)
                    .fixedSize(horizontal: false, vertical: true)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        }
        .padding(12)
        .background(RoundedRectangle(cornerRadius: Theme.Radius.md, style: .continuous).fill(Theme.primaryContainer))
        .accessibilityElement(children: .combine)
        .accessibilityLabel("Passo \(number): \(title). \(text)")
    }
}

import ODSignCore
import SwiftUI

/// Preencher os destinatários com IA? (o `AiOfferDialog` do web): a pergunta a cada documento adicionado, o único caminho para a IA. Os
/// documentos só vão para ela com a resposta, e por isso só as duas respostas fecham a janela. Fica dentro de Preparar, e não numa
/// folha: ela aparece logo depois da escolha dos arquivos, das fotos e da digitalização, que ainda estão saindo da tela.
struct AiOfferDialog: View {
    let documents: Int
    let accept: () -> Void
    let decline: () -> Void

    private var what: String { documents > 1 ? "os documentos" : "o documento" }

    var body: some View {
        ZStack {
            Theme.scrim
                .ignoresSafeArea()
                .contentShape(Rectangle())
                .onTapGesture {}
                .accessibilityHidden(true)
            ViewThatFits(in: .vertical) {
                card
                ScrollView { card }
            }
            .background(RoundedRectangle(cornerRadius: Theme.Radius.xl, style: .continuous).fill(Theme.card))
            .clipShape(RoundedRectangle(cornerRadius: Theme.Radius.xl, style: .continuous))
            .frame(maxWidth: 420)
            .padding(24)
        }
        .accessibilityElement(children: .contain)
        .accessibilityAddTraits(.isModal)
        .accessibilityIdentifier("ai-offer")
        .transition(.opacity)
    }

    private var card: some View {
        VStack(alignment: .leading, spacing: 16) {
            Text("Preencher os destinatários com IA?")
                .font(.title3.weight(.medium))
                .foregroundStyle(Theme.onSurface)
                .accessibilityAddTraits(.isHeader)
            HStack(alignment: .top, spacing: 16) {
                AiSpark(size: 48)
                Text("A IA pode ler \(what), identificar quem assina e preencher os dados de cada pessoa para você.")
                    .font(.subheadline)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .frame(maxWidth: .infinity, alignment: .leading)
            }
            // No iPhone, no lugar de dizer que a análise é gratuita (o app não fala de preço, regra 3.1.3 da App Store), para quem vai o
            // documento: a Apple pede o nome do terceiro de IA antes da permissão (5.1.2(i)).
            VStack(alignment: .leading, spacing: 8) {
                point(documents > 1 ? "Os documentos vão para a Anthropic, que fornece a IA, só para essa leitura." : "O documento vai para a Anthropic, que fornece a IA, só para essa leitura.")
                point("Você confere tudo antes de enviar.")
                point("A IA só lê \(what) se você permitir.")
            }
            VStack(spacing: 8) {
                Button("Preencher com IA", action: accept)
                    .pill(.filled, fullWidth: true)
                    .accessibilityIdentifier("ai-accept")
                Button("Preencher manualmente", action: decline)
                    .pill(.text, fullWidth: true)
                    .accessibilityIdentifier("ai-decline")
            }
            .padding(.top, 8)
        }
        .fixedSize(horizontal: false, vertical: true)
        .padding(24)
    }

    private func point(_ text: String) -> some View {
        HStack(alignment: .top, spacing: 12) {
            Image(systemName: "checkmark.circle")
                .foregroundStyle(Theme.accent)
                .accessibilityHidden(true)
            Text(text)
                .foregroundStyle(Theme.onSurfaceVariant)
        }
        .font(.subheadline)
    }
}

/// Ícone da IA (o `AiSparkIcon` do web): as faíscas em branco num quadrado arredondado em degradê do ultramar ao azul da informação,
/// pulsando; com Reduzir movimento, fica parado.
struct AiSpark: View {
    let size: CGFloat
    @Environment(\.accessibilityReduceMotion) private var reduceMotion

    var body: some View {
        Image(systemName: "sparkles")
            .font(.system(size: size * 0.5, weight: .medium))
            .foregroundStyle(Theme.onPrimary)
            .symbolEffect(.pulse, options: .repeating, isActive: !reduceMotion)
            .frame(width: size, height: size)
            .background(
                RoundedRectangle(cornerRadius: size * 0.3, style: .continuous)
                    .fill(LinearGradient(colors: [Theme.primary, Theme.sparkEnd], startPoint: .topLeading, endPoint: .bottomTrailing))
            )
            .accessibilityHidden(true)
    }
}

/// A IA lendo, no lugar da lista: a etapa, o indicador, os esqueletos e o caminho manual.
struct AiReadingPanel: View {
    let step: Int
    let cancel: () -> Void

    var body: some View {
        VStack(alignment: .leading, spacing: 16) {
            HStack(spacing: 16) {
                AiSpark(size: 40)
                Text("\(AiFill.steps[step])…")
                    .font(.subheadline.weight(.medium))
                    .foregroundStyle(Theme.onSurface)
                    .contentTransition(.opacity)
                    .frame(maxWidth: .infinity, alignment: .leading)
                ProgressView()
                    .tint(Theme.accent)
                    .accessibilityHidden(true)
            }
            .animation(.easeOut(duration: 0.2), value: step)
            .accessibilityElement(children: .combine)
            .accessibilityAddTraits(.updatesFrequently)
            ForEach(0..<2, id: \.self) { _ in
                skeleton
            }
            Button("Preencher manualmente", action: cancel)
                .pill(.text)
                .padding(.leading, -12)
                .accessibilityIdentifier("ai-cancel")
        }
        .padding(16)
        .accessibilityElement(children: .contain)
        .accessibilityIdentifier("ai-reading")
    }

    /// Um destinatário por vir, no formato da linha da lista.
    private var skeleton: some View {
        HStack(spacing: 12) {
            Circle()
                .fill(Theme.surfaceHigh)
                .frame(width: 40, height: 40)
            VStack(alignment: .leading, spacing: 8) {
                Capsule().fill(Theme.surfaceHigh).frame(width: 140, height: 12)
                Capsule().fill(Theme.surfaceHigh).frame(width: 200, height: 12)
            }
            Spacer(minLength: 0)
        }
        .accessibilityHidden(true)
    }
}

/// O que a leitura deu, acima da lista: preenchido para conferir, quem ficou de fora ou por que é preciso preencher.
struct AiResult: View {
    let ai: AiFillModel
    /// Sem leituras no mês: o motivo, no lugar da pergunta.
    let unavailable: String?

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            if let error = ai.error {
                Callout(error, tone: .warning)
                    .accessibilityIdentifier("ai-error")
            } else if ai.status == .done {
                Callout(summary, title: "Preenchido pela IA a partir do documento", tone: .accent, symbol: "sparkles")
                    .accessibilityIdentifier("ai-done")
            } else if ai.status == .idle, let unavailable {
                Text(unavailable)
                    .font(.caption)
                    .foregroundStyle(Theme.onSurfaceVariant)
            }
            if ai.status == .done, ai.omitted > 0 {
                Callout("O envelope vai até \(AiFill.maxRecipients) pessoas. Inclua quem falta em outro envelope.", title: AiFill.omittedTitle(ai.omitted), tone: .warning)
            }
        }
        .padding(.horizontal, 16)
        .padding(.bottom, hasContent ? 8 : 0)
    }

    private var summary: String {
        let advice = "Confira nome, contato e papel de cada pessoa antes de enviar."
        guard let type = ai.documentType else { return advice }
        return "\(type). \(advice)"
    }

    private var hasContent: Bool {
        ai.error != nil || ai.status == .done || (ai.status == .idle && unavailable != nil)
    }
}

/// Também citados no documento (não incluídos): fechado, com o motivo de cada um e Adicionar.
struct AiMentionedCard: View {
    let mentioned: [AiMention]
    let add: (AiMention) -> Void
    @State private var isOpen = false

    var body: some View {
        ContentCard(padded: false) {
            VStack(spacing: 0) {
                Button {
                    withAnimation { isOpen.toggle() }
                } label: {
                    HStack(spacing: 8) {
                        Text("Também citados no documento (não incluídos)")
                            .font(.subheadline.weight(.medium))
                            .foregroundStyle(Theme.onSurface)
                            .multilineTextAlignment(.leading)
                            .frame(maxWidth: .infinity, alignment: .leading)
                        Image(systemName: "chevron.down")
                            .font(.system(size: 14, weight: .medium))
                            .foregroundStyle(Theme.onSurfaceVariant)
                            .rotationEffect(.degrees(isOpen ? 180 : 0))
                            .accessibilityHidden(true)
                    }
                    .padding(16)
                    .contentShape(Rectangle())
                }
                .buttonStyle(RowButtonStyle())
                .accessibilityValue(isOpen ? "Aberto" : "Fechado")
                .accessibilityIdentifier("ai-mentioned")
                if isOpen {
                    ForEach(mentioned) { person in
                        RowDivider(leading: 0)
                        HStack(spacing: 8) {
                            VStack(alignment: .leading, spacing: 2) {
                                Text(person.name)
                                    .font(.subheadline.weight(.medium))
                                    .foregroundStyle(Theme.onSurface)
                                Text(person.reason)
                                    .font(.caption)
                                    .foregroundStyle(Theme.onSurfaceVariant)
                            }
                            .frame(maxWidth: .infinity, alignment: .leading)
                            Button("Adicionar") { add(person) }
                                .pill(.text)
                                .accessibilityLabel("Adicionar \(person.name)")
                        }
                        .padding(.leading, 16)
                        .padding(.trailing, 4)
                        .padding(.vertical, 8)
                    }
                }
            }
        }
    }
}

/// Na lista: por que a pessoa assina e o que falta conferir ou preencher.
struct AiRowNote: View {
    let recipient: DraftRecipient

    var body: some View {
        if let note = recipient.ai {
            HStack(alignment: .firstTextBaseline, spacing: 4) {
                Image(systemName: "sparkles")
                    .foregroundStyle(Theme.accent)
                    .accessibilityHidden(true)
                Text(note.reason)
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .multilineTextAlignment(.leading)
            }
            .font(.caption)
            if recipient.missingContact {
                warning("Falta o contato.")
            }
            if let notice = recipient.checkNotice {
                warning(notice)
            }
        }
    }

    private func warning(_ text: String) -> some View {
        Text(text)
            .font(.caption)
            .foregroundStyle(Theme.warning)
    }
}

/// No destinatário: o que a IA leu do documento, com o trecho e o CPF ou CNPJ.
struct AiNoteCard: View {
    let note: AiNote

    var body: some View {
        HStack(alignment: .top, spacing: 12) {
            Image(systemName: "sparkles")
                .font(.system(size: 18))
                .accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 4) {
                Text(note.reason)
                    .font(.subheadline)
                if let quote = note.quote {
                    Text(quote)
                        .font(.caption)
                        .italic()
                }
                if let notice = note.taxIdNotice {
                    Text(notice)
                        .font(.caption)
                }
            }
            .fixedSize(horizontal: false, vertical: true)
            .frame(maxWidth: .infinity, alignment: .leading)
        }
        .foregroundStyle(Theme.onPrimaryContainer)
        .padding(16)
        .background(RoundedRectangle(cornerRadius: Theme.Radius.sm, style: .continuous).fill(Theme.primaryContainer))
        .accessibilityElement(children: .combine)
        .accessibilityIdentifier("ai-note")
    }
}

/// Assina como (o Papel de Preparar no web): até três papéis, que aparecem para quem assina e na trilha; "Outro" pede o texto. Sem
/// papel, a pessoa só assina.
struct SignRolesField: View {
    @Binding var recipient: DraftRecipient
    let roles: [SignRole]
    /// Salvar já foi tocado: o "Outro" sem o texto fica marcado.
    let attempted: Bool

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            ForEach(Array(recipient.signAs.enumerated()), id: \.element) { index, key in
                picker(at: index, selected: key)
            }
            if recipient.signAs.count < DraftRecipient.maxRoles {
                if recipient.signAs.isEmpty {
                    picker(at: 0, selected: nil)
                } else {
                    Menu {
                        options(at: recipient.signAs.count, selected: nil)
                    } label: {
                        Label("Adicionar papel", systemImage: "plus")
                            .font(.subheadline.weight(.medium))
                            .foregroundStyle(Theme.accent)
                            .frame(minHeight: 44)
                            .contentShape(Rectangle())
                    }
                    .accessibilityIdentifier("add-role")
                }
            }
            if recipient.signAs.contains(DraftRecipient.otherRole) {
                OutlinedField("Qual papel? Ex.: Síndico", text: typedLabel, error: labelError, identifier: "sign-as-label")
            }
            if recipient.needsCheck("roles") {
                Text("Confira este campo.")
                    .font(.caption)
                    .foregroundStyle(Theme.warning)
            }
        }
    }

    private var typedLabel: Binding<String> {
        Binding(get: { recipient.signAsLabel }, set: { recipient.signAsLabel = String($0.prefix(60)) })
    }

    private var labelError: String? {
        let blank = recipient.signAsLabel.trimmingCharacters(in: .whitespaces).isEmpty
        return attempted && blank ? "Escreva o papel desta pessoa." : nil
    }

    private func label(_ key: String?) -> String {
        guard let key else { return "Sem papel" }
        return roles.first { $0.key == key }?.label ?? key
    }

    private func picker(at index: Int, selected: String?) -> some View {
        Menu {
            options(at: index, selected: selected)
        } label: {
            HStack(spacing: 8) {
                Text(label(selected))
                    .font(.body)
                    .foregroundStyle(Theme.onSurface)
                    .frame(maxWidth: .infinity, alignment: .leading)
                Image(systemName: "chevron.up.chevron.down")
                    .font(.system(size: 13, weight: .medium))
                    .foregroundStyle(Theme.onSurfaceVariant)
                    .accessibilityHidden(true)
            }
            .padding(.horizontal, 16)
            .frame(minHeight: 56)
            .overlay(RoundedRectangle(cornerRadius: Theme.Radius.xs, style: .continuous).strokeBorder(Theme.outline, lineWidth: 1))
            .contentShape(Rectangle())
        }
        .accessibilityLabel("Assina como: \(label(selected))")
        .accessibilityIdentifier("sign-as-\(index)")
    }

    @ViewBuilder
    private func options(at index: Int, selected: String?) -> some View {
        if selected != nil {
            Button("Sem papel") { recipient.setRole(nil, at: index) }
        }
        ForEach(roles.filter { $0.key == selected || !recipient.signAs.contains($0.key) }) { role in
            Button {
                recipient.setRole(role.key, at: index)
            } label: {
                if role.key == selected {
                    Label(role.label, systemImage: "checkmark")
                } else {
                    Text(role.label)
                }
            }
        }
    }
}

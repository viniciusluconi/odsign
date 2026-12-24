package br.com.odsign.app.ui.whatsapp

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import br.com.odsign.app.AppModel
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.Dropzone
import br.com.odsign.app.ui.components.FeatureCard
import br.com.odsign.app.ui.components.PageGutter
import br.com.odsign.app.ui.components.PageHeader
import br.com.odsign.app.ui.components.SectionHeading
import br.com.odsign.app.ui.components.contentWidth
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.core.domain.Tone

/**
 * Aceite via WhatsApp (Envelopes/WhatsApp.vue): a apresentação, a área de envio de um documento e o Como funciona; o
 * documento abre Preparar no modo WhatsApp. Sem a forma disponível, o aviso diz o motivo (como no site).
 */
@Composable
fun WhatsAppPage(app: AppModel) {
    val feature = app.me?.features?.whatsappSigning
    val ready = feature?.available == true
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
        Column(
            Modifier.contentWidth().fillMaxSize().verticalScroll(rememberScrollState()).testTagged("whatsapp-page")
                .padding(start = PageGutter, end = PageGutter, top = 8.dp, bottom = 24.dp),
            verticalArrangement = Arrangement.spacedBy(24.dp),
        ) {
            PageHeader(
                "Aceite via WhatsApp",
                description = "Contratos rápidos, propostas, termos e autorizações: a pessoa lê o documento e aceita ali mesmo, na conversa, e você acompanha tudo pelo ODSign.",
            )
            if (!ready) {
                val reason = when {
                    feature?.locked != null -> "O aceite via WhatsApp faz parte do plano ${feature.locked}. Fale com o administrador da conta."
                    // O motivo do servidor, como no site: o do plano e o do limite são uma frase inteira; os outros completam a nossa.
                    feature?.reason != null && feature.code in listOf("plan", "quota") ->
                        "${feature.reason?.replaceFirstChar(Char::uppercaseChar)} Fale com o administrador da conta."
                    feature?.reason != null -> "O aceite via WhatsApp ${feature.reason} Fale com o administrador da conta."
                    else -> "O aceite via WhatsApp não está disponível para esta conta."
                }
                Callout(reason, tone = Tone.WARNING)
            }
            Dropzone(
                "Enviar documento", if (ready) "Toque para escolher o documento (um por envio)" else null,
                { if (ready) app.startNewEnvelope(pick = true, whatsapp = true) }, outlined = false, testTag = "whatsapp-send",
            )
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                SectionHeading("Como funciona", "Info")
                FeatureCard(
                    "Passo 1: Envie o documento", "FileText",
                    text = "Escolha o arquivo (um por envio) e informe o nome e o celular de quem vai aceitar.",
                )
                FeatureCard(
                    "Passo 2: A pessoa aceita na conversa", "brand-whatsapp",
                    text = "Ela recebe o PDF no WhatsApp do ODSign, lê com calma e toca em Assinar, ou em Recusar, com o motivo.",
                )
                FeatureCard(
                    "Passo 3: Tudo fica comprovado", "ShieldCheck",
                    text = "O envelope guarda a trilha de assinaturas com o CPF, a hora e o número, e qualquer pessoa confere o documento na verificação pública.",
                )
            }
            Box(Modifier.navigationBarsPadding())
        }
    }
}

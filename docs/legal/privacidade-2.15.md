# Política de privacidade 2.15: minuta para a revisão do dono

**Situação:** minuta de 08/12/2026, **não publicada**. Substituiria a 2.14. Motivo: o atendimento passou para o Chatwoot
(WhatsApp, chat no app e no site), a central de ajuda mudou de endereço e o Google Analytics da central espera esta versão.

## Mudanças propostas

| Onde | Texto novo |
|---|---|
| 1.1 | Central de ajuda em `ajuda.odsign.com.br`, no lugar de `odsign.com.br/ajuda`. |
| 2, tabela | "Visitas ao site e à central de ajuda, mensagens do Fale conosco e conversas com o suporte **pelo chat e** pelo WhatsApp". |
| 3.3, Site e central de ajuda | Acrescentar: "Na central de ajuda, só com o seu consentimento, o Google Analytics mede as páginas vistas, a origem da visita e dados aproximados do aparelho e da região." |
| 3.4, novo item | "**Chat com a equipe:** quando você abre o chat no site, na central de ajuda ou no aplicativo, recebemos o nome, o e-mail e as mensagens que você enviar, a página em que você está e dados técnicos da conexão (endereço IP e navegador). Usamos isso só para atender você. O chat só é carregado quando você o abre ou já tem uma conversa neste navegador." |
| 3.4, Suporte pelo WhatsApp e Respostas aos avisos | Unir: "O que você escreve ao nosso número do WhatsApp, inclusive em resposta a um convite ou aviso, chega à nossa equipe de atendimento e fica guardado no sistema de atendimento." Sai a frase de que as respostas não são lidas nem guardadas. A frase sobre os SMS fica. |
| 6.1, Hostinger | "Hospedagem dos servidores do aplicativo, do banco de dados **e do sistema de atendimento (Chatwoot), operado por nós**". |
| 6.1 e 7.1, nova linha | "Google (Google Analytics)": medir a audiência da central de ajuda, só com consentimento; Estados Unidos e outros países; prazo conforme a retenção configurada na propriedade. |
| 8.1 | Separar: o site usa só cookies necessários; a central usa também os de medição, só com consentimento. |
| 8.2 | "Na central de ajuda, os cookies de medição (`_ga` e `_ga_*`, até 2 anos) só funcionam depois que você aceita. Recusar não muda nada no uso, e você pode mudar a escolha em Preferências de cookies, no rodapé." |
| 9 | "Mensagens do Fale conosco e do suporte, inclusive as conversas **pelo chat e** pelo WhatsApp". |

A lista de cookies da seção 8 sai sozinha de `config/site.php` do site e já traz o `cw_conversation`, do chat.

## Antes de publicar

1. Confirmar o prazo das conversas do atendimento: hoje, "pelo tempo necessário para atender"; o Chatwoot não apaga sozinho.
2. Conferir a região do servidor do Chatwoot (VPS da Hostinger) e a retenção de dados da propriedade do GA4.
3. Decidir o aviso aos administradores (a seção 16 promete avisar as mudanças relevantes).
4. Ver se o Acordo de tratamento de dados muda: quem assina também pode escrever ao WhatsApp do atendimento.

Depois de publicar, ligar o Google Analytics da central (`docs/site-e-ajuda.md`).

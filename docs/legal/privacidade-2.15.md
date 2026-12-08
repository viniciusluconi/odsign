# Política de privacidade 2.15

**Situação:** **publicada em 08/12/2026**, com a aprovação do dono, vigente desde o mesmo dia. Substituiu a 2.14. Motivo: o
atendimento passou para o Chatwoot (WhatsApp, chat no app e no site), a central de ajuda mudou de endereço e passou a ter o
Google Analytics, só com aceite. Os Termos de uso e o Acordo de tratamento de dados não mudaram: só a versão e a data no topo,
que são as mesmas para os três. Cópia da 2.14 na Hostinger: `~/backups-site/odsign-legal-antes-2.15-20261208.tgz`.

## Mudanças

| Onde | Texto novo |
|---|---|
| 1.1 | Central de ajuda em `ajuda.odsign.com.br`, no lugar de `odsign.com.br/ajuda`. |
| 2, tabela | "Visitas ao site e à central de ajuda, mensagens do Fale conosco e conversas com o suporte **pelo chat e** pelo WhatsApp". |
| 3.3, Site e central de ajuda | Acrescentar: "Na central de ajuda, só com o seu consentimento, o Google Analytics mede as páginas vistas, a origem da visita e dados aproximados do aparelho e da região." |
| 3.4, novo item | "**Chat com a equipe:** quando você abre o chat no site, na central de ajuda ou no aplicativo, recebemos o nome, o e-mail e as mensagens que você enviar, a página em que você está e dados técnicos da conexão (endereço IP e navegador). Usamos isso só para atender você. O chat só é carregado quando você o abre ou já tem uma conversa neste navegador." |
| 3.4, Suporte pelo WhatsApp e Respostas aos avisos | Unir: "O que você escreve ao nosso número do WhatsApp, inclusive em resposta a um convite ou aviso, chega à nossa equipe de atendimento e fica guardado no sistema de atendimento." Sai a frase de que as respostas não são lidas nem guardadas. A frase sobre os SMS fica. |
| 6.1, Hostinger | "Hospedagem dos servidores do aplicativo, do banco de dados **e do sistema de atendimento (Chatwoot), operado por nós**". |
| 6.1 e 7.1, nova linha | "Google (Google Analytics)": medir a audiência da central de ajuda, só com consentimento; Estados Unidos e outros países; eventos por 2 meses e dados do identificador do navegador por 14 meses desde a última visita (a retenção da propriedade). |
| 8.1 | Separar: o site usa só cookies necessários; a central usa também os de medição, só com consentimento. |
| 8.2 | "Na central de ajuda, os cookies de medição (`_ga` e `_ga_*`, até 2 anos) só funcionam depois que você aceita. Recusar não muda nada no uso, e você pode mudar a escolha em Preferências de cookies, no rodapé da central. A escolha fica guardada no cookie `odsign_ajuda_analytics`, por 6 meses." |
| 9 | "Mensagens do Fale conosco e do suporte, inclusive as conversas **pelo chat e** pelo WhatsApp". |

A lista de cookies da seção 8 sai sozinha de `config/site.php` do site e já traz o `cw_conversation`, do chat.

### Acrescentados na publicação, por consequência

- **4:** a medição da central entra com a base legal do consentimento (art. 7º, I), e o atendimento cita o chat.
- **7.2:** a transferência ao Google Analytics depende do consentimento.
- **8.4:** o aplicativo guarda a conversa de quem abre o chat.
- **12.4:** sai a frase de que o número do WhatsApp não é um canal de atendimento, que contradizia a 3.4 nova.

## Conferido antes de publicar

- O servidor do Chatwoot fica no Brasil (Hostinger, mesmo data center do aplicativo).
- O Acordo não muda: a 1.3 já trata as conversas do suporte, inclusive com quem assina, como dados da Política.

## Em aberto

1. **Aviso aos administradores.** A seção 16 promete avisar as mudanças relevantes por e-mail e no app antes da vigência; nenhum
   aviso foi enviado.
2. **Prazo das conversas.** Segue "pelo tempo necessário para atender"; o Chatwoot não apaga sozinho.

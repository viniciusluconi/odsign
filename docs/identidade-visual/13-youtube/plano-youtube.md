# Canal do YouTube @od-sign: ajustes e plano de impulsionamento

Situação em 14/11/2026: 2 inscritos, 35 visualizações em 28 dias. No ar, 3 vídeos horizontais e 2 Shorts. Canal `UCAFpELgjeqmnox1C5ntvPuQ`, sem conta do Google Ads vinculada e sem o telefone confirmado.

## O que foi ajustado (14/11/2026)

- **Guia "Início" ligada** (estava desligada): trailer para quem não é inscrito, o comercial de 60 s; destaque para inscritos, o Short das formas de envio; seções "Vídeos curtos" e "Vídeos".
- **Links**: o link chamado "Instagram" levava a ods.li/odsign, que é a página de links oficiais. Agora são "Site oficial" → https://odsign.com.br (o primeiro aparece no topo do canal) e "Instagram" → @odsign.com.br.
- **Descrição do canal** reescrita (899 caracteres), com "assinatura digital e eletrônica" no início, quem assina sem conta nem aplicativo, link "Comece grátis" e o slogan.
- **Marca d'água** durante o vídeo inteiro (antes só no fim). No computador ela funciona como botão de inscrição.
- **Configurações do canal**: país Brasil, 12 palavras-chave, canal "não é conteúdo para crianças" (antes era vídeo a vídeo) e moeda em real.
- **Padrões de envio**: descrição com "Comece grátis" e link, 6 tags, categoria Ciência e tecnologia, idioma do vídeo, do título e da descrição em português do Brasil, moderação básica.
- **Vídeos**: títulos com a palavra-chave na frente, descrições com o link clicável e 3 hashtags, tags, categoria Ciência e tecnologia (todos estavam em "Pessoas e blogs") e idioma em português do Brasil.

| Vídeo | Título antes | Título agora |
|---|---|---|
| Comercial 60 s (`OVukjPVr_zk`) | ODSign: do combinado ao assinado | Assinatura digital pelo WhatsApp em minutos \| ODSign |
| Comercial 30 s (`AzgE6_7mfRE`) | ODSign: do combinado ao assinado (curto) | “Assino e te mando ainda hoje” 🙄 \| Assinatura digital ODSign |
| Planos (`7FfsjBmjlgk`) | Usuários e WhatsApp ilimitados em todos os planos \| ODSign | Assinatura digital com usuários e WhatsApp ilimitados \| ODSign |
| Short vinheta (`H2sthmtG4dM`) | ODSign vinheta: do combinado ao assinado #assinaturadigital #reels… | Do combinado ao assinado ✍️ Assinatura digital em minutos #shorts |
| Short formas de envio (`9SX02_4BpbU`) | WhatsApp, SMS ou E-mail... Conheça o ODSign | Seu cliente precisa assinar um contrato. Como o link chega? 📲 #shorts |

- **Playlist** "Assinatura digital com o ODSign: conheça a plataforma", com os 5 vídeos na ordem: 60 s, 30 s, planos e os dois Shorts.

## O que depende de você

1. **Confirmar o telefone do canal** (youtube.com/verify). Libera miniatura personalizada e o "vídeo relacionado" nos Shorts, que leva quem vê o Short ao vídeo completo. Hoje as miniaturas são quadros automáticos, e a do comercial de 30 s é só a gota azul, sem texto.
2. **Criar a conta do Google Ads e vincular ao canal** (Configurações › Canal › Configurações avançadas › Vinculação de contas do Google Ads). É o que permite anunciar e montar públicos de quem já viu os vídeos.
3. **Medir cadastros vindos de anúncio.** Feito em 14/11/2026: o cadastro guarda a campanha (UTM) e o endereço de chegada, sem cookie (`App\Support\SignupOrigin`, detalhes em `docs/site-e-ajuda.md`, seção Origem do cadastro), e o Superadmin mostra a origem no detalhe da conta. Basta todo anúncio e todo link próprio levar UTM. A tag de conversão do Google Ads (para lances por cadastro) continua dependendo da categoria de cookies de marketing com consentimento (ver `config/site.php`).

## Quais vídeos impulsionar

| Prioridade | Vídeo | Para quê | Por quê |
|---|---|---|---|
| 1 | Comercial 30 s | Anúncio principal: in-stream pulável e feed | Gancho na primeira frase ("Assino e te mando ainda hoje"), todos os benefícios em 30 s, humor e slogan. |
| 2 | Short formas de envio (34 s, vertical) | Anúncio nos Shorts | Abre com a pergunta, mostra o diferencial (WhatsApp, SMS e e-mail) e já está em 9:16. |
| 3 | Comercial 60 s | Feed (descoberta) e quem já viu o de 30 s | História completa, mas a marca só aparece por volta dos 20 s: como anúncio pulável para público frio, perde para o de 30 s. |
| 4 | Planos | Só remarketing (quem viu os comerciais ou visitou o site) | Argumento de fundo de funil, usuários e WhatsApp ilimitados em todos os planos, contra concorrentes que cobram por usuário. |
| — | Vinheta 11 s | Não impulsionar | Só marca, sem mensagem nem chamada. Daria um bumper de 6 s se cortada. |

## Método recomendado

Fazer pelo **Google Ads** e não pelo botão "Promover" do Studio. O botão é mais simples, mas segmenta pouco, e para B2B o que decide o resultado é o público.

**Fase 1: teste, 14 dias, cerca de R$ 40 por dia (perto de R$ 560 no total)**
- Campanha de **visualizações de vídeo**, que roda no in-stream, no feed e nos Shorts. Peças: o comercial de 30 s (horizontal) e o Short das formas de envio (vertical). Lance de CPV máximo; referência de mercado de R$ 0,05 a R$ 0,20 por visualização, a confirmar na primeira semana.
- Dois grupos de público para comparar:
  - **Intenção (segmento personalizado por buscas)**: assinatura digital, assinatura eletrônica, assinar contrato online, contrato digital, docusign, clicksign, zapsign, d4sign, autentique. Nome de concorrente pode ser usado no público, nunca no texto do anúncio.
  - **Contexto**: tópicos e canais de negócios, empreendedorismo, contabilidade, direito, mercado imobiliário e RH.
- Brasil, português, limite de 3 exibições por pessoa por semana. Excluir conteúdo infantil e apps de jogos.
- Link com UTM, por exemplo `https://odsign.com.br/?utm_source=youtube&utm_medium=video&utm_campaign=teste-30s`.
- Acompanhar: custo por visualização, taxa de visualização (acima de 25%), cliques e custo por visita ao site.

**Fase 2: escalar e fechar o funil**
- Manter a peça e o público com menor custo por visita e subir o orçamento aos poucos (no máximo 20% a cada 3 ou 4 dias).
- Remarketing: o vídeo dos planos para quem assistiu pelo menos 50% dos comerciais ou visitou o site.
- Com o cadastro medido: campanha **Demand Gen** com meta de cadastro, usando os vídeos e as artes do Instagram como imagens, e públicos semelhantes a quem se cadastrou.

**Ajustes nas peças para anúncio** (próxima rodada de vídeo)
- Logotipo ou nome do ODSign nos 5 primeiros segundos: quem pula ainda guarda a marca.
- Tela final com "Comece grátis em odsign.com.br".
- Versão vertical do comercial de 30 s, para os Shorts.
- Bumper de 6 s, para frequência barata no remarketing.

## Crescimento orgânico (sem anúncio)

- Shorts com frequência (2 ou 3 por semana): as 23 artes do Instagram viram Shorts de 15 a 30 s, mais perguntas frequentes ("Assinatura eletrônica tem validade jurídica?", "Quem assina precisa de certificado digital?", "Como assinar pelo celular?").
- Tutoriais horizontais de 3 a 8 minutos para quem busca no YouTube: como enviar um contrato pelo WhatsApp, como assinar pelo celular, tipos de assinatura da Lei 14.063/2020.
- Comentário fixado com o link em cada vídeo; tela final (inscrever-se e melhor vídeo) nos vídeos horizontais.
- Vídeos incorporados nos artigos da central de ajuda e links do YouTube e do Instagram no rodapé do site, que hoje não tem redes sociais.

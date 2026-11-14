# Privacidade do app (App Store Connect › Privacidade do app)

Respostas do questionário de "etiquetas de privacidade", iguais ao `ios/ODSign/Resources/PrivacyInfo.xcprivacy`.
Revisar com o encarregado (DPO) e com a Política de privacidade antes de publicar (ela deve citar o app: o token do push
e os dados do aparelho são dados novos; ver pendências).

**Rastreamento:** não. O app não usa SDK de terceiros, anúncios nem medição.

| Dado | Coletado | Ligado à pessoa | Rastreamento | Finalidade |
|---|---|---|---|---|
| Nome (usuário e destinatários) | Sim | Sim | Não | Funcionalidade do app |
| E-mail (usuário e destinatários) | Sim | Sim | Não | Funcionalidade do app |
| Telefone (destinatários com WhatsApp ou SMS) | Sim | Sim | Não | Funcionalidade do app |
| Outro conteúdo do usuário (documentos enviados) | Sim | Sim | Não | Funcionalidade do app |
| ID do dispositivo (token do push) | Sim | Sim | Não | Funcionalidade do app |
| Fotos (digitalização e fotos escolhidas viram o documento enviado) | Contam como "outro conteúdo" | Sim | Não | Funcionalidade do app |

Não coletados pelo app: localização, contatos (o seletor do sistema entrega só o contato escolhido, que vira destinatário),
histórico de navegação, diagnóstico, compras, dados financeiros, dados de saúde.

**Criptografia (exportação):** só HTTPS/TLS do sistema; `ITSAppUsesNonExemptEncryption = NO` no Info.plist.

**Classificação etária:** 4+ (sem conteúdo gerado por outros usuários exibido publicamente, sem compras, sem navegação
livre; o Safari dentro do app abre só páginas do ODSign).

# Privacidade do app (App Store Connect › Privacidade do app)

Respostas do questionário de "etiquetas de privacidade", iguais ao `ios/ODSign/Resources/PrivacyInfo.xcprivacy`.
Iguais à Política de privacidade em vigor (2.18, de 16/12/2026) e ao Acordo de tratamento de dados (a Apple é suboperadora das
notificações desde 14/12/2026, e o push leva o texto do aviso). Revisar com o encarregado (DPO) antes de publicar.

**Rastreamento:** não. O app não usa SDK de terceiros, anúncios nem medição.

| Dado | Coletado | Ligado à pessoa | Rastreamento | Finalidade |
|---|---|---|---|---|
| Nome (usuário e destinatários) | Sim | Sim | Não | Funcionalidade do app |
| E-mail (usuário e destinatários) | Sim | Sim | Não | Funcionalidade do app |
| Telefone (o da pessoa, para entrar e receber códigos; destinatários com WhatsApp ou SMS) | Sim | Sim | Não | Funcionalidade do app |
| Outros dados (categoria Other Data: CPF ou CNPJ dos contatos da conta, na tela Contatos, desde a 1.5.0) | Sim | Sim | Não | Funcionalidade do app |
| Outro conteúdo do usuário (documentos enviados) | Sim | Sim | Não | Funcionalidade do app |
| ID do dispositivo (token do push) | Sim | Sim | Não | Funcionalidade do app |
| Fotos (digitalização e fotos escolhidas viram o documento enviado) | Contam como "outro conteúdo" | Sim | Não | Funcionalidade do app |

Não coletados pelo app: localização, contatos (o seletor do sistema entrega só o contato escolhido, que vira destinatário),
histórico de navegação, diagnóstico, compras, dados financeiros, dados de saúde.

**Criptografia (exportação):** só HTTPS/TLS do sistema; `ITSAppUsesNonExemptEncryption = NO` no Info.plist.

**Classificação etária:** 4+ (sem conteúdo gerado por outros usuários exibido publicamente, sem compras, sem navegação
livre; o Safari dentro do app abre só páginas do ODSign).

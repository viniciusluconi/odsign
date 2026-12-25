# Política de privacidade 2.18.3: os códigos por SMS da conta pela Comtele

**Situação:** publicada no site em 25/12/2026, por decisão do dono, antes de a Comtele entrar em uso (`../integracoes/sms.md`, Códigos da
conta pela Comtele). Sai da 2.18.2, de 24/12/2026, e só muda a Política de privacidade; os Termos de uso e o Acordo de tratamento de dados
continuam iguais. As propostas 2.19 e 2.20 seguem pendentes e partem agora deste texto.

| Seção | Antes | Agora |
|---|---|---|
| 3.1, Códigos por SMS | "Códigos por SMS pedidos no site": o código para confirmar o celular pode ir pelo Google, com a SMS Mais de reserva | "Códigos por SMS da sua conta": os de entrar, confirmar o celular e nova senha são gerados e conferidos por nós e enviados pela Comtele, que recebe só o número e o texto do SMS, com a SMS Mais de reserva. Quando não usamos a Comtele, podem ir pelo Google |
| 6.1, Fornecedores: Comtele | (não havia) | Envio dos códigos por SMS da conta: recebe o número do celular e o texto do SMS, com o código. Local: Brasil ou exterior, conforme a infraestrutura do provedor |
| 6.1, Fornecedores: SMS Mais | envio de SMS, inclusive o código para entrar e o de nova senha, e reserva do Google | envio de SMS e reserva da Comtele e do Google |
| 7.1, Transferência internacional: Comtele | (não havia) | Brasil ou exterior; o número do celular e o texto do SMS; o necessário para a entrega e para os relatórios de envio |

- **"Brasil ou exterior":** a Comtele é brasileira, mas a política de privacidade dela, no item 7, prevê prestadores de nuvem no exterior
  (`comtele.com.br/politicas`, conferida em 25/12/2026). Se ela confirmar por escrito que os dados ficam no Brasil, dá para trocar.
- A linha do Google não mudou: ele continua previsto nos códigos de quem assina e como contingência dos da conta.
- O Acordo não muda: o celular é o do usuário da conta, e não Dado do Cliente. Se o código de quem **assina** também passar à Comtele, ela
  vira suboperadora, com o aviso de 30 dias do item 7.2.
- A Política (seção 16) promete avisar os administradores das mudanças relevantes. O `php artisan legal:notify` tem o texto desta versão;
  mandar é decisão do dono.

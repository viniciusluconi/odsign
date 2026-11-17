# Relatórios

## Para que serve
Mostra um resumo dos seus envelopes em um período: quantos foram enviados e concluídos, quantos estão em curso, recusados, anulados ou expirados. Também mostra a taxa de conclusão, o tempo médio até a conclusão e um gráfico de uso. Os dados podem ser baixados em planilha.

## Onde fica
Na página **Relatórios** do app. O título **Relatórios** aparece no topo, com o botão **Exportar CSV** ao lado. Logo abaixo fica o filtro **Período**.

## O que cada perfil vê
- **Administrador:** vê os números de toda a conta.
- **Demais perfis (remetente, visualizador):** veem apenas os envelopes que eles mesmos enviaram. Quem não envia envelopes verá os números zerados.

Por isso, duas pessoas da mesma conta podem ver números diferentes na mesma tela.

## Filtro Período
- Opções: **Últimos 7 dias**, **Últimos 30 dias**, **Últimos 90 dias** e **Últimos 365 dias**.
- Ao abrir a página, o período padrão é **Últimos 30 dias**.
- Trocar o período atualiza os cartões, o gráfico e o conteúdo do **Exportar CSV**.
- **Importante:** o período considera a **data de criação** do envelope. Um envelope criado antes do início do período não entra no relatório, mesmo que tenha sido enviado ou concluído dentro dele.

## Cartões de números
São oito cartões. Os quatro principais ficam em cima e a divisão por situação fica embaixo.

| Cartão | O que mostra |
|---|---|
| **Enviados** | Envelopes do período que já foram enviados, em qualquer situação. Rascunhos não entram. |
| **Concluídos** | Envelopes do período que foram concluídos. |
| **Taxa de conclusão** | Concluídos ÷ Enviados, em %, arredondado para número inteiro. Mostra **—** se não houver envelope enviado. |
| **Tempo médio até concluir** | Média, em horas (com uma casa decimal, ex.: "12,5 h"), entre o envio e a conclusão dos envelopes concluídos. Mostra **—** se nenhum foi concluído. |
| **Em curso** | Envelopes enviados que ainda estão em andamento, incluindo os que estão em correção. |
| **Recusados** | Envelopes recusados. |
| **Anulados** | Envelopes anulados. |
| **Expirados** | Envelopes que expiraram. |

### Clicar em um cartão
- Os cartões **Enviados**, **Concluídos**, **Em curso**, **Recusados**, **Anulados** e **Expirados** abrem a lista de envelopes já filtrada pela situação do cartão.
- A lista também é filtrada por remetente:
  - o administrador vê todos os remetentes;
  - os demais perfis veem só os próprios envelopes.
- A lista usa o período mais próximo disponível:
  - 7 dias → 7 dias;
  - 30 dias → 30 dias;
  - **90 dias → 6 meses** (a lista não tem a opção de 90 dias);
  - 365 dias → 12 meses.
- **Taxa de conclusão** e **Tempo médio até concluir** são cálculos e não abrem lista.

## Gráfico "Utilização de envelopes"
- Legenda: **Enviados** (cor mais clara) e **Concluídos** (cor mais escura, dentro da barra de enviados).
- Cada barra agrupa os envelopes pela **data de envio**. A parte escura indica quantos desses envelopes estão concluídos hoje. Ela não indica quantos foram concluídos naquele dia.
- Tamanho de cada barra:
  - **7 e 30 dias:** uma barra por dia;
  - **90 dias:** uma barra por semana (7 dias);
  - **365 dias:** uma barra a cada 30 dias.
- Os grupos são contados de hoje para trás. Por isso, a primeira barra (a mais antiga) pode cobrir menos dias que as outras.
- Ao passar o mouse (ou tocar) em uma barra, aparece a data ou o intervalo de datas e as quantidades. Exemplo: "… a …: 5 enviados, 3 concluídos".
- Abaixo do gráfico aparecem a data inicial e a data final.
- Se nada foi enviado no período, aparece o aviso **"Nenhum envelope enviado no período."** Isso não é um erro. Para ver dados, escolha um período maior em **Período**.

## Exportar CSV
- O botão **Exportar CSV** baixa uma planilha com os envelopes do período escolhido, no mesmo formato da exportação da lista de envelopes.
- O recorte é o mesmo da tela: mesmo período (pela data de criação) e mesmo perfil. O administrador recebe a conta toda; os demais, só os próprios envelopes.
- A planilha pode incluir também **rascunhos** criados no período, que não aparecem nos cartões.
- Os envelopes vêm do mais recente para o mais antigo, com limite de **5.000 envelopes**. Acima disso, só os 5.000 mais recentes entram no arquivo.
- O nome do arquivo indica o período, por exemplo "relatorio-30-dias".

## Dúvidas comuns
- **"Meu número é diferente do do meu colega."** O administrador vê a conta inteira; os outros perfis veem só os próprios envelopes.
- **"Cliquei no cartão e a lista mostrou mais envelopes."** No período de 90 dias, a lista abre com 6 meses. Para conferir os mesmos números, use 7, 30 ou 365 dias, ou ajuste a data na própria lista.
- **"Um envelope que concluí esta semana não aparece."** O relatório considera a data de criação. Se o envelope foi criado antes do período escolhido, escolha um período maior.
- **"A taxa ou o tempo médio aparece como —."** Não há envelope enviado (taxa) ou concluído (tempo médio) no período.
- **"Os rascunhos não aparecem."** Rascunhos não entram nos cartões nem no gráfico, mas podem aparecer no CSV.
- **"Sou visualizador e está tudo zerado."** Perfis que não são administradores veem apenas os envelopes que enviaram. Para ver os números da conta, é preciso o perfil de administrador.
- **"O CSV não trouxe todos os envelopes."** O arquivo tem limite de 5.000 envelopes. Escolha um período menor para exportar em partes.

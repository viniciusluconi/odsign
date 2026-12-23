# CLI do Superadmin — `superadmin.cli`

Terminal do servidor do aplicativo, como **root** e a partir da pasta `/`, no navegador (23/12/2026). Fica em **Superadmin › CLI**
(`/superadmin/cli`), logo acima de Configurações, só para quem tem o módulo. O módulo **nasce desligado para todos**, inclusive no
perfil Acesso total, e é ligado por pessoa em Configurações › Equipe Superadmin › Permissões.

## Como funciona para a pessoa

1. A página abre a janela **Entrar na CLI**, que pede só a senha do root do servidor. É a do servidor, e não a do ODSign.
2. Com a senha certa, a CLI abre em tela cheia por cima de tudo, com um terminal em `/`. **Sair** pergunta, havendo programa
   rodando, se é para deixar os terminais abertos ou encerrar tudo.
3. Recarregar a página ou entrar de outro lugar pede a senha de novo e devolve os mesmos terminais, com o que estava na tela: é um
   espaço de terminais por pessoa, numa tela por vez. Uma queda da rede é retomada sozinha, sem senha, por até 10 minutos.

O que ela tem:

- **Terminais:** abas, divisão para os lados e para baixo, ampliar um, digitar em todos ao mesmo tempo, renomear e mudar de lugar.
- **Texto:** busca (com maiúsculas, palavra inteira e expressão regular), copiar e colar com aviso quando são várias linhas, links,
  imagens no terminal (SIXEL e iTerm2, em Preferências), salvar a saída em texto ou HTML, gravar o terminal, ir de um comando ao outro e ver os que falharam na margem.
- **Arquivos:** painel que acompanha a pasta do terminal, com enviar (também soltando na tela), baixar, criar pasta, renomear e excluir.
- **Comandos guardados e histórico**, com pesquisa; a paleta (`Ctrl+Shift+P`) acha qualquer ação pelo nome.
- **Preferências:** 13 esquemas de cores, letra, cursor, som, avisos, tempo sem uso e atalhos de teclado editáveis. Ficam no navegador.
- **Rodapé:** servidor, pasta, programa em uso ou o resultado do último comando, uso do servidor, tamanho do terminal e tempo de resposta.
- **Celular:** barra com Esc, Tab, Ctrl, Alt e setas.

No Chrome e no Edge, em tela cheia, atalhos como `Ctrl+W` e `Ctrl+T` vão para o terminal (Keyboard Lock). Nos outros navegadores,
esses poucos continuam sendo do navegador.

## Como funciona por dentro

```
Navegador ⇄ WebSocket (TLS) ⇄ nginx do host ⇄ odsign-cli.service (gateway.py, usuário odsign-cli)
          ⇄ odsign-cli-root@.service (login.sh) ⇄ su ⇄ agent.py, como root
```

| Peça | O que faz |
|---|---|
| `CliController`, `App\Services\Host\CliGateway` | A página, o ingresso da conexão (HMAC, 60 s, uma vez só) e os pedidos assinados do serviço (`POST /api/cli`) |
| `scripts/cli/gateway.py` | O serviço que o nginx chama: confere origem e ingresso, conta as senhas erradas, bloqueia, retoma e leva as mensagens. Sem privilégio nenhum e sem acesso à internet |
| `scripts/cli/login.sh` | Passa a senha ao `su` do servidor, o único que decide se ela vale (PAM) |
| `scripts/cli/agent.py`, `shell.bash` | Depois da senha, como root: abre os terminais, os arquivos e os números do rodapé |
| `resources/js/lib/cli/`, `Components/Superadmin/Cli/`, `resources/css/cli.css` | A tela, sobre o [xterm.js](https://xtermjs.org) 6 |

A versão é um número só, igual em `CliGateway::VERSION`, `gateway.py` e `agent.py`: muda quando o que um diz ao outro
muda, e a página passa a pedir o instalador de novo.

## Segurança

- **A senha do root nunca passa pelo app.** Vai do navegador ao serviço do host e dele ao `su`; não é guardada, comparada nem
  escrita em registro. O que se digita e o que aparece na tela também não são registrados.
- **Quem pode abrir:** membro da equipe com o módulo e as duas etapas ligadas, fora do "acessar como", com o ingresso assinado. O
  serviço pergunta ao app a cada minuto se isso continua valendo; tirou o módulo ou encerrou a sessão, a CLI fecha.
- **Senhas erradas:** 5 da mesma pessoa ou 10 de todas em 15 minutos fecham a entrada por 15 minutos, também depois de reiniciar o serviço.
- **Sem uso** (5 minutos a 2 horas; 30 minutos de início), a tela bloqueia e pede a senha. Os terminais sem tela aberta encerram
  sozinhos (10 minutos a 24 horas; 8 horas de início). O que foi deixado com `nohup` ou `tmux` continua.
- **Registro:** entradas, senhas erradas, pausas e saídas ficam em Atividades (`cli_*`); a entrada avisa os outros da equipe com o
  módulo Sistema, e a pausa, todos eles (`platform.security`).
- **A página** só roda o JavaScript do próprio app (CSP com nonce) e abre sempre numa carga completa, porque a política vale para o
  documento inteiro.
- **Fora do WAF:** o terminal é uma conexão WebSocket, que o WAF não atende e em que todo comando pareceria um ataque. Só o endereço
  exato `/superadmin/cli/servidor` vai do nginx ao serviço; a página, o ingresso e o `/api/cli` passam pelo WAF.

**O risco que fica.** Antes da CLI, dominar o aplicativo não dava o root do servidor. Com ela, quem dominar o aplicativo ou a sessão
de alguém com o módulo pode alterar a página e capturar a senha do root quando ela for digitada, e o servidor é dividido com o Orvya.
Por isso: módulo ligado só para quem usa, senha do root longa e só dela, e `--desinstalar` quando a CLI não for mais necessária.
Quem tem o módulo Equipe pode ligar a CLI para si, mas continua precisando da senha do root.

## Instalar, atualizar e tirar

Precisa de servidor próprio com systemd e Python 3.10 ou mais novo; na hospedagem compartilhada (`HOSTING=shared`), a página diz que
não está disponível.

```bash
sudo bash scripts/install-cli-agent.sh                 # instala ou atualiza (encerra os terminais abertos)
sudo bash scripts/install-cli-agent.sh --desinstalar   # tira tudo
```

O instalador copia os scripts para `/usr/local/lib/odsign-cli` (do root, fora do checkout: mudar o repositório não muda o que roda
como root), cria o usuário `odsign-cli`, a chave (`/etc/odsign/cli.json` e `storage/app/cli/gateway.json`, só do dono) e as unidades do
systemd. **Não mexe no nginx:** na primeira vez, cole no arquivo do site o trecho que ele mostra (o mesmo de
`docker/nginx/odsign-app.conf`), rode `nginx -t` e `systemctl reload nginx`.

Quando a página disser que o servidor está em outra versão, rode o instalador por SSH ou pelo console do provedor.

| O que a página diz | O que fazer |
|---|---|
| O serviço não respondeu | `systemctl status odsign-cli` e `journalctl -u 'odsign-cli*'` |
| O nginx ainda não encaminha | Colar o trecho no arquivo do site |
| Instalado para outro endereço | Conferir o `APP_URL` do `.env` e instalar de novo |
| Não reconheceu este aplicativo | A chave ou o relógio não confere: instalar de novo |
| O servidor não abriu o terminal | O root sem senha ou o `su` recusado: `journalctl -u 'odsign-cli*'` |

## Testes

- `tests/Feature/CliTest.php`: módulo, página, ingresso, conferências e Atividades.
- `python3 -m unittest discover -s scripts/cli -t scripts/cli`: o serviço e o agente de verdade (no CI, `web.yml`).
- `tests/Browser/cli.spec.ts`: a tela com o serviço e o agente de verdade; só o `su` é de mentira.

# ODSign para Android

App nativo (Kotlin + Jetpack Compose, Android 9+, celular) de quem envia documentos para assinatura: as mesmas telas,
funções e regras do app do iPhone (`ios/`), no layout do app web com a gaveta lateral no estilo do app do Claude (desde
16/12/2026, versão 1.4.0), em Compose com o Material 3 e os papéis de cor do ODSign. Funcionamento e diferenças de plataforma em
[`docs/modulos/app-android.md`](../docs/modulos/app-android.md); estratégia e regras das lojas em
[`docs/estrategia-app-ios.md`](../docs/estrategia-app-ios.md) (valem para o Android, com as notas do módulo).

## Tudo roda aqui (Linux)

Compilar, testar (inclusive as telas, pelo Robolectric, sem emulador), assinar e gerar o APK e o AAB da Play Store.
O GitHub Actions faz o mesmo (`android.yml`) e envia o AAB ao Google Play. O Gradle roda num contêiner com memória limitada (a VPS divide a RAM com a produção);
o SDK do Android e o cache ficam em `~/.android-build` (fora do repositório).

Primeira vez (SDK do Android, só das fontes oficiais do Google):

```bash
mkdir -p ~/.android-build/sdk/cmdline-tools && cd ~/.android-build && curl -LO https://dl.google.com/android/repository/commandlinetools-linux-16111833_latest.zip
```

```bash
docker run --rm -v ~/.android-build:/b -w /b/sdk/cmdline-tools eclipse-temurin:21-jdk sh -c 'jar xf /b/commandlinetools-linux-16111833_latest.zip && mv cmdline-tools latest && chmod +x latest/bin/*'
```

```bash
docker run --rm -v ~/.android-build:/b eclipse-temurin:21-jdk /b/sdk/cmdline-tools/latest/bin/sdkmanager --sdk_root=/b/sdk "platforms;android-36" "platforms;android-37.1" "build-tools;37.0.0"
```

Testes do núcleo e do app, com as imagens de cada tela em `android/app/build/outputs/roborazzi/`:

```bash
android/scripts/docker-gradle.sh :core:test :app:recordRoborazziDebug
```

APK assinado (para instalar direto) e AAB (para a Play Store):

```bash
android/scripts/docker-gradle.sh :app:assembleRelease :app:bundleRelease
```

Saem em `android/app/build/outputs/apk/release/app-release.apk` e `android/app/build/outputs/bundle/release/app-release.aab`.
Se o Gradle morrer no meio ("daemon disappeared", falta de memória com os testes e o release juntos), rode com
`ANDROID_BUILD_MEMORY=3200m ANDROID_BUILD_SWAP=3200m` antes do script (04/12/2026).
Lint do Android: `android/scripts/docker-gradle.sh :app:lintRelease`.

Ícones (Material Symbols Outlined em vetores de 24 dp, os mesmos do app web; marcas no Bootstrap Icons),
depois de mudar `scripts/icons/map.json` (`ios` e `android`):

```bash
node scripts/icons/build.mjs
```

Marca (logotipo, símbolo, ícone adaptativo e ícone das notificações), a partir de `public/brand`:

```bash
node android/scripts/brand.mjs
```

O núcleo usa as mesmas fixtures da API do app que o iPhone (`ios/ODSignCore/Tests/ODSignCoreTests/Fixtures`): mudou a
API do app, regrave as fixtures (`ios/README.md`) e rode os testes dos dois núcleos.

Build de depuração com dados de exemplo, sem rede nem login: abra o app com o extra `ODSignMock` (só no build de
depuração, `br.com.odsign.app.debug`).

## Continuar com o Google

O login, o cadastro e a senha nova são telas do app (`app/.../ui/auth`, API em
[`docs/modulos/app-login.md`](../docs/modulos/app-login.md)); o Google vem pelo Credential Manager. Para funcionar:

- Superadmin › Integrações › Google: o ID do cliente do tipo **Aplicativo da Web** (o app o recebe de
  `GET /api/app/auth/options` e o usa como `serverClientId`).
- Google Cloud, no mesmo projeto: um cliente OAuth do tipo **Android** com o pacote `br.com.odsign.app` e o SHA-1 de cada
  certificado (assinatura de apps da Play, em Play Console › Integridade do app, e a chave de upload) e outro com o pacote
  `br.com.odsign.app.debug` e o SHA-1 da chave de depuração.

SHA-1 da chave de upload e da chave de depuração (o `docker-gradle.sh` guarda a de depuração em
`~/.android-build/gradle/android-user/debug.keystore`, criada no primeiro build, para o SHA-1 não mudar a cada build):

```bash
docker run --rm -v "$PWD/android/signing":/s eclipse-temurin:21-jdk keytool -list -v -keystore /s/odsign-upload.jks
```

```bash
docker run --rm -v ~/.android-build/gradle/android-user:/k eclipse-temurin:21-jdk keytool -list -v -keystore /k/debug.keystore -storepass android
```

## Assinatura e Play Store

- `android/signing/` guarda a chave de upload (`odsign-upload.jks`) e as senhas (`keystore.properties`): fica fora do git
  (`.gitignore`) e não deve sair daqui a não ser para um cofre de senhas. Perder a chave de upload obriga a pedir a troca
  ao suporte do Google; a chave que assina o app na loja fica com o Google (assinatura de apps da Play).
- Sem `android/signing/keystore.properties`, o release sai sem assinatura.
- Push: sem `android/firebase.properties` (`projectId`, `appId`, `apiKey`, `senderId` do app Android no projeto do
  Firebase), o app sai com o push desligado. No servidor, a conta de serviço vai em `FCM_SERVICE_ACCOUNT` (`.env`).
- App Links: depois da primeira publicação, o SHA-256 do certificado de assinatura de apps (Play Console › Integridade do
  app) e o do upload vão em `ANDROID_CERT_SHA256` no `.env` (separados por vírgula): o servidor passa a responder o
  `/.well-known/assetlinks.json`.

Passo a passo da publicação em `docs/modulos/app-android.md` § 8.

Pelo GitHub Actions (desde 16/12/2026): Actions › Android › Run workflow, com `interno` (testes internos) ou `producao`
(rascunho na Produção). Antes da primeira vez, o dono grava os secrets da assinatura com
`android/scripts/github-secrets.sh` (detalhes em `docs/modulos/app-android.md` § 8).

## Estrutura

- `core/`: Kotlin puro (modelos da API, cliente HTTP com o login, o cadastro e a senha nova, regras e textos, telefone igual ao `App\Support\Phone`, dados
  de exemplo e servidor falso) e os testes, iguais aos do `ODSignCore` do iPhone.
  Os testes rodam na JVM 21, mas o núcleo vai para o Android 9: só APIs do Java que existem na API 28 (ex.:
  `URLEncoder.encode(texto, "UTF-8")`, nunca com `Charsets.UTF_8`, que é da API 33 e fechava o app no Entrar). O lint do
  Android não confere módulo JVM; o `AndroidCompatibilityTest` barra os casos conhecidos.
- `app/`: o app (Compose): `ui/` (a camada de telas de 16/12/2026: tema com os papéis de `palette.css`, componentes, a
  gaveta e o cabeçalho, entrada, Início, Envelopes, Enviar, Notificações, Pesquisar e Configurações), `design/` (ícones e
  serviços do sistema), `auth/AuthModel` e `AppModel` (sessão, a página da gaveta e a pilha de telas, push, bloqueio),
  serviços do Android e testes.
- `scripts/`: Gradle no contêiner e a marca.
- `metadata/`: textos da página da Play Store, segurança dos dados e notas para a revisão.

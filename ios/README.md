# ODSign para iPhone

App nativo (SwiftUI, iOS 17+, só iPhone) de quem envia documentos para assinatura. Estratégia e regras da App Store em
[`docs/estrategia-app-ios.md`](../docs/estrategia-app-ios.md); funcionamento (login, API do app, push) em
[`docs/modulos/app-ios.md`](../docs/modulos/app-ios.md).

## Sem Mac: o que roda onde

- **Aqui (Linux):** o código, os testes do núcleo (`ODSignCore`) e a assinatura (certificado e perfil pela API).
- **GitHub Actions (macOS):** compilar, testar no simulador, gerar as capturas e enviar ao TestFlight.
- **iPhone:** testar pelo TestFlight.

## Comandos

Testes do núcleo (Swift 6.2 num contêiner):

```bash
docker run --rm -v "$PWD/ios/ODSignCore":/pkg:ro swift:6.2-noble bash -c 'cp -r /pkg /tmp/p && cd /tmp/p && swift test'
```

Recursos de marca (fonte Commissioner, logotipos, cores e ícone do app), depois de mudar os arquivos de marca:

```bash
php ios/scripts/brand.php
```

Ícones (Hugeicons Stroke Rounded, os mesmos do app web), depois de mudar `scripts/icons/map.json` › `ios` (o nome e os
tamanhos em que as telas usam cada ícone; `docs/design-system.md` › Ícones): o gerador do app web também grava o catálogo
do iPhone (`ODSign/Resources/Assets.xcassets/Icons`), um imageset por tamanho com o traço da escala já em contorno.

```bash
node scripts/icons/build.mjs
```

Fixtures da API do app (as respostas reais que os testes do núcleo decodificam), depois de mudar a API do app:

```bash
MOBILE_FIXTURES_OUT=ios/ODSignCore/Tests/ODSignCoreTests/Fixtures php -d memory_limit=1G vendor/bin/phpunit tests/Feature/MobileAppFixturesTest.php
```

Num Mac (opcional), para abrir no Xcode:

```bash
brew install xcodegen && cd ios && xcodegen generate && open ODSign.xcodeproj
```

Com o argumento de inicialização `-ODSignMock` o app roda com dados de exemplo, sem rede nem login.

## Assinatura e TestFlight

1. Chave da API do App Store Connect (de equipe, papel Admin) e o `.p8` baixado.
2. Na raiz do repositório:

```bash
export ASC_KEY_ID=XXXXXXXXXX ASC_ISSUER_ID=00000000-0000-0000-0000-000000000000 ASC_KEY_PATH=$HOME/AuthKey_XXXXXXXXXX.p8
```

```bash
php ios/scripts/asc.php check
```

```bash
php ios/scripts/asc.php bundle
```

```bash
php ios/scripts/asc.php certificate
```

```bash
php ios/scripts/asc.php profile
```

```bash
php ios/scripts/asc.php secrets --gh
```

3. Criar o app no App Store Connect (Bundle ID `br.com.odsign.app`): a API da Apple não cria apps.
4. GitHub › Actions › iOS › Run workflow › `testes` e, depois, `testflight`.

`ios/signing/` guarda a chave privada e o certificado: fica fora do git (`.gitignore`) e não deve sair do seu computador
a não ser para os secrets do GitHub.

## Estrutura

- `ODSignCore/`: pacote Swift só com Foundation (modelos, cliente da API, PKCE, regras, dados de exemplo) e os testes.
- `ODSign/`: o app (entrada, design, telas, recursos e entitlements).
- `ODSignTests/` e `ODSignUITests/`: testes no simulador; o teste de interface gera as capturas da App Store.
- `scripts/`: marca, assinatura e auxiliares do CI.
- `metadata/`: textos da página da App Store, notas para a revisão e respostas de privacidade.
- `project.yml`: projeto do XcodeGen (o `.xcodeproj` é gerado e não vai para o git).

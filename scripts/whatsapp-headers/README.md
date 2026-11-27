# Imagens de cabeçalho dos modelos do WhatsApp

`public/whatsapp/{nome}.png` (1200×628, proporção 1,91:1) são as imagens do cabeçalho dos modelos de relacionamento
(`odsign_boas_vindas` usa `boas-vindas`; o editor do Superadmin usa `marca` em "Imagem da marca"). A amostra vai para a
Meta na criação do modelo (Resumable Upload API) e o envio usa o link público `APP_URL/whatsapp/{nome}.png`.
Mesmo visual da imagem do site (`scripts/site-og`), com a Inter (Display no título) desde 27/11/2026 (as imagens de `public/whatsapp` ainda são as da Amazon Ember até serem regeradas). Sem a marca ICP-Brasil (exige autorização do ITI).

Para regerar (texto em `render.mjs`), com o Playwright já usado pelas capturas:

```bash
cp resources/fonts/web/inter/Inter-Regular.woff2 resources/fonts/web/inter/InterDisplay-Regular.woff2 resources/fonts/web/inter/InterDisplay-Bold.woff2 public/brand/odsign-horizontal-negativo.svg scripts/whatsapp-headers/
docker run --rm --network host -v "$PWD/scripts/whatsapp-headers:/w" -v "<pasta com node_modules do playwright@1.49.1>:/w/node_modules:ro" -w /w mcr.microsoft.com/playwright:v1.49.1-noble node render.mjs
cp scripts/whatsapp-headers/out/*.png public/whatsapp/
```

Trocar a imagem de um modelo já aprovado não muda o envio (o link é o mesmo); só a amostra guardada pela Meta fica a antiga.

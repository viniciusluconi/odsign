# Detecção de rosto e de documento na selfie com documento

Os dois arquivos são lidos pela página (orientação ao vivo) e pelo servidor (conferência da foto recebida), com a mesma
conta dos dois lados. O Vite publica o primeiro com hash em `public/build/assets` e põe o segundo dentro do JavaScript.

| Arquivo | O que é | Quem lê |
|---|---|---|
| `facenet.bin` | Pesos do detector de rosto YuNet | `app/Services/Identity/FaceDetector.php`, `resources/js/lib/faceDetect.ts` |
| `card-model.json` | Votação que diz se um retângulo parece um documento | `app/Services/Identity/CardFinder.php`, `resources/js/lib/cardFinder.ts` |

Só dizem onde há um rosto e se há um documento: não reconhecem nem comparam pessoas, nem leem ou identificam o documento.
Medições e limites em `docs/modulos/auth-selfie.md`.

## `facenet.bin`

Pesos do **YuNet** (Wei Wu, Hanyang Peng e Shiqi Yu, "YuNet: A Tiny Millisecond-level Face Detector", 2023), tirados sem
alteração de `face_detection_yunet_2023mar.onnx` do OpenCV Zoo
(<https://huggingface.co/opencv/face_detection_yunet>, SHA-256
`8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4`), sem a saída dos pontos do rosto (olhos, nariz e
boca), que não é usada. 203.980 bytes, SHA-256 `0f75753ce60998459b5940db5debfc0d8ba544068f7edfe6c7e196ec5f88e9d3`.

Formato: as 47 convoluções na ordem da rede; em cada uma, canais de entrada, canais de saída e lado do filtro (int32), os
pesos e os termos constantes (float32), tudo little-endian. O resultado confere com o do OpenCV até a terceira casa.

## `card-model.json`

Feito aqui (22/12/2026): 80 árvores de até 3 níveis (gradient boosting), com `base`, `rate` e, em cada nó, `[medida, corte,
nó se menor ou igual, nó se maior]`; medida `-1` é uma folha, com o voto no lugar do corte. As medidas são as de
`CardFinder::features`, na ordem: mudar a ordem ou a conta delas exige calibrar de novo. Nenhuma imagem do conjunto de
calibração está no arquivo nem no repositório.

## Licença do YuNet

```
MIT License

Copyright (c) 2020 Shiqi Yu <shiqi.yu@gmail.com>

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

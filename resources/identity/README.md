# Detector de rosto da selfie com documento

`facefinder.bin` é a cascata de detecção de rosto de frente do **pico** ("Pixel Intensity Comparison-based Object
detection", Nenad Markuš et al., 2013, <https://arxiv.org/abs/1305.4537>), copiada sem alterações de
`rnt/cascades/facefinder` do repositório <https://github.com/nenadmarkus/pico> (commit `7d550c78`, setembro de 2020;
239.632 bytes, SHA-256 `d8014993e7298c7b1865d1f8b855d6dbf4ec5c808bf879e2091ab6837abf90cd`).

O mesmo arquivo é usado nos dois lados da forma de autenticação "Selfie com documento":

| Onde | Para quê |
|---|---|
| `resources/js/lib/faceDetect.ts` (porte do picojs) | Orientação ao vivo na câmera frontal (aproxime, afaste, centralize). O Vite publica o arquivo com hash em `public/build/assets`. |
| `app/Services/Identity/FaceDetector.php` (porte para PHP) | Conferência no servidor da selfie recebida (há um rosto de frente, do tamanho certo, fora da moldura do documento). |

Só detecta onde há um rosto de frente: não reconhece nem compara pessoas. Detalhes em `docs/modulos/auth-document.md`.

## Licença

O pico e o picojs (<https://github.com/nenadmarkus/picojs>) são distribuídos sob a licença MIT:

```
The MIT License

Copyright (c) 2013 Nenad Markus

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
```

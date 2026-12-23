export const SIGNATURE_FONTS = [
    { key: 'Dancing Script', css: "600 64px 'Dancing Script'", cls: 'font-sig-1' },
    { key: 'Great Vibes', css: "64px 'Great Vibes'", cls: 'font-sig-2' },
    { key: 'Allura', css: "64px 'Allura'", cls: 'font-sig-3' },
    { key: 'Sacramento', css: "64px 'Sacramento'", cls: 'font-sig-4' },
    { key: 'Caveat', css: "500 60px 'Caveat'", cls: 'font-sig-5' },
];

/** Renderiza um texto em fonte cursiva para PNG transparente (dataURL), recortado ao conteúdo. */
export async function textToPng(text: string, fontKey: string): Promise<string> {
    const f = SIGNATURE_FONTS.find((x) => x.key === fontKey) ?? SIGNATURE_FONTS[0];
    await document.fonts.load(f.css, text).catch(() => {
        // A fonte que falhou uma vez só é pedida de novo com a página recarregada.
        throw new Error('A letra da assinatura não carregou. Confira a internet, atualize a página e tente de novo.');
    });
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d')!;
    ctx.font = f.css;
    const w = Math.ceil(ctx.measureText(text).width) + 40;
    canvas.width = Math.max(w, 120);
    canvas.height = 110;
    ctx.font = f.css;
    ctx.fillStyle = '#0E132F';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, 20, 58);
    return trim(canvas);
}

/** Recorta as bordas transparentes de um canvas e devolve PNG. */
export function trim(canvas: HTMLCanvasElement, pad = 6): string {
    const ctx = canvas.getContext('2d')!;
    const { width, height } = canvas;
    const data = ctx.getImageData(0, 0, width, height).data;
    let minX = width, minY = height, maxX = -1, maxY = -1;
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            if (data[(y * width + x) * 4 + 3] > 10) {
                if (x < minX) minX = x;
                if (y < minY) minY = y;
                if (x > maxX) maxX = x;
                if (y > maxY) maxY = y;
            }
        }
    }
    if (maxX < 0) return '';
    const out = document.createElement('canvas');
    out.width = maxX - minX + 1 + pad * 2;
    out.height = maxY - minY + 1 + pad * 2;
    out.getContext('2d')!.drawImage(canvas, minX, minY, maxX - minX + 1, maxY - minY + 1, pad, pad, maxX - minX + 1, maxY - minY + 1);
    return out.toDataURL('image/png');
}

/** Lê imagem enviada, limita a 3 MB e normaliza para PNG com fundo branco removido (simples). */
export function fileToPng(file: File): Promise<string> {
    return new Promise((resolve, reject) => {
        if (file.size > 3 * 1024 * 1024) return reject(new Error('Imagem acima de 3 MB.'));
        if (!/image\/(png|jpe?g|gif|bmp)/.test(file.type)) return reject(new Error('Use GIF, JPG, PNG ou BMP.'));
        const img = new Image();
        img.onload = () => {
            const scale = Math.min(1, 600 / img.width, 240 / img.height);
            const c = document.createElement('canvas');
            c.width = Math.round(img.width * scale);
            c.height = Math.round(img.height * scale);
            const ctx = c.getContext('2d')!;
            ctx.drawImage(img, 0, 0, c.width, c.height);
            const d = ctx.getImageData(0, 0, c.width, c.height);
            for (let i = 0; i < d.data.length; i += 4) {
                if (d.data[i] > 235 && d.data[i + 1] > 235 && d.data[i + 2] > 235) d.data[i + 3] = 0;
            }
            ctx.putImageData(d, 0, 0);
            resolve(trim(c) || c.toDataURL('image/png'));
        };
        img.onerror = () => reject(new Error('Não foi possível ler a imagem.'));
        img.src = URL.createObjectURL(file);
    });
}

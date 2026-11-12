import { toast } from '@/lib/toast';

/** Copia o texto para a área de transferência e confirma no toast ("Token copiado."); sem permissão, explica como copiar. */
export async function copyText(text: string, what: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        toast(`${what} copiado.`);
    } catch {
        toast('Não foi possível copiar. Selecione o texto e copie.', 'error');
    }
}

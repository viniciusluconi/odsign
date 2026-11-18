import { onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue';

/**
 * Segundos que faltam para reenviar um código (entrar por SMS, recuperar a senha, confirmar o celular, cadastro, Google e
 * os códigos da assinatura): começa no valor de `source`, desce um por segundo até zero e recomeça quando `source` muda
 * (o servidor manda o novo intervalo depois de cada envio). `restart(s)` recomeça na hora, sem esperar a página.
 */
export function useCountdown(source: () => number | null | undefined): { wait: Ref<number>; restart: (seconds?: number) => void } {
    const wait = ref(source() ?? 0);
    let timer: ReturnType<typeof setInterval> | undefined;
    onMounted(() => (timer = setInterval(() => (wait.value = Math.max(0, wait.value - 1)), 1000)));
    onBeforeUnmount(() => clearInterval(timer));
    watch(source, (v) => (wait.value = v ?? 0));
    return { wait, restart: (seconds) => (wait.value = seconds ?? source() ?? 0) };
}

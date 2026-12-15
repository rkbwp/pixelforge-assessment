import { computed, onBeforeUnmount, ref, watch } from 'vue';

// Seconds since a generation was created, ticking only while it is unfinished,
// so a slow image doesn't look stuck.
export function useElapsed(generation) {
    const now = ref(Date.now());
    let timer = null;

    watch(
        () => generation().is_final,
        (final) => {
            clearInterval(timer);
            if (!final) timer = setInterval(() => (now.value = Date.now()), 1000);
        },
        { immediate: true },
    );
    onBeforeUnmount(() => clearInterval(timer));

    return computed(() => {
        const seconds = Math.max(0, Math.floor((now.value - new Date(generation().created_at)) / 1000));
        return seconds < 60 ? `${seconds}s` : `${Math.floor(seconds / 60)}m ${seconds % 60}s`;
    });
}

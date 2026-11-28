import { ref, watch } from 'vue';
import { runCheck } from '../api/whois';
import { useApiError } from './useApiError';

/**
 * Loads one live check for a domain and reloads when the domain changes.
 * Pass { lazy: true } to wait for an explicit load() call.
 */
export function useCheck(kind, domain, { lazy = false } = {}) {
    const { resolve } = useApiError();
    const data = ref(null);
    const error = ref(null);
    const loading = ref(false);

    async function load() {
        loading.value = true;
        error.value = null;

        try {
            data.value = (await runCheck(kind, domain.value)).data;
        } catch (err) {
            data.value = null;
            error.value = resolve(err);
        } finally {
            loading.value = false;
        }
    }

    watch(domain, () => {
        data.value = null;
        error.value = null;

        if (! lazy) {
            load();
        }
    }, { immediate: true });

    return { data, error, loading, load };
}

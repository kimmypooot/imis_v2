import { onBeforeUnmount, ref, watch } from 'vue';

const xsrfToken = () => decodeURIComponent(document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');

/**
 * A preview rendered by the server (Email Templates): POSTs the draft to
 * `url()` a moment after it last changed, and keeps only the latest answer.
 *
 * @param {() => string} url  where to POST
 * @param {() => object} body  the draft; watched, so typing refreshes the preview
 */
export function useLivePreview(url, body, { delay = 350 } = {}) {
    const preview = ref(null);
    const loading = ref(false);
    const failed = ref(false);
    let timer = null;
    let latest = 0;

    const load = async () => {
        const request = ++latest;
        loading.value = true;
        try {
            const response = await fetch(url(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify(body()),
            });
            if (request !== latest) {
                return;
            }
            failed.value = !response.ok;
            if (response.ok) {
                preview.value = await response.json();
            }
        } catch {
            if (request === latest) {
                failed.value = true;
            }
        } finally {
            if (request === latest) {
                loading.value = false;
            }
        }
    };

    watch(() => [url(), JSON.stringify(body())], () => {
        clearTimeout(timer);
        timer = setTimeout(load, delay);
    }, { immediate: true });
    onBeforeUnmount(() => clearTimeout(timer));

    return { preview, loading, failed };
}

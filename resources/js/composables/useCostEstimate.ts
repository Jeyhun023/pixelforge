import { useDebounceFn } from '@vueuse/core';
import type { MaybeRefOrGetter } from 'vue';
import { ref, toValue, watch } from 'vue';
import { estimate as estimateRoute } from '@/routes/generations';
import type { CostEstimate } from '@/types';

type EstimateInput = {
    prompt: string;
    size: string;
    quality: string;
    referenceImages: number;
};

/**
 * Counts characters the way the server (mb_strlen) and Pixelforge do: Unicode
 * code points, not UTF-16 units or graphemes. Trimmed like Laravel's TrimStrings.
 */
export function promptCharacters(prompt: string): number {
    return Array.from(prompt.trim()).length;
}

/**
 * Live price preview from the server's cost calculator. Only the prompt's
 * length is sent, never the prompt itself.
 */
export function useCostEstimate(input: MaybeRefOrGetter<EstimateInput>) {
    const estimate = ref<CostEstimate | null>(null);
    const loading = ref(false);
    const error = ref<string | null>(null);

    let controller: AbortController | null = null;

    async function load(): Promise<void> {
        const { prompt, size, quality, referenceImages } = toValue(input);

        controller?.abort();
        controller = new AbortController();
        loading.value = true;

        try {
            const response = await fetch(
                estimateRoute.url({
                    query: {
                        characters: promptCharacters(prompt),
                        size,
                        quality,
                        reference_images: referenceImages,
                    },
                }),
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            );

            if (!response.ok) {
                throw new Error('Pricing is temporarily unavailable.');
            }

            estimate.value = (await response.json()) as CostEstimate;
            error.value = null;
        } catch (e) {
            if (e instanceof DOMException && e.name === 'AbortError') {
                return;
            }

            error.value =
                e instanceof Error ? e.message : 'Could not load the estimate.';
        } finally {
            loading.value = false;
        }
    }

    const debouncedLoad = useDebounceFn(load, 250);

    watch(
        () => toValue(input),
        (next, previous) => {
            // Typing only changes the text-token count, so debounce it; option changes are instant.
            const onlyPromptChanged =
                previous !== undefined &&
                next.size === previous.size &&
                next.quality === previous.quality &&
                next.referenceImages === previous.referenceImages;

            void (onlyPromptChanged ? debouncedLoad() : load());
        },
        { immediate: true, deep: true },
    );

    return { estimate, loading, error };
}

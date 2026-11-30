import { usePoll } from '@inertiajs/vue3';
import type { MaybeRefOrGetter } from 'vue';
import { computed, toValue, watch } from 'vue';
import type { Generation } from '@/types';

const POLL_INTERVAL_MS = 2000;

/**
 * Re-fetches just the given page prop every couple of seconds while any of
 * the listed generations is still in progress, and stops once all are final.
 */
export function useLiveGenerations(
    generations: MaybeRefOrGetter<Generation[]>,
    prop: string,
) {
    const inProgress = computed(() =>
        toValue(generations).some((generation) => !generation.is_final),
    );

    // Credits change when a generation finishes (reservation → actual charge), so refresh them too.
    const { start, stop } = usePoll(
        POLL_INTERVAL_MS,
        { only: [prop, 'credits'] },
        { autoStart: false },
    );

    watch(
        inProgress,
        (active) => {
            if (active) {
                start();
            } else {
                stop();
            }
        },
        { immediate: true },
    );

    return { inProgress };
}

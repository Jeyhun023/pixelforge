<script setup lang="ts">
import { Info, LoaderCircle } from '@lucide/vue';
import { computed } from 'vue';
import { formatNumber } from '@/lib/format';
import type { CostEstimate } from '@/types';

const props = defineProps<{
    estimate: CostEstimate | null;
    loading: boolean;
    error: string | null;
    markupPercent: number;
}>();

const rows = computed(() => {
    if (!props.estimate) {
        return [];
    }

    const typical = props.estimate.typical.tokens;
    const maximum = props.estimate.maximum.tokens;

    return [
        {
            label: 'Prompt text',
            typical: typical.input_text_tokens,
            maximum: maximum.input_text_tokens,
        },
        {
            label: 'Reference images',
            typical: typical.input_image_tokens,
            maximum: maximum.input_image_tokens,
        },
        {
            label: 'Image output',
            typical: typical.output_tokens,
            maximum: maximum.output_tokens,
        },
        {
            label: 'Reasoning',
            typical: typical.reasoning_tokens,
            maximum: maximum.reasoning_tokens,
        },
    ];
});
</script>

<template>
    <aside class="space-y-5 rounded-xl border bg-card p-6" aria-live="polite">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-medium">Cost estimate</h2>
            <LoaderCircle
                v-if="loading"
                class="size-4 animate-spin text-muted-foreground"
            />
        </div>

        <p v-if="error && !estimate" class="text-sm text-red-700">
            {{ error }}
        </p>

        <template v-if="estimate">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="text-xs text-muted-foreground">Estimated</p>
                    <p
                        class="text-2xl font-semibold tabular-nums"
                        :title="`Exact: $${estimate.typical.charge_exact}`"
                    >
                        {{ estimate.typical.charge }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">At most</p>
                    <p
                        class="text-2xl font-semibold text-muted-foreground tabular-nums"
                        :title="`Exact: $${estimate.maximum.charge_exact}`"
                    >
                        {{ estimate.maximum.charge }}
                    </p>
                </div>
            </div>

            <table class="w-full text-xs">
                <thead class="text-muted-foreground">
                    <tr>
                        <th class="pb-1 text-left font-normal">Tokens</th>
                        <th class="pb-1 text-right font-normal">Expected</th>
                        <th class="pb-1 text-right font-normal">Up to</th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    <tr v-for="row in rows" :key="row.label" class="border-t">
                        <td class="py-1.5">{{ row.label }}</td>
                        <td class="py-1.5 text-right">
                            {{ formatNumber(row.typical) }}
                        </td>
                        <td class="py-1.5 text-right">
                            {{ formatNumber(row.maximum) }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <div
                class="flex gap-2 rounded-md bg-muted/60 p-3 text-xs text-muted-foreground"
            >
                <Info class="mt-0.5 size-3.5 shrink-0" />
                <p>
                    Prompt and reasoning token counts are only known once the
                    image is ready, so you're charged the actual cost then. It's
                    never more than the maximum, and failed generations are
                    free. Prices include our {{ markupPercent }}% service fee.
                </p>
            </div>
        </template>
    </aside>
</template>

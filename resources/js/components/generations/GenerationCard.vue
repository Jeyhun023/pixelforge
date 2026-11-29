<script setup lang="ts">
import { ImageOff, LoaderCircle, TriangleAlert } from '@lucide/vue';
import { useMounted, useNow } from '@vueuse/core';
import { computed } from 'vue';
import GenerationStatusBadge from '@/components/generations/GenerationStatusBadge.vue';
import { formatDateTime, timeAgo } from '@/lib/format';
import type { Generation } from '@/types';

const props = defineProps<{
    generation: Generation;
}>();

// Relative and locale-formatted times depend on the browser's clock and locale, so
// they are only rendered after mounting (the page is server-rendered first).
const mounted = useMounted();
const now = useNow({ interval: 30_000 });

const createdAgo = computed(() =>
    mounted.value
        ? timeAgo(props.generation.created_at, now.value.getTime())
        : '',
);

const createdTitle = computed(() =>
    mounted.value
        ? formatDateTime(props.generation.created_at)
        : props.generation.created_at,
);

const progressText = computed(() => {
    switch (props.generation.status) {
        case 'pending':
            return 'Sending to Pixelforge…';
        case 'queued':
            return 'Waiting in the queue…';
        case 'processing':
            return 'Generating your image…';
        default:
            return '';
    }
});

const references = computed(() => props.generation.reference_images.length);
</script>

<template>
    <article class="flex flex-col overflow-hidden rounded-xl border bg-card">
        <div
            class="relative flex aspect-[4/3] items-center justify-center bg-muted/40"
        >
            <a
                v-if="generation.image_url"
                :href="generation.image_url"
                target="_blank"
                rel="noopener"
                class="block h-full w-full"
            >
                <img
                    :src="generation.image_url"
                    :alt="generation.prompt"
                    loading="lazy"
                    class="h-full w-full object-contain"
                />
            </a>
            <div
                v-else-if="generation.status === 'failed'"
                class="flex flex-col items-center gap-2 px-6 text-center text-sm text-red-700 dark:text-red-300"
            >
                <TriangleAlert class="size-6" />
                Generation failed
            </div>
            <div
                v-else-if="generation.image_expired"
                class="flex flex-col items-center gap-2 px-6 text-center text-sm text-muted-foreground"
            >
                <ImageOff class="size-6" />
                The image link has expired
            </div>
            <div
                v-else
                class="flex flex-col items-center gap-2 text-sm text-muted-foreground"
            >
                <LoaderCircle class="size-6 animate-spin" />
                {{ progressText }}
            </div>

            <GenerationStatusBadge
                :status="generation.status"
                :label="generation.status_label"
                class="absolute top-3 left-3 shadow-sm"
            />
        </div>

        <div class="flex flex-1 flex-col gap-3 p-4">
            <p class="line-clamp-2 text-sm" :title="generation.prompt">
                {{ generation.prompt }}
            </p>

            <p class="text-xs text-muted-foreground">
                {{ generation.size }} · {{ generation.quality }} quality
                <template v-if="references">
                    · {{ references }} reference image{{
                        references === 1 ? '' : 's'
                    }}
                </template>
                ·
                <time :datetime="generation.created_at" :title="createdTitle">{{
                    createdAgo
                }}</time>
            </p>

            <dl class="mt-auto grid grid-cols-2 gap-3 border-t pt-3 text-xs">
                <div>
                    <dt class="text-muted-foreground">Estimated</dt>
                    <dd
                        class="font-medium tabular-nums"
                        :title="`Exact: $${generation.estimated_charge_exact} · at most ${generation.max_charge}`"
                    >
                        ≈ {{ generation.estimated_charge }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Charged</dt>
                    <dd
                        v-if="generation.status === 'succeeded'"
                        class="font-medium tabular-nums"
                        :title="`Exact: $${generation.charge_exact}`"
                    >
                        {{ generation.charge }}
                    </dd>
                    <dd
                        v-else-if="generation.status === 'failed'"
                        class="font-medium text-emerald-700 dark:text-emerald-400"
                    >
                        $0 · not charged
                    </dd>
                    <dd v-else class="text-muted-foreground">
                        When it finishes
                    </dd>
                </div>
            </dl>

            <p
                v-if="generation.error"
                class="rounded-md bg-red-50 p-2 text-xs text-red-800 dark:bg-red-500/10 dark:text-red-300"
            >
                {{ generation.error.message }}
            </p>
        </div>
    </article>
</template>

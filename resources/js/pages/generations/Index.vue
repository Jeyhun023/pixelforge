<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import GenerationCard from '@/components/generations/GenerationCard.vue';
import Heading from '@/components/Heading.vue';
import { useLiveGenerations } from '@/composables/useLiveGenerations';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/generations';
import type { Generation, Paginated } from '@/types';

const props = defineProps<{
    generations: Paginated<Generation>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: index() }],
    },
});

useLiveGenerations(() => props.generations.data, 'generations');

/** Laravel's paginator labels contain HTML entities such as "&laquo; Previous". */
function paginationLabel(label: string): string {
    return label.replace('&laquo;', '«').replace('&raquo;', '»');
}
</script>

<template>
    <Head title="History" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Heading
            title="History"
            description="Every generation, with its live status, what we estimated, and what you were actually charged."
        />

        <div
            v-if="generations.data.length"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
        >
            <GenerationCard
                v-for="generation in generations.data"
                :key="generation.id"
                :generation="generation"
            />
        </div>

        <div
            v-else
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            No generations yet.
            <Link
                :href="create()"
                class="font-medium text-foreground underline underline-offset-4"
                >Generate your first image</Link
            >.
        </div>

        <nav
            v-if="generations.meta.last_page > 1"
            class="flex flex-wrap items-center justify-center gap-1"
            aria-label="Pagination"
        >
            <template v-for="link in generations.meta.links" :key="link.label">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    :class="
                        cn(
                            'rounded-md px-3 py-1.5 text-sm',
                            link.active
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-accent',
                        )
                    "
                    :aria-current="link.active ? 'page' : undefined"
                    >{{ paginationLabel(link.label) }}</Link
                >
                <span v-else class="px-3 py-1.5 text-sm text-muted-foreground">
                    {{ paginationLabel(link.label) }}
                </span>
            </template>
        </nav>
    </div>
</template>

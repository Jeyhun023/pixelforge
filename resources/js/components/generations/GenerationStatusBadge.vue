<script setup lang="ts">
import { CircleCheck, CircleX, Clock, LoaderCircle } from '@lucide/vue';
import { cn } from '@/lib/utils';
import type { GenerationStatus } from '@/types';

defineProps<{
    status: GenerationStatus;
    label: string;
}>();

const styles: Record<GenerationStatus, string> = {
    pending: 'bg-muted text-muted-foreground',
    queued: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
    processing: 'bg-sky-100 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300',
    succeeded:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
    failed: 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300',
};
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium',
                styles[status],
            )
        "
    >
        <CircleCheck v-if="status === 'succeeded'" class="size-3" />
        <CircleX v-else-if="status === 'failed'" class="size-3" />
        <Clock v-else-if="status === 'queued'" class="size-3" />
        <LoaderCircle v-else class="size-3 animate-spin" />
        {{ label }}
    </span>
</template>

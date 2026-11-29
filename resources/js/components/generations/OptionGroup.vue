<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { Option } from '@/types';

defineProps<{
    name: string;
    options: Option[];
}>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <div class="grid gap-2 sm:grid-cols-3">
        <label
            v-for="option in options"
            :key="option.value"
            :class="
                cn(
                    'flex cursor-pointer flex-col items-center justify-center rounded-md border px-3 py-2 text-sm transition-colors has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50',
                    model === option.value
                        ? 'border-primary bg-primary/5 font-medium'
                        : 'hover:bg-accent',
                )
            "
        >
            <input
                v-model="model"
                type="radio"
                :name="name"
                :value="option.value"
                class="sr-only"
            />
            <span>{{ option.label }}</span>
            <span
                v-if="option.hint"
                class="text-xs font-normal text-muted-foreground tabular-nums"
                >{{ option.hint }}</span
            >
        </label>
    </div>
</template>

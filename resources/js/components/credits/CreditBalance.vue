<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Wallet } from '@lucide/vue';
import { computed } from 'vue';
import { index } from '@/routes/credits';

const credits = computed(() => usePage().props.credits);
</script>

<template>
    <Link
        v-if="credits"
        :href="index()"
        class="mx-2 flex items-center gap-2 rounded-lg border bg-background px-3 py-2 text-sm transition-colors group-data-[collapsible=icon]:hidden hover:bg-accent"
        :title="`Balance ${credits.balance}, ${credits.reserved} reserved for generations in progress`"
    >
        <Wallet class="size-4 text-muted-foreground" />
        <span class="text-muted-foreground">Available</span>
        <span
            class="ml-auto font-medium tabular-nums"
            :class="{ 'text-red-600': credits.available_nanos <= 0 }"
            >{{ credits.available }}</span
        >
    </Link>
</template>

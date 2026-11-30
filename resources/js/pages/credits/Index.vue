<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { index, store } from '@/routes/credits';
import type { CreditTransaction, Paginated } from '@/types';

defineProps<{
    amounts: number[];
    transactions: Paginated<CreditTransaction>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Credits', href: index() }],
    },
});

const credits = computed(() => usePage().props.credits);

/** Laravel's paginator labels contain HTML entities such as "&laquo; Previous". */
function paginationLabel(label: string): string {
    return label.replace('&laquo;', '«').replace('&raquo;', '»');
}
</script>

<template>
    <Head title="Credits" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Credits"
            description="Credits are US dollars. Each generation reserves its maximum possible cost while it runs, then you're charged the actual cost. Failed generations are free."
        />

        <dl v-if="credits" class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl border bg-card p-4">
                <dt class="text-xs text-muted-foreground">Available</dt>
                <dd
                    class="mt-1 text-2xl font-semibold tabular-nums"
                    :title="`Exact: $${credits.available_exact}`"
                >
                    {{ credits.available }}
                </dd>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <dt class="text-xs text-muted-foreground">
                    Reserved for generations in progress
                </dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ credits.reserved }}
                </dd>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <dt class="text-xs text-muted-foreground">Balance</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ credits.balance }}
                </dd>
            </div>
        </dl>

        <section class="space-y-3 rounded-xl border bg-card p-6">
            <div>
                <h2 class="text-sm font-medium">Buy credits</h2>
                <p class="text-sm text-muted-foreground">
                    This is a demo: credits are added instantly and no payment
                    is taken.
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                <Form
                    v-for="amount in amounts"
                    :key="amount"
                    v-bind="store.form()"
                    :options="{ preserveScroll: true }"
                    v-slot="{ processing }"
                >
                    <input type="hidden" name="amount" :value="amount" />
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                    >
                        <Plus />
                        ${{ amount }}
                    </Button>
                </Form>
            </div>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-semibold tracking-tight">Activity</h2>

            <div
                v-if="transactions.data.length"
                class="overflow-x-auto rounded-xl border bg-card"
            >
                <table class="w-full min-w-[36rem] text-sm">
                    <thead
                        class="border-b text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-3 font-medium">Date</th>
                            <th class="px-4 py-3 font-medium">Description</th>
                            <th class="px-4 py-3 text-right font-medium">
                                Amount
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="transaction in transactions.data"
                            :key="transaction.id"
                            class="border-t"
                        >
                            <td
                                class="px-4 py-2.5 whitespace-nowrap text-muted-foreground"
                            >
                                {{ formatDateTime(transaction.created_at) }}
                            </td>
                            <td class="px-4 py-2.5">
                                {{ transaction.description }}
                                <span
                                    v-if="transaction.generation_prompt"
                                    class="block max-w-md truncate text-xs text-muted-foreground"
                                    >{{ transaction.generation_prompt }}</span
                                >
                            </td>
                            <td
                                class="px-4 py-2.5 text-right font-medium whitespace-nowrap tabular-nums"
                                :class="{
                                    'text-emerald-700 dark:text-emerald-400':
                                        transaction.is_credit,
                                }"
                                :title="`Exact: $${transaction.amount_exact}`"
                            >
                                {{ transaction.is_credit ? '+' : ''
                                }}{{ transaction.amount }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-else
                class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                No activity yet. Buy some credits to start generating.
            </p>

            <nav
                v-if="transactions.meta.last_page > 1"
                class="flex flex-wrap items-center justify-center gap-1"
                aria-label="Pagination"
            >
                <template
                    v-for="link in transactions.meta.links"
                    :key="link.label"
                >
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="rounded-md px-3 py-1.5 text-sm"
                        :class="
                            link.active
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-accent'
                        "
                        >{{ paginationLabel(link.label) }}</Link
                    >
                    <span
                        v-else
                        class="px-3 py-1.5 text-sm text-muted-foreground"
                        >{{ paginationLabel(link.label) }}</span
                    >
                </template>
            </nav>
        </section>
    </div>
</template>

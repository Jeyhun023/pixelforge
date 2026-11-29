<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { CircleCheck, CircleX, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { spendReport } from '@/routes/admin';
import type { SpendReport } from '@/types';

const props = defineProps<{
    filters: { from: string; to: string };
    report: SpendReport;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Spend report', href: spendReport() }],
    },
});

const usd = (amount: string): string =>
    amount.startsWith('-') ? `-$${amount.slice(1)}` : `$${amount}`;

const reconciliation = computed(() => props.report.reconciliation);
</script>

<template>
    <Head title="Spend report" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <Heading
                title="Spend report"
                description="What users were charged, what Pixelforge charged us, and the profit. Days are UTC days on which generations completed, the same days Pixelforge bills them on."
            />

            <Form
                :action="spendReport()"
                method="get"
                class="flex flex-wrap items-end gap-3"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-1">
                    <Label for="from">From</Label>
                    <Input
                        id="from"
                        name="from"
                        type="date"
                        :default-value="filters.from"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="to">To</Label>
                    <Input
                        id="to"
                        name="to"
                        type="date"
                        :default-value="filters.to"
                    />
                </div>
                <Button type="submit" variant="outline" :disabled="processing"
                    >Apply</Button
                >
                <InputError
                    class="basis-full"
                    :message="errors.from ?? errors.to"
                />
            </Form>
        </div>

        <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border bg-card p-4">
                <dt class="text-xs text-muted-foreground">Charged to users</dt>
                <dd class="mt-1 text-xl font-semibold tabular-nums">
                    {{ usd(report.totals.charged) }}
                </dd>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <dt class="text-xs text-muted-foreground">
                    Provider cost (our records)
                </dt>
                <dd class="mt-1 text-xl font-semibold tabular-nums">
                    {{ usd(report.totals.provider_cost) }}
                </dd>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <dt class="text-xs text-muted-foreground">
                    Pixelforge usage report
                </dt>
                <dd class="mt-1 text-xl font-semibold tabular-nums">
                    {{
                        report.totals.pixelforge_cost === null
                            ? 'Unavailable'
                            : usd(report.totals.pixelforge_cost)
                    }}
                </dd>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <dt class="text-xs text-muted-foreground">Profit</dt>
                <dd
                    class="mt-1 text-xl font-semibold text-emerald-700 tabular-nums dark:text-emerald-400"
                >
                    {{ usd(report.totals.profit) }}
                </dd>
            </div>
        </dl>

        <div
            v-if="!reconciliation.available"
            class="flex items-start gap-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200"
        >
            <TriangleAlert class="mt-0.5 size-4 shrink-0" />
            {{ reconciliation.error }} Our own figures are shown below.
        </div>
        <div
            v-else-if="reconciliation.mismatched_days.length"
            class="flex items-start gap-2 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:border-red-500/40 dark:bg-red-500/10 dark:text-red-200"
        >
            <CircleX class="mt-0.5 size-4 shrink-0" />
            Provider costs differ from Pixelforge's usage report on
            {{ reconciliation.mismatched_days.join(', ') }}. A generation that
            finished in the last few seconds can cause this briefly.
        </div>
        <div
            v-else
            class="flex items-start gap-2 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-200"
        >
            <CircleCheck class="mt-0.5 size-4 shrink-0" />
            Provider costs match Pixelforge's usage report for every day in this
            range, to the nanodollar.
        </div>

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full min-w-[40rem] text-sm whitespace-nowrap">
                <thead class="border-b text-left text-xs text-muted-foreground">
                    <tr>
                        <th class="px-3 py-3 font-medium">Day / user</th>
                        <th class="px-3 py-3 text-right font-medium">
                            Generations
                        </th>
                        <th class="px-3 py-3 text-right font-medium">
                            Charged
                        </th>
                        <th class="px-3 py-3 text-right font-medium">
                            Provider cost
                        </th>
                        <th class="px-3 py-3 text-right font-medium">
                            Pixelforge
                        </th>
                        <th class="px-3 py-3 text-right font-medium">Profit</th>
                    </tr>
                </thead>
                <tbody v-if="report.days.length" class="tabular-nums">
                    <template v-for="day in report.days" :key="day.date">
                        <tr class="border-t bg-muted/40 font-medium">
                            <td class="px-3 py-2.5">{{ day.date }}</td>
                            <td class="px-3 py-2.5 text-right">
                                {{ day.generations }}
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                {{ usd(day.charged) }}
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                {{ usd(day.provider_cost) }}
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                <span
                                    v-if="day.pixelforge"
                                    class="inline-flex items-center gap-1.5"
                                    :class="
                                        day.matches
                                            ? 'text-emerald-700 dark:text-emerald-400'
                                            : 'text-red-700 dark:text-red-400'
                                    "
                                    :title="`${day.pixelforge.generations} generation(s) billed by Pixelforge`"
                                >
                                    <CircleCheck
                                        v-if="day.matches"
                                        class="size-3.5"
                                    />
                                    <CircleX v-else class="size-3.5" />
                                    {{ usd(day.pixelforge.cost) }}
                                </span>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                {{ usd(day.profit) }}
                            </td>
                        </tr>
                        <tr
                            v-for="user in day.users"
                            :key="`${day.date}-${user.id}`"
                            class="border-t text-muted-foreground"
                        >
                            <td class="py-2 pr-3 pl-7">
                                <div class="text-foreground">
                                    {{ user.name }}
                                </div>
                                <div class="text-xs">{{ user.email }}</div>
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ user.generations }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ usd(user.charged) }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ usd(user.provider_cost) }}
                            </td>
                            <td class="px-3 py-2 text-right"></td>
                            <td class="px-3 py-2 text-right">
                                {{ usd(user.profit) }}
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tbody v-else>
                    <tr>
                        <td
                            colspan="6"
                            class="px-4 py-10 text-center text-muted-foreground"
                        >
                            No billed generations in this range.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

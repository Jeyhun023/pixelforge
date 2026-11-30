<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ImagePlus, Sparkles, X } from '@lucide/vue';
import { computed } from 'vue';
import CostEstimatePanel from '@/components/generations/CostEstimatePanel.vue';
import GenerationCard from '@/components/generations/GenerationCard.vue';
import OptionGroup from '@/components/generations/OptionGroup.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    promptCharacters,
    useCostEstimate,
} from '@/composables/useCostEstimate';
import { useLiveGenerations } from '@/composables/useLiveGenerations';
import { index as creditsPage } from '@/routes/credits';
import { create, index, store } from '@/routes/generations';
import type { Generation, Option } from '@/types';

const props = defineProps<{
    sizes: Option[];
    qualities: Option[];
    limits: { prompt_characters: number; reference_images: number };
    markupPercent: number;
    recentGenerations: { data: Generation[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: create() }],
    },
});

// Bound rather than a static attribute: vue-tsc mis-parses a static "https://…" placeholder here.
const REFERENCE_PLACEHOLDER = 'https://example.com/style.png';

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [] as string[],
});

const characters = computed(() => promptCharacters(form.prompt));
const referenceCount = computed(
    () => form.reference_images.filter((url) => url.trim() !== '').length,
);

const { estimate, loading, error } = useCostEstimate(() => ({
    prompt: form.prompt,
    size: form.size,
    quality: form.quality,
    referenceImages: referenceCount.value,
}));

useLiveGenerations(() => props.recentGenerations.data, 'recentGenerations');

const credits = computed(() => usePage().props.credits);

// A hint only: the server re-checks (under a lock) when the form is submitted.
const cannotAfford = computed(
    () =>
        estimate.value !== null &&
        credits.value !== null &&
        estimate.value.maximum.charge_nanos > credits.value.available_nanos,
);

const creditsError = computed(
    () => (form.errors as Record<string, string | undefined>).credits ?? null,
);

const affordabilityMessage = computed(() => {
    const maximum = estimate.value?.maximum.charge;

    return (credits.value?.available_nanos ?? 0) <= 0
        ? `You're out of credits. This generation can cost up to ${maximum}.`
        : `This can cost up to ${maximum}, but you have ${credits.value?.available} available.`;
});

function addReferenceImage(): void {
    if (form.reference_images.length < props.limits.reference_images) {
        form.reference_images.push('');
    }
}

function removeReferenceImage(position: number): void {
    form.reference_images.splice(position, 1);
}

function referenceError(position: number): string | undefined {
    return (form.errors as Record<string, string | undefined>)[
        `reference_images.${position}`
    ];
}

function submit(): void {
    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset('prompt', 'reference_images'),
    });
}
</script>

<template>
    <Head title="Generate" />

    <div class="flex flex-col gap-10 p-4 md:p-6">
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <form
                class="space-y-6 rounded-xl border bg-card p-6"
                @submit.prevent="submit"
            >
                <Heading
                    title="Generate an image"
                    description="Describe what you want, pick a size and quality, and we'll pass it to Pixelforge."
                />

                <div class="grid gap-2">
                    <div class="flex items-baseline justify-between">
                        <Label for="prompt">Prompt</Label>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                            :class="{
                                'text-red-600':
                                    characters > limits.prompt_characters,
                            }"
                        >
                            {{ characters.toLocaleString() }} /
                            {{ limits.prompt_characters.toLocaleString() }}
                        </span>
                    </div>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        rows="5"
                        required
                        :aria-invalid="!!form.errors.prompt"
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                        class="w-full min-w-0 resize-y rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30"
                    ></textarea>
                    <InputError :message="form.errors.prompt" />
                </div>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Size</legend>
                    <OptionGroup
                        v-model="form.size"
                        name="size"
                        :options="sizes"
                    />
                    <InputError :message="form.errors.size" />
                </fieldset>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Quality</legend>
                    <OptionGroup
                        v-model="form.quality"
                        name="quality"
                        :options="qualities"
                    />
                    <InputError :message="form.errors.quality" />
                </fieldset>

                <fieldset class="grid gap-2">
                    <legend class="text-sm font-medium">
                        Reference images
                        <span class="font-normal text-muted-foreground"
                            >(optional, up to
                            {{ limits.reference_images }})</span
                        >
                    </legend>
                    <p class="text-xs text-muted-foreground">
                        Image URLs that guide the style. Each one adds 765 input
                        tokens to the cost.
                    </p>

                    <div
                        v-for="(_url, position) in form.reference_images"
                        :key="position"
                        class="grid gap-1"
                    >
                        <div class="flex gap-2">
                            <Input
                                v-model="form.reference_images[position]"
                                type="url"
                                inputmode="url"
                                :aria-label="`Reference image ${position + 1}`"
                                :aria-invalid="!!referenceError(position)"
                                :placeholder="REFERENCE_PLACEHOLDER"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove reference image ${position + 1}`"
                                @click="removeReferenceImage(position)"
                            >
                                <X />
                            </Button>
                        </div>
                        <InputError :message="referenceError(position)" />
                    </div>

                    <InputError :message="form.errors.reference_images" />

                    <div>
                        <Button
                            v-if="
                                form.reference_images.length <
                                limits.reference_images
                            "
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="addReferenceImage"
                        >
                            <ImagePlus />
                            Add reference image
                        </Button>
                    </div>
                </fieldset>

                <div class="space-y-3 border-t pt-6">
                    <div class="flex flex-wrap items-center gap-4">
                        <Button
                            type="submit"
                            size="lg"
                            :disabled="form.processing || cannotAfford"
                        >
                            <Sparkles />
                            Generate
                        </Button>
                        <p
                            v-if="estimate"
                            class="text-sm text-muted-foreground"
                        >
                            About
                            <span class="font-medium text-foreground">{{
                                estimate.typical.charge
                            }}</span>
                            · at most {{ estimate.maximum.charge }}
                        </p>
                        <p
                            v-if="credits"
                            class="ml-auto text-sm text-muted-foreground"
                        >
                            Available
                            <span class="font-medium text-foreground">{{
                                credits.available
                            }}</span>
                        </p>
                    </div>

                    <div
                        v-if="cannotAfford || creditsError"
                        class="flex flex-wrap items-center gap-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200"
                    >
                        <span>{{ creditsError ?? affordabilityMessage }}</span>
                        <Link
                            :href="creditsPage()"
                            class="font-medium underline underline-offset-4"
                            >Buy credits</Link
                        >
                    </div>
                </div>
            </form>

            <CostEstimatePanel
                :estimate="estimate"
                :loading="loading"
                :error="error"
                :markup-percent="markupPercent"
                class="self-start lg:sticky lg:top-4"
            />
        </div>

        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-semibold tracking-tight">
                    Recent generations
                </h2>
                <Link
                    :href="index()"
                    class="text-sm font-medium text-muted-foreground hover:text-foreground"
                >
                    View all history →
                </Link>
            </div>

            <div
                v-if="recentGenerations.data.length"
                class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
            >
                <GenerationCard
                    v-for="generation in recentGenerations.data"
                    :key="generation.id"
                    :generation="generation"
                />
            </div>
            <p
                v-else
                class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                Your generations will appear here, with live status and what
                each one cost.
            </p>
        </section>
    </div>
</template>

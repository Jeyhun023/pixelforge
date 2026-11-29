<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Sparkles } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { login, register } from '@/routes';
import { create } from '@/routes/generations';
</script>

<template>
    <Head title="Welcome" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <header
            class="mx-auto flex w-full max-w-5xl items-center justify-between p-6"
        >
            <div class="flex items-center gap-2 font-semibold">
                <AppLogoIcon class="size-6 fill-current" />
                Pixelforge Studio
            </div>
            <nav class="flex items-center gap-2">
                <Button v-if="$page.props.auth.user" as-child>
                    <Link :href="create()">Open the studio</Link>
                </Button>
                <template v-else>
                    <Button variant="ghost" as-child>
                        <Link :href="login()">Log in</Link>
                    </Button>
                    <Button as-child>
                        <Link :href="register()">Create an account</Link>
                    </Button>
                </template>
            </nav>
        </header>

        <main
            class="mx-auto flex w-full max-w-3xl flex-1 flex-col items-center justify-center gap-6 p-6 text-center"
        >
            <h1 class="text-4xl font-semibold tracking-tight sm:text-5xl">
                Generate images. Know exactly what they cost.
            </h1>
            <p class="max-w-xl text-lg text-muted-foreground">
                Write a prompt, see the price before you submit, and pay the
                actual cost once the image is ready. Failed generations are
                always free.
            </p>
            <Button size="lg" as-child>
                <Link :href="$page.props.auth.user ? create() : register()">
                    <Sparkles />
                    Start generating
                </Link>
            </Button>
        </main>
    </div>
</template>

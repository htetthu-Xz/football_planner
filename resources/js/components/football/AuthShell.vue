<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PreferenceControls from './PreferenceControls.vue';
import { useFootball } from '@/composables/useFootball';
const { t } = useFootball();
</script>
<template>
    <div class="fp-auth">
        <aside class="fp-auth-image">
            <Link href="/" class="fp-photo-back">← {{ t('return_home') }}</Link>
            <div class="fp-photo-brand">
                <span class="fp-wordmark">UCSH FOOTBALL</span
                ><span class="brand-rule"></span>
            </div>
            <div class="fp-photo-copy">
                <h1>{{ t('tagline') }}</h1>
                <p>{{ t('subtitle') }}</p>
            </div>
            <div class="fp-pitch-line"></div>
        </aside>
        <section class="fp-auth-content">
            <header class="fp-auth-top">
                <Link class="fp-mobile-back fp-outline small" href="/"
                    >← {{ t('return_home') }}</Link
                >
                <PreferenceControls />
            </header>
            <main class="fp-auth-form"><slot /></main>
        </section>
    </div>
</template>

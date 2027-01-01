<script setup lang="ts">
import { useFootball } from '@/composables/useFootball';
const { locale, theme, t, setLocale, setTheme } = useFootball();
</script>
<template>
    <div class="fp-pref">
        <button
            type="button"
            class="fp-outline small"
            @click="setLocale"
            :aria-label="t('preferences')"
        >
            {{ locale === 'en' ? 'မြန်မာ' : 'English' }}
        </button>
        <button
            type="button"
            class="fp-outline icon-button"
            @click="setTheme"
            :aria-label="theme === 'dark' ? t('light') : t('dark')"
            :title="theme === 'dark' ? t('light') : t('dark')"
        >
            <svg
                v-if="theme === 'light'"
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
            >
                <path
                    d="M20.7 15.2A8.3 8.3 0 0 1 8.8 3.3 8.7 8.7 0 1 0 20.7 15.2Z"
                />
            </svg>
            <svg
                v-else
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
            >
                <circle cx="12" cy="12" r="4" />
                <path
                    d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"
                />
            </svg>
        </button>
    </div>
</template>

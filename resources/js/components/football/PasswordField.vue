<script setup lang="ts">
import { ref } from 'vue';
import { Input } from '@/components/ui/input';
import { useFootball } from '@/composables/useFootball';
const visible = ref(false);
const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        error?: string;
        autocomplete?: string;
        modelValue: string;
        disabled?: boolean;
    }>(),
    { autocomplete: 'new-password' },
);
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const { t } = useFootball();
</script>
<template>
    <div class="fp-field">
        <label :for="props.id">{{ props.label }}</label>
        <div class="fp-password">
            <Input
                :id="props.id"
                :type="visible ? 'text' : 'password'"
                :model-value="props.modelValue"
                @update:model-value="emit('update:modelValue', String($event))"
                :autocomplete="props.autocomplete"
                :disabled="props.disabled"
                :aria-invalid="!!props.error"
                :aria-describedby="
                    props.error ? props.id + '-error' : undefined
                "
                class="fp-input"
            />
            <button
                type="button"
                @click="visible = !visible"
                class="fp-eye"
                :aria-label="visible ? t('hide_password') : t('show_password')"
                :disabled="props.disabled"
            >
                <svg
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    aria-hidden="true"
                >
                    <path
                        d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6S2 12 2 12Z"
                    />
                    <circle cx="12" cy="12" r="3" />
                    <path v-if="visible" d="M3 3l18 18" />
                </svg>
            </button>
        </div>
        <p
            v-if="props.error"
            :id="props.id + '-error'"
            class="fp-error"
            role="alert"
        >
            {{ props.error }}
        </p>
    </div>
</template>

<script setup>
import AppIcon from './AppIcon.vue';
import { useToast } from '../composables/useToast';

const { toasts, dismiss } = useToast();
</script>

<template>
    <div class="fixed bottom-5 inset-x-0 z-50 flex flex-col items-center gap-2 px-4 pointer-events-none" aria-live="polite">
        <TransitionGroup
            enter-active-class="transition duration-500 ease-[var(--ease-soft)]"
            enter-from-class="opacity-0 translate-y-6 scale-90"
            leave-active-class="transition duration-200 ease-in"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-for="toast in toasts"
                :key="toast.id"
                class="tile pointer-events-auto flex w-full max-w-md items-center gap-3 !rounded-2xl py-2.5 ps-2.5 pe-2 text-sm shadow-[0_3px_0_var(--color-line-strong),var(--shadow-float)]"
                role="alert"
            >
                <span class="icon-chip !h-8 !w-8" :class="toast.type === 'error' ? 'bg-bad-tint text-bad-text' : 'bg-ok-tint text-ok-text'">
                    <AppIcon :name="toast.type === 'error' ? 'alert' : 'check'" :size="16" :stroke="2" />
                </span>
                <span class="flex-1 font-medium leading-snug">{{ toast.message }}</span>
                <button type="button" class="key key-sm !min-h-8 !px-2" aria-label="Dismiss" @click="dismiss(toast.id)">
                    <AppIcon name="x" :size="14" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>

<script setup>
import AppLogo from './AppLogo.vue';
import { useI18n } from '../i18n';

const { t } = useI18n();
const year = new Date().getFullYear();
</script>

<template>
    <footer class="mt-24 border-t border-line bg-surface">
        <div class="mx-auto max-w-6xl px-5 py-10 flex flex-col sm:flex-row gap-6 sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <AppLogo />
                <div>
                    <p class="font-display font-extrabold">whoisscope</p>
                    <p class="text-sm text-muted">{{ t('footer.tagline') }}</p>
                </div>
            </div>
            <p class="flex flex-wrap gap-x-5 gap-y-2 text-sm text-muted">
                <span>© {{ year }}</span>
                <a href="https://github.com/eyupfidan/whois-scope" target="_blank" rel="noopener noreferrer" class="hover:text-ink transition-colors">GitHub</a>
                <a href="https://opensource.org/licenses/MIT" target="_blank" rel="noopener noreferrer" class="hover:text-ink transition-colors">{{ t('footer.license') }}</a>
            </p>
        </div>
    </footer>
</template>

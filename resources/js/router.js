import { createRouter, createWebHistory } from 'vue-router';
import HomePage from './pages/HomePage.vue';
import ApiDocsPage from './pages/ApiDocsPage.vue';
import { locales, setLocale } from './i18n';

const localeCodes = locales.map(({ code }) => code);

function localizedPath(locale, to) {
    if (to.name === 'docs') {
        return `/${locale}/docs`;
    }

    if (to.name === 'lookup') {
        return `/${locale}/whois/${to.params.domain}`;
    }

    return `/${locale}`;
}

function updateSeoTags(to) {
    const origin = window.location.origin;
    const alternates = [...locales, { code: 'x-default' }];

    document.querySelectorAll('link[data-locale-alternate]').forEach((element) => element.remove());
    alternates.forEach(({ code }) => {
        const link = document.createElement('link');
        const targetLocale = code === 'x-default' ? 'en' : code;
        link.rel = 'alternate';
        link.hreflang = code;
        link.href = `${origin}${localizedPath(targetLocale, to)}`;
        link.dataset.localeAlternate = '';
        document.head.appendChild(link);
    });

    let canonical = document.querySelector('link[rel="canonical"]');
    if (! canonical) {
        canonical = document.createElement('link');
        canonical.rel = 'canonical';
        document.head.appendChild(canonical);
    }
    canonical.href = `${origin}${to.path}`;

    document.title = to.name === 'lookup'
        ? `${to.params.domain} — whoisscope`
        : to.name === 'docs' ? 'API — whoisscope' : 'whoisscope — domain WHOIS & RDAP lookup';
}

export const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', redirect: '/en' },
        { path: '/docs', redirect: '/en/docs' },
        { path: '/:locale/docs', name: 'docs', component: ApiDocsPage },
        { path: '/:locale/whois/:domain', name: 'lookup', component: HomePage },
        { path: '/:locale', name: 'home', component: HomePage },
        { path: '/:pathMatch(.*)*', redirect: '/en' },
    ],
    scrollBehavior(to, from) {
        if (to.name === 'lookup' && from.name === 'lookup') {
            return false;
        }

        return { top: 0 };
    },
});

router.beforeEach((to) => {
    if (! to.params.locale) {
        return true;
    }

    if (! localeCodes.includes(to.params.locale)) {
        return '/en';
    }

    setLocale(to.params.locale);
    return true;
});

router.afterEach((to) => updateSeoTags(to));

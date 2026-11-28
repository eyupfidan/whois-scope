/**
 * v-reveal: plays the "rise" entrance once the element scrolls into view.
 * Optional value sets the stagger index: v-reveal="2".
 */
const observer = typeof IntersectionObserver !== 'undefined'
    ? new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-in');
                observer.unobserve(entry.target);
            }
        }
    }, { rootMargin: '0px 0px -8% 0px' })
    : null;

export const reveal = {
    mounted(el, binding) {
        el.classList.add('reveal');

        if (binding.value !== undefined) {
            el.style.setProperty('--i', String(binding.value));
        }

        if (! observer) {
            el.classList.add('is-in');
            return;
        }

        observer.observe(el);
    },
    unmounted(el) {
        observer?.unobserve(el);
    },
};

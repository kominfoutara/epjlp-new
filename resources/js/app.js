import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// Pastikan klik pada input type="month" dan type="date" langsung membuka picker kalender
if (typeof window !== 'undefined') {
    document.addEventListener('click', (e) => {
        const target = e.target;
        if (
            target instanceof HTMLInputElement &&
            (target.type === 'month' || target.type === 'date') &&
            !target.disabled &&
            !target.readOnly
        ) {
            try {
                if (typeof target.showPicker === 'function') {
                    target.showPicker();
                }
            } catch (err) {
                // Abaikan jika picker sudah terbuka atau browser tidak mendukung
            }
        }
    });
}

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});

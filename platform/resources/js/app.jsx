import '../css/app.css';

import { createRoot } from 'react-dom/client';
import { createInertiaApp, http, router } from '@inertiajs/react';

let liveAppName = import.meta.env.VITE_APP_NAME || 'ShieldPass';
const pages = import.meta.glob('./Pages/**/*.jsx');

function syncDocumentBranding(props) {
    if (typeof document === 'undefined' || !props) return;
    if (props.appName) {
        liveAppName = props.appName;
    }
    const faviconUrl = props.branding?.favicon_url;
    const faviconMime = props.branding?.favicon_mime;
    if (faviconUrl) {
        document.querySelectorAll('link[rel="icon"]').forEach((el) => {
            if (el.getAttribute('href') !== faviconUrl) {
                el.setAttribute('href', faviconUrl);
            }
            if (faviconMime && el.getAttribute('type') !== faviconMime) {
                el.setAttribute('type', faviconMime);
            }
        });
        document.querySelectorAll('link[rel="apple-touch-icon"]').forEach((el) => {
            if (el.getAttribute('href') !== faviconUrl) {
                el.setAttribute('href', faviconUrl);
            }
        });
    }
}

/**
 * Global Inertia HTTP compatibility interceptor:
 * 1. Tunnels PUT / PATCH / DELETE over standard HTTP POST with both X-HTTP-Method-Override
 *    and _method so shared hosting / cPanel / LiteSpeed / ModSecurity never return 404/405
 *    or strip JSON payloads from DELETE requests (e.g. bulk log deletion).
 * 2. Attaches <meta name="csrf-token"> fallback header when XSRF-TOKEN cookie is unavailable.
 */
http.onRequest((config) => {
    const method = String(config?.method || 'get').toUpperCase();
    const headers = { ...(config?.headers || {}) };

    if (typeof document !== 'undefined' && !headers['X-CSRF-TOKEN'] && !headers['x-csrf-token']) {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (csrf) {
            headers['X-CSRF-TOKEN'] = csrf;
        }
    }

    if (method === 'PUT' || method === 'PATCH' || method === 'DELETE') {
        headers['X-HTTP-Method-Override'] = method;

        let nextData = config.data;
        const nextParams = { ...(config.params || {}) };

        if (typeof FormData !== 'undefined' && nextData instanceof FormData) {
            if (!nextData.has('_method')) {
                nextData.append('_method', method);
            }
        } else {
            nextParams._method = method;
            if (nextData && typeof nextData === 'object' && !Array.isArray(nextData)) {
                nextData = { ...nextData, _method: method };
            } else if (nextData === null || nextData === undefined || nextData === '') {
                nextData = { _method: method };
            }
        }

        return {
            ...config,
            method: 'post',
            headers,
            params: nextParams,
            data: nextData,
        };
    }

    return {
        ...config,
        headers,
    };
});

router.on('navigate', (event) => {
    syncDocumentBranding(event?.detail?.page?.props);
});

createInertiaApp({
    title: (title) => (title ? `${title} — ${liveAppName}` : liveAppName),
    resolve: (name) => pages[`./Pages/${name}.jsx`](),
    setup({ el, App, props }) {
        syncDocumentBranding(props?.initialPage?.props);
        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: '#0284c7',
    },
});

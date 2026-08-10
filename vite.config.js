import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { fileURLToPath, URL } from 'node:url';

export default defineConfig({
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/main.tsx'],
            refresh: true,
            fonts: [
                bunny('Plus Jakarta Sans', { weights: [500, 600, 700, 800] }),
                bunny('Instrument Sans', { weights: [400, 500, 600] }),
            ],
        }),
        react(),
        tailwindcss(),
    ],
    build: {
        rollupOptions: {
            output: {
                /**
                 * Pull the framework out of the entry chunk.
                 *
                 * React, the router and the query client change only when we upgrade them, while
                 * the entry changes on every deploy. Splitting them means a returning user
                 * re-downloads our code and keeps theirs cached.
                 *
                 * Everything else is already split by route — see `resources/js/app/pages.ts`.
                 * Do not add feature libraries here: TipTap and Recharts belong inside the lazy
                 * chunks of the screens that use them, which is where the 2.1 MB single bundle
                 * went.
                 */
                manualChunks(id) {
                    if (!id.includes('node_modules')) return undefined;

                    // Match on the package directory so `react-router-dom` and `react-dom` are not
                    // caught by a bare `react` substring.
                    if (/node_modules\/(react|react-dom|react-router|react-router-dom|scheduler)\//.test(id)) {
                        return 'react';
                    }
                    if (id.includes('node_modules/@tanstack/')) return 'query';

                    return undefined;
                },
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

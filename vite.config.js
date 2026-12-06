import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import { randomUUID } from 'node:crypto';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/passkeys.js',
                'resources/js/modal-controls.js',
                'resources/js/modal-loading.js',
                'resources/js/mobile-update.js',
                'resources/js/mobile-daily-push.js',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
        {
            name: 'application-build-version',
            apply: 'build',
            generateBundle() {
                this.emitFile({ type: 'asset', fileName: 'version.txt', source: randomUUID() });
            },
        },
    ],
    build: {
        sourcemap: false,
        cssCodeSplit: true,
        reportCompressedSize: true,
    },
    server: {
        host: '0.0.0.0',
        hmr: {
            host: process.env.VITE_HMR_HOST || 'localhost',
        },
        cors: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Fonts are bundled from @fontsource (see resources/css/app.css); the app never calls a font CDN.
export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/landing.css',
                'resources/js/landing.js',
                'resources/js/map.js',
                'resources/js/upload.js',
                'resources/js/scan-phone.js',
                'resources/js/viewer.js',
            ],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

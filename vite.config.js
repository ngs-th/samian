import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Sarabun', {
                    weights: [400, 500, 600],
                    subsets: ['thai', 'latin'],
                    preload: false,
                }),
                bunny('Bai Jamjuree', {
                    weights: [500, 600],
                    subsets: ['thai', 'latin'],
                    preload: false,
                }),
            ],
        }),
        tailwindcss(),
    ],
});

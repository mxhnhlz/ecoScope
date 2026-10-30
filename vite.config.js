import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                // Manrope поддерживает кириллицу; шрифт скачивается при сборке и хранится локально.
                bunny('Manrope', {
                    weights: [400, 500, 600, 700],
                    subsets: ['latin', 'cyrillic'],
                }),
            ],
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

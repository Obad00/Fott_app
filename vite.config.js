import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// CSS et JS de la maquette, regroupés par Vite. Les polices sont servies depuis public/fonts.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

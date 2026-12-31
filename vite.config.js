import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/home.css', 'resources/js/home.js', 'resources/js/loader.js'],
            refresh: true,
            fonts: [
                bunny('Plus Jakarta Sans', {
                    weights: [400, 500, 600, 700, 800],
                }),
                // Écrans de salle : pupitre et tableau d'affichage.
                bunny('Bebas Neue', { weights: [400] }),
                // Accueil : seule cette page les demande.
                bunny('Anton', { weights: [400], preload: false }),
                bunny('Archivo Black', { weights: [400], preload: false }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

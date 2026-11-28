import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [laravel({ input: ['resources/css/happy-day.css', 'resources/css/jornada.css', 'resources/css/mostrador.css', 'resources/js/happy-day.js'], refresh: true })],
});


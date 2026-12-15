import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Public site: hand-written design system (resources/css/site.css), no CSS framework.
// The admin panel (Filament) ships its own compiled assets.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/site.css', 'resources/js/site.js', 'resources/js/portfolio.js', 'resources/js/forms.js', 'resources/js/configurator.js', 'resources/js/assistant.js', 'resources/js/prospect-map.js', 'resources/css/admin.css', 'resources/css/kiosk.css', 'resources/js/kiosk.js'],
            refresh: true,
        }),
    ],
    build: { cssMinify: true, sourcemap: false },
    server: { watch: { ignored: ['**/storage/framework/views/**'] } },
});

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
    build: {
        cssMinify: true,
        sourcemap: false,
        // also older Android tablets whose web engine (WebView) has not been updated: Chrome 80 and later
        target: ['es2020', 'chrome80', 'edge88', 'firefox78', 'safari14'],
        // the PDF reader's worker ships as .mjs; .js is served with the right type by every web server
        rollupOptions: { output: { assetFileNames: (a) => (a.names?.[0] ?? a.name ?? '').endsWith('.mjs') ? 'assets/[name]-[hash].js' : 'assets/[name]-[hash][extname]' } },
    },
    server: { watch: { ignored: ['**/storage/framework/views/**'] } },
});

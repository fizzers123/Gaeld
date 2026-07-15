import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

// Builds the plugin SPA into the host app's public dir. Never emit into
// public/build/ — that directory is owned by the core Vite build.
export default defineConfig({
    plugins: [vue(), tailwindcss()],
    base: '/plugins/riding-lessons/',
    build: {
        manifest: true,
        outDir: '../../public/plugins/riding-lessons',
        emptyOutDir: true,
        rollupOptions: {
            input: 'resources/js/main.js',
        },
    },
});

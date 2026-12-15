// lara-admin's own Vue bundle. Kept apart from vite.config.js so your app's build is untouched.
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/admin/app.js'],
            buildDirectory: 'build/lara-admin',
            hotFile: 'public/lara-admin.hot',
            refresh: true,
        }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
    ],
});

// lara-admin's own React bundle. Kept apart from vite.config.js so your app's build is untouched.
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/admin/app.jsx'],
            buildDirectory: 'build/lara-admin',
            hotFile: 'public/lara-admin.hot',
            refresh: true,
        }),
        react(),
    ],
});

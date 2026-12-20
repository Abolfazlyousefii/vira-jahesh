import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/vira-print.css',
                'resources/css/vira-form-feedback.css',
                'resources/js/app.js',
                'Modules/Accounting/resources/js/statements.js',
                'Modules/Accounting/resources/css/statements.css',
                'Modules/Accounting/resources/js/treasury-control.js',
                'Modules/Accounting/resources/css/treasury-control.css',
                'Modules/Accounting/resources/js/returns.js',
                'Modules/Accounting/resources/css/returns.css',
                'Modules/Accounting/resources/js/collections.js',
                'Modules/Accounting/resources/css/collections.css',
                'Modules/Accounting/resources/js/valuation.js',
                'Modules/Accounting/resources/css/valuation.css',
                'Modules/Accounting/resources/js/purchases.js',
                'Modules/Accounting/resources/css/purchases.css',
                'resources/js/persian-form-validation.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

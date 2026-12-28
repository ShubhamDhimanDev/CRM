import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { local } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            // Self-hosted variable fonts (SIL Open Font License, next to the
            // files), so a build and a page need no other server.
            fonts: [
                local('Outfit', {
                    variants: [
                        {
                            src: 'resources/fonts/outfit/outfit-latin-wght-normal.woff2',
                            weight: '100 900',
                        },
                    ],
                }),
                local('Outfit Ext', {
                    variants: [
                        {
                            src: 'resources/fonts/outfit/outfit-latin-ext-wght-normal.woff2',
                            weight: '100 900',
                        },
                    ],
                    preload: false,
                    optimizedFallbacks: false,
                }),
                local('Figtree', {
                    variants: [
                        {
                            src: 'resources/fonts/figtree/figtree-latin-wght-normal.woff2',
                            weight: '300 900',
                        },
                    ],
                }),
                local('Figtree Ext', {
                    variants: [
                        {
                            src: 'resources/fonts/figtree/figtree-latin-ext-wght-normal.woff2',
                            weight: '300 900',
                        },
                    ],
                    preload: false,
                    optimizedFallbacks: false,
                }),
            ],
        }),
        inertia(),
        react({ compiler: true }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ]),
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            '.claude/skills/**',
            '.mcp.json',
            'AGENTS.md',
            'boost.json',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});

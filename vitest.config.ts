import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite-plus/test/config';

/**
 * The tests need none of the plugins of vite.config.ts: those write the route
 * files with PHP and download fonts. The route files must exist, as for a build.
 */
export default defineConfig({
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    oxc: { jsx: { runtime: 'automatic' } },
    test: {
        environment: 'node',
        include: ['tests/Frontend/**/*.test.{ts,tsx}'],
    },
});

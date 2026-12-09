import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { copyFileSync, mkdirSync, readdirSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { defineConfig } from 'vite';

/**
 * The OCR of the identity scan (« Ajouter une personne ») runs on the phone:
 * its worker, WebAssembly core and OCR-B model (resources/ocr) are served by Octopus from
 * build/ocr, never from the Internet.
 */
function ocrAssets() {
    let outDir = '';
    return {
        name: 'tms-ocr-assets',
        apply: 'build',
        configResolved(config) {
            outDir = resolve(config.root, config.build.outDir);
        },
        writeBundle() {
            if (outDir === '' || outDir.includes('ssr')) return;
            const target = join(outDir, 'ocr');
            mkdirSync(target, { recursive: true });
            const core = 'node_modules/tesseract.js-core';
            copyFileSync('node_modules/tesseract.js/dist/worker.min.js', join(target, 'worker.min.js'));
            readdirSync(core)
                .filter((f) => /lstm\.wasm\.js$/.test(f))
                .forEach((f) => copyFileSync(join(core, f), join(target, f)));
            copyFileSync('resources/ocr/ocrb.traineddata.gz', join(target, 'ocrb.traineddata.gz'));
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
        ocrAssets(),
    ],
    esbuild: {
        jsx: 'automatic',
    },
    // In Docker the dev server listens on 0.0.0.0, but browsers refuse to load
    // assets from http://0.0.0.0. Advertise localhost to the browser instead.
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        origin: 'http://localhost:5173',
        hmr: { host: 'localhost' },
        // File events don't cross the Colima/Docker bind mount on macOS: poll instead,
        // otherwise Vite keeps serving stale modules after edits.
        watch: { usePolling: true, interval: 300 },
        cors: { origin: ['http://localhost:8080'] },
    },
});

// Builds resources/dist from resources/js and resources/css: npm run build
// The built files are committed, so apps never need Node to use the package.
import { build } from 'esbuild';

const banner = '/*! zarbinco/livewire-access-center | MIT License */';

const common = {
    bundle: true,
    minify: true,
    legalComments: 'none',
    banner: { js: banner, css: banner },
    // Browsers from 2023 on, which support color-mix() and logical properties.
    target: ['chrome111', 'edge111', 'firefox113', 'safari16.4'],
    logLevel: 'info',
};

await build({
    ...common,
    entryPoints: ['resources/js/access-center.js'],
    outfile: 'resources/dist/access-center.js',
    format: 'iife',
});

await build({
    ...common,
    entryPoints: ['resources/css/access-center.css'],
    outfile: 'resources/dist/access-center.css',
});

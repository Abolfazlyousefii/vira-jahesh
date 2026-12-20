// Run from the repository root after the regular asset build. No changes to ERP routes or Vite inputs.
import { readFileSync as read, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { build } from 'esbuild';
const source = dirname(fileURLToPath(import.meta.url));
const root = resolve(source, '../../../..');
const output = resolve(
    process.argv[2] || resolve(root, 'public/build/vira-valuation.html'),
);
const bundle = await build({
    entryPoints: [resolve(source, 'app.js')],
    bundle: true,
    format: 'iife',
    write: false,
    minify: true,
    legalComments: 'none',
});
const css = [
    read(resolve(source, '../purchases/style.css'), 'utf8'),
    read(resolve(source, 'style.css'), 'utf8'),
]
    .join('\n')
    .replace(
        /VAZIR-(400|700)/g,
        (_, weight) =>
            'data:font/woff2;base64,' +
            read(
                resolve(
                    root,
                    'node_modules/@fontsource/vazir/files/vazir-all-' +
                        weight +
                        '-normal.woff2',
                ),
            ).toString('base64'),
    );
const license = read(resolve(root, 'node_modules/lucide/LICENSE'), 'utf8');
const page = read(resolve(source, 'index.html'), 'utf8')
    .replace('/*STYLE*/', () => css)
    .replace('/*BUNDLE*/', () =>
        bundle.outputFiles[0].text.replace(/<\/script/gi, '<\\/script'),
    );
mkdirSync(dirname(output), { recursive: true });
writeFileSync(
    output,
    page +
        '\n<!-- Vazir, Saber Rastikerdar | https://github.com/rastikerdar/vazir-font/blob/master/LICENSE\n' +
        license +
        '\n-->\n',
);
console.log(output);

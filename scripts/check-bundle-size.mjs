#!/usr/bin/env node
/**
 * Fails the build if the entry bundle grows past its budget.
 *
 * The SPA once shipped as a single 2,120 KB (533 KB gzipped) chunk, because every one of the 54
 * screens was a static import in `router.tsx`. Nothing announced that — Vite's own warning was
 * the only signal and it scrolled past. This makes the regression loud.
 *
 * The budget covers the entry chunk plus whatever it eagerly pulls in (the framework chunks), not
 * the lazily-loaded route chunks: those are the point of the split, and a large `RichTextEditor`
 * chunk is fine precisely because only the CMS pays for it.
 *
 * Usage: node scripts/check-bundle-size.mjs [maxGzipKB]
 */
import { readFileSync, readdirSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { join } from 'node:path';

const BUDGET_KB = Number(process.argv[2] ?? 200);
const ASSETS = 'public/build/assets';
const MANIFEST = 'public/build/manifest.json';

let manifest;
try {
    manifest = JSON.parse(readFileSync(MANIFEST, 'utf8'));
} catch {
    console.error(`✖ ${MANIFEST} not found — run \`npm run build\` first.`);
    process.exit(1);
}

const entry = Object.values(manifest).find((c) => c.isEntry && c.file?.endsWith('.js'));
if (!entry) {
    console.error('✖ No JS entry chunk found in the manifest.');
    process.exit(1);
}

// The entry plus anything the browser must have before it can run: its static imports.
const files = new Set([entry.file, ...(entry.imports ?? []).map((k) => manifest[k]?.file).filter(Boolean)]);

let total = 0;
const rows = [];
for (const file of files) {
    const name = file.replace(/^assets\//, '');
    const path = readdirSync(ASSETS).includes(name) ? join(ASSETS, name) : join('public/build', file);
    const gz = gzipSync(readFileSync(path)).length;
    total += gz;
    rows.push([name, gz]);
}

const kb = (b) => (b / 1024).toFixed(1);
for (const [name, gz] of rows.sort((a, b) => b[1] - a[1])) {
    console.log(`  ${kb(gz).padStart(7)} KB gzip  ${name}`);
}
console.log(`  ${'-'.repeat(40)}`);
console.log(`  ${kb(total).padStart(7)} KB gzip  entry total (budget ${BUDGET_KB} KB)`);

if (total / 1024 > BUDGET_KB) {
    console.error(`\n✖ Entry bundle is ${kb(total)} KB gzipped, over the ${BUDGET_KB} KB budget.`);
    console.error('  Did a screen get statically imported into router.tsx or app/pages.ts?');
    process.exit(1);
}

console.log('\n✔ Entry bundle within budget.');

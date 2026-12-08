// Takes the README screenshots (docs/images) from the fictional demo data (SPEC §25), signed in as the demo treasurer.
//
// The app must be serving demo data and built assets:
//   php artisan demo:reset (with DEMO_MODE=true), npm run build, then serve the app.
// Then:
//   BASE_URL=http://127.0.0.1:8001 node docs/tools/screenshots.mjs
// Set PLAYWRIGHT_CHANNEL=chrome to use an installed Google Chrome instead of Playwright's own Chromium.

import { mkdir } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const base = (process.env.BASE_URL ?? 'http://localhost').replace(/\/$/, '');
const outDir = fileURLToPath(new URL('../images/', import.meta.url));
await mkdir(outDir, { recursive: true });

const browser = await chromium.launch({
    channel: process.env.PLAYWRIGHT_CHANNEL || undefined,
});
const page = await browser.newPage({
    viewport: { width: 1280, height: 800 },
    colorScheme: 'light',
});

const shot = async (name, fullPage = false) => {
    await page.waitForLoadState('networkidle');
    await page.screenshot({ path: `${outDir}${name}.png`, fullPage });
    console.log(`docs/images/${name}.png`);
};

// Signed out: the demo banner and the demo logins.
await page.goto(`${base}/login`);
await shot('login', true);

await page.getByLabel('Email address').fill('demo.treasurer@example.com');
await page
    .getByLabel('Password', { exact: true })
    .fill(process.env.DEMO_PASSWORD ?? 'password');
await page.locator('[data-test="login-button"]').click();
await page.waitForURL(/\/groups\/[0-9a-z]{26}/);

const group = new URL(page.url()).pathname;

for (const [name, path] of [
    ['group-home', ''],
    ['members', '/members'],
    ['contributions', '/contributions'],
    ['overview', '/overview'],
    ['loans', '/loans'],
    ['reports', '/reports'],
]) {
    await page.goto(`${base}${group}${path}`);
    await shot(name);
}

await browser.close();

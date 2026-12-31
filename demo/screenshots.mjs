// The screenshots of the documentation and of the README, from the running demo:
//
//   demo/up.sh
//   cd tools/docs-site && npm install && cd -
//   node demo/screenshots.mjs [name…]          all of them, or only some
//   node tools/docs-site/media.mjs             the pictures the site serves (docs/img/shots/*.webp)
//
// They land in tools/docs-site/.shots (not in git). MARIO_DEMO_URL and CHROME_PATH change where the
// demo answers and the browser that is used.

import { mkdir } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const { chromium } = createRequire(resolve(root, 'tools/docs-site/package.json'))('playwright');
const out = resolve(root, 'tools/docs-site/.shots');
const base = process.env.MARIO_DEMO_URL ?? 'http://127.0.0.1:8098';
const only = process.argv.slice(2);
const wanted = (name) => only.length === 0 || only.includes(name);

/** name: [path, options]. tall: how much of a long page to show; only: one part of it; then: what to do before the picture. */
const PAGES = {
  dashboard: ['/dashboard'],
  databases: ['/databases'],
  'database-new': ['/databases/new'],
  tables: ['/databases/shop/tables'],
  rows: ['/databases/shop/tables/customers', { tall: 900 }],
  row: ['/databases/shop/tables/customers', { then: (page) => page.locator('a[href*="/row?"]').first().click() }],
  structure: ['/databases/shop/tables/orders/structure', { tall: 1500 }],
  diagram: ['/databases/shop/diagram', { tall: 900 }],
  sql: ['/databases/shop/sql', { then: runQuery }],
  access: ['/databases/shop/access', { tall: 1300 }],
  connect: ['/databases/shop/connect', { tall: 1100 }],
  backups: ['/databases/shop/backups', { tall: 1200 }],
  'backup-schedule': ['/databases/shop/backups', { tall: 1190, then: (page) => page.locator('#schedule > summary').click() }],
  'backups-overview': ['/backups', { tall: 1000 }],
  mirror: ['/databases/shop_dev/mirror', { tall: 1200 }],
  'mirror-new': ['/databases/shop/mirror', { only: 'form[data-schedule]', then: frequencies }],
  anonymization: ['/databases/shop/anonymization', { tall: 1200 }],
  usage: ['/databases/shop?range=7d', { tall: 1400 }],
  problems: ['/databases/shop/monitor', { tall: 1300 }],
  recording: ['/databases/shop/monitor/recordings', { then: (page) => page.locator('a[href*="/monitor/recordings/"]').first().click(), tall: 1300 }],
  limits: ['/databases/shop/monitor/limits', { tall: 1100 }],
  doctor: ['/databases/shop/monitor/connect', { then: diagnose, tall: 1000 }],
  monitor: ['/monitor', { tall: 1300 }],
  'slow-queries': ['/monitor/slow-queries', { tall: 1000 }],
  'slow-query': ['/databases/shop/monitor/slow-queries', { then: (page) => page.locator('a[href*="/slow-queries/"]').first().click(), tall: 1300 }],
  live: ['/monitor/live', { tall: 900 }],
  performance: ['/monitor/performance', { tall: 1500 }],
  'performance-server': ['/monitor/performance', { only: '#around' }],
  'server-limits': ['/monitor/settings', { tall: 1300 }],
  'db-users': ['/db-users'],
  'db-user': ['/db-users/shop_app', { tall: 1300 }],
  mirrors: ['/mirrors'],
  connections: ['/transfers/servers'],
  'connection-new': ['/connections/new?provider=aws', { tall: 1000 }],
  transfers: ['/transfers', { tall: 1000 }],
  'transfer-new': ['/transfers/new?connection=2', { tall: 1000 }],
  tasks: ['/tasks', { tall: 900 }],
  users: ['/settings/users'],
  sso: ['/settings/sso', { tall: 1000 }],
  notifications: ['/settings/notifications', { tall: 1300 }],
  tokens: ['/settings?section=tokens', { tall: 1200 }],
  security: ['/settings?section=security', { tall: 1000 }],
  audit: ['/audit-log', { tall: 900 }],
  workers: ['/settings/background'],
  updates: ['/updates', { tall: 1200 }],
  domains: ['/settings/domains', { tall: 1000 }],
  email: ['/settings/email', { tall: 1000 }],
  api: ['/api/docs', { tall: 1000 }],
  palette: ['/dashboard', { then: (page) => page.keyboard.press('Control+k').then(() => page.keyboard.type('sho')), tall: 800 }],
};
const DARK = { 'dashboard-dark': 'dashboard', 'rows-dark': 'rows', 'problems-dark': 'problems' };

async function runQuery(page) {
  await page.locator('a', { hasText: 'Sales by month' }).first().click();
  await page.waitForLoadState('networkidle');
  const run = page.locator('button', { hasText: /^\s*Run/ }).first();
  if (await run.count()) await run.click();
}

/** The frequencies a new mirror could have: one a day, one a week, one an hour. */
async function frequencies(page) {
  await page.evaluate(() => { document.querySelector('header.bar').style.position = 'static'; });
  await page.click('[data-add-rule]');
  await page.click('[data-add-rule]');
  await page.locator('[data-rule]:not([hidden]) [data-every]').last().selectOption('hourly');
  await page.evaluate(() => document.activeElement.blur());
}

async function diagnose(page) {
  await page.locator('[name=user]').first().selectOption('shop_app').catch(() => page.fill('[name=user]', 'shop_app'));
  await page.fill('[name=address]', '192.0.2.55');
  await page.locator('main form button[type=submit]').first().click();
}

async function session(theme) {
  const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2, colorScheme: theme, timezoneId: 'Europe/Rome' });
  const page = await context.newPage();
  page.setDefaultTimeout(10000);
  await page.goto(`${base}/login`);
  if (theme === 'light' && wanted('login')) await take(page, 'login', 800);
  await page.fill('[name=email]', 'demo@mario.test');
  await page.fill('[name=password]', 'mario-demo');
  await Promise.all([page.waitForURL(/dashboard/), page.click('button[type=submit]')]);
  return page;
}

async function take(page, name, tall = 1200, part = null) {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready);
  if (part) { await page.locator(part).screenshot({ path: resolve(out, `${name}.png`) }); console.log(`  ${name}`); return; }
  const height = await page.evaluate(() => document.documentElement.scrollHeight);
  await page.screenshot({ path: resolve(out, `${name}.png`), fullPage: true, clip: { x: 0, y: 0, width: 1280, height: Math.max(720, Math.min(height, tall)) } });
  console.log(`  ${name}`);
}

async function visit(page, name, key) {
  const [path, { then, tall, only: part } = {}] = PAGES[key];
  await page.goto(base + path);
  if (page.url().includes('confirm-password')) {
    await page.fill('[name=password]', 'mario-demo');
    await Promise.all([page.waitForLoadState('load'), page.press('[name=password]', 'Enter')]);
    await page.goto(base + path);
  }
  if (then) { await page.waitForLoadState('networkidle'); await then(page); await page.waitForTimeout(400); }
  await take(page, name, tall, part);
}

await mkdir(out, { recursive: true });
const browser = await chromium.launch(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {});
let failed = 0;
for (const [theme, list] of [['light', Object.fromEntries(Object.keys(PAGES).map((key) => [key, key]))], ['dark', DARK]]) {
  const names = Object.entries(list).filter(([name]) => wanted(name));
  if (names.length === 0 && !(theme === 'light' && wanted('login'))) continue;
  // Two at a time: the demo has a handful of PHP processes.
  const queue = [...names];
  await Promise.all([0, 1].map(async () => {
    const page = await session(theme);
    for (let next; (next = queue.shift());) {
      await visit(page, ...next).catch((error) => { failed++; console.error(`! ${next[0]}: ${error.message.split('\n')[0]}`); });
    }
  }));
}
await browser.close();
process.exit(failed ? 1 : 0);

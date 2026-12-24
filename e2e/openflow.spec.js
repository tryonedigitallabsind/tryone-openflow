import { expect, test } from '@playwright/test';

const shots = '../docs/screenshots';
const errors = [];

test.describe.configure({ mode: 'serial' });

// When a step fails, print where the browser was and what it showed, so CI logs explain the failure.
test.afterEach(async ({}, info) => {
  if (info.status === info.expectedStatus || !page) return;
  console.log('FAILED AT', page.url());
  console.log((await page.locator('body').innerText()).slice(0, 2000));
  console.log('PAGE ERRORS', JSON.stringify(errors));
});

let page;
test.beforeAll(async ({ browser }) => {
  page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  page.on('console', (m) => m.type() === 'error' && !m.text().includes('status of 4') && errors.push(m.text()));
  page.on('pageerror', (e) => errors.push(e.message));
});

test('register and see an honest empty dashboard', async () => {
  await page.goto('/');
  await page.getByRole('button', { name: 'Create an account' }).click();
  await page.getByLabel('Name').fill('Demo Admin');
  await page.getByLabel('Email').fill('demo@example.com');
  await page.getByLabel('Password').fill('a-long-demo-password');
  await page.getByRole('button', { name: 'Create your account' }).click();
  await expect(page.getByText('Nothing has run yet')).toBeVisible();
});

test('build, connect and run a workflow on the canvas', async () => {
  await page.getByRole('button', { name: 'New workflow' }).click();
  await page.getByLabel('Workflow name').fill('City lookup');
  const palette = page.getByRole('navigation', { name: 'Add a node' });
  await palette.getByRole('button', { name: 'Manual', exact: true }).click();
  await palette.getByRole('button', { name: 'HTTP GET' }).click();
  await page.getByLabel('URL *').fill('http://127.0.0.1:8099/city');
  await palette.getByRole('button', { name: 'IF / ELSE' }).click();
  await page.getByRole('button', { name: 'Add condition' }).click();
  await page.getByLabel('Value', { exact: true }).fill('{{ input.body.city }}');
  await page.getByLabel('Compare with').fill('Siliguri');
  await palette.getByRole('button', { name: 'Format text' }).click();
  await page.getByLabel('Text *').fill('Hello {{ nodes.get_1.body.city }}');

  const connect = async (from, port, to) => {
    await page.locator(`.react-flow__node[data-id="${from}"] .react-flow__handle[data-handleid="${port}"]`)
      .dragTo(page.locator(`.react-flow__node[data-id="${to}"] .react-flow__handle.target`));
  };
  await connect('manual_1', 'main', 'get_1');
  await connect('get_1', 'main', 'if_1');
  await connect('if_1', 'true', 'text_1');
  await expect(page.locator('.react-flow__edge')).toHaveCount(3);

  await page.getByRole('button', { name: 'Validate' }).click();
  await expect(page.getByText('The workflow is valid.')).toBeVisible();
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByText('Saved.')).toBeVisible();
  await page.screenshot({ path: `${shots}/editor.png` });

  await page.getByRole('button', { name: 'Run', exact: true }).click();
  await expect(page.locator('.card .badge.success').first()).toBeVisible({ timeout: 30_000 });
  await page.getByText('Format text').click();
  await expect(page.getByText('"text": "Hello Siliguri"')).toBeVisible();
  await page.screenshot({ path: `${shots}/execution.png` });
});

test('the saved workflow reloads, deletes a node and keeps versions', async () => {
  await page.getByRole('button', { name: 'Open workflow' }).click();
  await expect(page.locator('.react-flow__node')).toHaveCount(4);
  await page.locator('.react-flow__node[data-id="text_1"]').click();
  await page.getByRole('button', { name: 'Duplicate node' }).click();
  await expect(page.locator('.react-flow__node')).toHaveCount(5);
  await page.getByRole('button', { name: 'Delete node' }).click();
  await expect(page.locator('.react-flow__node')).toHaveCount(4);
  await page.getByRole('button', { name: 'Details' }).click();
  await expect(page.getByText('Version history')).toBeVisible();
});

test('webhook from a template answers a real call', async ({ request }) => {
  await page.goto('/#/templates');
  await expect(page.locator('.grid article')).toHaveCount(12);
  await page.screenshot({ path: `${shots}/templates.png` });
  await page.locator('article', { hasText: 'Incoming Webhook Logger' }).getByRole('button').click();
  await page.getByRole('button', { name: 'Activate' }).click();
  await expect(page.getByText('Workflow is active.')).toBeVisible();
  const url = await page.locator('.note code').innerText();
  const res = await request.post(url, { data: { hello: 'world' } });
  expect(res.status()).toBe(200);
  expect(await res.json()).toHaveProperty('logged');
  await page.goto('/#/data');
  await expect(page.locator('code', { hasText: '"hello":"world"' })).toBeVisible();
});

test('credentials, settings and library work', async () => {
  await page.goto('/#/credentials');
  await page.getByLabel('Name', { exact: true }).fill('Demo API');
  await page.getByLabel('Token', { exact: true }).fill('demo-token-value');
  await page.getByRole('button', { name: 'Save credential' }).click();
  await expect(page.getByRole('cell', { name: 'Demo API' })).toBeVisible();
  await expect(page.getByText('demo-token-value')).toHaveCount(0);

  await page.goto('/#/settings');
  await page.getByLabel('Token name').fill('ci');
  await page.getByRole('button', { name: 'Create token' }).click();
  await expect(page.getByText('Copy it now')).toBeVisible();

  await page.goto('/#/workflows');
  await page.getByLabel('Search by name').fill('City');
  await expect(page.locator('tbody tr')).toHaveCount(1);
  await page.getByRole('button', { name: 'Duplicate' }).click();
  await expect(page.locator('tbody tr')).toHaveCount(2);

  await page.goto('/#/');
  await expect(page.locator('.stat', { hasText: 'Successful' }).locator('strong')).not.toHaveText('0');
  await page.screenshot({ path: `${shots}/dashboard.png` });

  await page.setViewportSize({ width: 390, height: 800 });
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow).toBeLessThanOrEqual(1);
});

test('no errors in the browser console', () => {
  expect(errors).toEqual([]);
});

// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { createAuthCookies, wp, screenshotsDir } = require('../helpers/wp-auth');

const SR_URL = '/wp-admin/admin.php?page=iworksie-search-replace';
const MARKER = 'iwiesr_tick_e2e_marker';

test.describe('Search & Replace per-row tick boxes', () => {
	/** @type {number[]} */
	let postIds = [];

	test.beforeAll(() => {
		const leftover = wp(['post', 'list', `--s=${MARKER}`, '--field=ID', '--posts_per_page=20']);
		leftover.split('\n').filter(Boolean).forEach((id) => {
			wp(['post', 'delete', id, '--force']);
		});
		postIds = [
			parseInt(wp(['post', 'create', `--post_title=Tick keep`, `--post_content=${MARKER} keep this`, '--post_status=publish', '--porcelain']), 10),
			parseInt(wp(['post', 'create', `--post_title=Tick change one`, `--post_content=${MARKER} change one`, '--post_status=publish', '--porcelain']), 10),
			parseInt(wp(['post', 'create', `--post_title=Tick change two`, `--post_content=${MARKER} change two`, '--post_status=publish', '--porcelain']), 10),
		];
	});

	test.afterAll(() => {
		postIds.filter(Boolean).forEach((id) => {
			try {
				wp(['post', 'delete', String(id), '--force']);
			} catch (e) {
				/* ignore */
			}
		});
	});

	test('untick one row, apply, leave that row unchanged', async ({ page, context }) => {
		await context.addCookies(createAuthCookies());
		await page.goto(SR_URL);

		await page.locator('#iwiesr-search').fill(MARKER);
		await page.locator('#iwiesr-replace').fill('changed');

		await Promise.all([
			page.waitForURL(/iwiesr_t=/, { timeout: 120000 }),
			page.getByRole('button', { name: 'Preview changes' }).click(),
		]);

		await expect(page.locator('#iwiesr-preview')).toBeVisible();
		await expect(page.getByRole('button', { name: 'Tick all', exact: true })).toBeVisible();
		await expect(page.getByRole('button', { name: 'Untick all', exact: true })).toBeVisible();

		const ticks = page.locator('.iwiesr-samples input[type="checkbox"][data-iwiesr-sample-tick]');
		await expect(ticks).toHaveCount(3);

		const keepKey = await ticks.nth(0).getAttribute('data-iwiesr-exclude-key');
		const keepId = JSON.parse(keepKey || '{}').ID;
		expect(keepId).toBeTruthy();

		await ticks.nth(0).uncheck();
		await expect(page.locator('[data-iwiesr-tick-count]')).toHaveText('2 of 3 shown changes ticked');
		await expect(page.locator('[data-iwiesr-apply]')).toContainText('Apply changes to 2 values');

		fs.mkdirSync(screenshotsDir, { recursive: true });
		await page.locator('#iwiesr-preview').screenshot({
			path: path.join(screenshotsDir, 'sr-tickboxes.png'),
		});

		await Promise.all([
			page.waitForURL(/iwiesr_t=/, { timeout: 120000 }),
			page.locator('[data-iwiesr-apply]').click(),
		]);

		await expect(page.locator('.iwiesr-flash')).toContainText('Changed 2 values');

		const keepContent = wp(['post', 'get', String(keepId), '--field=post_content']);
		expect(keepContent).toContain(`${MARKER} keep this`);
		expect(keepContent).not.toContain('changed');

		const others = postIds.filter((id) => String(id) !== String(keepId));
		others.forEach((id) => {
			const content = wp(['post', 'get', String(id), '--field=post_content']);
			expect(content).toContain('changed');
			expect(content).not.toContain(MARKER);
		});

		const backups = wp([
			'eval',
			`
			global $wpdb;
			$table = $wpdb->base_prefix . 'iwiesr_backup';
			$rows = $wpdb->get_results( "SELECT column_name, row_key FROM {$table} ORDER BY id DESC LIMIT 20", ARRAY_A );
			echo wp_json_encode( $rows );
			`,
		]);
		const rows = JSON.parse(backups);
		const keptUndo = (rows || []).some((row) => {
			const key = JSON.parse(row.row_key || '{}');
			return row.column_name === 'post_content' && String(key.ID) === String(keepId);
		});
		expect(keptUndo).toBe(false);
	});
});

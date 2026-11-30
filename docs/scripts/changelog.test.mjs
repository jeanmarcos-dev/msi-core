import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { findUnlinkedReferences, toChangelogPage } from './changelog.mjs';

const body = (page) => page.slice(page.indexOf('---', 3) + 4);

test('drops the file title and demotes every heading one level', () => {
	const page = toChangelogPage('# Changelog\n\nIntro\n\n# msi-core 1.1.0 — 2026-10-13\n\n### Entry\n');

	assert.equal(body(page), '\nIntro\n\n## msi-core 1.1.0 — 2026-10-13\n\n#### Entry\n');
});

test('leaves headings inside fenced code untouched', () => {
	const page = toChangelogPage('# Changelog\n\n```bash\n# not a heading\n```\n');

	assert.match(body(page), /```bash\n# not a heading\n```/);
});

test('points links to documents that moved at their site pages', () => {
	const page = toChangelogPage(
		'# Changelog\n\n[a](VERSIONING.md) [b](UPGRADE.md) [c](DISTRIBUTION.md) [d](InventoryStockVisualizer/README.md) [e](CHANGELOG.md)\n'
	);

	assert.match(
		body(page),
		/\[a\]\(\/msi-core\/reference\/versioning\/\) \[b\]\(\/msi-core\/start\/upgrade\/\) \[c\]\(\/msi-core\/reference\/upstream-differences\/\) \[d\]\(\/msi-core\/features\/stock-visualizer\/\) \[e\]\(\/msi-core\/project\/changelog\/\)/
	);
});

test('points other relative links at the file on GitHub', () => {
	const page = toChangelogPage('# Changelog\n\n[n](NOTICE) [x](https://example.com/a.md)\n');

	assert.match(
		body(page),
		/\[n\]\(https:\/\/github\.com\/jeanmarcos-dev\/msi-core\/blob\/main\/NOTICE\) \[x\]\(https:\/\/example\.com\/a\.md\)/
	);
});

test('starts with frontmatter that edits the root changelog', () => {
	const page = toChangelogPage('# Changelog\n');

	assert.match(page, /^---\ntitle: Changelog\n/);
	assert.match(page, /\neditUrl: https:\/\/github\.com\/jeanmarcos-dev\/msi-core\/edit\/main\/CHANGELOG\.md\n/);
});

test('leaves headings and links inside tilde fences untouched', () => {
	const page = toChangelogPage('# Changelog\n\n~~~md\n# literal\n[x](UPGRADE.md)\n~~~\n\n# After\n');

	assert.match(body(page), /~~~md\n# literal\n\[x\]\(UPGRADE\.md\)\n~~~\n\n## After\n/);
});

test('a backtick fence is not closed by a tilde line', () => {
	const page = toChangelogPage('# Changelog\n\n```\n~~~\n# literal\n```\n# After\n');

	assert.match(body(page), /```\n~~~\n# literal\n```\n## After\n/);
});

test('keeps the anchor of a link to a document that moved', () => {
	const page = toChangelogPage('# Changelog\n\n[x](UPGRADE.md#downgrading)\n');

	assert.match(body(page), /\[x\]\(\/msi-core\/start\/upgrade\/#downgrading\)/);
});

test('autolinks bare local issue and PR references', () => {
	const page = toChangelogPage('# Changelog\n\nFixes #45, (#46), PR #200 and #162–#182.\n');

	assert.equal(
		body(page),
		'\nFixes [#45](https://github.com/jeanmarcos-dev/msi-core/issues/45), ([#46](https://github.com/jeanmarcos-dev/msi-core/issues/46)), PR [#200](https://github.com/jeanmarcos-dev/msi-core/issues/200) and [#162](https://github.com/jeanmarcos-dev/msi-core/issues/162)–[#182](https://github.com/jeanmarcos-dev/msi-core/issues/182).\n',
	);
});

test('autolinks bare cross-repository references without rewriting them to msi-core', () => {
	const page = toChangelogPage(
		'# Changelog\n\nAdapted from magento/inventory#3485 and rhoerr/mage-os.inventory#1.\n',
	);

	assert.equal(
		body(page),
		'\nAdapted from [magento/inventory#3485](https://github.com/magento/inventory/issues/3485) and [rhoerr/mage-os.inventory#1](https://github.com/rhoerr/mage-os.inventory/issues/1).\n',
	);
});

test('preserves existing Markdown links including links with backticked labels', () => {
	const input =
		'# Changelog\n\nSee [#45](https://github.com/jeanmarcos-dev/msi-core/pull/45), [msi-core#141](https://github.com/jeanmarcos-dev/msi-core/issues/141), and [`#162`](https://github.com/jeanmarcos-dev/msi-core/issues/162).\n';
	const page = toChangelogPage(input);

	assert.equal(
		body(page),
		'\nSee [#45](https://github.com/jeanmarcos-dev/msi-core/pull/45), [msi-core#141](https://github.com/jeanmarcos-dev/msi-core/issues/141), and [`#162`](https://github.com/jeanmarcos-dev/msi-core/issues/162).\n',
	);
});

test('leaves inline code, fences, anchors, headings, URLs, #0, and hex colors untouched', () => {
	const input = [
		'# Changelog',
		'',
		'# 45',
		'',
		'Inline `#45` and ``#46``, bare UPGRADE.md#123, [u](UPGRADE.md#123), https://example.com/a#123, #0, #1234af.',
		'',
		'```md',
		'#45 magento/inventory#3485',
		'```',
		'',
		'~~~md',
		'#46 magento/inventory#3486',
		'~~~',
		'',
	].join('\n');
	const page = toChangelogPage(input);

	assert.equal(
		body(page),
		[
			'',
			'## 45',
			'',
			'Inline `#45` and ``#46``, bare UPGRADE.md#123, [u](/msi-core/start/upgrade/#123), https://example.com/a#123, #0, #1234af.',
			'',
			'```md',
			'#45 magento/inventory#3485',
			'```',
			'',
			'~~~md',
			'#46 magento/inventory#3486',
			'~~~',
			'',
		].join('\n'),
	);
});

test('findUnlinkedReferences reports bare and backticked local and cross-repo references with line numbers', () => {
	const input = [
		'# Changelog',
		'Fixed #45 and PR #46.',
		'Wrapped `#162` and `magento/inventory#3485`.',
		'Bare rhoerr/mage-os.inventory#1.',
	].join('\n');

	assert.deepEqual(findUnlinkedReferences(input), [
		{ line: 2, match: '#45' },
		{ line: 2, match: '#46' },
		{ line: 3, match: '#162' },
		{ line: 3, match: 'magento/inventory#3485' },
		{ line: 4, match: 'rhoerr/mage-os.inventory#1' },
	]);
});

test('findUnlinkedReferences ignores linked references, fences, anchors, URLs, #0, and hex colors', () => {
	const input = [
		'# Changelog',
		'Linked [#45](https://github.com/jeanmarcos-dev/msi-core/pull/45) and [msi-core#141](https://github.com/jeanmarcos-dev/msi-core/issues/141).',
		'Backticked label [`#162`](https://github.com/jeanmarcos-dev/msi-core/issues/162).',
		'Anchors [UPGRADE](UPGRADE.md#123), UPGRADE.md#123, https://example.com/a#123, <https://example.com/b#456>.',
		'Non-references #0, #123abc, foo#45, a/b/c#12.',
		'```md',
		'#99 `magento/inventory#3485`',
		'```',
		'~~~md',
		'#100',
		'~~~',
	].join('\n');

	assert.deepEqual(findUnlinkedReferences(input), []);
});

test('root CHANGELOG.md has no unlinked issue or PR references', () => {
	const changelog = readFileSync(new URL('../../CHANGELOG.md', import.meta.url), 'utf8');
	const findings = findUnlinkedReferences(changelog);

	assert.deepEqual(
		findings,
		[],
		`unlinked references in CHANGELOG.md:\n${findings.map(({ line, match }) => `  line ${line}: ${match}`).join('\n')}`,
	);
});

const REPOSITORY = 'https://github.com/jeanmarcos-dev/msi-core';
const GITHUB = 'https://github.com';

const MOVED_DOCUMENTS = {
	'CHANGELOG.md': '/msi-core/project/changelog/',
	'DISTRIBUTION.md': '/msi-core/reference/upstream-differences/',
	'InventoryStockVisualizer/README.md': '/msi-core/features/stock-visualizer/',
	'UPGRADE.md': '/msi-core/start/upgrade/',
	'VERSIONING.md': '/msi-core/reference/versioning/',
};

const FRONTMATTER = [
	'---',
	'title: Changelog',
	'description: Every change to msi-core, grouped by release, with the version that carries it.',
	`editUrl: ${REPOSITORY}/edit/main/CHANGELOG.md`,
	'---',
	'',
].join('\n');

const REFERENCE_PATTERN =
	/(?<![\w/.-])(?:([A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?\/[A-Za-z0-9_.-]+)#([1-9]\d*)|#([1-9]\d*))(?![\w])/g;

function mapLinesOutsideFences(lines, transform) {
	let fence = null;

	return lines.map((line, index) => {
		const marker = line.match(/^(`{3,}|~{3,})/)?.[1];
		if (fence === null && marker) {
			fence = marker;
			return line;
		}
		if (fence !== null) {
			if (marker && marker[0] === fence[0] && marker.length >= fence.length && line.trim() === marker) {
				fence = null;
			}
			return line;
		}
		return transform(line, index);
	});
}

function splitProtectedSegments(line, { protectInlineCode }) {
	const pattern = protectInlineCode
		? /\[[^\]]*\]\([^)]+\)|(`+)(?:(?!\1)[\s\S])+?\1|<https?:\/\/[^>]+>|https?:\/\/[^\s)<>]+/g
		: /\[[^\]]*\]\([^)]+\)|<https?:\/\/[^>]+>|https?:\/\/[^\s)<>]+/g;
	const segments = [];
	let cursor = 0;

	for (const match of line.matchAll(pattern)) {
		if (match.index > cursor) {
			segments.push({ text: line.slice(cursor, match.index), protected: false });
		}
		segments.push({ text: match[0], protected: true });
		cursor = match.index + match[0].length;
	}
	if (cursor < line.length) {
		segments.push({ text: line.slice(cursor), protected: false });
	}
	return segments;
}

function rewriteLinks(line) {
	return line.replace(/\]\(([^)\s]+)\)/g, (match, target) => {
		if (/^[a-z]+:|^#|^\//i.test(target)) {
			return match;
		}
		const [path, anchor] = target.split('#');
		const fragment = anchor === undefined ? '' : `#${anchor}`;
		return MOVED_DOCUMENTS[path]
			? `](${MOVED_DOCUMENTS[path]}${fragment})`
			: `](${REPOSITORY}/blob/main/${target})`;
	});
}

function autolinkReferences(line) {
	return splitProtectedSegments(line, { protectInlineCode: true })
		.map((segment) => {
			if (segment.protected) {
				return segment.text;
			}
			return segment.text.replace(REFERENCE_PATTERN, (_, repo, externalNumber, localNumber) =>
				repo
					? `[${repo}#${externalNumber}](${GITHUB}/${repo}/issues/${externalNumber})`
					: `[#${localNumber}](${REPOSITORY}/issues/${localNumber})`,
			);
		})
		.join('');
}

export function toChangelogPage(markdown) {
	const lines = markdown.split('\n');
	const firstHeading = lines.findIndex((line) => line.startsWith('# '));
	const filtered = lines.filter((_, index) => index !== firstHeading);
	const body = mapLinesOutsideFences(filtered, (line) =>
		autolinkReferences(rewriteLinks(/^#{1,5} /.test(line) ? `#${line}` : line)),
	);

	return FRONTMATTER + body.join('\n');
}

export function findUnlinkedReferences(markdown) {
	const findings = [];

	mapLinesOutsideFences(markdown.split('\n'), (line, index) => {
		for (const segment of splitProtectedSegments(line, { protectInlineCode: false })) {
			if (segment.protected) {
				continue;
			}
			for (const match of segment.text.matchAll(REFERENCE_PATTERN)) {
				findings.push({ line: index + 1, match: match[0] });
			}
		}
		return line;
	});

	return findings;
}

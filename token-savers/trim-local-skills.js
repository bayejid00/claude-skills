#!/usr/bin/env node
// Trims skills that are not in this repo but are installed in ~/.claude/skills,
// so less of them loads into every Claude Code call. Skills are matched by the
// `name:` in their frontmatter. Symlinked skill folders are left to their source repo.
//
// Usage: node trim-local-skills.js <skills dir> <backup dir>
'use strict';

const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

const TRIMS = {
	// Shorter description, applied only over the exact original text (SHA-256).
	'wp-malware-forensics': {
		fromSha256: '225f743bf45b2427f9ffbea1bff7983bc992c2f4e1b403e9df3474e43fd9c771',
		description: `Forensic analysis of a compromised WordPress site backup — web shells, backdoors, injected code, rogue plugins/themes and database compromise — with a findings report and remediation plan. Use when the user says "malware analysis", "forensic analysis", "compromised site", "hacked WordPress", "web shell", "backdoor", "injected code", "malware scan report", "site is infected", "clean up this site", or wants a WordPress backup folder checked for compromise, even without the word "malware".`,
	},
	// Manual-only: the description stops loading into every call; /name still works.
	'full-plugin-review': { manual: true },
	'wp-plugin-review': { manual: true },
};

const [skillsDir, backupDir] = process.argv.slice(2);
if (!skillsDir || !backupDir) {
	console.error('Usage: node trim-local-skills.js <skills dir> <backup dir>');
	process.exit(2);
}

const say = (label, msg) => console.log(`${label.padEnd(28)} ${msg}`);
const sha256 = (s) => crypto.createHash('sha256').update(s).digest('hex');

if (!fs.existsSync(skillsDir)) {
	say('skills', `none found in ${skillsDir}`);
	process.exit(0);
}

const seen = new Set();
for (const entry of fs.readdirSync(skillsDir, { withFileTypes: true })) {
	const dir = path.join(skillsDir, entry.name);
	const file = path.join(dir, 'SKILL.md');
	if (!fs.existsSync(file)) continue;

	const text = fs.readFileSync(file, 'utf8');
	const fm = text.match(/^---\n([\s\S]*?)\n---\n/);
	if (!fm) continue;
	const lines = fm[1].split('\n');
	const name = (lines.find((l) => l.startsWith('name:')) || '').slice(5).trim();
	const trim = TRIMS[name];
	if (!trim) continue;
	seen.add(name);
	const label = `skill ${name}`;

	if (entry.isSymbolicLink()) {
		say(label, `skipped: symlinked to ${fs.realpathSync(dir)}; change it in its source repo`);
		continue;
	}
	const di = lines.findIndex((l) => l.startsWith('description: '));
	if (di < 0 || (lines[di + 1] !== undefined && /^\s/.test(lines[di + 1]))) {
		say(label, 'skipped: description is not a single line');
		continue;
	}

	let changed = false;
	if (trim.description) {
		const current = lines[di].slice('description: '.length).trim();
		if (current === trim.description) {
			say(label, 'description already trimmed');
		} else if (sha256(current) === trim.fromSha256) {
			lines[di] = 'description: ' + trim.description;
			changed = true;
			say(label, 'description trimmed');
		} else {
			say(label, 'skipped: description differs from the known original');
		}
	}
	if (trim.manual) {
		if (lines.some((l) => /^disable-model-invocation:\s*true\s*$/.test(l))) {
			say(label, 'already manual-only');
		} else if (lines.some((l) => /^disable-model-invocation:/.test(l))) {
			say(label, 'skipped: has its own disable-model-invocation value');
		} else {
			lines.splice(di + 1, 0, 'disable-model-invocation: true');
			changed = true;
			say(label, `set manual-only (/${name} still works)`);
		}
	}

	if (changed) {
		fs.mkdirSync(path.join(backupDir, entry.name), { recursive: true });
		fs.copyFileSync(file, path.join(backupDir, entry.name, 'SKILL.md'));
		fs.writeFileSync(file, text.replace(fm[0], '---\n' + lines.join('\n') + '\n---\n'));
	}
}

for (const name of Object.keys(TRIMS)) {
	if (!seen.has(name)) say(`skill ${name}`, 'not installed, skipped');
}

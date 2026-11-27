#!/usr/bin/env node
// Global UserPromptSubmit hook: adds a short "sharpen this request" instruction
// to each real prompt, so Claude scopes the work before reading or running anything.
//
// Off switch (instant): touch ~/.claude/prompt-sharpener.off
// Never blocks a prompt: any error exits 0 with no output.
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');

// Tune the wording here. Every injected copy stays in the conversation history,
// so keep it short.
const SHARPENER =
	'Prompt sharpener: before acting, silently restate this request as goal, target (files/functions/URL), ' +
	'constraints and done-when (how to verify). Fill gaps from the conversation, project notes (CLAUDE.md, memory docs) ' +
	'or at most 2 quick searches; if a key fact only the user knows is missing, ask one short question first. ' +
	'Then work at the smallest scope that meets done-when: grep before reading, read line ranges, ' +
	"filter long command output, no subagents for small tasks. Don't print the restatement.";

// Prompts longer than this get an extra line about the paste.
const LARGE_PASTE_CHARS = 4000;

const CONFIG_DIR = process.env.CLAUDE_CONFIG_DIR || path.join(os.homedir(), '.claude');
const OFF_FILE = path.join(CONFIG_DIR, 'prompt-sharpener.off');

// Replies that need no sharpening: "yes", "ok, go ahead", "2", "option 3", …
const ACK_WORD = '(?:y|yes|yeah|yep|no|nope|ok|okay|k|sure|go|go on|go ahead|continue|proceed|do it|done|thanks|thank you|ty|lgtm|approve|approved|next|stop|wait|\\d+|option \\d+)';
const ACK = new RegExp('^(?:' + ACK_WORD + '[\\s.,!]*)+$', 'i');

// Caveman mode controls ("stop caveman", "normal mode", …) are handled by the caveman plugin.
const CAVEMAN = /\bcaveman\b|^normal mode\b/i;

function contextFor(prompt) {
	const p = prompt.trim();
	if (!p) return null;
	if (p.startsWith('/') || p.startsWith('!')) return null; // Slash commands and skills bring their own instructions.
	if (ACK.test(p)) return null;
	if (CAVEMAN.test(p)) return null;

	let ctx = SHARPENER;
	if (p.length > LARGE_PASTE_CHARS) {
		const k = Math.max(1, Math.round(p.length / 4 / 1000));
		ctx += ` Large paste (~${k}k tokens): use only the relevant lines; don't quote it back.`;
	}
	return ctx;
}

let input = '';
process.stdin.setEncoding('utf8');
process.stdin.on('data', (chunk) => { input += chunk; });
process.stdin.on('error', () => process.exit(0));
process.stdin.on('end', () => {
	try {
		if (fs.existsSync(OFF_FILE)) return;
		const data = JSON.parse(input);
		const ctx = contextFor(typeof data.prompt === 'string' ? data.prompt : '');
		if (!ctx) return;
		process.stdout.write(JSON.stringify({
			hookSpecificOutput: { hookEventName: 'UserPromptSubmit', additionalContext: ctx },
		}));
	} catch (e) {
		// Stay silent: never block or disturb a prompt.
	}
});

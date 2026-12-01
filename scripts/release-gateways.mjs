import fs from 'node:fs/promises';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {tree, zip} from './zip.mjs';

const root = fileURLToPath(new URL('../', import.meta.url));
const slug = 'nasr-academy-gateways';
const plugin = path.join(root, slug);
const header = await fs.readFile(path.join(plugin, `${slug}.php`), 'utf8');
const version = header.match(/^\s*\* Version:\s*(\d+\.\d+\.\d+)\s*$/m)?.[1];
if (!version) throw new Error('A numeric gateways plugin version is required');

const included = new Set([`${slug}.php`, 'index.php', 'README-fa.md', 'providers']);
const files = await tree(plugin, `${slug}/`, name =>
    included.has(name) || /^providers\/class-[a-z0-9-]+-gateway\.php$/.test(name),
);
const output = path.join(root, 'dist-release');
await fs.mkdir(output, {recursive: true});
const filename = path.join(output, `${slug}-${version}.zip`);
await fs.writeFile(filename, zip(files));
console.log(filename);

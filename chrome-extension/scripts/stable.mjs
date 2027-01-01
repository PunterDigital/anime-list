// Checks that dist/ is fit to give to people: npm run build && npm run stable
// The dev release runs it too; that one has a fourth number in its version.
import { existsSync, readFileSync } from 'node:fs';

const manifest = JSON.parse(readFileSync(new URL('../dist/manifest.json', import.meta.url), 'utf8'));
const { version } = JSON.parse(readFileSync(new URL('../package.json', import.meta.url), 'utf8'));
const dev = manifest.name.endsWith('(Dev)');

if (manifest.version !== version && !(dev && manifest.version.startsWith(`${version}.`))) {
    throw new Error(`manifest.json says ${manifest.version}, package.json says ${version}: make them the same.`);
}
if (JSON.stringify(manifest.host_permissions) !== JSON.stringify(['https://anitrack.app/*'])) {
    throw new Error(`It asks for access to ${manifest.host_permissions.join(', ')}. Build it with npm run build, not build:dev.`);
}

const policy = manifest.content_security_policy?.extension_pages ?? '';
if (!policy.split('; ').includes('connect-src https://anitrack.app') || policy.includes('http:')) {
    throw new Error(`Its content security policy lets it talk to more than anitrack.app: ${policy}`);
}

for (const file of [...Object.values(manifest.icons), manifest.action.default_popup, manifest.background.service_worker]) {
    if (!existsSync(new URL(`../dist/${file}`, import.meta.url))) throw new Error(`dist/${file} is missing`);
}
console.log(`${manifest.name} ${manifest.version} is fine`);

// Turns dist/ into the stable build: npm run build && npm run stable
// Dev builds may talk to a server on your own machine. The stable one only gets anitrack.app,
// which also hides the server setting on the sign-in screen (lib/config.ts).
import { existsSync, readFileSync, writeFileSync } from 'node:fs';

const path = new URL('../dist/manifest.json', import.meta.url);
const manifest = JSON.parse(readFileSync(path, 'utf8'));
const { version } = JSON.parse(readFileSync(new URL('../package.json', import.meta.url), 'utf8'));

if (manifest.version !== version) {
    throw new Error(`manifest.json says ${manifest.version}, package.json says ${version}: make them the same.`);
}

manifest.host_permissions = ['https://anitrack.app/*'];
for (const file of [...Object.values(manifest.icons), manifest.action.default_popup, manifest.background.service_worker]) {
    if (!existsSync(new URL(`../dist/${file}`, import.meta.url))) throw new Error(`dist/${file} is missing`);
}
writeFileSync(path, JSON.stringify(manifest, null, 4) + '\n');
console.log(`Stable build ${manifest.version}`);

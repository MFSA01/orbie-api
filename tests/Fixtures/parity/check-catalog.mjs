/**
 * Runs the real frontend validator (validateManifestAndStarter) over GET /api/v1/catalog/active.
 *
 *   node tests/Fixtures/parity/check-catalog.mjs [path-to-orbie-configurator] [api-url]
 *
 * The frontend checkout is only read; the bundle goes to the OS temp folder.
 */
import { mkdtempSync, rmSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const api = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const frontend = resolve(process.argv[2] ?? join(api, '../orbie-configurator'));
const url = (process.argv[3] ?? 'http://127.0.0.1:8000') + '/api/v1/catalog/active';
const { rolldown } = await import(pathToFileURL(createRequire(join(frontend, 'package.json')).resolve('rolldown')).href);

const out = mkdtempSync(join(tmpdir(), 'orbie-catalog-'));
const file = join(out, 'validator.mjs');
const bundle = await rolldown({ input: join(frontend, 'src/domain/validateControlledData.ts') });
await bundle.write({ file, format: 'esm' });
await bundle.close();
const { validateManifestAndStarter, deriveStarterSimulatedPriceIdr } = await import(pathToFileURL(file).href);
rmSync(out, { recursive: true, force: true });

const response = await fetch(url);
if (!response.ok) throw new Error(`${url} answered ${response.status}`);
const { data } = await response.json();
const errors = validateManifestAndStarter(data.manifest, data.starterDesignV3);
const archived = Object.keys(data.products).filter(id => data.products[id].status === 'archived');

console.log(`${data.manifest.products.length} products, ${archived.length} archived, starter Rp ${deriveStarterSimulatedPriceIdr(data.starterDesignV3, data.manifest.products)}`);
console.log(errors.length === 0 ? 'The frontend accepts this catalog.' : JSON.stringify(errors, null, 2));
process.exitCode = errors.length === 0 ? 0 : 1;

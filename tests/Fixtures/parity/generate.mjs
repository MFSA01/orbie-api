/**
 * Regenerates corpus.json by running the real frontend validator
 * (restoreSavedDesignV3) over deterministic pseudo-random designs.
 *
 *   node tests/Fixtures/parity/generate.mjs [path-to-orbie-configurator]
 *
 * The frontend checkout is only read; the bundle goes to the OS temp folder.
 */
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const api = resolve(here, '../../..');
const frontend = resolve(process.argv[2] ?? join(api, '../orbie-configurator'));
const { rolldown } = await import(pathToFileURL(createRequire(join(frontend, 'package.json')).resolve('rolldown')).href);

const out = mkdtempSync(join(tmpdir(), 'orbie-parity-'));
const load = async name => {
  const bundle = await rolldown({ input: join(frontend, 'src/domain', name + '.ts') });
  const file = join(out, name + '.mjs');
  await bundle.write({ file, format: 'esm' });
  await bundle.close();
  return import(pathToFileURL(file).href);
};
const { restoreSavedDesignV3 } = await load('savedDesignRestore');
const { buildCatalogProjection } = await load('catalogProjection');
const { inputAnchor, outputAnchor } = await load('semanticGraph');
rmSync(out, { recursive: true, force: true });

const manifest = JSON.parse(readFileSync(join(api, 'docs/fixtures/real-assets-v1_manifest.json'), 'utf8'));
const catalog = buildCatalogProjection(manifest);
const starter = manifest.initialSavedDesignV3;
const { products } = catalog;
const byId = catalog.productById;

let seed = 20261224;
const random = () => {
  seed = (seed + 0x6d2b79f5) | 0;
  let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
  t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
  return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
};
const pick = list => list[Math.floor(random() * list.length)];
const color = product => pick(product.allowedColors).colorId;
const IDENTITY = [0, 0, 0, 1];

const cases = [];
const seen = new Set();
function record(instances, attachments) {
  const key = JSON.stringify([instances, attachments]);
  if (seen.has(key)) return false;
  seen.add(key);
  const payload = {
    ...catalog.identities,
    instances: instances.map(([id, productId, colorId]) => ({ id, productId, colorId })),
    attachments: attachments.map(([parentInstance, parentAnchor, childInstance, childAnchor, rotationOffset = IDENTITY]) =>
      ({ parentInstance, parentAnchor, childInstance, childAnchor, rotationOffset })),
  };
  const result = restoreSavedDesignV3(starter, payload, catalog);
  cases.push({ i: instances, a: attachments, codes: result.ok ? [] : [...new Set(result.issues.map(issue => issue.code))].sort() });
  return result.ok;
}

/** Grow a tree; each step usually keeps the design valid, so deep valid trees appear too. */
function grow(size, strictness) {
  const base = pick(products.filter(p => p.role === 'base' || p.allowedRoles?.includes('base')));
  const instances = [['instance-base', base.id, color(base)]];
  const attachments = [];
  for (let n = 1; n < size; n++) {
    for (let attempt = 0; attempt < 12; attempt++) {
      const parent = pick(random() < 0.5 ? instances.slice(-3) : instances);
      const parentProduct = byId[parent[1]];
      const wild = random() > strictness;
      const ports = wild ? parentProduct.anchors : parentProduct.anchors.filter(anchor => outputAnchor(parentProduct, anchor)
        && !attachments.some(edge => edge[0] === parent[0] && edge[1] === anchor.id));
      if (!ports.length) continue;
      const child = pick(products.filter(p => wild || p.role !== 'base'));
      const input = wild ? pick(child.anchors) : inputAnchor(child);
      const edge = [parent[0], pick(ports).id, 'i' + n, input.id];
      if (child.role === 'charm' && random() < 0.3) edge.push([0, 0.6, 0, 0.8]);
      const next = [[...instances, ['i' + n, child.id, color(child)]], [...attachments, edge]];
      const probe = restoreSavedDesignV3(starter, {
        ...catalog.identities,
        instances: next[0].map(([id, productId, colorId]) => ({ id, productId, colorId })),
        attachments: next[1].map(e => ({ parentInstance: e[0], parentAnchor: e[1], childInstance: e[2], childAnchor: e[3], rotationOffset: e[4] ?? IDENTITY })),
      }, catalog);
      if (!probe.ok && !wild) continue;
      instances.push(next[0].at(-1));
      attachments.push(edge);
      break;
    }
  }
  return [instances, attachments];
}

function mutate([instances, attachments]) {
  const i = structuredClone(instances);
  const a = structuredClone(attachments);
  const edge = a.length ? pick(a) : undefined;
  switch (Math.floor(random() * 9)) {
    case 0: pick(i)[1] = pick(products).id; break;
    case 1: pick(i)[2] = pick(catalog.uniqueColorIds); break;
    case 2: if (edge) edge[1] = pick(products.flatMap(p => p.anchors)).id; break;
    case 3: if (edge) edge[3] = pick(['inner', 'outer', 'top-end', 'top-bail', 'ghost']); break;
    case 4: if (edge) edge[0] = pick(i)[0]; break;
    case 5: if (edge) edge[2] = pick(i)[0]; break;
    case 6: if (a.length) a.splice(Math.floor(random() * a.length), 1); break;
    case 7: i.splice(Math.floor(random() * i.length), 1); break;
    default: if (edge) edge[4] = [0, 0.6, 0, 0.8];
  }
  return [i, a];
}

// 1. Every chain slot x ring size x resin letter (the large-bridge table), and every design of one letter.
// All 286 letter and design pairs would give 30,000 cases, so the designs take turns over the other letters.
const letters = products.filter(p => p.series);
let turn = 0;
for (const chain of products.filter(p => p.role === 'chain')) {
  for (const anchor of chain.anchors) {
    for (const ring of ['connector-01-jump-ring-6mm', 'connector-01-jump-ring-10mm']) {
      const resins = [
        ...letters.map(p => [p.id, p.allowedColors[turn++ % p.allowedColors.length].colorId]),
        ...letters[0].allowedColors.map(c => [letters[0].id, c.colorId]),
      ];
      for (const [charm, visual] of resins) {
        record(
          [['instance-base', 'base-04-lobster-clasp', 'gold'], ['c', chain.id, chain.defaultColorId], ['r', ring, 'gold'], ['x', charm, visual]],
          [['instance-base', 'lower-eye', 'c', 'top-end'], ['c', anchor.id, 'r', 'inner'], ['r', 'outer', 'x', 'top-bail']],
        );
      }
    }
  }
}

// 2. Every base-capable, connector and chain port x every child product, attached directly.
for (const parent of products.filter(p => p.role !== 'charm')) {
  for (const anchor of parent.anchors) {
    if (/^link-(0[2-9]|1)/.test(anchor.id)) continue;
    for (const child of products) {
      for (const input of child.anchors.slice(0, 2)) {
        const edge = [parent.role === 'base' ? 'instance-base' : 'p', anchor.id, 'x', input.id];
        const leaf = ['x', child.id, child.defaultColorId];
        if (parent.role === 'base') record([['instance-base', parent.id, parent.defaultColorId], leaf], [edge]);
        else record(
          [['instance-base', 'base-04-lobster-clasp', 'gold'], ['p', parent.id, parent.defaultColorId], leaf],
          [['instance-base', 'lower-eye', 'p', inputAnchor(parent).id], edge],
        );
      }
    }
  }
}

// 3. Random trees and mutations of them.
for (let n = 0; n < 350; n++) {
  const design = grow(2 + Math.floor(random() * (n % 10 === 0 ? 33 : 12)), n % 3 === 0 ? 0.9 : 1);
  record(...design);
  record(...mutate(design));
  record(...mutate(mutate(design)));
}

const valid = cases.filter(c => c.codes.length === 0).length;
writeFileSync(join(here, 'corpus.json'), '[\n' + cases.map(c => JSON.stringify(c)).join(',\n') + '\n]\n');
const tally = {};
for (const c of cases) for (const code of c.codes) tally[code] = (tally[code] ?? 0) + 1;
console.log({ total: cases.length, valid, invalid: cases.length - valid, tally });

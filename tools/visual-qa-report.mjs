import { readFile, mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import { candidateGeometryFailures } from './visual-qa-geometry.mjs';
const require = createRequire(import.meta.url);
const {PNG} = require('pngjs');
const {default: pixelmatch} = await import(pathToFileURL(require.resolve('pixelmatch')));
const e = value => String(value ?? '').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const key = p => `${p.profile}/${p.name}`;
const safeFile = file => typeof file === 'string' && /^[a-z0-9-]+\/[a-z0-9-]+\.png$/.test(file);
const severe = m => new Set((m?.accessibility || []).filter(v=>v.impact==='critical'||v.impact==='serious').flatMap(v=>v.nodes.map(n=>`${v.id}: ${n}`)));
export function assess(reference, candidate) {
  const failures = [], reviews = [];
  if (!candidate || candidate.status !== 'captured') failures.push('Candidate state not captured');
  if (!reference || reference.status !== 'captured') failures.push('Reference state not captured; no comparison possible');
  const a = reference?.metrics, b = candidate?.metrics;
  if (reference?.status === 'captured' && (!a || !Number.isFinite(a.overflow) || !Number.isFinite(a.brokenImages) || typeof a.accessibilityChecked !== 'boolean')) failures.push('Reference metrics missing or invalid');
  if (candidate?.status === 'captured' && (!b || !Number.isFinite(b.overflow) || !Number.isFinite(b.brokenImages) || typeof b.accessibilityChecked !== 'boolean')) failures.push('Candidate metrics missing or invalid');
  if (a && b) {
    failures.push(...candidateGeometryFailures(candidate));
    if (b.overflow > 12 && b.overflow > a.overflow + 4) failures.push(`New/worse page overflow: ${a.overflow}px → ${b.overflow}px`);
    else if (b.overflow > 12) reviews.push(`Existing page overflow: ${b.overflow}px`);
    if (b.brokenImages > a.brokenImages) failures.push(`New broken visible images: ${a.brokenImages} → ${b.brokenImages}`);
    else if (b.brokenImages) reviews.push(`Existing broken visible images: ${b.brokenImages}`);
    if (a.accessibilityChecked !== b.accessibilityChecked) failures.push('Inconsistent accessibility evidence');
    const old = severe(a), current = severe(b);
    for (const finding of current) if (!old.has(finding)) failures.push(`New serious accessibility finding: ${finding}`);
    // These repaired surfaces must remain free of serious/critical findings in
    // every audited state, even if the immutable release had the same defect.
    const repairedSurface = /^(installer-|admin-language-|admin-orders$|admin-product-edit$|admin-dashboard$|admin-dark-dashboard$)/.test(candidate.name || '');
    if (b.accessibilityChecked && repairedSurface && current.size) {
      for (const finding of current) if (old.has(finding)) failures.push(`Retained serious accessibility finding on repaired surface: ${finding}`);
    }
    if (current.size) reviews.push(`${current.size} serious/critical accessibility nodes (including existing issues)`);
  }
  return {failures,reviews};
}
export function comparePng(reference,candidate) {
  const a = PNG.sync.read(reference), b = PNG.sync.read(candidate);
  if (a.width !== b.width || a.height !== b.height) throw new Error('Screenshot dimensions differ');
  const diff = new PNG({width:a.width,height:a.height});
  const changed = pixelmatch(a.data,b.data,diff.data,a.width,a.height,{threshold:0.1,includeAA:false});
  return {changed,total:a.width*a.height,percentage:changed*100/(a.width*a.height),diff:PNG.sync.write(diff)};
}
export function checkInstallerCoverage(manifest) {
  if (!manifest.profiles.includes('chromium-320')) return [];
  const failures = [];
  if (manifest.phase !== 'shop') failures.push('Installer evidence was not followed by installed-store evidence');
  const required = ['license','requirements','requirements-bottom','configuration','account-fields','invalid-port','complete'];
  const keys = new Set(manifest.pages.map(key));
  for (const profile of manifest.profiles) {
    for (const state of [...required,...(['chromium-360','chromium-1366'].includes(profile)?['db-connection-error']:[]),...(['chromium-320','webkit-390'].includes(profile)?['requirements-uk','requirements-ru']:[])]) {
      if (!keys.has(`${profile}/installer-${state}`)) failures.push(`Missing installer state: ${profile}/installer-${state}`);
    }
  }
  return failures;
}
export async function makeReport(root) {
  const a = JSON.parse(await readFile(path.join(root,'reference/manifest.json'),'utf8'));
  const b = JSON.parse(await readFile(path.join(root,'candidate/manifest.json'),'utf8'));
  const old = new Map(a.pages.map(p=>[key(p),p])), next = new Map(b.pages.map(p=>[key(p),p]));
  const global = [];
  if (a.version !== 1 || b.version !== 1) global.push('Unsupported manifest version');
  if (!a.profiles.length || JSON.stringify(a.profiles)!==JSON.stringify(b.profiles)) global.push('Profile matrix differs or empty');
  if (!old.size || !next.size || old.size!==a.pages.length || next.size!==b.pages.length) global.push('Empty or duplicate screenshot manifest');
  for (const m of [a,b]) {
    for (const err of m.errors || []) global.push(`${m.source}: ${err.profile}: ${err.error}`);
    for (const failure of checkInstallerCoverage(m)) global.push(`${m.source}: ${failure}`);
    for (const profile of m.profiles) if (!m.pages.some(p=>p.profile===profile)) global.push(`${m.source}: missing ${profile}`);
  }
  const rows=[];
  await mkdir(path.join(root,'diff'),{recursive:true});
  for (const k of [...new Set([...old.keys(),...next.keys()])].sort()) {
    const ref=old.get(k), cand=next.get(k), {failures,reviews}=assess(ref,cand);
    let diff=null, percentage=null;
    if (ref?.status==='captured' && cand?.status==='captured') {
      try {
        if (!safeFile(ref.file)||!safeFile(cand.file)||!safeFile(`${k}.png`)) throw new Error('Unsafe screenshot path');
        const result=comparePng(await readFile(path.join(root,'reference',ref.file)),await readFile(path.join(root,'candidate',cand.file)));
        percentage=result.percentage;diff=`diff/${k}.png`;await mkdir(path.dirname(path.join(root,diff)),{recursive:true});await writeFile(path.join(root,diff),result.diff);
        if (result.changed) reviews.push(`${percentage.toFixed(2)}% changed pixels — inspect, not a bug by itself`);
      } catch(error) {failures.push(error.message);}
    }
    rows.push({key:k,reference:ref,candidate:cand,diff,percentage,failures,reviews,status:failures.length?'FAIL':reviews.length?'REVIEW':'PASS'});
  }
  const failed=global.length+rows.filter(r=>r.status==='FAIL').length, review=rows.filter(r=>r.status==='REVIEW').length;
  const image=(folder,entry)=>safeFile(entry?.file)?`<a href="${e(folder+'/'+entry.file)}"><img loading="lazy" src="${e(folder+'/'+entry.file)}" alt="${e(folder)} screenshot"></a>`:'Not captured';
  const html=`<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CodeCart Visual QA</title><style>body{font:15px system-ui;margin:1.2rem;background:#f4f6fa;color:#192331}section{border:1px solid #ccd5e2;border-radius:8px;padding:1rem;background:white;margin:1rem 0}.images{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:10px}img{width:100%;height:auto;border:1px solid #d5dbe5}.FAIL{color:#b00020}.REVIEW{color:#805600}.PASS{color:#086c3b}code{overflow-wrap:anywhere}summary{cursor:pointer}</style><h1>CodeCart Visual &amp; UX QA</h1><p>Reference: <code>${e(a.source)}</code> · Candidate: <code>${e(b.source)}</code></p><p><strong>${failed} failed gates · ${review} review states · ${rows.length} states</strong></p><p>Review screenshot differences and existing accessibility/layout findings before release. Pixel changes alone do not fail the automated gate.</p>${global.map(x=>`<p class="FAIL">${e(x)}</p>`).join('')}${rows.map(r=>`<section><details ${r.status!=='PASS'?'open':''}><summary><strong class="${r.status}">${r.status}</strong> ${e(r.key)}</summary>${r.failures.map(x=>`<p class="FAIL">${e(x)}</p>`).join('')}${r.reviews.map(x=>`<p>${e(x)}</p>`).join('')}<div class="images"><div>Reference${image('reference',r.reference)}</div><div>Candidate${image('candidate',r.candidate)}</div><div>Pixel diff${r.diff?`<a href="${e(r.diff)}"><img loading="lazy" src="${e(r.diff)}" alt="Pixel differences"></a>`:'Not available'}</div></div></details></section>`).join('')}</html>`;
  await writeFile(path.join(root,'index.html'),html);
  await writeFile(path.join(root,'summary.json'),JSON.stringify({failed,review,states:rows.length,global,rows},null,2));
  for (const failure of global) console.error(failure);
  for (const row of rows.filter(r=>r.status==='FAIL')) console.error(`${row.key}: ${row.failures.join('; ')}`);
  console.log(`Visual QA: ${failed} failed gates, ${review} review states, ${rows.length} total`);
  return failed;
}
if (process.argv[1] && path.resolve(process.argv[1])===path.resolve(new URL(import.meta.url).pathname)) process.exitCode = (await makeReport(path.resolve(process.argv[2]||'visual-report'))) ? 1 : 0;

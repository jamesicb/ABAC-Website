#!/usr/bin/env node
// Runs the test jobs through the live preview and builds test-jobs/report.html,
// so the two ways of making a preview can be compared side by side on real houses.
//
//   VIS_TEST_TOKEN=... node test-jobs/run.mjs [options] [job folders...]
//
// Options:
//   --endpoint URL   where the api/ folder is served (default https://absoluteacrylics.com/api)
//   --modes LIST     crop, describe or both (default crop,describe)
//   --budget EUR     stop before this run would spend more (default 5)
//   --report-only    rebuild report.html from earlier results without calling the AI
//
// Needs Node 20 or newer and nothing else. The test token comes from the
// settings file on the server ('test_token'); it skips the daily limit and the
// robot check, but not the monthly cap. Results go in each job's out/ folder,
// which (like the photos) is never committed. See test-jobs/README.md.

import { readFile, writeFile, readdir, mkdir, stat } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const args = process.argv.slice(2);
const opt = (name, def) => {
  const i = args.indexOf(`--${name}`);
  if (i === -1) return def;
  const v = args[i + 1];
  args.splice(i, 2);
  return v;
};
const flag = (name) => {
  const i = args.indexOf(`--${name}`);
  if (i === -1) return false;
  args.splice(i, 1);
  return true;
};

const endpoint = opt('endpoint', 'https://absoluteacrylics.com/api').replace(/\/+$/, '');
const modes = opt('modes', 'crop,describe').split(',').map((m) => m.trim()).filter((m) => ['crop', 'describe'].includes(m));
const budget = Number(opt('budget', '5'));
const reportOnly = flag('report-only');
const token = process.env.VIS_TEST_TOKEN || '';
// Worst case for one preview, used to stop before going over budget
// (a 1K image is about 7 cents; this leaves room for the reference photos)
const PREVIEW_CEILING_EUR = 0.12;
const CHECK_CEILING_EUR = 0.01;

const PHOTO_TYPES = { '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.png': 'image/png', '.webp': 'image/webp' };

async function findPhoto(dir, base) {
  for (const ext of Object.keys(PHOTO_TYPES)) {
    const p = path.join(dir, base + ext);
    if (existsSync(p)) return p;
  }
  return null;
}

async function jobsToRun() {
  const named = args.filter((a) => !a.startsWith('--'));
  const dirs = named.length
    ? named.map((d) => path.resolve(d))
    : (await readdir(HERE, { withFileTypes: true })).filter((d) => d.isDirectory()).map((d) => path.join(HERE, d.name));
  const jobs = [];
  for (const dir of dirs.sort()) {
    const spec = path.join(dir, 'job.json');
    if (!existsSync(spec)) continue;
    const job = JSON.parse(await readFile(spec, 'utf8'));
    job.dir = dir;
    job.id = path.basename(dir);
    job.before = await findPhoto(dir, 'before');
    job.after = await findPhoto(dir, 'after');
    if (!job.before) { console.warn(`${job.id}: no before.jpg, png or webp; skipped`); continue; }
    jobs.push(job);
  }
  return jobs;
}

async function post(file, fields) {
  const fd = new FormData();
  for (const [k, v] of Object.entries(fields)) fd.append(k, v);
  const t0 = Date.now();
  const res = await fetch(`${endpoint}/${file}`, { method: 'POST', headers: { 'X-Test-Token': token }, body: fd });
  const json = await res.json().catch(() => ({ ok: false, error: `HTTP ${res.status}`, message: 'Not JSON' }));
  json.seconds = (Date.now() - t0) / 1000;
  return json;
}

async function run(jobs) {
  if (!token) { console.error('Set VIS_TEST_TOKEN to the test_token from the server settings file.'); process.exit(1); }
  let spent = 0;
  const log = [];
  for (const job of jobs) {
    const out = path.join(job.dir, 'out');
    await mkdir(out, { recursive: true });
    const bytes = await readFile(job.before);
    const size = (await stat(job.before)).size;
    if (size > 20 * 1024 * 1024) { console.warn(`${job.id}: before photo is over 20 MB; skipped`); continue; }
    const photo = () => new Blob([bytes], { type: PHOTO_TYPES[path.extname(job.before).toLowerCase()] });
    const results = { id: job.id, runAt: new Date().toISOString(), endpoint, previews: {} };

    let box = job.box;
    if (!box) {
      if (spent + CHECK_CEILING_EUR > budget) { console.warn('Budget reached; stopping.'); break; }
      const c = await post('check.php', { photo: photo() });
      results.check = c;
      if (!c.ok) { console.warn(`${job.id}: check said ${c.error}: ${c.message}`); }
      box = c.ok ? c.box : [0.1, 0.1, 0.9, 0.95];
      spent += CHECK_CEILING_EUR / 5; // a check costs about a fifth of a cent
    }
    results.box = box;

    for (const mode of modes) {
      if (spent + PREVIEW_CEILING_EUR > budget) { console.warn(`Budget of €${budget} reached; stopping.`); break; }
      process.stdout.write(`${job.id} (${mode})… `);
      const r = await post('visualise.php', { photo: photo(), box: JSON.stringify(box), choice: JSON.stringify(job.choice), mode });
      if (r.ok) {
        const file = `preview-${mode}.jpg`;
        await writeFile(path.join(out, file), Buffer.from(r.image.split(',')[1], 'base64'));
        spent += r.costEur ?? PREVIEW_CEILING_EUR;
        results.previews[mode] = { file, costEur: r.costEur, seconds: r.seconds, summary: r.summary, instruction: r.instruction };
        console.log(`done in ${r.seconds.toFixed(0)}s, €${(r.costEur ?? 0).toFixed(3)}`);
      } else {
        results.previews[mode] = { error: r.error, message: r.message, seconds: r.seconds };
        console.log(`failed: ${r.error} ${r.message || ''}`);
        if (r.error === 'unavailable') { console.warn('The monthly cap is reached or the feature is off; stopping.'); break; }
      }
    }
    await writeFile(path.join(out, 'results.json'), JSON.stringify(results, null, 2));
    log.push(results);
  }
  console.log(`Spent about €${spent.toFixed(2)} of €${budget}.`);
}

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const rel = (p) => path.relative(HERE, p).split(path.sep).map(encodeURIComponent).join('/');

const CRITERIA = [
  ['finish', 'The finish and colour look like the one chosen'],
  ['keeps', 'Windows, doors, roof and garden are unchanged'],
  ['neighbours', 'Neighbouring houses and the background are unchanged'],
  ['real', 'It looks like a real photo of this house'],
];

async function report(jobs) {
  const rows = [];
  for (const job of jobs) {
    const resFile = path.join(job.dir, 'out', 'results.json');
    const res = existsSync(resFile) ? JSON.parse(await readFile(resFile, 'utf8')) : { previews: {} };
    const cells = [`<figure><img src="${rel(job.before)}" alt="Before"><figcaption>Before</figcaption></figure>`];
    for (const mode of ['crop', 'describe']) {
      const p = res.previews[mode];
      if (!p) continue;
      if (p.error) { cells.push(`<figure class="err"><p>${esc(mode)}: ${esc(p.error)}<br>${esc(p.message)}</p></figure>`); continue; }
      const score = CRITERIA.map(([k, label]) => `<fieldset><legend>${esc(label)}</legend>${[1, 2, 3].map((n) => `<label><input type="radio" name="${esc(job.id)}|${mode}|${k}" value="${n}"> ${['Poor', 'OK', 'Good'][n - 1]}</label>`).join('')}</fieldset>`).join('');
      cells.push(`<figure><img src="${rel(path.join(job.dir, 'out', p.file))}" alt="Preview, ${esc(mode)} mode"><figcaption><b>${mode === 'crop' ? 'Crop and blend' : 'Describe the area'}</b>, ${p.seconds?.toFixed(0)} seconds, €${(p.costEur ?? 0).toFixed(3)}</figcaption><div class="score">${score}</div><details><summary>Instruction sent</summary><pre>${esc(p.instruction)}</pre></details></figure>`);
    }
    if (job.after) cells.push(`<figure><img src="${rel(job.after)}" alt="The real finished job"><figcaption>The real finished job</figcaption></figure>`);
    rows.push(`<section><h2>${esc(job.name || job.id)}</h2><p>${esc(Object.values(res.previews).find((p) => p.summary)?.summary || JSON.stringify(job.choice))}${job.notes ? ` <i>${esc(job.notes)}</i>` : ''}</p><div class="row">${cells.join('')}</div></section>`);
  }
  const html = `<!doctype html><html lang="en-IE"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Preview test jobs</title>
<style>
body{margin:0;padding:24px;font:16px/1.45 system-ui,sans-serif;color:#15233a;background:#f6f2eb}
h1{margin:0 0 6px;font-size:26px}h2{margin:0 0 4px;font-size:20px}
section{margin:24px 0;padding:20px;background:#fff;border:1px solid #b3c3da;border-radius:16px}
.row{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;margin-top:12px}
figure{margin:0}img{width:100%;border-radius:8px;display:block}figcaption{margin:6px 0;font-size:14px;color:#5a6779}
.err p{padding:12px;background:#fdecea;color:#8c1d18;border-radius:8px}
fieldset{border:0;margin:6px 0 0;padding:0}legend{font-size:13px;font-weight:600;padding:0}
fieldset label{margin-right:10px;font-size:14px}pre{white-space:pre-wrap;font-size:12px;background:#edf3fa;padding:10px;border-radius:8px}
#totals{position:sticky;top:0;padding:12px 16px;background:#0f2742;color:#fff;border-radius:12px}
button{font:inherit;padding:6px 12px;border-radius:8px;border:0;background:#f6c437;color:#0f2742;font-weight:600;cursor:pointer}
</style>
<h1>Preview test jobs</h1>
<p>Score each preview on the four points (your scores are kept in this browser). The totals compare the two ways of making a preview. Built ${esc(new Date().toISOString().slice(0, 16).replace('T', ' '))}.</p>
<p id="totals">No scores yet.</p>
<p><button type="button" id="export">Download scores</button></p>
${rows.join('\n')}
<script>
const KEY='vis-test-scores';let s={};try{s=JSON.parse(localStorage.getItem(KEY)||'{}')}catch{}
document.querySelectorAll('input[type=radio]').forEach(i=>{if(s[i.name]===i.value)i.checked=true});
function totals(){const t={crop:[0,0],describe:[0,0]};for(const[k,v]of Object.entries(s)){const m=k.split('|')[1];if(t[m]){t[m][0]+=+v;t[m][1]+=3}}
document.getElementById('totals').textContent=Object.entries(t).map(([m,[a,b]])=>(m==='crop'?'Crop and blend':'Describe the area')+': '+(b?Math.round(100*a/b)+'% ('+a+' of '+b+')':'not scored')).join('   |   ')}
document.addEventListener('change',e=>{if(e.target.type==='radio'){s[e.target.name]=e.target.value;try{localStorage.setItem(KEY,JSON.stringify(s))}catch{}totals()}});
document.getElementById('export').onclick=()=>{const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([JSON.stringify(s,null,2)],{type:'application/json'}));a.download='preview-scores.json';a.click()};
totals();
</script>
</html>`;
  await writeFile(path.join(HERE, 'report.html'), html);
  console.log(`Report: ${path.join(HERE, 'report.html')}`);
}

const jobs = await jobsToRun();
if (!jobs.length) { console.error('No jobs found: each needs a folder with job.json and before.jpg.'); process.exit(1); }
if (!reportOnly) await run(jobs);
await report(jobs);

#!/usr/bin/env node
/* Prepara le LUT ufficiali per l'app: .cube 3D -> luts/<nome>.bin
   Uso: node tools/make-luts.js <cartella-uscita> nome=percorso.cube [nome=percorso.cube ...]
   Formato .bin: 1 byte = lato N della LUT, poi RGB a 8 bit (rosso piu' veloce) con differenza sul rosso, compresso deflate-raw. */
const fs = require('fs'), zlib = require('zlib'), path = require('path');
const out = process.argv[2], jobs = process.argv.slice(3);
if (!out || !jobs.length) { console.error('uso: make-luts.js <uscita> nome=file.cube ...'); process.exit(1); }
function load(f) {
  let N = 0; const v = [];
  for (const raw of fs.readFileSync(f, 'utf8').split(/\r?\n/)) {
    const l = raw.trim(); if (!l || l[0] === '#') continue;
    const p = l.split(/\s+/), k = p[0].toUpperCase();
    if (k === 'LUT_3D_SIZE') { N = +p[1]; continue; }
    if (k === 'LUT_1D_SIZE') throw new Error('LUT 1D: ' + f);
    if (k === 'DOMAIN_MIN' && p.slice(1).some(x => +x !== 0)) throw new Error('dominio: ' + f);
    if (k === 'DOMAIN_MAX' && p.slice(1).some(x => +x !== 1)) throw new Error('dominio: ' + f);
    if (/^[A-Z_]+$/.test(k)) continue;
    if (p.length >= 3) v.push(+p[0], +p[1], +p[2]);
  }
  if (N < 2 || v.length !== N * N * N * 3) throw new Error('dati incompleti: ' + f);
  return { N, v };
}
fs.mkdirSync(out, { recursive: true });
for (const j of jobs) {
  const [name, file] = [j.slice(0, j.indexOf('=')), j.slice(j.indexOf('=') + 1)], L = load(file), u = new Uint8Array(L.v.length);
  for (let i = 0; i < u.length; i++) u[i] = Math.round(Math.max(0, Math.min(1, L.v[i])) * 255);
  const d = new Uint8Array(u.length); for (let i = 0; i < u.length; i++) d[i] = (Math.floor(i / 3) % L.N === 0) ? u[i] : (u[i] - u[i - 3]) & 255;
  const z = zlib.deflateRawSync(Buffer.from(d), { level: 9 }), buf = Buffer.concat([Buffer.from([L.N]), z]);
  fs.writeFileSync(path.join(out, name + '.bin'), buf);
  console.log(name.padEnd(12), 'N=' + L.N, buf.length + ' byte');
}

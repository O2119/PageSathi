const assert = require('node:assert/strict');
const debug = require('./pagesathi/assets/lib/motion/motion.js');
const production = require('./pagesathi/assets/lib/motion/motion.min.js');
const signature = m => Object.keys(m).sort().map(k => [k,typeof m[k]]);
assert.deepEqual(signature(debug),signature(production));
for(const m of [debug,production]){
 for(const k of ['animate','scroll','inView','motionValue','interpolate']) assert.equal(typeof m[k],'function');
 const v = m.motionValue(0);
 const changes = [];
 const off = v.on('change', x => changes.push(x));
 v.set(1);
 off();
 v.set(2);
 assert.deepEqual(changes,[1]);
 assert.equal(m.interpolate([0,1],[0,100])(.25),25);
}
console.log('Matched export names and types:', signature(production).length, 'Both value and interpolation tests passed.');

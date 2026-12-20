const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const assert=require('node:assert/strict'),acorn=require('acorn');
const dir=path.join(__dirname,'..');
const paths=fs.readFileSync(path.join(dir,'react-roots.txt'),'utf8').trim().split(/\r?\n/);
// The directory edition omits the setup promotion app. Discover every remaining adapter.
const discovered = Object.keys(require('../methods.json')).filter(name=>
 name.endsWith('.js') && !name.endsWith('.min.js') &&
 /exports\.createRoot\s*=\s*function\s*\(container,\s*options\)/.test(fs.readFileSync(path.join(dir,name),'utf8'))
);
assert.deepEqual([...paths].sort(),discovered.sort());
assert.equal(paths.length,25);
let count=0;
for(const name of paths)for(const file of [name,name.replace(/\.js$/,'.min.js')]){
 const source=fs.readFileSync(path.join(dir,file),'utf8');
 assert(!source.includes('__SECRET_INTERNALS_DO_NOT_USE_OR_YOU_WILL_BE_FIRED'));
 assert(!source.includes('usingClientEntryPoint'));
 const match=/exports\.createRoot\s*=\s*function\s*\(container,\s*options\)/g;
 const hits=Array.from(source.matchAll(match));
 assert.equal(hits.length,1,file);
 const start=hits[0].index;
 const end=acorn.parseExpressionAt(source,start,{ecmaVersion:'latest'}).end;
 const env={exports:{}};
 vm.runInNewContext(source.slice(start,end),env);
 const target={},options={},root={};
 assert.throws(()=>env.exports.createRoot(target,options),/createRoot provider/);
 const calls=[];
 const renderer=label=>({createRoot(t,o){assert.equal(t,target);assert.equal(o,options);calls.push(label);return root}});
 env.ReactDOM=renderer('dom');
 assert.equal(env.exports.createRoot(target,options),root);
 env.ReactDOMClient=renderer('client');
 assert.equal(env.exports.createRoot(target,options),root);
 env.wp={element:renderer('wp')};
 assert.equal(env.exports.createRoot(target,options),root);
 assert.deepEqual(calls,['dom','client','wp']);
 env.wp.element.createRoot=()=>{throw Error('renderer failed')};
 assert.throws(()=>env.exports.createRoot(target,options),/renderer failed/);
 assert.equal(calls.length,3);
 count++;
}
console.log('PASS',count,'root adapters: provider order, argument forwarding, missing API and error propagation');

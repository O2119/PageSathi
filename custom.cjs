// Use terser 5.44.1 from an isolated tools installation.
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {createRequire} = require('node:module');
const tools = createRequire(path.resolve(process.argv[2], 'package.json'));
assert.equal(tools('terser/package.json').version, '5.44.1');
const {minify} = tools('terser');
(async()=>{
 for (const name of ['element-choices','common-inspector']) {
  const prefix = path.join(__dirname,'pagesathi/assets/js/pagesathi-'+name);
  let {code} = await minify(fs.readFileSync(prefix+'.js','utf8'));
  if (name==='common-inspector') {
   const selection='window.wp?.element?.createRoot?window.wp.element:window.ReactDOM';
   assert.equal(code.split(selection).length,2);
   code=code.replace(selection,'('+selection+')');
  }
  fs.writeFileSync(prefix+'.min.js',code+'\n');
  const expected=fs.readFileSync(prefix+'.min.js','utf8');
  assert.ok(expected===code+'\n',name+' differs');
  console.log('Matched '+name);
 }
})().catch(error=>{console.error(error);process.exitCode=1;});

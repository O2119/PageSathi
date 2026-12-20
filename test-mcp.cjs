// Exercise the actual editor adapter entry point without installing a remote service.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
async function test(file) {
 const actions=[],listeners=[];
 const model={registerTool(){actions.push('tool')}};
 const page={querySelector(){return null},get modelContext(){actions.push('document');return model},
   addEventListener(name,fn){if(name==='DOMContentLoaded')listeners.push(fn)}};
 const env={document:page,navigator:{get modelContext(){actions.push('navigator');return model}},
   pagesathiV2:{schema:{}},wp:{apiFetch() {actions.push('api')}},
   console:{...console,error(...args){throw Error(String(args[0])+String(args[1]))}},URL,URLSearchParams,TextEncoder,TextDecoder,AbortController,Blob,FormData,Headers,Response,Request,
   setTimeout,clearTimeout,fetch(){actions.push('fetch')}};
 env.window=env;
 vm.runInNewContext(fs.readFileSync(__dirname+'/pagesathi/assets/js/packages/editor-mcp/'+file,'utf8'),env,{filename:file,timeout:8000});
 for(const fn of listeners)await fn();
 await new Promise(resolve=>setImmediate(resolve));
 const mcp=env.pagesathiV2.editorMcp;
 assert.equal(typeof mcp.startMCPServer,'function');
 assert.deepEqual(actions,[]);
 const classes=mcp.getMCPByDomain('classes');
 const canvas=mcp.getMCPByDomain('canvas');
 const ready=[];
 const both=[classes,canvas].map((domain,i)=>domain.waitForReady().then(()=>ready.push(i)));
 await new Promise(resolve=>setImmediate(resolve));
 assert.deepEqual(ready,[],'MCP consumers started before an explicit activation');
 assert.deepEqual(actions,[]);
 await mcp.startMCPServer();
 assert(actions.includes('document')||actions.includes('navigator'));
 await Promise.all(both);
 assert.deepEqual(ready,[0,1]);
 const before=actions.slice();
 await mcp.startMCPServer();
 assert.deepEqual(actions,before,'Repeated adapter activation');
 assert(!actions.includes('api')&&!actions.includes('fetch'));
 console.log('PASS',file,'startup stays dormant, explicit readiness releases both consumers once');
}
(async()=>{for(const file of ['editor-mcp.js','editor-mcp.min.js'])await test(file)})().catch(e=>{console.error(e.message,e.stack?.split('\n').filter(s=>s.trim().startsWith('at ')).slice(0,3));process.exitCode=1});

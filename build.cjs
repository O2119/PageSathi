// Directory edition: regenerate paired assets from their readable distributions.
// No compression passes or name mangling. Verify parsed trees before writing.
const fs = require('node:fs');
const path = require('node:path');
const acorn = require('acorn');
const postcss = require('postcss');
const assert = require('node:assert/strict');
const list = require('./build-inputs.json');
const write = process.argv.includes('--write');
function same(x,y,where) {
 if(x===y)return;
 if(!x || !y || typeof x !== 'object' || typeof y !== 'object')throw Error(where+' differs: '+String(x).slice(0,32)+' / '+String(y).slice(0,32));
 const keys = obj=>Object.keys(obj).filter(k=>k!=='start'&&k!=='end'&&!(k==='raw' && obj.type==='Literal'));
 const a=keys(x), b=keys(y);
 if(a.length!==b.length)throw Error(where+' fields '+a+' / '+b);
 for(const key of a) {
   if(!Object.hasOwn(y,key))throw Error(where+'.'+key+' missing');
   same(x[key],y[key],where+'.'+key);
 }
}
function javascript(source) {
 // Leave spelling, expression grouping, directives, regexes and template strings intact.
 // Retain line boundaries for automatic semicolon insertion and source pragmas.
 const parse = text=>acorn.parse(text,{ecmaVersion:'latest'});
 const pieces=[];
 let end=0;
 const token=(start,stop)=>{
   const gap=source.slice(end,start);
   if(/[\n\r\u2028\u2029]/.test(gap))pieces.push('\n');
   else if(gap && /[\w$\\#\u0080-\uFFFF+\-/*.?!<>=&|%^]/.test(source[end-1]||'')
     && /[\w$\\#\u0080-\uFFFF+\-/*.?!<>=&|%^]/.test(source[start]||''))pieces.push(' ');
   pieces.push(source.slice(start,stop));
   end=stop;
 };
 const stream=acorn.tokenizer(source,{ecmaVersion:'latest',onComment(block,text,start,stop){
   if(block || /license|preserve|copyright|SPDX|^\s*!/i.test(text))token(start,stop);
 }});
 for(const item of stream)token(item.start,item.end);
 const output=pieces.join('')+'\n';
 same(parse(source),parse(output),'program');
 return output;
}

function css(source) {
 const root=postcss.parse(source);
 const structure = tree=> {
   const parts=[];
   tree.walk(n=>parts.push([n.type,n.parent.type,n.nodes?.length,n.name,n.params,n.prop,n.value,n.important,n.selector,n.text]));
   return parts;
 };
 const expected=structure(root);
 root.walk(n=>{
   if(n.type==='comment')return;
   n.raws.before='';
   if(n.nodes)n.raws.after='';
   if(n.type==='decl' && !n.prop.startsWith('--') && /^\s*:\s*$/.test(n.raws.between))n.raws.between=':';
   if(n.nodes && /^\s*$/.test(n.raws.between))n.raws.between='';
 });
 const output=root.toString();
 assert.deepEqual(structure(postcss.parse(output)),expected);
 return output;
}
(async()=>{
 let failed=0;
 for(const name of list){
   assert(/^pagesathi\/assets\/(js|css)\/[\w/-]+(?:\.[\w-]+)*\.min\.(js|css)$/.test(name),name);
   const dest=path.join(__dirname,name);
   const src=fs.readFileSync(dest.replace(/\.min\.(js|css)$/,'.$1'),'utf8');
   try {
     const out=name.endsWith('.js')?await javascript(src):css(src);
     if(write)fs.writeFileSync(dest,out);
     if(fs.readFileSync(dest,'utf8')!==out)throw Error('packaged asset differs');
     console.log('verified',name,Buffer.byteLength(out));
   } catch(error) {
     console.error('failed',name,error.message.slice(-230)); failed++;
   }
 }
 console.log('total',list.length,'failed',failed);
 process.exitCode=failed?1:0;
})();

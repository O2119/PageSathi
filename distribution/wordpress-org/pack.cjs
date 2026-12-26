const fs=require('fs'),z=require('zlib'),terser=require('terser'),path=require('path');
(async()=>{
let files=JSON.parse(fs.readFileSync('work/js.json'));
for(let i=+process.argv[2];i<files.length;i+=3){
 let n=files[i],dest='work/min/'+n,src=fs.readFileSync('work/base/'+n,'utf8');
 if(fs.existsSync(dest))continue;
 let code=src;
 try{
 const out=await terser.minify(src,{compress:false,mangle:true,keep_classnames:true,keep_fnames:true,format:{comments:/@license|@preserve|copyright|SPDX|^!/i}});
 if(out.code&&z.deflateRawSync(out.code).length<z.deflateRawSync(src).length)code=out.code;
 }catch(e){console.log(n,e.message)}
 fs.mkdirSync(path.dirname(dest),{recursive:true});fs.writeFileSync(dest,code);
}
})();

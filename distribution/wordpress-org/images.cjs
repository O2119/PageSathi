const fs=require('fs'),sharp=require('sharp'),path=require('path');
(async()=>{for(const n of fs.readdirSync('work/base/pagesathi/assets/images',{recursive:true})){
 if(!/\.(png|webp)$/i.test(n))continue;
 let f='pagesathi/assets/images/'+n,src='work/base/'+f,dest='work/min/'+f;
 if(fs.statSync(src).size<29000)continue;
 const img=sharp(src).resize({width:680,height:680,fit:'inside',withoutEnlargement:true});
 const b=await (n.endsWith('.png')?img.png({palette:true,colours:96,dither:0.1}):img.webp({quality:68})).toBuffer();
 if(b.length<fs.statSync(src).size){fs.mkdirSync(path.dirname(dest),{recursive:true});fs.writeFileSync(dest,b)}
}})()

"""Rebuild the local outline font and inline SVG data from lucide-static 1.94.0."""
from pathlib import Path
import sys,tarfile,hashlib,csv,json
import pathops
from fontTools.svgLib.path import SVGPath
from fontTools.pens.transformPen import TransformPen
from fontTools.pens.cu2quPen import Cu2QuPen
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.ttGlyphPen import TTGlyphPen
from fontTools.fontBuilder import FontBuilder
from fontTools.ttLib import TTFont
root=Path(__file__).resolve().parent
data=root/'src/pagesathi/assets/lib/lucide'
data.mkdir(parents=True,exist_ok=True)
tgz=Path(sys.argv[1])
if hashlib.sha256(tgz.read_bytes()).hexdigest()!='87657154b89374c1d11842cfe2e86f128d5a0991ef28324e6442d8b1ec8fe124':raise ValueError('Incorrect Lucide archive')
rows=list(csv.DictReader((root/'icons.csv').open()))
assert len(rows)==len(set(r['class_suffix'] for r in rows))==len(set(r['codepoint'] for r in rows))==517
cmap={int(r['codepoint'],16):'ps_'+r['lucide'].replace('-','_') for r in rows}
glyphs={'.notdef':TTGlyphPen(None).glyph()}
paths={}
with tarfile.open(tgz) as t:
 (data/'LICENSE.txt').write_bytes(t.extractfile('package/LICENSE').read())
 for r in rows:
  key=cmap[int(r['codepoint'],16)]
  if key in glyphs:continue
  source=t.extractfile('package/icons/'+r['lucide']+'.svg').read()
  path=pathops.Path()
  SVGPath.fromstring(source).draw(TransformPen(path.getPen(),(40,0,0,40,20,20)))
  path.stroke(75,pathops.LineCap.ROUND_CAP,pathops.LineJoin.ROUND_JOIN,4)
  path.convertConicsToQuads(0.2)
  path.simplify()
  tt=TTGlyphPen(None)
  path.draw(Cu2QuPen(TransformPen(tt,(1,0,0,-1,0,850)),0.65))
  glyphs[key]=tt.glyph()
  assert glyphs[key].numberOfContours>0,key
  pen=SVGPathPen(None,ntos=lambda n:str(round(n)))
  path.draw(pen)
  paths[key]=dict(width=1000,height=1000,path=pen.getCommands())
fb=FontBuilder(1000,isTTF=True)
fb.setupGlyphOrder(list(glyphs));fb.setupCharacterMap(cmap);fb.setupGlyf(glyphs)
fb.setupHorizontalMetrics({k:(1000,getattr(v,'xMin',0)) for k,v in glyphs.items()})
fb.setupHorizontalHeader(ascent=850,descent=-150)
fb.setupNameTable(dict(familyName='PageSathi Outline',styleName='Regular',fullName='PageSathi Outline',psName='PageSathiOutline',uniqueFontIdentifier='PageSathiOutline-1.94.0',copyright='Lucide Icons and Contributors. See LICENSE.txt for ISC and MIT notices.',licenseDescription='ISC and MIT. See LICENSE.txt',licenseInfoURL='https://lucide.dev/license'))
fb.setupOS2(sTypoAscender=850,sTypoDescender=-150,usWinAscent=850,usWinDescent=150,fsType=0)
fb.setupPost();fb.setupMaxp()
fb.font['head'].created=fb.font['head'].modified=3830000000
fb.font.recalcTimestamp=False
fb.font.flavor='woff2';fb.save(data/'pagesathi-outline.woff2')
assert TTFont(data/'pagesathi-outline.woff2').getBestCmap()==cmap
icons={r['class_suffix']:paths[cmap[int(r['codepoint'],16)]] for r in rows}
(data/'icons.json').write_text(json.dumps(icons,separators=(',',':')),encoding='utf8')
css="""/* Lucide 1.94.0. See LICENSE.txt. Keep old selectors and CSS font name for existing documents. */
@font-face {
  font-family: eicons;
  src: url("./pagesathi-outline.woff2?v=1.94.0") format("woff2");
  font-display: block;
  font-weight: normal;
  font-style: normal;
}
[class^="eicon-"], [class*=" eicon-"] {
  display: inline-block;
  font-family: eicons;
  font-size: inherit;
  font-style: normal;
  font-weight: normal;
  font-variant: normal;
  line-height: 1;
  -webkit-font-smoothing: antialiased;
  -moz-osx-font-smoothing: grayscale;
}
@keyframes eicon-spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
.eicon-animation-spin { animation: eicon-spin 1.3s infinite linear; }
@media (prefers-reduced-motion: reduce) { .eicon-animation-spin { animation: none; } }
"""
for r in rows:css+='.eicon-'+r['class_suffix']+'::before { content: "\\'+r['codepoint'][2:]+'"; }\n'
(data/'pagesathi-icons.css').write_bytes(css.encode())
print('Generated',len(icons),'aliases and',len(paths),'distinct glyphs')

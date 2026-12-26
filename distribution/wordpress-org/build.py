import sys,zipfile,re,collections,hashlib,os,zlib
from pathlib import Path as P
sys.path.insert(0,str(P(__file__).resolve().parent/'deps'))
import zopfli.zlib
from concurrent.futures import ProcessPoolExecutor
base=P('work')
def compress(b):
 h=base/'cache'/hashlib.sha256(b).hexdigest()
 if h.exists():return h.read_bytes()
 v=zlib.compress(b,9)[2:-4]
 if len(v)>1300 and len(v)<len(b)*.90:v=min(v,zopfli.zlib.compress(b,numiterations=2)[2:-4],key=len)
 h.write_bytes(v)
 return v
if __name__=='__main__':
 (base/'cache').mkdir(exist_ok=True)
 z=zipfile.ZipFile('../../pagesathi-4.5.39.zip')
 data={}
 mins={p.relative_to(base/'min').as_posix():p for p in (base/'min').rglob('*') if p.is_file()}
 for n in z.namelist():
  if not n.endswith(('/e-select2.css','/conversion-banner.css','/design-system-sync.css')) and n.endswith(('.js','.css')) and re.sub(r'\.(css|js)$',r'.min.\1',n) in z.NameToInfo:continue
  if '/font-awesome/' in n and n.endswith(('.eot','.svg','.otf','.ttf','.woff')) and n.rsplit('.',1)[0]+'.woff2' in z.NameToInfo:continue
  if n.endswith(('/fonts/FontAwesome.otf','/js/e-react-promotions.min.js')):continue
  p=mins.get(n.replace('.min.js','.js'))
  b=p.read_bytes() if p else z.read(n)
  if '/font-awesome/css/' in n:
   def font(m):
    rule=m[0]
    u=re.search(rb'url\(([^)]+\.woff2[^)]*)\)',rule)
    if not u:return rule
    return re.sub(rb'src\s*:[^;}]+;?',b'',rule)[:-1].rstrip(b';')+b';src:url('+u[1]+b') format("woff2")}'
   b=re.sub(rb'@font-face\s*\{[^}]*\}',font,b)
  if n.endswith('/includes/utils.php'):b=b.replace(b"return defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG;",b"return false; // Directory package ships production assets only.")
  if n.endswith('/includes/pagesathi-inspector.php'):b=b.replace(b"(defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min')",b"'.min'")
  if n.endswith('/modules/promotions/module.php'):
   b=b''.join(l for l in b.splitlines(True) if b"'enqueue_react_data'" not in l)
   i=b.index(b'public function enqueue_react_data(): void {')
   end=b.index(b'\n\t}',i)
   b=b[:i]+b'public function enqueue_react_data(): void {\n\t\t// The directory build does not load the promotional overlay.'+b[end:]
  if n=='pagesathi/readme.txt':
   assert b.count(b'Tested up to: 7.1')==1
   b=b.replace(b'Tested up to: 7.1',b'Tested up to: 7.2')
  if n=='pagesathi/assets/js/frontend.min.js':
   # All 23 dynamically loaded chunks ship with production names.
   loader=b'"js/chunks/"+e+".js"'
   assert b.count(loader)==1
   b=b.replace(loader,b'"js/chunks/"+e+".min.js"')
  data[n]=b
 print('normal',sum(len(zlib.compress(b,9))+70+2*len(n) for n,b in data.items()),flush=True)
 with ProcessPoolExecutor(4) as pool: compressed=dict(zip(data,pool.map(compress,data.values(),chunksize=4)))
 class Packed:
  def compress(self,b):return compressed[current]
  def flush(self):return b''
 zipfile._get_compressor=lambda *a:Packed()
 out=base/'pagesathi.zip'
 with zipfile.ZipFile(out,'w',zipfile.ZIP_DEFLATED) as dest:
  for current,b in data.items():dest.writestr(current,b)
 with zipfile.ZipFile(out) as test:assert all(test.read(n)==v for n,v in data.items())
 print('verified',out.stat().st_size)

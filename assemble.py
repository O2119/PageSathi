"""Build PageSathi without any prior PageSathi archive or deployment."""
from pathlib import Path
import base64,collections,csv,hashlib,json,os,subprocess,sys,tarfile,zipfile,re
root=Path(__file__).resolve().parent
os.chdir(root)
def require(ok,message):
    if not ok:raise ValueError(message)
def sha(data):return hashlib.sha256(data).hexdigest()
def safe(folder,name):
    p=folder/name
    require(p.resolve().is_relative_to(folder.resolve()) and not p.is_symlink(),name)
    return p
out=root/'pagesathi'
require(not out.exists() and not out.is_symlink(),'Use a fresh checkout. The output pagesathi folder already exists.')
release=Path(sys.argv[1] if len(sys.argv)>1 else 'elementor.4.4.1.zip')
motion=Path(sys.argv[2] if len(sys.argv)>2 else 'motion-12.34.0.tgz')
require(sha(release.read_bytes())=='dbc14b8d91b8ab5636d35421034e5a78698849c05b0489731611bd0033f13e5b','Wrong reference release')
sri=(root/'motion-integrity.txt').read_text().splitlines()[1]
require(sri=='sha512-'+base64.b64encode(hashlib.sha512(motion.read_bytes()).digest()).decode(),'Wrong Motion release')
methods=json.loads((root/'methods.json').read_bytes())
pairs=json.loads((root/'build-inputs.json').read_bytes())
with open('manifest.csv',encoding='utf8',newline='') as f:files={r['path']:r for r in csv.DictReader(f)}
require(set(methods)==set(files) and len(files)==2857,'File set mismatch')
require(set(pairs)<={n for n in methods if methods[n]=='generate'},'Build list mismatch')
inputs={p.relative_to(root/'src').as_posix() for p in (root/'src').rglob('*') if p.is_file()}
require(inputs=={n for n,m in methods.items() if m=='local'},'Unexpected or missing source inputs')
require(not any(n.endswith(('.min.js','.min.css')) for n in inputs),'Unexpected minified inputs')
for n in files:require(n.startswith('pagesathi/') and '..' not in n.split('/') and '\\' not in n,n)
custom={'pagesathi/assets/js/pagesathi-'+s+'.min.js' for s in ('common-inspector','element-choices')}
motion_map={'motion.min.js':'package/dist/motion.js','motion.js':'package/dist/motion.dev.js','LICENSE.txt':'package/LICENSE.md'}
counts=collections.Counter()
with zipfile.ZipFile(release) as upstream,tarfile.open(motion,'r:gz') as original:
    for n,row in files.items():
        target=safe(root,n)
        target.parent.mkdir(parents=True,exist_ok=True)
        if n in pairs or n in custom:continue
        if methods[n]=='local':
            b=safe(root/'src',n).read_bytes()
            counts['editable files']+=1
        elif methods[n]=='canvas-css':
            b=safe(root/'widget-overrides',target.name.replace('.min.css','.css')).read_bytes().replace(b'}\n',b'}')
        elif methods[n]=='lucide-css':
            b=(root/'src/pagesathi/assets/lib/lucide/pagesathi-icons.css').read_bytes().replace(b'\n',b'')
        elif methods[n]=='upstream':
            b=upstream.read(row['upstream path'])
            require(sha(b)==row['upstream sha256'],n)
            if row['comparison']=='name substitutions only':
                b=b.replace(b'elementor',b'pagesathi').replace(b'Elementor',b'PageSathi').replace(b'ELEMENTOR',b'PAGESATHI')
            counts['upstream']+=1
        elif n.startswith('pagesathi/assets/lib/motion/'):
            b=original.extractfile(motion_map[target.name]).read()
            counts['Motion']+=1
        elif n.startswith('pagesathi/assets/css/') and target.name.startswith('widget-') and n.endswith('.min.css'):
            source=safe(root/'widget-overrides',n.removeprefix('pagesathi/assets/css/').replace('.min.css','.css'))
            b=re.sub(rb'\r?\n\t+',b'',source.read_bytes())
            b=re.sub(rb'\r?\n\Z',b'',b)
            counts['widget styles']+=1
        else:raise ValueError('Missing recipe for '+n)
        require(sha(b)==row['sha256'],'Source differs from pinned release content: '+n)
        target.write_bytes(b)
print(dict(counts),flush=True)
subprocess.run(['node','build.cjs','--write'],check=True)
subprocess.run(['node','custom.cjs',str(root)],check=True)
subprocess.run([sys.executable,'package.py'],check=True)
print('Verified all release files including',len(pairs)+len(custom),'compiled pairs.',flush=True)

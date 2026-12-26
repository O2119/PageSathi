import zipfile,json,subprocess
from pathlib import Path as P
import hashlib
if P('work').exists():raise SystemExit('Use a clean work directory')
if hashlib.sha256(P('../../pagesathi-4.5.39.zip').read_bytes()).hexdigest()!='e6af3343c76f28113670a5321a6e4d3b519621fb1e9eb0a4332139ffcf09eab8':raise SystemExit('Incorrect input archive')
z=zipfile.ZipFile('../../pagesathi-4.5.39.zip')
z.extractall('work/base')
files=sorted([n for n in z.namelist() if n.endswith('.js') and '/assets/js/' in n and not n.endswith('.min.js') and z.getinfo(n).compress_size>1000],key=lambda n:-z.getinfo(n).compress_size)
P('work/js.json').write_text(json.dumps(files))
print(len(files),flush=True)
jobs=[subprocess.Popen(['node','pack.cjs',str(i)]) for i in range(3)]
if any([j.wait() for j in jobs]):raise SystemExit('Minification failed')

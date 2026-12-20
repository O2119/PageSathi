from pathlib import Path
import csv,hashlib,zipfile
root=Path(__file__).resolve().parent
with (root/'manifest.csv').open(encoding='utf8',newline='') as f:
 expected={r['path']:r['sha256'] for r in csv.DictReader(f)}
actual={p.relative_to(root).as_posix():p for p in (root/'pagesathi').rglob('*') if p.is_file()}
if set(actual)!=set(expected) or not expected:raise SystemExit('Unexpected or missing file')
data={}
for n,p in actual.items():
 if p.is_symlink() or any(d.is_symlink() or d.is_junction() for d in p.parents if d!=root and root in d.parents):raise SystemExit(n)
 b=p.read_bytes()
 if hashlib.sha256(b).hexdigest()!=expected[n]:raise SystemExit(n)
 data[n]=b
output=root/'pagesathi-4.4.4-rights.zip'
with zipfile.ZipFile(output,'w') as z:
 for n,b in sorted(data.items()):
  z.writestr(zipfile.ZipInfo(n,(2026,12,20,0,0,0)),b,compress_type=zipfile.ZIP_DEFLATED)
print(len(data),hashlib.sha256(output.read_bytes()).hexdigest())

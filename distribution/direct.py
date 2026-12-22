"""Build the AppSathi channel from the verified directory artifact."""
from pathlib import Path
import zipfile,sys

def direct(files):
    files = dict(files)
    main = 'pagesathi/pagesathi.php'
    if b'Update URI:' in files[main] or 'pagesathi/appsathi-updates.php' in files:
        raise ValueError('Expected a clean directory edition')
    files[main] = files[main].replace(b' * Plugin URI:', b' * Update URI: https://appsathi.com/pagesathi/\n * Plugin URI:', 1).replace(
        b"require_once __DIR__ . '/directory-home.php';", b"require_once __DIR__ . '/appsathi-updates.php';\nrequire_once __DIR__ . '/directory-home.php';", 1)
    if b'appsathi-updates.php' not in files[main] or b'Update URI:' not in files[main]:
        raise ValueError('Unexpected bootstrap')
    files['pagesathi/appsathi-updates.php'] = Path(__file__).with_name('appsathi-updates.php').read_bytes()
    files['pagesathi/readme.txt'] = files['pagesathi/readme.txt'].replace(b'== External services ==',b"""== External services ==

This AppSathi distribution checks appsathi.com for signed release information during WordPress update checks and when opening release details. Requests include standard WordPress HTTP headers and your server IP. No account or license is needed for PageSathi Free. Enable automatic installation in Plugins if desired. The PHP Sodium extension is required for verification.
https://appsathi.com/privacy-policy/""",1)
    return files

if __name__=='__main__':
    with zipfile.ZipFile(sys.argv[1]) as src:
        data=direct({n:src.read(n) for n in src.namelist()})
    with zipfile.ZipFile(sys.argv[2],'x') as out:
        for n,b in sorted(data.items()):
            out.writestr(zipfile.ZipInfo(n,(2026,12,22,0,0,0)),b,compress_type=zipfile.ZIP_DEFLATED)

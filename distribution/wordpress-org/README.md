# WordPress.org upload package for 4.5.39

Build the full directory ZIP using the repository README first. Run these commands in this folder with Python 3.13 and Node 22 in a fresh checkout.

    npm install --no-save --no-audit --no-fund terser@5.44.1 sharp@0.35.6
    python -m pip install zopfli==0.4.3
    python init.py
    node images.cjs
    python build.py

Use work/pagesathi.zip for directory review. Keep the original JS and CSS sources in the repository. The package uses production assets with debug mode disabled, WOFF2 fonts for modern browsers, compressed promotional artwork and no React promotional overlay. The Python packager verifies every decompressed entry. Compression size and timestamps may vary by platform. Check the upload size before submitting.

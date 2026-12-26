# WordPress.org upload package for 4.5.39

Build the full directory ZIP using the repository README first. Run these commands in this folder with Python 3.13 and Node 22 in a fresh checkout.

    npm install --no-save --no-audit --no-fund terser@5.44.1 sharp@0.35.6
    python -m pip install zopfli==0.4.3
    python init.py
    node images.cjs
    python build.py

Use work/pagesathi.zip for directory review. Keep the original JS and CSS sources in the repository. The package uses production assets with debug mode disabled, WOFF2 fonts for modern browsers, compressed promotional artwork and no React promotional overlay. The Python packager verifies every decompressed entry. Compression size and timestamps may vary by platform. Check the upload size before submitting.

## WordPress 7.2 review update

The directory build now sets the tested version to 7.2 after local testing with WordPress 7.2 and PHP 8.2. It also changes the frontend loader to request the packaged .min.js files for all 23 on-demand chunks. If the upstream loader changes, the assertion in build.py stops the build for manual review.

To check the package, install the resulting ZIP on a test site, activate PageSathi, open a page with containers and verify that background-video and background-slideshow load as JavaScript. Drag a heading, a button and an image into the editor and check that the first Content group opens. Run wp plugin check pagesathi --checks=plugin_readme.

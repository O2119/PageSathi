(() => {
    // Exact legacy-input compatibility data; canonical URL generation remains on the server.
    const routes = {"admin.php":{"page":{"elementor":"pagesathi-dashboard","elementor-home":"pagesathi-home","elementor-app":"pagesathi-app","elementor-theme-builder":"pagesathi-site-editor","elementor-license":"pagesathi-license","elementor-tools":"pagesathi-tools","elementor-settings":"pagesathi-settings","elementor-system-info":"pagesathi-system-info","elementor-role-manager":"pagesathi-role-manager","elementor-element-manager":"pagesathi-element-manager","elementor-apps":"pagesathi-apps","elementor-connect":"pagesathi-connect","elementor-connect-account":"pagesathi-connect-account","elementor-mcp":"pagesathi-mcp","elementor-agents-ready":"pagesathi-agents-ready","elementor-agent-access":"pagesathi-agent-access","elementor-pro-notes-proxy":"pagesathi-pro-notes-proxy","elementor-one-upgrade":"pagesathi-one-upgrade","go_elementor_pro":"pagesathi-upgrade","elementor_custom_code":"pagesathi-custom-code","elementor_custom_fonts":"pagesathi-custom-fonts","elementor_custom_icons":"pagesathi-custom-icons","elementor-custom-elements":"pagesathi-custom-elements","elementor-third-party-pages":"pagesathi-third-party-pages","elementor_pro_renew_license_menu_link":"pagesathi-renew-license","elementor_pro_upgrade_license_menu_link":"pagesathi-upgrade-license"}},"post.php":{"action":{"elementor":"pagesathi"}},"edit.php":{"post_type":{"elementor_library":"pagesathi_library","elementor_font":"pagesathi_font","elementor_icons":"pagesathi_icons","elementor_snippet":"pagesathi_snippet","elementor_component":"pagesathi_component"}},"post-new.php":{"post_type":{"elementor_library":"pagesathi_library","elementor_font":"pagesathi_font","elementor_icons":"pagesathi_icons","elementor_snippet":"pagesathi_snippet","elementor_component":"pagesathi_component"}},"edit-tags.php":{"post_type":{"elementor_library":"pagesathi_library","elementor_font":"pagesathi_font","elementor_icons":"pagesathi_icons","elementor_snippet":"pagesathi_snippet","elementor_component":"pagesathi_component"},"taxonomy":{"elementor_font_type":"pagesathi_font_type","elementor_library_type":"pagesathi_library_type","elementor_library_category":"pagesathi_library_category"}},"term.php":{"post_type":{"elementor_library":"pagesathi_library","elementor_font":"pagesathi_font","elementor_icons":"pagesathi_icons","elementor_snippet":"pagesathi_snippet","elementor_component":"pagesathi_component"},"taxonomy":{"elementor_font_type":"pagesathi_font_type","elementor_library_type":"pagesathi_library_type","elementor_library_category":"pagesathi_library_category"}}};
    const routeKeys = {"elementor_library_type":"pagesathi_library_type","elementor_library_category":"pagesathi_library_category"};
    window.PageSathiAdminRoutes = routes;
    window.PageSathiAdminRouteKeys = routeKeys;

    // Saved/returned legacy records still resolve their labels, without duplicate UI choices.
    window.pagesathiResolveUiDataAliases = function (config) {
        for (const name of ['import-export', 'import-export-customization']) {
            const labels = config?.[name]?.summaryTitles?.content;
            if (!labels) continue;
            for (const [legacy, canonical] of Object.entries(routes['edit.php'].post_type)) {
                if (labels[canonical] && !Object.prototype.hasOwnProperty.call(labels, legacy)) {
                    Object.defineProperty(labels, legacy, { value: labels[canonical], configurable: true });
                }
            }
        }
        return config;
    };

    function brandedUrl(value, nested = false) {
        if (!value?.includes('?')) return value;
        let url;
        try {
            url = new URL(value, document.baseURI);
        } catch {
            return value;
        }
        const screen = url.pathname.match(/\/wp-admin\/([^/]+)$/)?.[1];
        const aliases = routes[screen];
        if (url.origin !== location.origin || !aliases) return value;

        const params = url.searchParams;
        let changed = false;
        for (const [key, values] of Object.entries(aliases)) {
            const alias = values[params.get(key)];
            if (typeof alias === 'string') {
                params.set(key, alias);
                changed = true;
            }
        }
        if (screen === 'edit.php') {
            for (const [key, alias] of Object.entries(window.PageSathiAdminRouteKeys)) {
                if (params.has(key)) {
                    params.set(alias, params.get(key));
                    params.delete(key);
                    changed = true;
                }
            }
        }
        const returnTo = params.get('return_to');
        const brandedReturn = nested ? returnTo : brandedUrl(returnTo, true);
        if (brandedReturn !== returnTo) {
            params.set('return_to', brandedReturn);
            changed = true;
        }
        if (!changed) return value;
        return url.href;
    }

    function updateLink(link) {
        const current = link.getAttribute('href');
        const branded = brandedUrl(current);
        if (branded !== current) link.setAttribute('href', branded);
    }

    function updateLinks(root) {
        if (root.nodeType !== Node.ELEMENT_NODE) return;
        if (root.matches('a[href]')) updateLink(root);
        root.querySelectorAll('a[href*="?"]').forEach(updateLink);
    }

    updateLinks(document.body);
    new MutationObserver((records) => {
        records.forEach((record) => {
            if (record.type === 'attributes' && record.target.matches('a[href]')) updateLink(record.target);
            record.addedNodes.forEach(updateLinks);
        });
    }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['href'] });
})();

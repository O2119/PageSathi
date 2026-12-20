(function () {
    'use strict';
    const theme = {
        'hostinger-elementor-contact-form': 'hostinger-pagesathi-contact-form',
        'elementor-hts-contact-details': 'pagesathi-hts-contact-details',
        'elementor-hts-contacts': 'pagesathi-hts-contacts'
    };
    const owned = /^elementor-(?:[0-9]+|(?:element|widget|section|column|container|button|icon|image|heading|text-editor|nav-menu|menu|item|repeater-item|form|field|subgroup|post|posts|portfolio|card|layout|testimonial|price|social|slide|video|search|share|countdown|progress|star|rating|lightbox|hidden|visible|invisible|active|sticky|motion-effects|animation|background|align|clearfix)(?:[-_][a-zA-Z0-9_-]+)?)$/;
    const canonicalToken = token => {
        for (const [source, target] of Object.entries(theme)) {
            if (token === source || token.startsWith(source + '-') || token.startsWith(source + '_')) return target + token.slice(source.length);
        }
        return token === 'elementor' || owned.test(token) ? 'pagesathi' + token.slice(9) : token;
    };
    function compactClassSelector(token) {
        token = canonicalToken(token);
        const unique = token.match(/^pagesathi-element-([a-fA-F0-9]{5,32}(?:-[a-zA-Z0-9_-]+)?)$/);
        if (unique) return '[data-id="' + unique[1] + '"]';
        if (token === 'pagesathi-widget') return '[data-element_type=widget]';
        if (token === 'pagesathi-widget-image') return ':is([data-widget_type^="image."],[data-widget_type^="theme-site-logo."],[data-widget_type^="theme-post-featured-image."])';
        if (token === 'pagesathi-widget-heading') return ':is([data-widget_type^="heading."],[data-widget_type^="theme-site-title."],[data-widget_type^="theme-page-title."],[data-widget_type^="theme-post-title."],[data-widget_type^="theme-archive-title."])';
        return '.' + token;
    }
    function canonicalSelector(selector) {
        let output = '';
        for (let i = 0; i < selector.length; i++) {
            const char = selector[i], next = selector[i + 1] || '';
            if (char === '/' && next === '*') { let end = selector.indexOf('*/', i + 2); end = end < 0 ? selector.length : end + 2; output += selector.slice(i, end); i = end - 1; continue; }
            if (char === '"' || char === "'") {
                let end = i + 1;
                while (end < selector.length) { if (selector[end] === '\\') { end += 2; continue; } if (selector[end++] === char) break; }
                output += selector.slice(i, end); i = end - 1; continue;
            }
            if (selector.slice(i, i + 4).toLowerCase() === 'url(' && (!i || !/[a-zA-Z0-9_-]/.test(selector[i - 1]))) {
                let end = i + 4, depth = 1, quote = '';
                while (end < selector.length && depth > 0) {
                    const part = selector[end++]; if (part === '\\') { end++; continue; }
                    if (quote) { if (part === quote) quote = ''; continue; }
                    if (part === '"' || part === "'") quote = part; else if (part === '(') depth++; else if (part === ')') depth--;
                }
                output += selector.slice(i, end); i = end - 1; continue;
            }
            if (char === '[') {
                let end = i + 1, quote = '';
                while (end < selector.length) {
                    const part = selector[end++]; if (part === '\\') { end++; continue; }
                    if (quote) { if (part === quote) quote = ''; continue; }
                    if (part === '"' || part === "'") quote = part; else if (part === ']') break;
                }
                let attribute = selector.slice(i, end);
                const quoted = attribute.match(/^(\[\s*class\s*(?:~=|=)\s*)(["'])([^"'\\]*)\2(\s*[iIsS]?\s*\])$/);
                const plain = attribute.match(/^(\[\s*class\s*(?:~=|=)\s*)([a-zA-Z_][a-zA-Z0-9_-]*)(\s*[iIsS]?\s*\])$/);
                if (quoted) attribute = quoted[1] + quoted[2] + quoted[3].replace(/[^\t\n\f\r ]+/g, canonicalToken) + quoted[2] + quoted[4];
                else if (plain) attribute = plain[1] + canonicalToken(plain[2]) + plain[3];
                const classToken = attribute.match(/^\[\s*class\s*~=\s*(?:"([a-zA-Z0-9_-]+)"|'([a-zA-Z0-9_-]+)'|([a-zA-Z0-9_-]+))\s*\]$/);
                if (classToken) {
                    const token = classToken[1] || classToken[2] || classToken[3], compact = compactClassSelector(token);
                    if (compact !== '.' + token) attribute = compact;
                }
                output += attribute; i = end - 1; continue;
            }
            if (char === '\\' && next) { output += char + next; i++; continue; }
            if (char === '.' && /[a-zA-Z_]/.test(next)) {
                let end = i + 1, escaped = false;
                while (end < selector.length) { if (selector[end] === '\\') { escaped = true; end += 2; continue; } if (selector.charCodeAt(end) < 128 && !/[a-zA-Z0-9_-]/.test(selector[end])) break; end++; }
                const token = selector.slice(i + 1, end); output += escaped ? '.' + token : compactClassSelector(token); i = end - 1; continue;
            }
            output += char;
        }
        return output;
    }
    function canonicalCSS(css) {
        let output = '', segment = '', quote = '', comment = false, escaped = false, parentheses = 0;
        const stack = ['rules'];
        for (let i = 0; i < css.length; i++) {
            const char = css[i], next = css[i + 1] || '';
            if (comment) { segment += char; if (char === '*' && next === '/') { segment += '/'; i++; comment = false; } continue; }
            if (quote) { segment += char; if (escaped) escaped = false; else if (char === '\\') escaped = true; else if (char === quote) quote = ''; continue; }
            if (char === '/' && next === '*') { segment += '/*'; i++; comment = true; continue; }
            if (char === '"' || char === "'") { quote = char; segment += char; continue; }
            if (char === '\\' && next) { segment += char + next; i++; continue; }
            if (char === '(' || char === '[') parentheses++;
            if (char === ')' || char === ']') parentheses = Math.max(0, parentheses - 1);
            if (!parentheses && char === '{') {
                const header = segment.replace(/\/\*[\s\S]*?\*\//g, '').trim();
                const raw = stack[stack.length - 1] === 'raw' || /^--[a-zA-Z0-9_-]+\s*:/.test(header);
                if (raw) stack.push('raw');
                else if (header.startsWith('@')) {
                    if (/^@scope\b|^@supports\b[\s\S]*\bselector\s*\(/i.test(header)) segment = canonicalSelector(segment);
                    stack.push(/^@(?:media|supports|container|layer|document|scope|starting-style|(?:-[a-z]+-)?keyframes)\b/i.test(header) ? 'rules' : 'declarations');
                } else { segment = canonicalSelector(segment); stack.push('declarations'); }
                output += segment + '{'; segment = ''; continue;
            }
            if (!parentheses && (char === ';' || char === '}')) {
                output += segment + char; segment = '';
                if (char === '}' && stack.length > 1) stack.pop();
                continue;
            }
            segment += char;
        }
        return output + segment;
    }
    window.PageSathiMarkup = { canonicalToken, canonicalSelector, canonicalCSS };
})();

// AppSathi, 2026-12-20. Hostinger theme contact widget adapter. GPL-3.0-or-later.
(() => {
    'use strict';

    function bind(form) {
        const config = window.hostingerElementorContactForm;
        const submit = form.querySelector('input[type="submit"], button[type="submit"]');
        const nonce = form.querySelector('input[name="contactform_nonce"]');
        const status = form.querySelector('.validate-message');
        const email = form.querySelector('.contact-email');
        if (!submit || !nonce || !config || !config.ajax_url) return;

        if (status) status.setAttribute('role', 'status');
        if (email) {
            email.addEventListener('input', () => {
                const valid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim());
                email.classList.toggle('not-valid', !valid);
            });
        }
        const value = selector => form.querySelector(selector)?.value ?? '';
        function show(message, success) {
            if (!status) return;
            status.textContent = message;
            status.style.color = success ? '#12643a' : '#a31621';
        }
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (submit.disabled) return;
            submit.disabled = true;
            submit.classList.add('loading');
            form.setAttribute('aria-busy', 'true');
            if (status) status.textContent = '';
            try {
                const data = new FormData();
                data.set('action', 'submit_elementor_contactform');
                data.set('name', value('.contact-name'));
                data.set('message', value('.contact-message'));
                data.set('date', value('.contact-date'));
                data.set('email', email?.value ?? '');
                data.set('privacy_policy', form.querySelector('.privacy-policy-checkbox')?.checked ? 'on' : 'false');
                data.set('nonce', nonce.value);
                const postId = value('[name="post_id"]');
                const formId = value('[name="form_id"]');
                if (postId && formId) {
                    data.set('post_id', postId);
                    data.set('form_id', formId);
                }
                const response = await fetch(config.ajax_url, { method: 'POST', body: data });
                const result = await response.json();
                const message = result?.data?.message;
                if (typeof message !== 'string') throw new Error('Invalid form response');
                const sent = response.ok && result.success === true;
                show(message, sent);
                if (sent) {
                    form.reset();
                    email?.classList.remove('not-valid');
                }
            } catch {
                show(config.error || 'Please try again.', false);
            } finally {
                form.removeAttribute('aria-busy');
                submit.disabled = false;
                submit.classList.remove('loading');
            }
        });
    }
    const start = () => document.querySelectorAll('.pagesathi-hts-contacts form').forEach(bind);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();

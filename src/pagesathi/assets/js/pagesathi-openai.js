(() => {
    const config = window.PageSathiOpenAI;
    const triggerSelector = '.pagesathi-openai-trigger';
    const openEvent = 'pagesathi:open-ai-section';
    if (!config) {
        if (window.parent === window) return;
        document.addEventListener('click', event => {
            if (!event.target.closest?.(triggerSelector)) return;
            event.preventDefault();
            window.parent.document.dispatchEvent(new window.parent.Event(openEvent));
        }, true);
        return;
    }
    let dialog, form, preview, message, generate, insert, draft, activeDocument, controller;

    const encode = value => {
        const node = document.createElement('textarea');
        node.textContent = value;
        return node.innerHTML;
    };
    const makeId = () => pagesathiCommon.helpers.getUniqueId();
    const widget = (widgetType, settings) => ({ id: makeId(), elType: 'widget', widgetType, settings, elements: [] });
    const container = elements => ({
        id: makeId(), elType: 'container', settings: { content_width: 'full', flex_direction: 'column' }, elements,
    });
    const heading = (text, tag) => widget('heading', { title: encode(text), header_size: tag });
    const paragraph = text => widget('text-editor', { editor: '<p>' + encode(text) + '</p>' });

    function makeDialog() {
        dialog = document.createElement('dialog');
        dialog.className = 'pagesathi-openai-dialog';
        dialog.setAttribute('aria-labelledby', 'pagesathi-openai-title');
        dialog.innerHTML = `
            <form>
                <h2 id="pagesathi-openai-title">Build with PageSathi AI</h2>
                <label for="pagesathi-openai-prompt">Describe the section you want</label>
                <textarea id="pagesathi-openai-prompt" minlength="3" maxlength="1000" required placeholder="Create a Services section for a design studio"></textarea>
                <a data-settings hidden>OpenAI Settings</a>
                <p data-status role="status"></p>
                <div class="pagesathi-openai-dialog__preview" data-preview hidden></div>
                <div class="pagesathi-openai-dialog__actions">
                    <button type="submit">Generate preview</button>
                    <button type="button" data-insert disabled>Insert section</button>
                    <button type="button" data-close>Close</button>
                </div>
            </form>`;
        document.body.append(dialog);
        form = dialog.querySelector('form');
        preview = dialog.querySelector('[data-preview]');
        message = dialog.querySelector('[data-status]');
        generate = dialog.querySelector('[type="submit"]');
        insert = dialog.querySelector('[data-insert]');
        const settings = dialog.querySelector('[data-settings]');
        settings.href = config.settingsUrl;
        settings.hidden = config.configured;
        dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => controller?.abort());
        form.addEventListener('submit', generateSection);
        insert.addEventListener('click', insertSection);
    }

    function openDialog() {
        activeDocument = window.pagesathi?.documents?.getCurrent()?.id;
        if (!activeDocument) return;
        if (!dialog) makeDialog();
        if (dialog.open) return;
        form.reset();
        draft = null;
        preview.hidden = true;
        insert.disabled = true;
        generate.disabled = !config.configured;
        message.textContent = config.configured ? '' : 'Save an API key in PageSathi OpenAI settings to enable generation.';
        dialog.showModal();
    }

    async function generateSection(event) {
        event.preventDefault();
        const request = new AbortController();
        controller = request;
        draft = null;
        generate.disabled = insert.disabled = true;
        preview.hidden = true;
        message.textContent = 'Generating section…';
        try {
            const response = await fetch(config.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
                body: JSON.stringify({ document_id: Number(activeDocument), prompt: form.querySelector('textarea').value.trim() }),
                signal: request.signal,
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'Could not generate a section.');
            draft = result;
            preview.textContent = [draft.title, draft.intro, ...draft.cards.map(card => card.title + '\n' + card.text), draft.button].filter(Boolean).join('\n\n');
            preview.hidden = false;
            message.textContent = 'Preview ready. Insert the section to edit it on the canvas.';
            insert.disabled = false;
        } catch (error) {
            if (!request.signal.aborted) message.textContent = error.message;
        } finally {
            if (controller === request) {
                controller = null;
                generate.disabled = !config.configured;
            }
        }
    }

    async function insertSection() {
        if (!draft || String(pagesathi.documents.getCurrent()?.id) !== String(activeDocument)) return;
        insert.disabled = true;
        const elements = [heading(draft.title, 'h2'), paragraph(draft.intro)];
        for (const card of draft.cards) {
            elements.push(container([heading(card.title, 'h3'), paragraph(card.text)]));
        }
        if (draft.button) elements.push(widget('button', { text: encode(draft.button), link: { url: '#' } }));
        try {
            const result = await $e.run('document/elements/create', {
                container: pagesathi.getPreviewContainer(),
                model: container(elements),
                options: { edit: false },
            });
            if (!result) throw new Error('Could not insert the section into this template.');
            dialog.close();
        } catch (error) {
            message.textContent = error.message || 'Could not insert the section.';
            insert.disabled = false;
        }
    }

    document.addEventListener(openEvent, openDialog);
})();

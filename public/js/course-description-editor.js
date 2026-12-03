document.querySelectorAll('[data-rich-editor]').forEach((root) => {
    const editor = root.querySelector('[data-editor-surface]');
    const value = root.querySelector('[data-editor-value]');
    const fileInput = root.querySelector('[data-image-file]');
    const errorBox = root.querySelector('[data-editor-error]');
    const form = root.closest('form');
    let savedRange = null;

    const saveSelection = () => {
        const selection = window.getSelection();
        if (selection?.rangeCount && editor.contains(selection.anchorNode)) {
            savedRange = selection.getRangeAt(0).cloneRange();
        }
    };

    const restoreSelection = () => {
        editor.focus();
        if (!savedRange) {
            return;
        }

        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(savedRange);
    };

    const syncValue = () => {
        value.value = editor.innerHTML;
    };

    const runCommand = (command, argument = null) => {
        restoreSelection();
        document.execCommand(command, false, argument);
        saveSelection();
        syncValue();
    };

    const wrapSelection = (styleName, styleValue) => {
        restoreSelection();
        const selection = window.getSelection();
        if (!selection?.rangeCount || selection.isCollapsed) {
            return;
        }

        const range = selection.getRangeAt(0);
        const span = document.createElement('span');
        span.style[styleName] = styleValue;
        span.append(range.extractContents());
        range.insertNode(span);
        range.selectNodeContents(span);
        selection.removeAllRanges();
        selection.addRange(range);
        saveSelection();
        syncValue();
    };

    root.querySelectorAll('button').forEach((button) => {
        button.addEventListener('mousedown', saveSelection);
        button.addEventListener('click', async () => {
            errorBox.classList.add('hidden');
            if (button.dataset.command) {
                runCommand(button.dataset.command);
                return;
            }

            const action = button.dataset.action;
            if (action === 'subscript' || action === 'superscript' || action === 'horizontalRule') {
                runCommand(action === 'horizontalRule' ? 'insertHorizontalRule' : action);
            } else if (action === 'link') {
                const url = window.prompt('Adresse du lien (https://...)');
                if (url) {
                    runCommand('createLink', url.trim());
                }
            } else if (action === 'table') {
                const rows = Number(window.prompt('Nombre de lignes (1 à 10)', '2'));
                const columns = Number(window.prompt('Nombre de colonnes (1 à 8)', '2'));
                if (!Number.isInteger(rows) || rows < 1 || rows > 10
                    || !Number.isInteger(columns) || columns < 1 || columns > 8) {
                    return;
                }

                const cells = '<td><br></td>'.repeat(columns);
                const table = `<table style="width:100%;border-collapse:collapse"><tbody>${'<tr>'.concat(cells, '</tr>').repeat(rows)}</tbody></table><p><br></p>`;
                runCommand('insertHTML', table);
            } else if (action === 'image') {
                saveSelection();
                fileInput.click();
            }
        });
    });

    root.querySelector('[data-block-format]').addEventListener('change', (event) => {
        const tag = event.target.value;
        runCommand('formatBlock', `<${tag}>`);
    });

    root.querySelector('[data-font-size]').addEventListener('change', (event) => {
        if (event.target.value) {
            wrapSelection('fontSize', event.target.value);
        }
        event.target.value = '';
    });

    root.querySelector('[data-font-family]').addEventListener('change', (event) => {
        if (event.target.value) {
            wrapSelection('fontFamily', event.target.value);
        }
        event.target.value = '';
    });

    root.querySelector('[data-text-color]').addEventListener('input', (event) => {
        wrapSelection('color', event.target.value);
    });

    root.querySelector('[data-highlight-color]').addEventListener('input', (event) => {
        wrapSelection('backgroundColor', event.target.value);
    });

    editor.addEventListener('keyup', saveSelection);
    editor.addEventListener('mouseup', saveSelection);
    editor.addEventListener('input', syncValue);
    editor.addEventListener('blur', syncValue);

    fileInput.addEventListener('change', async () => {
        const file = fileInput.files?.[0];
        fileInput.value = '';
        if (!file) {
            return;
        }

        errorBox.classList.add('hidden');
        const csrf = form.querySelector('input[name="_token"]')?.value;
        const payload = new FormData();
        payload.append('image', file);

        try {
            const response = await fetch(root.dataset.imageUploadUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                credentials: 'same-origin',
                body: payload,
            });
            const result = await response.json();
            if (!response.ok) {
                throw new Error(result.message || result.errors?.image?.[0] || 'Le téléversement de l’image a échoué.');
            }

            runCommand('insertHTML', `<img src="${result.url}" alt="" style="max-width:100%;height:auto">`);
        } catch (error) {
            errorBox.textContent = error.message || 'Le téléversement de l’image a échoué.';
            errorBox.classList.remove('hidden');
        }
    });

    form.addEventListener('submit', syncValue);
    syncValue();
});

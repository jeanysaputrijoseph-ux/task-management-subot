const richTextTags = new Set(['b', 'strong', 'i', 'em', 'u', 'ul', 'ol', 'li', 'p', 'div', 'br']);
const dangerousRichTextTags = new Set(['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript']);

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    })[character]);
}

function sanitizeRichText(markup) {
    const template = document.createElement('template');
    template.innerHTML = markup;

    function serialize(node) {
        if (node.nodeType === Node.TEXT_NODE) {
            return escapeHtml(node.nodeValue);
        }

        if (!(node instanceof Element)) {
            return '';
        }

        const tag = node.tagName.toLocaleLowerCase();
        if (dangerousRichTextTags.has(tag)) {
            return '';
        }

        const content = [...node.childNodes].map(serialize).join('');
        const normalizedTag = ({ b: 'strong', i: 'em' })[tag] ?? tag;
        if (!richTextTags.has(tag)) {
            return content;
        }

        return normalizedTag === 'br' ? '<br>' : `<${normalizedTag}>${content}</${normalizedTag}>`;
    }

    return [...template.content.childNodes].map(serialize).join('');
}

function updateRichTextSource(form) {
    const editor = form.querySelector('[data-rich-text-content]');
    const source = form.querySelector('[data-rich-text-source]');
    if (editor && source) {
        source.value = editor.innerHTML;
    }
}

export function syncRichTextEditor(form) {
    const editor = form.querySelector('[data-rich-text-content]');
    const source = form.querySelector('[data-rich-text-source]');
    if (editor && source) {
        editor.innerHTML = sanitizeRichText(source.value);
        updateRichTextSource(form);
    }
}

function initializeRichTextEditor(form) {
    const editor = form.querySelector('[data-rich-text-content]');
    if (!editor || editor.dataset.initialized) {
        return;
    }

    editor.dataset.initialized = 'true';
    syncRichTextEditor(form);
    let savedRange = null;
    const saveSelection = () => {
        const selection = window.getSelection();
        if (selection?.rangeCount && editor.contains(selection.anchorNode) && editor.contains(selection.focusNode)) {
            savedRange = selection.getRangeAt(0).cloneRange();
        }
    };
    const restoreSelection = () => {
        editor.focus();
        const selection = window.getSelection();
        if (!selection) {
            return;
        }

        const range = savedRange && editor.contains(savedRange.commonAncestorContainer)
            ? savedRange.cloneRange()
            : document.createRange();
        if (range.collapsed && !editor.contains(range.commonAncestorContainer)) {
            range.selectNodeContents(editor);
            range.collapse(false);
        }
        selection.removeAllRanges();
        selection.addRange(range);
    };

    editor.addEventListener('keyup', saveSelection);
    editor.addEventListener('mouseup', saveSelection);
    editor.addEventListener('input', () => updateRichTextSource(form));
    editor.addEventListener('input', saveSelection);
    editor.addEventListener('paste', (event) => {
        event.preventDefault();
        const text = event.clipboardData?.getData('text/plain') ?? '';
        document.execCommand('insertText', false, text);
        updateRichTextSource(form);
        saveSelection();
    });
    editor.addEventListener('dragover', (event) => event.preventDefault());
    editor.addEventListener('drop', (event) => event.preventDefault());

    form.addEventListener('reset', () => {
        window.setTimeout(() => syncRichTextEditor(form));
    });

    form.querySelectorAll('[data-editor-command]').forEach((button) => {
        button.addEventListener('pointerdown', (event) => {
            saveSelection();
            event.preventDefault();
        });
        button.addEventListener('click', () => {
            restoreSelection();
            const command = button.dataset.editorCommand;
            const isListCommand = command === 'insertUnorderedList' || command === 'insertOrderedList';
            if (isListCommand && editor.textContent.trim() === '' && !editor.querySelector('ul, ol')) {
                const list = document.createElement(command === 'insertOrderedList' ? 'ol' : 'ul');
                const item = document.createElement('li');
                item.append(document.createElement('br'));
                list.append(item);
                editor.replaceChildren(list);

                const range = document.createRange();
                range.setStart(item, 0);
                range.collapse(true);
                const selection = window.getSelection();
                selection?.removeAllRanges();
                selection?.addRange(range);
            } else {
                document.execCommand(command, false);
            }
            updateRichTextSource(form);
            saveSelection();
        });
    });

    document.addEventListener('selectionchange', saveSelection);
}

function formatFileSize(size) {
    if (size < 1024) {
        return `${size} B`;
    }

    if (size < 1024 * 1024) {
        return `${(size / 1024).toFixed(1)} KB`;
    }

    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}

function initializeFileUpload(form) {
    form.querySelectorAll('[data-file-upload]').forEach((upload) => {
        if (upload.dataset.initialized) {
            return;
        }

        const input = upload.querySelector('[data-file-input]');
        const dropzone = upload.querySelector('[data-file-select]');
        const selected = upload.querySelector('[data-file-selected]');
        upload.dataset.initialized = 'true';

        const renderFile = () => {
            const file = input.files?.[0];
            selected.hidden = !file;
            selected.innerHTML = file ? `
                <span class="material-symbols-outlined" aria-hidden="true">attach_file</span>
                <span class="file-upload__name" title="${escapeHtml(file.name)}">${escapeHtml(file.name)}<small>${formatFileSize(file.size)}</small></span>
                <button type="button" data-file-remove aria-label="Hapus lampiran ${escapeHtml(file.name)}" title="Hapus lampiran">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </button>
            ` : '';
        };

        dropzone.addEventListener('click', () => input.click());
        input.addEventListener('change', renderFile);
        upload.addEventListener('click', (event) => {
            if (event.target.closest('[data-file-remove]')) {
                input.value = '';
                renderFile();
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
        ['dragenter', 'dragover'].forEach((eventName) => {
            upload.addEventListener(eventName, (event) => {
                event.preventDefault();
                upload.classList.add('is-dragging');
            });
        });
        ['dragleave', 'dragend'].forEach((eventName) => {
            upload.addEventListener(eventName, (event) => {
                if (!event.relatedTarget || !upload.contains(event.relatedTarget)) {
                    upload.classList.remove('is-dragging');
                }
            });
        });
        upload.addEventListener('drop', (event) => {
            event.preventDefault();
            upload.classList.remove('is-dragging');
            const file = event.dataTransfer?.files?.[0];
            if (!file) {
                return;
            }

            const transfer = new DataTransfer();
            transfer.items.add(file);
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        form.addEventListener('reset', () => {
            window.setTimeout(renderFile);
        });
        renderFile();
    });
}

function initials(name) {
    return String(name || '?').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
}

function selectedOptions(select) {
    return [...select.options].filter((option) => option.selected);
}

function displayName(option) {
    return option.dataset.name || option.textContent.split(' · ')[0];
}

function renderAssigneePicker(picker) {
    const search = picker.querySelector('[data-assignee-search]');
    const select = picker.querySelector('[data-assignee-options]');
    const selected = picker.querySelector('[data-assignee-selected]');
    const results = picker.querySelector('[data-assignee-results]');
    const query = search.value.trim().toLocaleLowerCase();
    const currentSelection = selectedOptions(select);

    selected.innerHTML = currentSelection.map((option) => `
        <span class="assignee-chip">
            <span class="assignee-chip__avatar" aria-hidden="true">${escapeHtml(initials(displayName(option)))}</span>
            <span class="assignee-chip__name">${escapeHtml(displayName(option))}</span>
            <button type="button" data-assignee-remove="${escapeHtml(option.value)}" aria-label="Hapus ${escapeHtml(displayName(option))} dari penerima">×</button>
        </span>
    `).join('');

    const matches = query
        ? [...select.options].filter((option) => !option.hidden && option.textContent.toLocaleLowerCase().includes(query))
        : [];
    results.innerHTML = matches.length
        ? matches.map((option, index) => `
            <button type="button" class="assignee-picker__option" id="${escapeHtml(results.id)}-option-${escapeHtml(option.value)}" role="option" aria-selected="${option.selected}" aria-current="${index === 0 ? 'true' : 'false'}" data-assignee-option="${escapeHtml(option.value)}">
                <span class="assignee-chip__avatar" aria-hidden="true">${escapeHtml(initials(displayName(option)))}</span>
                <span><strong>${escapeHtml(displayName(option))}</strong><small>${escapeHtml(option.dataset.branch || 'Tanpa cabang')} · ${escapeHtml(option.dataset.division || 'Tanpa divisi')}</small></span>
                <span class="assignee-picker__check" aria-hidden="true">${option.selected ? '✓' : '+'}</span>
            </button>
        `).join('')
        : '<p class="assignee-picker__empty">Tidak ada penerima yang cocok.</p>';
    results.hidden = query.length === 0;
    search.setAttribute('aria-expanded', String(!results.hidden));
    search.removeAttribute('aria-activedescendant');
    if (query && matches.length) {
        search.setAttribute('aria-activedescendant', `${results.id}-option-${matches[0].value}`);
    }
}

export function refreshAssigneePicker(form) {
    const picker = form.querySelector('[data-assignee-picker]');
    if (picker?.dataset.initialized) {
        renderAssigneePicker(picker);
    }
}

function initializeAssigneePicker(form) {
    const picker = form.querySelector('[data-assignee-picker]');
    if (!picker || picker.dataset.initialized) {
        return;
    }

    const search = picker.querySelector('[data-assignee-search]');
    const select = picker.querySelector('[data-assignee-options]');
    picker.dataset.initialized = 'true';
    picker.dataset.required = String(select.required);
    picker.classList.add('is-enhanced');
    select.required = false;
    select.setAttribute('aria-hidden', 'true');
    select.tabIndex = -1;

    search.addEventListener('input', () => {
        search.setCustomValidity('');
        renderAssigneePicker(picker);
    });
    search.addEventListener('keydown', (event) => {
        const options = [...picker.querySelectorAll('[data-assignee-option]')];
        const activeIndex = options.findIndex((option) => option.getAttribute('aria-current') === 'true');
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (options.length === 0) {
                return;
            }
            const direction = event.key === 'ArrowDown' ? 1 : -1;
            const nextIndex = (activeIndex + direction + options.length) % options.length;
            options.forEach((option, index) => option.setAttribute('aria-current', String(index === nextIndex)));
            search.setAttribute('aria-activedescendant', options[nextIndex].id);
        } else if (event.key === 'Enter' && activeIndex >= 0) {
            event.preventDefault();
            options[activeIndex].click();
        } else if (event.key === 'Escape') {
            search.value = '';
            renderAssigneePicker(picker);
        }
    });
    picker.addEventListener('click', (event) => {
        const optionButton = event.target.closest('[data-assignee-option]');
        const removeButton = event.target.closest('[data-assignee-remove]');
        const value = optionButton?.dataset.assigneeOption ?? removeButton?.dataset.assigneeRemove;
        if (value === undefined) {
            return;
        }

        const option = [...select.options].find((item) => item.value === value);
        if (option) {
            option.selected = optionButton ? !option.selected : false;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            search.setCustomValidity('');
        }
    });
    select.addEventListener('change', () => renderAssigneePicker(picker));
    form.addEventListener('submit', (event) => {
        if (picker.dataset.required !== 'true' || picker.hidden) {
            return;
        }

        const hasRecipient = selectedOptions(select).length > 0;
        search.setCustomValidity(hasRecipient ? '' : 'Pilih setidaknya satu penerima task.');
        if (!hasRecipient) {
            event.preventDefault();
            search.reportValidity();
        }
    }, true);
    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            search.value = '';
            renderAssigneePicker(picker);
        });
    });

    renderAssigneePicker(picker);
}

export function initializeTaskFormEnhancements() {
    document.querySelectorAll('[data-task-form]').forEach((form) => {
        initializeRichTextEditor(form);
        initializeFileUpload(form);
        initializeAssigneePicker(form);

        form.querySelectorAll('[data-priority-select]').forEach((container) => {
            const select = container.querySelector('select');
            const updateIndicator = () => {
                container.dataset.priority = select.value;
            };
            updateIndicator();
            select.addEventListener('change', updateIndicator);
        });
    });

    document.addEventListener('click', (event) => {
        document.querySelectorAll('[data-assignee-picker]').forEach((picker) => {
            if (!picker.contains(event.target)) {
                const search = picker.querySelector('[data-assignee-search]');
                search.value = '';
                renderAssigneePicker(picker);
            }
        });
    });
}

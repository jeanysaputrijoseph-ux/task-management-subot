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
        const error = upload.querySelector('[data-file-error]');
        const maxFileSize = Number(input.dataset.maxSize);
        upload.dataset.initialized = 'true';

        const renderFile = () => {
            const file = input.files?.[0];
            const exceedsMaxSize = file && file.size > maxFileSize;
            selected.hidden = !file;
            selected.innerHTML = file ? `
                <span class="material-symbols-outlined" aria-hidden="true">attach_file</span>
                <span class="file-upload__name" title="${escapeHtml(file.name)}">${escapeHtml(file.name)}<small>${formatFileSize(file.size)}</small></span>
                <button type="button" data-file-remove aria-label="Hapus lampiran ${escapeHtml(file.name)}" title="Hapus lampiran">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </button>
            ` : '';
            if (error) {
                error.textContent = exceedsMaxSize ? 'Ukuran lampiran maksimal 5 MB.' : '';
                error.hidden = !exceedsMaxSize;
            }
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
    return String(name || '?').trim().charAt(0).toUpperCase() || '?';
}

function assigneeAvatar(option) {
    const photoUrl = option.dataset.photoUrl;
    const avatarClass = 'profile-avatar assignee-picker__avatar';

    return photoUrl
        ? `<img class="${avatarClass} profile-avatar--image" src="${escapeHtml(photoUrl)}" alt="">`
        : `<span class="${avatarClass}" aria-hidden="true">${escapeHtml(initials(displayName(option)))}</span>`;
}

function selectedOptions(select) {
    return [...select.options].filter((option) => option.selected);
}

function displayName(option) {
    return option.dataset.name || option.textContent.split(' · ')[0];
}

function renderAssigneePicker(picker, { loading = false, message = null } = {}) {
    const search = picker.querySelector('[data-assignee-search]');
    const select = picker.querySelector('[data-assignee-options]');
    const selected = picker.querySelector('[data-assignee-selected]');
    const results = picker.querySelector('[data-assignee-results]');
    const currentSelection = selectedOptions(select);

    selected.innerHTML = currentSelection.map((option) => `
        <span class="assignee-chip" title="${escapeHtml(option.dataset.username ? `@${option.dataset.username}` : displayName(option))}">
            ${assigneeAvatar(option)}
            <span class="assignee-chip__name">${escapeHtml(displayName(option))}</span>
            <button type="button" data-assignee-remove="${escapeHtml(option.value)}" aria-label="Hapus ${escapeHtml(displayName(option))} dari penerima">×</button>
        </span>
    `).join('');

    const matches = [...select.options].filter((option) => option.dataset.searchResult === 'true');
    results.innerHTML = loading
        ? '<p class="assignee-picker__empty assignee-picker__loading" role="status">Mencari penerima…</p>'
        : message
            ? `<p class="assignee-picker__empty" role="alert">${escapeHtml(message)}</p>`
            : matches.length
                ? matches.map((option) => `
            <button type="button" class="assignee-picker__option" id="${escapeHtml(results.id)}-option-${escapeHtml(option.value)}" role="option" aria-selected="${option.selected}" aria-current="false" data-assignee-option="${escapeHtml(option.value)}">
                ${assigneeAvatar(option)}
                <span class="assignee-picker__identity">
                    <strong>${escapeHtml(displayName(option))}</strong>
                    <small>${escapeHtml(option.dataset.username ? `@${option.dataset.username}` : 'Nama pengguna belum diatur')}</small>
                    <small>${escapeHtml(option.dataset.branch || 'Tanpa cabang')} · ${escapeHtml(option.dataset.division || 'Tanpa divisi')}</small>
                </span>
                <span class="assignee-picker__check" aria-hidden="true">${option.selected ? '✓' : '+'}</span>
            </button>
        `).join('')
                : '<p class="assignee-picker__empty">Tidak ada penerima yang cocok.</p>';
    results.hidden = search.value.trim().length === 0;
    search.setAttribute('aria-expanded', String(!results.hidden));
    search.removeAttribute('aria-activedescendant');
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
    let searchTimeout = null;
    let searchRequest = null;
    let searchSequence = 0;
    picker.dataset.initialized = 'true';
    picker.dataset.required = String(select.required);
    picker.classList.add('is-enhanced');
    select.required = false;
    select.setAttribute('aria-hidden', 'true');
    select.tabIndex = -1;

    const clearSearchResults = () => {
        [...select.options].forEach((option) => {
            option.dataset.searchResult = 'false';
            if (!option.selected) {
                option.remove();
            }
        });
    };
    const cancelSearch = () => {
        window.clearTimeout(searchTimeout);
        searchRequest?.abort();
        searchRequest = null;
        searchSequence += 1;
    };
    const loadAssignees = async (query, sequence) => {
        searchRequest = new AbortController();
        try {
            const url = new URL(picker.dataset.assigneeSearchUrl, window.location.origin);
            url.searchParams.set('q', query);
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: searchRequest.signal,
            });
            if (!response.ok) {
                throw new Error(`Pencarian penerima gagal (HTTP ${response.status}).`);
            }

            const payload = await response.json();
            if (sequence !== searchSequence) {
                return;
            }

            clearSearchResults();
            payload.assignees.forEach((assignee) => {
                const id = String(assignee.id);
                let option = [...select.options].find((item) => item.value === id);
                const label = `${assignee.name} · ${assignee.branch?.name ?? 'Tanpa cabang'} · ${assignee.division?.name ?? 'Tanpa divisi'}`;
                if (!option) {
                    option = new Option(label, id);
                    select.add(option);
                } else {
                    option.textContent = label;
                }
                option.dataset.name = assignee.name;
                option.dataset.username = assignee.username ?? '';
                option.dataset.photoUrl = assignee.profile_photo_url ?? '';
                option.dataset.branch = assignee.branch?.name ?? 'Tanpa cabang';
                option.dataset.division = assignee.division?.name ?? 'Tanpa divisi';
                option.dataset.searchResult = 'true';
            });
            renderAssigneePicker(picker);
        } catch (error) {
            if (error.name === 'AbortError' || sequence !== searchSequence) {
                return;
            }

            renderAssigneePicker(picker, { message: 'Pencarian gagal. Silakan coba lagi.' });
            console.error(error);
        } finally {
            if (sequence === searchSequence) {
                searchRequest = null;
            }
        }
    };
    search.addEventListener('input', () => {
        search.setCustomValidity('');
        cancelSearch();
        clearSearchResults();
        const query = search.value.trim();
        if (!query) {
            renderAssigneePicker(picker);
            return;
        }

        const sequence = searchSequence;
        renderAssigneePicker(picker, { loading: true });
        searchTimeout = window.setTimeout(() => loadAssignees(query, sequence), 250);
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
            const nextIndex = activeIndex < 0
                ? (event.key === 'ArrowDown' ? 0 : options.length - 1)
                : (activeIndex + direction + options.length) % options.length;
            options.forEach((option, index) => option.setAttribute('aria-current', String(index === nextIndex)));
            search.setAttribute('aria-activedescendant', options[nextIndex].id);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (activeIndex >= 0) {
                options[activeIndex].click();
            }
        } else if (event.key === 'Escape') {
            search.value = '';
            search.dispatchEvent(new Event('input', { bubbles: true }));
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
        search.setCustomValidity(hasRecipient ? '' : 'Pilih setidaknya satu penerima tugas.');
        if (!hasRecipient) {
            event.preventDefault();
            search.reportValidity();
        }
    }, true);
    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            search.value = '';
            search.dispatchEvent(new Event('input', { bubbles: true }));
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
            if (!event.composedPath().includes(picker)) {
                const search = picker.querySelector('[data-assignee-search]');
                search.value = '';
                search.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
    });
}

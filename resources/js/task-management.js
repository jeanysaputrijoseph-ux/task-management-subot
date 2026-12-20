import { refreshAssigneePicker, syncRichTextEditor } from './task-form.js';

const root = document.querySelector('[data-task-management]');

if (root) {
    let taskStatusCatalog = [
        { value: 'todo', label: 'Belum Dikerjakan', color: '#64748b' },
        { value: 'in_progress', label: 'Sedang Dikerjakan', color: '#2563eb' },
        { value: 'completed', label: 'Selesai', color: '#16a34a' },
    ];
    const taskPriorityCatalog = [
        { value: 'low', label: 'Rendah' },
        { value: 'medium', label: 'Sedang' },
        { value: 'high', label: 'Tinggi' },
    ];
    const requestedParameters = new URLSearchParams(window.location.search);
    const requestedStatus = requestedParameters.get('status');
    const availableStatusTabs = new Set([...root.querySelectorAll('[data-status-tab]')].map((tab) => tab.dataset.statusTab));
    const initialStatus = availableStatusTabs.has(requestedStatus)
        ? requestedStatus
        : 'all';
    const currentUser = {
        id: root.dataset.currentUserId,
        name: root.dataset.currentUserName,
        role: root.dataset.currentUserRole,
        branchId: root.dataset.currentBranchId,
    };
    const isSuperAdmin = currentUser.role === 'super_admin';
    const state = {
        tasks: [],
        total: 0,
        page: 1,
        pageSize: 6,
        lastPage: 1,
        metrics: { all: 0, todo: 0, in_progress: 0, completed: 0, overdue: 0 },
        catalogs: { branches: [], divisions: [], assignees: [], statuses: [] },
        requestSequence: 0,
        formMode: 'create',
        editingTaskId: null,
        selectedTaskId: null,
        deepLink: {
            taskId: requestedParameters.get('task'),
            commentId: requestedParameters.get('comment'),
        },
        editingCommentId: null,
        editingAssignmentId: null,
        pendingDelete: null,
        filters: {
            search: '',
            status: initialStatus,
            branch: 'all',
            division: 'all',
            assignee: 'all',
            personal: new URLSearchParams(window.location.search).get('personal') === '1',
            deadline: 'all',
            priority: 'all',
            start: '',
            end: '',
        },
    };
    const elements = {
        form: document.querySelector('#task-form'),
        formDialog: document.querySelector('#create-task-dialog'),
        detailDialog: document.querySelector('#task-detail-dialog'),
        confirmDialog: document.querySelector('#task-confirm-dialog'),
        feedback: document.querySelector('#task-feedback'),
        loading: document.querySelector('#task-loading'),
        tableBody: document.querySelector('#task-table-body'),
        mobileList: document.querySelector('#task-mobile-list'),
        empty: document.querySelector('#task-empty'),
        resultSummary: document.querySelector('#task-result-summary'),
        activeFilters: document.querySelector('#task-active-filters'),
        pagination: document.querySelector('#task-pagination'),
        paginationSummary: document.querySelector('#task-page-summary'),
        paginationButtons: document.querySelector('#task-pagination-buttons'),
    };

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        })[character]);
    }

    function safeStatusColor(color) {
        return typeof color === 'string' && /^#[\da-f]{6}$/i.test(color)
            ? color
            : null;
    }

    function displayStatus(task) {
        if (task.status === 'completed' || !task.dueAt) {
            return task.status;
        }

        return new Date(task.dueAt).getTime() < Date.now() ? 'overdue' : 'in_progress';
    }

    function statusLabel(status) {
        if (status === 'overdue') {
            return 'Terlambat';
        }

        return taskStatusCatalog.find((option) => option.value === status)?.label ?? status;
    }

    function statusOptions(selectedStatus) {
        return taskStatusCatalog.map((option) => `
            <option value="${escapeHtml(option.value)}" ${option.value === selectedStatus ? 'selected' : ''}>
                ${escapeHtml(option.label)}
            </option>
        `).join('');
    }

    function formatDate(value, includeTime = false) {
        if (!value) {
            return 'Tanpa tenggat';
        }

        return new Intl.DateTimeFormat('id-ID', includeTime
            ? { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }
            : { day: '2-digit', month: 'short', year: 'numeric' },
        ).format(new Date(value));
    }

    function dateTimeInputValue(value) {
        if (!value) {
            return '';
        }

        const date = new Date(value);
        const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);

        return local.toISOString().slice(0, 16);
    }

    function initials(name) {
        return String(name || '?').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
    }

    function isTaskOverdue(task) {
        return displayStatus(task) === 'overdue';
    }

    function canManageTask(task) {
        return isSuperAdmin;
    }

    function taskById(taskId) {
        return state.tasks.find((task) => String(task.id) === String(taskId));
    }

    function populateSelect(select, options, firstLabel = null) {
        if (!select) {
            return;
        }

        const firstOption = firstLabel
            ? `<option value="">${escapeHtml(firstLabel)}</option>`
            : '';
        select.innerHTML = firstOption + options.map((option) => `
            <option value="${escapeHtml(option.value)}">${escapeHtml(option.label)}</option>
        `).join('');
    }

    function catalogOptions(items, valueKey, labelKey) {
        return items.map((item) => ({
            value: item[valueKey],
            label: item[labelKey],
        }));
    }

    function initializeControls() {
        const selectedBranch = state.filters.branch;
        const selectedDivision = state.filters.division;
        const selectedAssignee = state.filters.assignee;
        const selectedInitialStatus = elements.form.elements.status?.value || 'todo';
        taskStatusCatalog = (state.catalogs.statuses ?? []).map((status) => ({
            value: status.slug,
            label: status.name,
            progress: status.progress,
            color: status.color,
        }));
        const branchFilter = document.querySelector('#task-filter-branch');
        if (branchFilter) {
            populateSelect(branchFilter, catalogOptions(state.catalogs.branches, 'id', 'name'), 'Semua Cabang');
            branchFilter.value = selectedBranch === 'all' ? '' : selectedBranch;
        }
        const divisionFilter = document.querySelector('#task-filter-division');
        if (divisionFilter) {
            populateSelect(divisionFilter, catalogOptions(state.catalogs.divisions, 'id', 'name'), 'Semua Divisi');
            divisionFilter.value = selectedDivision === 'all' ? '' : selectedDivision;
        }
        populateSelect(document.querySelector('#task-filter-assignee'), catalogOptions(state.catalogs.assignees, 'id', 'name'), 'Semua PIC');
        const initialStatusSelect = elements.form.elements.status;
        if (initialStatusSelect) {
            initialStatusSelect.innerHTML = state.catalogs.statuses.map((status) => `
                <option value="${escapeHtml(status.slug)}">${escapeHtml(status.name)}</option>
            `).join('');
            initialStatusSelect.value = state.catalogs.statuses.some((status) => status.slug === selectedInitialStatus)
                ? selectedInitialStatus
                : state.catalogs.statuses[0]?.slug ?? '';
        }
        document.querySelector('#task-filter-assignee').value = selectedAssignee === 'all' ? '' : selectedAssignee;
    }

    function queryParameters(includePagination = true) {
        const parameters = new URLSearchParams();
        const values = {
            q: state.filters.search.trim(),
            task: state.deepLink?.taskId ?? '',
            status: state.filters.status,
            branch: state.filters.branch,
            division: state.filters.division,
            assignee: state.filters.assignee,
            personal: state.filters.personal ? 1 : '',
            deadline: state.filters.deadline,
            priority: state.filters.priority,
            start: state.filters.start,
            end: state.filters.end,
        };

        Object.entries(values).forEach(([key, value]) => {
            if (value && value !== 'all') {
                parameters.set(key, value);
            }
        });
        if (includePagination) {
            parameters.set('page', String(state.page));
            parameters.set('per_page', String(state.pageSize));
        }

        return parameters;
    }

    async function apiRequest(url, { method = 'GET', body } = {}) {
        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        };
        const options = { method, headers, credentials: 'same-origin' };
        if (body !== undefined) {
            if (body instanceof FormData) {
                options.body = body;
            } else {
                headers['Content-Type'] = 'application/json';
                options.body = JSON.stringify(body);
            }
        }

        const response = await fetch(url, options);
        const payload = await response.json();
        if (!response.ok) {
            const validationErrors = Object.values(payload.errors ?? {}).flat();
            throw new Error(validationErrors.join(' ') || payload.message || 'Permintaan tidak dapat diproses.');
        }

        return payload;
    }

    async function loadTasks() {
        const requestSequence = ++state.requestSequence;
        const parameters = queryParameters();
        elements.loading.hidden = false;
        elements.empty.hidden = true;

        try {
            const payload = await apiRequest(`${root.dataset.dataUrl}?${parameters}`);
            if (requestSequence !== state.requestSequence) {
                return;
            }

            state.tasks = payload.tasks;
            state.total = payload.meta.total;
            state.page = payload.meta.current_page;
            state.pageSize = payload.meta.per_page;
            state.lastPage = payload.meta.last_page;
            state.metrics = payload.metrics;
            state.catalogs = payload.catalogs;
            initializeControls();
            render();
            if (state.deepLink?.taskId) {
                const { taskId, commentId } = state.deepLink;
                state.deepLink = null;
                const task = taskById(taskId);
                const url = new URL(window.location.href);
                url.searchParams.delete('task');
                url.searchParams.delete('comment');
                window.history.replaceState({}, '', url);

                if (task) {
                    openTaskDetails(task, commentId);
                } else {
                    notify('Tugas tidak tersedia atau Anda tidak memiliki akses.', 'error');
                }
            }
        } catch (error) {
            if (requestSequence !== state.requestSequence) {
                return;
            }
            elements.loading.hidden = true;
            elements.tableBody.innerHTML = '';
            elements.mobileList.innerHTML = '';
            elements.empty.hidden = true;
            notify(error.message, 'error');
        }
    }

    function priorityLabel(priority) {
        return taskPriorityCatalog.find((option) => option.value === priority)?.label ?? 'Rendah';
    }

    function renderStatusBadge(task) {
        const status = displayStatus(task);
        const label = status === 'overdue' ? statusLabel(status) : task.statusName || statusLabel(status);
        const color = status === 'overdue' ? null : safeStatusColor(task.statusColor);
        const coloredClass = color ? ' task-status-badge--colored' : '';
        const colorStyle = color ? ` style="--status-color: ${color}"` : '';

        return `<span class="task-status-badge task-status-badge--${escapeHtml(status)}${coloredClass}"${colorStyle}><span aria-hidden="true"></span>${escapeHtml(label)}</span>`;
    }

    function renderActionMenu(task) {
        return `
            <details class="task-actions-menu">
                <summary aria-label="Aksi untuk ${escapeHtml(task.id)}" title="Aksi tugas">
                    <span class="material-symbols-outlined" aria-hidden="true">more_vert</span>
                </summary>
                <div class="task-actions-menu__items">
                    <button type="button" data-task-action="view" data-task-id="${escapeHtml(task.id)}">Lihat detail</button>
                    ${canManageTask(task) ? `<button type="button" data-task-action="edit" data-task-id="${escapeHtml(task.id)}">Ubah tugas</button><button type="button" class="is-danger" data-task-action="delete" data-task-id="${escapeHtml(task.id)}">Hapus tugas</button>` : ''}
                </div>
            </details>
        `;
    }

    function renderTaskRowActions(task) {
        return `
            <div class="task-row-actions">
                <button class="button button--slate" type="button" data-task-action="view" data-task-id="${escapeHtml(task.id)}">Lihat detail</button>
                ${canManageTask(task) ? `<button class="button button--primary-blue" type="button" data-task-action="edit" data-task-id="${escapeHtml(task.id)}">Ubah tugas</button><button class="button button--danger" type="button" data-task-action="delete" data-task-id="${escapeHtml(task.id)}">Hapus tugas</button>` : ''}
            </div>
        `;
    }

    function renderStatusControl(task) {
        const activeAssignments = task.assignees.filter((assignment) => assignment.lifecycleStatus === 'active');
        if (activeAssignments.length === 0) {
            return renderStatusBadge(task);
        }

        const assignmentControls = activeAssignments.map((assignment) => {
            const color = safeStatusColor(assignment.statusColor);
            const coloredClass = color ? ' task-inline-status--colored' : '';
            const colorStyle = color ? ` style="--status-color: ${color}"` : '';
            const assigneeLabel = activeAssignments.length > 1
                ? `<span class="task-inline-status__assignee">${escapeHtml(assignment.name)}</span>`
                : '';

            return `
                <label class="task-inline-status-field">
                    ${assigneeLabel}
                    <select class="task-inline-status${coloredClass}"${colorStyle} aria-label="Status ${escapeHtml(task.code)} - ${escapeHtml(assignment.name)}" data-task-status="${escapeHtml(task.id)}" data-assignment-id="${escapeHtml(assignment.id)}">
                        ${statusOptions(assignment.status)}
                    </select>
                </label>
            `;
        }).join('');

        return `
            <div class="task-inline-status-list">
                ${assignmentControls}
                ${isTaskOverdue(task) ? renderStatusBadge(task) : ''}
            </div>
        `;
    }

    function renderTaskRow(task) {
        return `
            <tr>
                <th scope="row">
                    <button class="task-title-link" type="button" data-task-action="view" data-task-id="${escapeHtml(task.id)}">${escapeHtml(task.code)} ${escapeHtml(task.title)}</button>
                    <small>${escapeHtml(task.descriptionText ?? '')}</small>
                </th>
                <td><span class="task-assignee"><span class="task-avatar">${escapeHtml(initials(task.assigneeName))}</span><span><strong>${escapeHtml(task.assigneeName)}</strong><small>${task.assignees.length} penerima</small></span></span></td>
                <td>${escapeHtml(task.branchName)}</td>
                <td>${escapeHtml(task.division)}</td>
                <td><span class="${isTaskOverdue(task) ? 'task-deadline task-deadline--late' : 'task-deadline'}">${escapeHtml(formatDate(task.dueAt, true))}</span></td>
                <td><span class="task-priority task-priority--${escapeHtml(task.priority)}">${escapeHtml(priorityLabel(task.priority))}</span></td>
                <td>${renderStatusControl(task)}</td>
                <td>${renderTaskRowActions(task)}</td>
            </tr>
        `;
    }

    function renderTaskCard(task) {
        return `
            <article class="task-mobile-card">
                <div class="task-mobile-card__top">
                    <span class="task-mobile-card__code">${escapeHtml(task.code)}</span>
                    ${renderStatusBadge(task)}
                    ${renderActionMenu(task)}
                </div>
                <button class="task-mobile-card__title" type="button" data-task-action="view" data-task-id="${escapeHtml(task.id)}">${escapeHtml(task.title)}</button>
                <p class="task-mobile-card__description">${escapeHtml(task.descriptionText ?? '')}</p>
                <div class="task-mobile-card__organization">
                    <span class="material-symbols-outlined" aria-hidden="true">domain</span>
                    ${escapeHtml(task.branchName)} <span aria-hidden="true">·</span> ${escapeHtml(task.division)}
                </div>
                <div class="task-mobile-card__assignee">
                    <span class="task-avatar">${escapeHtml(initials(task.assigneeName))}</span>
                    <span><strong>${escapeHtml(task.assigneeName)}</strong><small>${task.assignees.length} penerima</small></span>
                </div>
                <div class="task-mobile-card__footer">
                    <span class="${isTaskOverdue(task) ? 'task-deadline task-deadline--late' : 'task-deadline'}">
                        <span class="material-symbols-outlined" aria-hidden="true">calendar_today</span>${escapeHtml(formatDate(task.dueAt))}
                    </span>
                    <span class="task-priority task-priority--${escapeHtml(task.priority)}">${escapeHtml(priorityLabel(task.priority))}</span>
                </div>
                <div class="task-mobile-card__actions">
                    ${renderStatusBadge(task)}
                    <button class="button button--subtle" type="button" data-task-action="view" data-task-id="${escapeHtml(task.id)}">
                        <span class="material-symbols-outlined" aria-hidden="true">forum</span> Detail &amp; Diskusi (${task.comments.length})
                    </button>
                </div>
            </article>
        `;
    }

    function renderPagination(count, pageCount) {
        const start = count === 0 ? 0 : (state.page - 1) * state.pageSize + 1;
        const end = Math.min(state.page * state.pageSize, count);
        elements.paginationSummary.textContent = `${start}–${end} dari ${count} tugas`;
        elements.pagination.hidden = false;

        const visiblePages = new Set([1, pageCount]);
        for (let page = Math.max(1, state.page - 1); page <= Math.min(pageCount, state.page + 1); page += 1) {
            visiblePages.add(page);
        }

        const pageButtons = [...visiblePages].sort((first, second) => first - second).map((page, index, pages) => {
            const previousPage = pages[index - 1];
            const ellipsis = previousPage && page - previousPage > 1
                ? '<span class="task-pagination__ellipsis" aria-hidden="true">…</span>'
                : '';

            return `${ellipsis}
                <button type="button" data-page="${page}" aria-label="Halaman ${page}" ${page === state.page ? 'aria-current="page"' : ''}>
                    ${page}
                </button>
            `;
        }).join('');

        elements.paginationButtons.innerHTML = `
            <button type="button" data-page="${Math.max(1, state.page - 1)}" aria-label="Halaman sebelumnya" ${state.page === 1 ? 'disabled' : ''}>
                <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
            </button>
            ${pageButtons}
            <button type="button" data-page="${Math.min(pageCount, state.page + 1)}" aria-label="Halaman berikutnya" ${state.page === pageCount ? 'disabled' : ''}>
                <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
            </button>
        `;
    }

    function renderMetrics() {
        Object.entries(state.metrics).filter(([key]) => key !== 'overdue').forEach(([key, value]) => {
            const target = document.querySelector(`[data-kpi-value="${key}"]`);
            if (target) {
                target.textContent = String(value);
            }
        });

        const overdueTarget = document.querySelector('[data-overdue-count]');
        overdueTarget.textContent = String(state.metrics.overdue);
        document.querySelector('#task-overdue-banner').hidden = state.metrics.overdue === 0;
    }

    function renderActiveFilters() {
        const active = [];
        if (state.filters.search) active.push(`Cari: ${state.filters.search}`);
        if (state.filters.status !== 'all') active.push(statusLabel(state.filters.status));
        if (state.filters.branch !== 'all') active.push(state.catalogs.branches.find((branch) => String(branch.id) === state.filters.branch)?.name ?? 'Cabang');
        if (state.filters.division !== 'all') active.push(state.catalogs.divisions.find((division) => String(division.id) === state.filters.division)?.name ?? 'Divisi');
        if (state.filters.assignee !== 'all') active.push(state.catalogs.assignees.find((person) => String(person.id) === state.filters.assignee)?.name ?? 'PIC');
        if (state.filters.personal) active.push('Tugas Pribadi');
        if (state.filters.deadline !== 'all') active.push(document.querySelector('#task-filter-deadline').selectedOptions[0].textContent);
        if (state.filters.priority !== 'all') active.push(document.querySelector('#task-filter-priority').selectedOptions[0].textContent);
        if (state.filters.start) active.push(`Dari ${state.filters.start}`);
        if (state.filters.end) active.push(`Sampai ${state.filters.end}`);

        elements.activeFilters.textContent = active.length ? active.join(' · ') : 'Semua tugas';
    }

    function render() {
        elements.loading.hidden = true;
        elements.tableBody.innerHTML = state.tasks.map(renderTaskRow).join('');
        elements.mobileList.innerHTML = state.tasks.map(renderTaskCard).join('');
        elements.empty.hidden = state.total > 0;
        if (state.total === 0) {
            const hasAnyTasks = state.metrics.all > 0;
            const canCreateTask = isSuperAdmin || (currentUser.role === 'branch_admin' && currentUser.branchId) || currentUser.role === 'staff';
            elements.empty.innerHTML = hasAnyTasks
                ? `
                    <span class="material-symbols-outlined" aria-hidden="true">search_off</span>
                    <strong>Tidak ada tugas yang cocok.</strong>
                    <span>Ubah filter atau atur ulang untuk melihat semua tugas.</span>
                `
                : `
                    <span class="material-symbols-outlined task-empty__illustration" aria-hidden="true">description</span>
                    <strong>Belum ada tugas yang dibuat</strong>
                    <span>Buat tugas pertama untuk mulai mengelola pekerjaan tim.</span>
                    ${canCreateTask ? `
                        <button class="button button--orange task-page__create-button" type="button" data-action="open-task-form">
                            <span class="material-symbols-outlined" aria-hidden="true">add_task</span>
                            Buat Tugas Baru
                        </button>
                    ` : ''}
                `;
            elements.empty.classList.toggle('task-empty--first-task', !hasAnyTasks);
        }
        elements.resultSummary.textContent = `Menampilkan ${state.tasks.length} dari ${state.total} tugas`;
        renderPagination(state.total, state.lastPage);
        renderMetrics();
        renderActiveFilters();

        document.querySelectorAll('[data-status-tab]').forEach((tab) => {
            const active = tab.dataset.statusTab === state.filters.status;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-pressed', String(active));
        });
    }

    function notify(message, type = 'success') {
        elements.feedback.textContent = message;
        elements.feedback.dataset.type = type;
        elements.feedback.hidden = false;
        window.clearTimeout(notify.timeout);
        notify.timeout = window.setTimeout(() => {
            elements.feedback.hidden = true;
        }, 4000);
    }

    function setStatusFilter(status) {
        state.filters.status = status;
        state.page = 1;
        loadTasks();
    }

    function openTaskForm(task = null) {
        if (task && !canManageTask(task)) {
            notify('Anda tidak memiliki izin untuk mengubah tugas ini.', 'error');
            return;
        }

        state.formMode = task ? 'edit' : 'create';
        state.editingTaskId = task?.id ?? null;
        elements.form.reset();
        document.querySelector('#task-form-error').hidden = true;
        document.querySelector('#task-form-title').textContent = task ? 'Ubah Tugas' : 'Buat Tugas Baru';
        document.querySelector('#task-form-submit').textContent = task ? 'Simpan Perubahan' : 'Simpan Tugas';
        const searchInput = elements.form.querySelector('#task-assignee-search');
        if (searchInput) {
            searchInput.value = '';
        }
        const recipientField = elements.form.querySelector('[name="assignee_ids[]"]')?.closest('.form-field');
        if (recipientField) {
            recipientField.hidden = Boolean(task);
        }
        const attachmentField = elements.form.elements.attachment?.closest('.form-field');
        if (attachmentField) {
            attachmentField.hidden = Boolean(task);
            elements.form.elements.attachment.disabled = Boolean(task);
        }

        if (task) {
            elements.form.elements.title.value = task.title;
            elements.form.elements.description.value = task.description ?? '';
            elements.form.elements.attachment_url.value = task.attachmentUrl ?? '';
            syncRichTextEditor(elements.form);
            elements.form.elements.due_at.value = dateTimeInputValue(task.dueAt);
            elements.form.elements.priority.value = task.priority;
            elements.form.elements.status.closest('.form-field').hidden = true;
            elements.form.elements.due_at.min = '';
        } else {
            elements.form.elements.priority.value = 'low';
            elements.form.elements.status.value = taskStatusCatalog[0]?.value ?? '';
            elements.form.elements.status.closest('.form-field').hidden = false;
            const now = new Date(Date.now() + 60_000);
            elements.form.elements.due_at.min = dateTimeInputValue(now.toISOString());
        }
        elements.form.elements.priority.dispatchEvent(new Event('change', { bubbles: true }));
        syncRichTextEditor(elements.form);
        refreshAssigneePicker(elements.form);

        if (!elements.formDialog.open) {
            elements.formDialog.showModal();
        }
        elements.form.elements.title.focus();
    }

    async function submitTaskForm(event) {
        event.preventDefault();
        const form = elements.form;
        const error = document.querySelector('#task-form-error');

        error.hidden = true;
        if (!form.reportValidity()) {
            return;
        }

        if (!form.elements.title.value.trim()) {
            error.textContent = 'Judul tugas wajib diisi.';
            error.hidden = false;
            return;
        }

        const attachment = form.elements.attachment?.files?.[0];
        const maxAttachmentSize = Number(form.elements.attachment?.dataset.maxSize);
        if (attachment && attachment.size > maxAttachmentSize) {
            const attachmentError = form.querySelector('[data-file-error]');
            attachmentError.textContent = 'Ukuran lampiran maksimal 5 MB.';
            attachmentError.hidden = false;
            return;
        }

        const submitButton = document.querySelector('#task-form-submit');
        submitButton.disabled = true;
        try {
            const isEditing = state.formMode === 'edit';
            const url = isEditing
                ? `${root.dataset.baseUrl}/${state.editingTaskId}`
                : root.dataset.baseUrl;
            const taskData = isEditing
                ? {
                    title: form.elements.title.value.trim(),
                    description: form.elements.description.value.trim(),
                    attachment_url: form.elements.attachment_url.value.trim() || null,
                    due_at: form.elements.due_at.value,
                    priority: form.elements.priority.value,
                }
                : new FormData(form);
            const result = await apiRequest(url, {
                method: isEditing ? 'PATCH' : 'POST',
                body: taskData,
            });
            elements.formDialog.close();
            state.page = 1;
            notify(result.message);
            await loadTasks();
        } catch (requestError) {
            error.textContent = requestError.message;
            error.hidden = false;
        } finally {
            submitButton.disabled = false;
        }

    }

    function renderComment(comment) {
        const canEdit = String(comment.authorId) === String(currentUser.id) || isSuperAdmin || currentUser.role === 'branch_admin';

        return `
            <article class="task-comment" data-task-comment-id="${escapeHtml(comment.id)}" tabindex="-1">
                <div class="task-comment__avatar">${escapeHtml(initials(comment.authorName))}</div>
                <div class="task-comment__body">
                    <div class="task-comment__meta"><strong>${escapeHtml(comment.authorName)}</strong><span>${escapeHtml(comment.role)}</span><time datetime="${escapeHtml(comment.createdAt)}">${escapeHtml(formatDate(comment.createdAt, true))}</time></div>
                    <p>${escapeHtml(comment.text)}</p>
                    ${canEdit ? `<div class="task-comment__actions"><button type="button" data-comment-action="edit" data-comment-id="${escapeHtml(comment.id)}">Ubah</button><button type="button" class="is-danger" data-comment-action="delete" data-comment-id="${escapeHtml(comment.id)}">Hapus</button></div>` : ''}
                </div>
            </article>
        `;
    }

    function assignmentCompletionStatus(assignment) {
        if ((assignment.progress !== 'completed' && assignment.status !== 'completed')
            || !assignment.completedAt
            || !assignment.completionDeadlineAt) {
            return null;
        }

        const completedAt = new Date(assignment.completedAt).getTime();
        const deadlineAt = new Date(assignment.completionDeadlineAt).getTime();
        if (!Number.isFinite(completedAt) || !Number.isFinite(deadlineAt)) {
            return null;
        }

        return completedAt <= deadlineAt ? 'on-time' : 'late';
    }

    function taskDeadlineStatus(task, activeAssignments, completedCount) {
        const dueDate = task.dueAt ? new Date(task.dueAt) : null;
        if (!dueDate || !Number.isFinite(dueDate.getTime())) {
            return { state: 'none', label: 'Tanpa tenggat' };
        }

        const isCompleted = task.status === 'completed'
            || (activeAssignments.length > 0 && completedCount === activeAssignments.length);
        if (isCompleted) {
            const completionStatuses = activeAssignments
                .map(assignmentCompletionStatus)
                .filter(Boolean);

            if (completionStatuses.includes('late')) {
                return { state: 'completed-late', label: 'Selesai terlambat' };
            }
            if (activeAssignments.length > 0 && completionStatuses.length === activeAssignments.length) {
                return { state: 'completed-on-time', label: 'Selesai tepat waktu' };
            }

            return { state: 'completed', label: 'Selesai' };
        }

        const today = new Date();
        const dueDay = new Date(dueDate.getFullYear(), dueDate.getMonth(), dueDate.getDate()).getTime();
        const todayDay = new Date(today.getFullYear(), today.getMonth(), today.getDate()).getTime();
        if (dueDay < todayDay) {
            return { state: 'overdue', label: 'Terlambat' };
        }
        if (dueDay === todayDay) {
            return { state: 'today', label: 'Tenggat hari ini' };
        }

        return { state: 'upcoming', label: 'Dalam tenggat' };
    }

    function renderTaskDetails(task) {
        const expandedAssignmentIds = new Set([...document.querySelectorAll('#task-detail-content .task-assignment[open]')]
            .map((assignment) => assignment.dataset.assignmentId));
        document.querySelector('#task-detail-code').textContent = task.code;
        document.querySelector('#task-detail-title').textContent = task.title;
        document.querySelector('#task-detail-badges').innerHTML = `
            ${renderStatusBadge(task)}
            <span class="task-priority task-priority--${escapeHtml(task.priority)}">${escapeHtml(priorityLabel(task.priority))}</span>
        `;
        document.querySelector('#task-detail-actions').innerHTML = canManageTask(task) ? `
            <button class="button button--primary-blue task-detail-header-action" type="button" data-task-action="edit" data-task-id="${escapeHtml(task.id)}" aria-label="Ubah tugas" title="Ubah tugas">
                <span class="material-symbols-outlined" aria-hidden="true">edit</span>
            </button>
            <button class="button button--danger task-detail-header-action" type="button" data-task-action="delete" data-task-id="${escapeHtml(task.id)}" aria-label="Hapus tugas" title="Hapus tugas">
                <span class="material-symbols-outlined" aria-hidden="true">delete</span>
            </button>
        ` : '';
        const activeAssignments = task.assignees.filter((assignment) => assignment.lifecycleStatus === 'active');
        const completedAssignments = activeAssignments.filter((assignment) => assignment.progress === 'completed' || assignment.status === 'completed');
        const completedCount = completedAssignments.length;
        const progressPercentage = activeAssignments.length > 0
            ? Math.round((completedCount / activeAssignments.length) * 100)
            : 0;
        const deadlineStatus = taskDeadlineStatus(task, activeAssignments, completedCount);
        const assignments = task.assignees.map((assignment) => {
            const comments = assignment.comments.map(renderComment).join('');
            const editingComment = assignment.comments.find((comment) => String(comment.id) === String(state.editingCommentId));
            const statusControlColor = safeStatusColor(assignment.statusColor);
            const statusControlStyle = statusControlColor ? ` style="--status-color: ${statusControlColor}"` : '';
            const statusControlClass = statusControlColor ? ' task-detail-status__select--colored' : '';
            const isAssignmentActive = assignment.lifecycleStatus === 'active';
            const statusControl = `<div class="task-detail-status task-detail-status--inline"><select aria-label="Progres ${escapeHtml(assignment.name)}" class="${statusControlClass.trim()}"${statusControlStyle} data-task-status="${escapeHtml(task.id)}" data-assignment-id="${escapeHtml(assignment.id)}"${isAssignmentActive ? '' : ' disabled'}>${statusOptions(assignment.status)}</select></div>`;
            const completionStatus = assignmentCompletionStatus(assignment);
            const completionInfo = completionStatus
                ? `<p class="task-assignment__completion task-assignment__completion--${completionStatus}"><span class="material-symbols-outlined" aria-hidden="true">${completionStatus === 'on-time' ? 'check_circle' : 'warning'}</span>${completionStatus === 'on-time' ? 'Selesai tepat waktu' : 'Selesai terlambat'}</p>`
                : '';
            const lifecycleInfo = isAssignmentActive
                ? ''
                : `<p class="task-assignment__lifecycle">${assignment.lifecycleStatus === 'reassigned' ? 'Penugasan dialihkan.' : 'Penugasan dibatalkan.'}</p>`;
            const commentForm = isAssignmentActive ? `
                <form class="task-comment-form" data-comment-form data-assignment-id="${escapeHtml(assignment.id)}">
                    <label for="task-comment-input-${escapeHtml(assignment.id)}">${editingComment ? 'Ubah komentar' : 'Tulis komentar'}</label>
                    <div class="task-comment-form__composer">
                        <textarea id="task-comment-input-${escapeHtml(assignment.id)}" name="comment" rows="3" maxlength="1000" required placeholder="Bagikan pembaruan atau catatan…">${escapeHtml(editingComment?.text ?? '')}</textarea>
                        <p class="task-comment-error" data-comment-error role="alert" hidden></p>
                        <div class="task-comment-form__actions">
                            ${editingComment ? '<button class="button button--subtle" type="button" data-comment-action="cancel-edit">Batal</button>' : ''}
                            <button class="button button--orange" type="submit" aria-label="${editingComment ? 'Simpan komentar' : 'Kirim komentar'}">
                                <span class="material-symbols-outlined" aria-hidden="true">${editingComment ? 'save' : 'send'}</span>
                                <span>${editingComment ? 'Simpan' : 'Kirim'}</span>
                            </button>
                        </div>
                    </div>
                </form>
            ` : '<p class="task-comments__empty">Penugasan ini sudah dihentikan. Riwayat komentar tetap dapat dilihat.</p>';
            const emptyComments = '<p class="task-comments__empty task-comments__empty--discussion"><span class="material-symbols-outlined" aria-hidden="true">chat_bubble_outline</span><span>Belum ada komentar. Mulai diskusi di sini.</span></p>';
            const isExpanded = task.assignees.length === 1 || expandedAssignmentIds.has(String(assignment.id));

            return `
                <details class="task-assignment"${isExpanded ? ' open' : ''} data-assignment-id="${escapeHtml(assignment.id)}">
                    <summary class="task-assignment__summary" aria-label="Penanggung jawab ${escapeHtml(assignment.name)}">
                        <span class="task-assignment__avatar">${escapeHtml(initials(assignment.name))}</span>
                        <span class="task-assignment__identity">
                            <strong>${escapeHtml(assignment.name)}</strong>
                            <small>${escapeHtml(assignment.branch)} · ${escapeHtml(assignment.division)}</small>
                        </span>
                        ${statusControl}
                        <span class="material-symbols-outlined task-assignment__chevron" aria-hidden="true">expand_more</span>
                    </summary>
                    <div class="task-assignment__content">
                        ${completionInfo || lifecycleInfo ? `<div class="task-assignment__controls">${completionInfo}${lifecycleInfo}</div>` : ''}
                        <section class="task-assignment__comments" aria-labelledby="task-comments-title-${escapeHtml(assignment.id)}">
                            <div class="task-comments__heading">
                                <h4 id="task-comments-title-${escapeHtml(assignment.id)}">Diskusi Penugasan</h4>
                                <span>${assignment.comments.length}</span>
                            </div>
                            <div class="task-comments__list">${comments || emptyComments}</div>
                            ${commentForm}
                        </section>
                    </div>
                </details>
            `;
        }).join('');

        document.querySelector('#task-detail-content').innerHTML = `
            <div class="task-detail-layout">
                <div class="task-detail-main">
                    <section class="task-detail-progress" aria-label="Ringkasan progres">
                        <div class="task-detail-section__heading">
                            <span class="material-symbols-outlined" aria-hidden="true">task_alt</span>
                            <h3>Ringkasan progres</h3>
                        </div>
                        <div class="task-detail-progress__summary">
                            <strong>${activeAssignments.length > 0 ? `${completedCount} dari ${activeAssignments.length} selesai` : 'Tidak ada penugasan aktif'}</strong>
                            <span>${progressPercentage}%</span>
                        </div>
                        <div class="task-detail-progress__track" role="progressbar" aria-label="Progres penugasan" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${progressPercentage}">
                            <span style="width: ${progressPercentage}%"></span>
                        </div>
                    </section>
                    <section class="task-detail-section" aria-labelledby="task-detail-description-title">
                        <div class="task-detail-section__heading">
                            <span class="material-symbols-outlined" aria-hidden="true">description</span>
                            <h3 id="task-detail-description-title">Deskripsi tugas</h3>
                        </div>
                        <div class="task-detail-description${task.description?.trim() ? '' : ' is-empty'}">${task.description?.trim() ? task.description : 'Belum ada deskripsi.'}</div>
                    </section>
                    ${task.attachments.length || task.attachmentUrl ? `
                        <section class="task-detail-section" aria-labelledby="task-detail-attachments-title">
                            <div class="task-detail-section__heading">
                                <span class="material-symbols-outlined" aria-hidden="true">attach_file</span>
                                <h3 id="task-detail-attachments-title">Lampiran</h3>
                            </div>
                            <div class="task-attachment-list" aria-label="Lampiran">
                                ${task.attachments.map((attachment) => `
                                    <a href="${escapeHtml(attachment.url)}" class="task-attachment">
                                        <span class="material-symbols-outlined task-attachment__icon" aria-hidden="true">description</span>
                                        <span class="task-attachment__name">${escapeHtml(attachment.name)}</span>
                                        <span class="material-symbols-outlined task-attachment__download" aria-hidden="true">download</span>
                                    </a>
                                `).join('')}
                                ${task.attachmentUrl ? `
                                    <a class="task-attachment task-attachment--external" href="${escapeHtml(task.attachmentUrl)}" target="_blank" rel="noopener noreferrer">
                                        <span class="material-symbols-outlined task-attachment__icon" aria-hidden="true">link</span>
                                        <span class="task-attachment__name">Buka tautan lampiran</span>
                                        <span class="material-symbols-outlined task-attachment__external" aria-hidden="true">open_in_new</span>
                                    </a>
                                ` : ''}
                            </div>
                        </section>
                    ` : ''}
                    <section class="task-detail-section" aria-labelledby="task-detail-assignees-title">
                        <div class="task-detail-section__heading">
                            <span class="material-symbols-outlined" aria-hidden="true">groups</span>
                            <h3 id="task-detail-assignees-title">Penanggung jawab</h3>
                            <span class="task-detail-section__count">${activeAssignments.length}</span>
                        </div>
                        <div class="task-assignment-list">${assignments || '<p class="task-comments__empty">Belum ada penerima.</p>'}</div>
                    </section>
                </div>
                <aside class="task-detail-metadata" aria-label="Informasi administratif">
                    <div class="task-detail-metadata__heading">
                        <span class="material-symbols-outlined" aria-hidden="true">info</span>
                        <h3>Informasi tugas</h3>
                    </div>
                    <dl class="task-detail-grid">
                        <div class="task-detail-grid__deadline task-detail-grid__deadline--${deadlineStatus.state}">
                            <dt><span class="material-symbols-outlined" aria-hidden="true">schedule</span>Tenggat</dt>
                            <dd>
                                <time datetime="${escapeHtml(task.dueAt ?? '')}">${escapeHtml(formatDate(task.dueAt, true))}</time>
                                <span class="task-deadline-indicator task-deadline-indicator--${deadlineStatus.state}">${deadlineStatus.label}</span>
                            </dd>
                        </div>
                        <div><dt><span class="material-symbols-outlined" aria-hidden="true">storefront</span>Cabang</dt><dd>${escapeHtml(task.branchName)}</dd></div>
                        <div><dt><span class="material-symbols-outlined" aria-hidden="true">groups</span>Divisi</dt><dd>${escapeHtml(task.division)}</dd></div>
                        <div><dt><span class="material-symbols-outlined" aria-hidden="true">person</span>Pembuat tugas</dt><dd>${escapeHtml(task.creator)}</dd></div>
                        <div><dt><span class="material-symbols-outlined" aria-hidden="true">calendar_today</span>Tanggal dibuat</dt><dd>${escapeHtml(formatDate(task.createdAt, true))}</dd></div>
                    </dl>
                </aside>
            </div>
        `;
    }

    function openTaskDetails(task, commentId = null) {
        state.selectedTaskId = String(task.id);
        state.editingCommentId = null;
        renderTaskDetails(task);
        if (!elements.detailDialog.open) {
            elements.detailDialog.showModal();
        }
        if (commentId) {
            window.requestAnimationFrame(() => {
                const comment = elements.detailDialog.querySelector(`[data-task-comment-id="${CSS.escape(String(commentId))}"]`);
                if (!comment) {
                    notify('Komentar tidak lagi tersedia pada tugas ini.', 'error');
                    return;
                }

                comment.scrollIntoView({ behavior: 'smooth', block: 'center' });
                comment.classList.add('is-highlighted');
                comment.focus({ preventScroll: true });
                window.setTimeout(() => comment.classList.remove('is-highlighted'), 4000);
            });
        }
    }

    function requestDelete(type, taskId, commentId = null) {
        const task = taskById(taskId);
        if (!task || (type === 'task' && !canManageTask(task))) {
            notify('Item tidak tersedia atau izin tidak berlaku.', 'error');
            return;
        }

        if (type === 'comment') {
            const comment = task.comments.find((entry) => String(entry.id) === String(commentId));
            if (!comment || (String(comment.authorId) !== String(currentUser.id) && !isSuperAdmin && currentUser.role !== 'branch_admin')) {
                notify('Anda hanya dapat menghapus komentar sendiri.', 'error');
                return;
            }
        }

        state.pendingDelete = { type, taskId, commentId };
        document.querySelector('#task-confirm-title').textContent = type === 'task' ? 'Arsipkan tugas?' : 'Hapus komentar?';
        document.querySelector('#task-confirm-message').textContent = type === 'task'
            ? `Tugas "${task.title}" akan diarsipkan.`
            : 'Komentar ini akan diarsipkan.';
        document.querySelector('[data-confirm-delete]').textContent = type === 'task' ? 'Ya, Arsipkan' : 'Ya, Hapus';
        if (!elements.confirmDialog.open) {
            elements.confirmDialog.showModal();
        }
    }

    async function confirmDelete() {
        const pending = state.pendingDelete;
        if (!pending) {
            return;
        }

        const confirmButton = document.querySelector('[data-confirm-delete]');
        confirmButton.disabled = true;
        try {
            const url = pending.type === 'task'
                ? `${root.dataset.baseUrl}/${pending.taskId}`
                : `${root.dataset.baseUrl}/${pending.taskId}/comments/${pending.commentId}`;
            const result = await apiRequest(url, { method: 'DELETE' });
            if (pending.type === 'task' && String(state.selectedTaskId) === String(pending.taskId)) {
                elements.detailDialog.close();
            }

            state.pendingDelete = null;
            elements.confirmDialog.close();
            notify(result.message);
            await loadTasks();
            if (pending.type === 'comment' && elements.detailDialog.open) {
                const task = taskById(pending.taskId);
                if (task) {
                    renderTaskDetails(task);
                }
            }
        } catch (error) {
            notify(error.message, 'error');
        } finally {
            confirmButton.disabled = false;
        }
    }

    async function updateTaskStatus(taskId, assignmentId, status) {
        const task = taskById(taskId);
        if (!task || !task.assignees.some((assignment) => String(assignment.id) === String(assignmentId))) {
            notify('Penugasan tidak tersedia.', 'error');
            return;
        }

        try {
            const result = await apiRequest(`${root.dataset.baseUrl}/${task.id}/status`, {
                method: 'PATCH',
                body: { status, task_assignee_id: assignmentId },
            });
            notify(result.message);
            await loadTasks();
            if (String(state.selectedTaskId) === String(task.id) && elements.detailDialog.open) {
                renderTaskDetails(result.task);
            }
        } catch (error) {
            notify(error.message, 'error');
            await loadTasks();
        }
    }

    async function handleCommentSubmit(event) {
        const form = event.target.closest('[data-comment-form]');
        if (!form) {
            return;
        }

        event.preventDefault();
        const task = taskById(state.selectedTaskId);
        const input = form.elements.comment;
        const value = input.value.trim();
        const error = form.querySelector('[data-comment-error]');
        const assignmentId = form.dataset.assignmentId;

        error.hidden = true;
        if (!task || !value) {
            error.textContent = 'Tulis komentar sebelum mengirim.';
            error.hidden = false;
            return;
        }

        if (state.editingCommentId) {
            const comment = task.comments.find((entry) => String(entry.id) === String(state.editingCommentId));
            if (
                !comment
                || String(comment.assignmentId) !== String(assignmentId)
                || (String(comment.authorId) !== String(currentUser.id) && !isSuperAdmin && currentUser.role !== 'branch_admin')
            ) {
                error.textContent = 'Anda tidak dapat mengubah komentar ini.';
                error.hidden = false;
                return;
            }
        }

        const submitButton = form.querySelector('button[type="submit"]');
        submitButton.disabled = true;
        try {
            const editing = Boolean(state.editingCommentId);
            const url = editing
                ? `${root.dataset.baseUrl}/${task.id}/comments/${state.editingCommentId}`
                : `${root.dataset.baseUrl}/${task.id}/comments`;
            const result = await apiRequest(url, {
                method: editing ? 'PATCH' : 'POST',
                body: editing ? { body: value } : { body: value, task_assignee_id: assignmentId },
            });
            state.editingCommentId = null;
            state.editingAssignmentId = null;
            notify(result.message);
            await loadTasks();
            const refreshedTask = taskById(task.id);
            if (refreshedTask) {
                renderTaskDetails(refreshedTask);
            }
        } catch (requestError) {
            error.textContent = requestError.message;
            error.hidden = false;
        } finally {
            submitButton.disabled = false;
        }
    }

    function handleCommentAction(action, commentId) {
        const task = taskById(state.selectedTaskId);
        if (!task) {
            return;
        }

        if (action === 'cancel-edit') {
            state.editingCommentId = null;
            state.editingAssignmentId = null;
            renderTaskDetails(task);
            return;
        }

        const comment = task?.comments.find((entry) => String(entry.id) === String(commentId));
        if (!comment) {
            return;
        }

        const isOwner = String(comment.authorId) === String(currentUser.id);
        if (action === 'edit') {
            if (!isOwner && !isSuperAdmin && currentUser.role !== 'branch_admin') {
                notify('Anda hanya dapat mengubah komentar sendiri.', 'error');
                return;
            }
            state.editingCommentId = String(comment.id);
            state.editingAssignmentId = String(comment.assignmentId);
            renderTaskDetails(task);
            document.querySelector(`#task-comment-input-${CSS.escape(state.editingAssignmentId)}`)?.focus();
        } else if (action === 'delete') {
            requestDelete('comment', task.id, comment.id);
        }
    }

    function exportPdf() {
        const link = document.createElement('a');
        link.href = `${root.dataset.exportUrl}?${queryParameters(false)}`;
        link.click();
        notify('Ekspor PDF task telah dimulai.');
    }

    function resetFilters() {
        const url = new URL(window.location.href);
        url.searchParams.delete('personal');
        url.searchParams.delete('status');
        window.history.replaceState({}, '', url);
        state.filters = {
            search: '',
            status: 'all',
            branch: 'all',
            division: 'all',
            assignee: 'all',
            personal: false,
            deadline: 'all',
            priority: 'all',
            start: '',
            end: '',
        };
        document.querySelector('#task-search').value = '';
        const branchFilter = document.querySelector('#task-filter-branch');
        if (branchFilter) {
            branchFilter.value = 'all';
        }
        const divisionFilter = document.querySelector('#task-filter-division');
        if (divisionFilter) {
            divisionFilter.value = 'all';
        }
        document.querySelector('#task-filter-assignee').value = 'all';
        document.querySelector('#task-filter-deadline').value = 'all';
        document.querySelector('#task-filter-priority').value = 'all';
        document.querySelector('#task-filter-start').value = '';
        document.querySelector('#task-filter-end').value = '';
        state.page = 1;
        loadTasks();
    }

    function handleTaskAction(action, taskId) {
        const task = taskById(taskId);
        if (!task) {
            return;
        }

        if (action === 'view') {
            openTaskDetails(task);
        } else if (action === 'edit') {
            if (elements.detailDialog.open) {
                elements.detailDialog.close();
            }
            openTaskForm(task);
        } else if (action === 'delete') {
            requestDelete('task', task.id);
        }
    }

    loadTasks();

    document.querySelector('#task-filters').addEventListener('input', (event) => {
        const target = event.target;
        if (target.id === 'task-search') state.filters.search = target.value;
        else if (target.id === 'task-filter-start') state.filters.start = target.value;
        else if (target.id === 'task-filter-end') state.filters.end = target.value;
        else return;

        state.page = 1;
        window.clearTimeout(state.searchTimeout);
        state.searchTimeout = window.setTimeout(loadTasks, 250);
    });

    document.querySelector('#task-filters').addEventListener('change', (event) => {
        const target = event.target;
        if (target.id === 'task-filter-branch') state.filters.branch = target.value || 'all';
        else if (target.id === 'task-filter-division') state.filters.division = target.value || 'all';
        else if (target.id === 'task-filter-assignee') state.filters.assignee = target.value || 'all';
        else if (target.id === 'task-filter-deadline') state.filters.deadline = target.value;
        else if (target.id === 'task-filter-priority') state.filters.priority = target.value;
        else return;

        state.page = 1;
        loadTasks();
    });

    document.querySelector('#task-filters').addEventListener('reset', (event) => {
        event.preventDefault();
        resetFilters();
    });

    document.querySelectorAll('[data-status-tab], [data-kpi-filter]').forEach((button) => {
        button.addEventListener('click', () => setStatusFilter(button.dataset.statusTab ?? button.dataset.kpiFilter));
    });

    document.querySelector('#task-page-size').addEventListener('change', (event) => {
        state.pageSize = Number(event.target.value);
        state.page = 1;
        loadTasks();
    });

    elements.paginationButtons.addEventListener('click', (event) => {
        const button = event.target.closest('[data-page]');
        if (button && !button.disabled) {
            state.page = Number(button.dataset.page);
            loadTasks();
        }
    });

    root.addEventListener('click', (event) => {
        const taskAction = event.target.closest('[data-task-action]');
        if (taskAction) {
            handleTaskAction(taskAction.dataset.taskAction, taskAction.dataset.taskId);
            return;
        }

        const commentAction = event.target.closest('[data-comment-action]');
        if (commentAction) {
            handleCommentAction(commentAction.dataset.commentAction, commentAction.dataset.commentId);
        }

        if (event.target.closest('[data-action="export-tasks"]')) {
            exportPdf();
        }
    });

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-action="open-task-form"]')) {
            openTaskForm();
        }
    });

    root.addEventListener('change', (event) => {
        const select = event.target.closest('[data-task-status]');
        if (select) {
            updateTaskStatus(select.dataset.taskStatus, select.dataset.assignmentId, select.value);
        }
    });

    root.addEventListener('submit', handleCommentSubmit);
    elements.form.addEventListener('submit', submitTaskForm);
    document.querySelector('[data-confirm-delete]').addEventListener('click', confirmDelete);

    elements.detailDialog.addEventListener('click', (event) => {
        const taskAction = event.target.closest('[data-task-action]');
        if (taskAction) {
            handleTaskAction(taskAction.dataset.taskAction, taskAction.dataset.taskId);
            return;
        }

        const commentAction = event.target.closest('[data-comment-action]');
        if (commentAction) {
            handleCommentAction(commentAction.dataset.commentAction, commentAction.dataset.commentId);
        }
    });

    elements.detailDialog.addEventListener('change', (event) => {
        const select = event.target.closest('[data-task-status]');
        if (select) {
            updateTaskStatus(select.dataset.taskStatus, select.dataset.assignmentId, select.value);
        }
    });

    elements.detailDialog.addEventListener('submit', handleCommentSubmit);
}

const root = document.querySelector('[data-user-management]');
const userEditScrollTargetKey = 'users-edit-scroll-target';
const userEditScrollPositionKey = 'users-edit-scroll-position';

if (root) {
    const userFilters = root.querySelector('.users-filter-form');
    const userSearch = userFilters?.querySelector('input[name="q"]');
    const userForm = document.querySelector('#user-form-dialog .users-form');
    const userBranchSelect = userForm?.querySelector('[data-user-branch-select]');
    const userDivisionSelect = userForm?.querySelector('[data-user-division-select]');
    const userDivisionOptionsTemplate = userForm?.querySelector('[data-user-division-options]');
    const userDivisionOptions = Array.from(userDivisionOptionsTemplate?.content.querySelectorAll('option') ?? []);
    const userRoleSelect = userForm?.querySelector('[data-user-role-select], input[name="role"]');
    let initialDivisionId = userDivisionSelect?.dataset.selectedDivision ?? '';
    let activeFilterRequest = null;
    let searchTimeout;

    function syncUserDivisionOptions(resetSelection = false) {
        if (!userForm || !userDivisionSelect) {
            return;
        }

        const branchId = userBranchSelect?.value
            ?? userForm.querySelector('input[name="branch_id"]')?.value
            ?? '';
        const selectedDivisionId = resetSelection ? '' : userDivisionSelect.value || initialDivisionId;
        const placeholder = userDivisionSelect.options[0]?.cloneNode(true);
        const availableOptions = userDivisionOptions
            .filter((option) => option.dataset.branchId === branchId
                && (option.dataset.active === 'true' || option.dataset.existing === 'true'))
            .map((option) => option.cloneNode(true));

        initialDivisionId = '';
        placeholder.textContent = branchId ? 'Pilih divisi' : 'Pilih cabang terlebih dahulu';
        userDivisionSelect.replaceChildren(placeholder, ...availableOptions);
        userDivisionSelect.disabled = branchId === '';

        if (availableOptions.some((option) => option.value === selectedDivisionId)) {
            userDivisionSelect.value = selectedDivisionId;
        }

        userDivisionSelect.required = (userRoleSelect?.value ?? 'staff') === 'staff';
    }

    userBranchSelect?.addEventListener('change', () => syncUserDivisionOptions(true));
    userRoleSelect?.addEventListener('change', syncUserDivisionOptions);
    syncUserDivisionOptions();

    const userFormDialog = document.querySelector('#user-form-dialog');
    const userDetailDialog = document.querySelector('#user-detail-dialog');
    const userDetailHeader = document.querySelector('#user-detail-dialog-header');
    const userDetailContent = document.querySelector('#user-detail-dialog-content');
    const confirmDialog = document.querySelector('#user-confirm-dialog');
    const confirmForm = document.querySelector('#user-confirm-form');
    const confirmMethod = document.querySelector('#user-confirm-method');
    let activeUserDetailRequest = null;

    async function openUserDetails(url) {
        activeUserDetailRequest?.abort();

        const controller = new AbortController();
        activeUserDetailRequest = controller;
        userDetailHeader.replaceChildren();
        userDetailContent.innerHTML = '<div class="loading-state" role="status">Memuat detail pengguna…</div>';
        userDetailDialog.showModal();

        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });

            if (!response.ok) {
                throw new Error(`User detail request failed with status ${response.status}.`);
            }

            const responseDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
            const detailShell = responseDocument.querySelector('.users-details-shell');
            const detailHeader = detailShell?.querySelector('.users-details-shell__header');
            const detailCard = detailShell?.querySelector('.users-details-card');

            if (!detailHeader || !detailCard) {
                throw new Error('The user detail response did not contain the expected detail content.');
            }

            const header = detailHeader.cloneNode(true);
            const closeLink = header.querySelector('.users-details-close');
            const closeButton = document.createElement('button');

            closeButton.className = closeLink.className;
            closeButton.type = 'button';
            closeButton.setAttribute('aria-label', closeLink.getAttribute('aria-label'));
            closeButton.title = closeLink.title;
            closeButton.dataset.closeDialog = '';
            closeButton.replaceChildren(...[...closeLink.childNodes].map((node) => node.cloneNode(true)));
            closeLink.replaceWith(closeButton);

            const title = header.querySelector('h1');
            title.id = 'user-detail-dialog-title';
            userDetailDialog.setAttribute('aria-labelledby', title.id);
            userDetailHeader.replaceChildren(...header.childNodes);
            userDetailContent.replaceChildren(detailCard.cloneNode(true));
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            console.error('Unable to load user details.', error);
            const message = document.createElement('p');
            message.className = 'users-feedback users-feedback-errors';
            message.setAttribute('role', 'alert');
            message.textContent = 'Detail pengguna gagal dimuat. Silakan coba buka halaman detail.';

            const fallbackLink = document.createElement('a');
            fallbackLink.className = 'button button--subtle';
            fallbackLink.href = url;
            fallbackLink.textContent = 'Buka halaman detail';
            userDetailContent.replaceChildren(message, fallbackLink);
        } finally {
            if (activeUserDetailRequest === controller) {
                activeUserDetailRequest = null;
            }
        }
    }

    userDetailDialog?.addEventListener('close', () => {
        activeUserDetailRequest?.abort();
        activeUserDetailRequest = null;
    });

    if (userFilters) {
        const filterError = root.querySelector('[data-user-filter-error]');

        async function loadFilteredUsers(requestUrl) {
            activeFilterRequest?.abort();

            const controller = new AbortController();
            activeFilterRequest = controller;

            root.querySelector('.users-results-card')?.setAttribute('aria-busy', 'true');
            filterError.hidden = true;

            try {
                const response = await fetch(requestUrl, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });

                if (!response.ok) {
                    throw new Error(`User filter request failed with status ${response.status}.`);
                }

                const responseDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
                const nextResults = responseDocument.querySelector('.users-results-card');
                const nextSummary = responseDocument.querySelector('.users-filter-panel .task-filter-summary');
                const currentResults = root.querySelector('.users-results-card');
                const currentSummary = root.querySelector('.users-filter-panel .task-filter-summary');

                if (!nextResults || !nextSummary || !currentResults || !currentSummary) {
                    throw new Error('The user filter response did not contain the expected results.');
                }

                currentResults.replaceWith(nextResults);
                currentSummary.replaceWith(nextSummary);
                window.history.replaceState({}, '', requestUrl);
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }

                console.error('Unable to update user results.', error);
                filterError.hidden = false;
            } finally {
                if (activeFilterRequest === controller) {
                    activeFilterRequest = null;
                    root.querySelector('.users-results-card')?.removeAttribute('aria-busy');
                }
            }
        }

        function applyUserFilters(requestUrl = null) {
            const url = requestUrl
                ? new URL(requestUrl, window.location.origin)
                : new URL(userFilters.action, window.location.origin);

            if (!requestUrl) {
                const formData = new FormData(userFilters);
                url.search = new URLSearchParams(formData).toString();
                url.searchParams.set('per_page', root.querySelector('#users-page-size')?.value ?? '10');
                url.searchParams.delete('page');
            }

            loadFilteredUsers(url);
        }

        userFilters.querySelectorAll('select').forEach((select) => {
            select.addEventListener('change', () => {
                window.clearTimeout(searchTimeout);
                applyUserFilters();
            });
        });

        userSearch?.addEventListener('input', () => {
            window.clearTimeout(searchTimeout);
            activeFilterRequest?.abort();
            root.querySelector('.users-results-card')?.removeAttribute('aria-busy');
            searchTimeout = window.setTimeout(() => applyUserFilters(), 300);
        });

        userFilters.addEventListener('submit', (event) => {
            event.preventDefault();
            window.clearTimeout(searchTimeout);
            applyUserFilters();
        });

        userFilters.querySelector('.task-reset-button')?.addEventListener('click', (event) => {
            event.preventDefault();
            window.clearTimeout(searchTimeout);

            if (userSearch) {
                userSearch.value = '';
            }

            userFilters.querySelectorAll('select').forEach((select) => {
                select.value = '';
            });

            const pageSize = root.querySelector('#users-page-size');
            if (pageSize) {
                pageSize.value = '10';
            }

            applyUserFilters();
        });

        root.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const pageButton = target?.closest('.users-pagination [data-page]');

            if (!pageButton || pageButton.disabled) {
                return;
            }

            event.preventDefault();
            window.clearTimeout(searchTimeout);
            const url = new URL(window.location.href);
            url.searchParams.set('page', pageButton.dataset.page);
            applyUserFilters(url);
        });

        root.addEventListener('change', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLSelectElement) || target.id !== 'users-page-size') {
                return;
            }

            applyUserFilters();
        });
    }

    if (root.dataset.openForm === 'true') {
        userFormDialog?.showModal();
    }

    window.addEventListener('pageshow', () => {
        const expectedTarget = sessionStorage.getItem(userEditScrollTargetKey);
        const savedPosition = sessionStorage.getItem(userEditScrollPositionKey);

        if (expectedTarget === null || savedPosition === null) return;

        if (expectedTarget !== `${window.location.pathname}${window.location.search}` || root.dataset.openForm !== 'true') {
            sessionStorage.removeItem(userEditScrollTargetKey);
            sessionStorage.removeItem(userEditScrollPositionKey);
            return;
        }

        const scrollPosition = Number(savedPosition);

        if (!Number.isFinite(scrollPosition) || scrollPosition < 0) {
            sessionStorage.removeItem(userEditScrollTargetKey);
            sessionStorage.removeItem(userEditScrollPositionKey);
            return;
        }

        const restoreScroll = () => {
            const previousScrollBehavior = document.documentElement.style.scrollBehavior;
            document.documentElement.style.scrollBehavior = 'auto';
            window.scrollTo(0, scrollPosition);
            document.documentElement.style.scrollBehavior = previousScrollBehavior;
        };

        window.requestAnimationFrame(() => {
            restoreScroll();
            window.requestAnimationFrame(restoreScroll);
        });

        userFormDialog?.addEventListener('close', () => {
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    restoreScroll();
                    sessionStorage.removeItem(userEditScrollTargetKey);
                    sessionStorage.removeItem(userEditScrollPositionKey);
                });
            });
        }, { once: true });
    }, { once: true });

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const editLink = target?.closest('[data-preserve-users-scroll]');

        if (editLink instanceof HTMLAnchorElement) {
            const destination = new URL(editLink.href);
            sessionStorage.setItem(userEditScrollTargetKey, `${destination.pathname}${destination.search}`);
            sessionStorage.setItem(userEditScrollPositionKey, String(window.scrollY));
        }

        const detailsButton = target?.closest('[data-action="view-user-details"]');

        if (detailsButton && userDetailDialog && userDetailHeader && userDetailContent) {
            event.preventDefault();
            openUserDetails(detailsButton.dataset.url);
            return;
        }

        const trigger = target?.closest('[data-action="open-user-form"]');

        if (trigger && userFormDialog && !userFormDialog.open) {
            userFormDialog.showModal();
            return;
        }

        const actionButton = target?.closest('[data-action="confirm-user-action"]');
        if (!actionButton || !confirmDialog || !confirmForm || !confirmMethod) {
            return;
        }

        const action = actionButton.dataset.actionKind;
        const name = actionButton.dataset.userName;
        const isDelete = action === 'delete';
        const statusAction = action === 'activate' ? 'Aktifkan' : 'Nonaktifkan';
        const message = isDelete
            ? `Hapus ${name}? Akun akan diarsipkan dan riwayatnya akan tetap disimpan.`
            : `${statusAction} akun ${name}?`;
        const confirmCancel = confirmForm.querySelector('.users-confirm-dialog__cancel');
        const confirmSubmit = confirmForm.querySelector('.users-confirm-dialog__submit');
        const confirmHeading = confirmForm.querySelector('.users-confirm-dialog__heading');

        confirmForm.action = actionButton.dataset.url;
        confirmMethod.value = actionButton.dataset.method;
        confirmDialog.classList.toggle('task-confirm-dialog', isDelete);
        confirmDialog.classList.toggle('users-confirm-dialog--delete', isDelete);
        confirmHeading.classList.toggle('task-confirm-dialog__heading', isDelete);
        document.querySelector('#user-confirm-title').textContent = isDelete
            ? 'Hapus pengguna?'
            : `${statusAction} pengguna?`;
        document.querySelector('#user-confirm-message').textContent = message;
        document.querySelector('#user-confirm-delete-message').textContent = message;
        confirmCancel.classList.toggle('button--outline-neutral', isDelete);
        confirmCancel.classList.toggle('button--subtle', !isDelete);
        confirmSubmit.classList.toggle('button--danger', isDelete);
        confirmSubmit.classList.toggle('button--orange', !isDelete);
        confirmSubmit.textContent = isDelete ? 'Ya, Hapus Pengguna' : `${statusAction} Pengguna`;
        confirmDialog.showModal();
    });

    document.querySelectorAll('.users-form, #user-confirm-form').forEach((form) => {
        form.addEventListener('submit', () => {
            const submitButton = form.querySelector('[type="submit"]');
            if (!submitButton) {
                return;
            }

            submitButton.disabled = true;
            const loadingLabel = submitButton.dataset.loadingLabel;
            if (loadingLabel) {
                submitButton.textContent = loadingLabel;
            }
        });
    });
}

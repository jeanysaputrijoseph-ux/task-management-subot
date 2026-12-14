const branchStatusConfirmDialog = document.querySelector('#branch-status-confirm-dialog');

if (branchStatusConfirmDialog) {
    const branchStatusConfirmTitle = branchStatusConfirmDialog.querySelector('#branch-status-confirm-title');
    const branchStatusConfirmMessage = branchStatusConfirmDialog.querySelector('#branch-status-confirm-message');
    const branchStatusConfirmButton = branchStatusConfirmDialog.querySelector('[data-confirm-branch-status]');
    let pendingBranchStatusForm = null;
    let confirmedBranchStatusForm = null;

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-branch-status-confirm')) {
            return;
        }

        if (form === confirmedBranchStatusForm) {
            confirmedBranchStatusForm = null;
            return;
        }

        event.preventDefault();
        pendingBranchStatusForm = form;

        const isDeactivation = form.dataset.nextStatus === 'inactive';
        const branchName = form.dataset.branchName || 'cabang ini';
        branchStatusConfirmTitle.textContent = isDeactivation ? 'Nonaktifkan cabang?' : 'Aktifkan cabang?';
        branchStatusConfirmMessage.textContent = isDeactivation
            ? `Cabang "${branchName}" akan dinonaktifkan. Anggota dan riwayat tugas tetap tersimpan.`
            : `Cabang "${branchName}" akan diaktifkan kembali dan dapat digunakan lagi.`;
        branchStatusConfirmButton.textContent = isDeactivation ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan';
        branchStatusConfirmButton.classList.toggle('button--danger', isDeactivation);
        branchStatusConfirmButton.classList.toggle('button--teal', !isDeactivation);

        if (!branchStatusConfirmDialog.open) {
            branchStatusConfirmDialog.showModal();
        }
    });

    branchStatusConfirmButton.addEventListener('click', () => {
        if (!pendingBranchStatusForm) {
            return;
        }

        const form = pendingBranchStatusForm;
        pendingBranchStatusForm = null;
        confirmedBranchStatusForm = form;
        branchStatusConfirmDialog.close();
        form.requestSubmit();
    });
}

const branchManagement = document.querySelector('[data-branch-management]');
const branchEditDialog = document.querySelector('#edit-branch-dialog');

if (branchEditDialog?.dataset.openOnLoad === 'true') {
    branchEditDialog.showModal();
}

if (branchManagement) {
    const branchFilters = branchManagement.querySelector('#branches-filter-form');
    const branchFilterProgress = branchManagement.querySelector('[data-branch-filter-progress]');
    const branchFilterError = branchManagement.querySelector('[data-branch-filter-error]');
    let activeBranchFilterRequest = null;
    let branchSearchTimeout;

    async function loadFilteredBranches(requestUrl) {
        activeBranchFilterRequest?.abort();

        const controller = new AbortController();
        activeBranchFilterRequest = controller;
        const currentResults = branchManagement.querySelector('.branches-results-card');
        currentResults?.setAttribute('aria-busy', 'true');
        branchFilterProgress.hidden = false;
        branchFilterError.hidden = true;

        try {
            const response = await fetch(requestUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });

            if (!response.ok) {
                throw new Error(`Permintaan filter cabang gagal (HTTP ${response.status}).`);
            }

            const responseDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextResults = responseDocument.querySelector('.branches-results-card');
            const nextSummary = responseDocument.querySelector('.branches-filter-panel .task-filter-summary');
            const currentSummary = branchManagement.querySelector('.branches-filter-panel .task-filter-summary');

            if (!nextResults || !nextSummary || !currentResults || !currentSummary) {
                throw new Error('Hasil filter cabang tidak dapat ditampilkan.');
            }

            currentResults.replaceWith(nextResults);
            currentSummary.replaceWith(nextSummary);
            window.history.replaceState({}, '', requestUrl);
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            console.error('Unable to update branch results.', error);
            branchFilterError.hidden = false;
        } finally {
            if (activeBranchFilterRequest === controller) {
                activeBranchFilterRequest = null;
                branchFilterProgress.hidden = true;
                branchManagement.querySelector('.branches-results-card')?.removeAttribute('aria-busy');
            }
        }
    }

    function applyBranchFilters() {
        if (!branchFilters) {
            return;
        }

        const url = new URL(branchFilters.action, window.location.origin);
        const parameters = new URLSearchParams(new FormData(branchFilters));
        parameters.set('per_page', branchManagement.querySelector('#branches-page-size')?.value ?? '10');
        parameters.delete('page');
        url.search = parameters.toString();
        loadFilteredBranches(url);
    }

    if (branchFilters) {
        const branchSearch = branchFilters.querySelector('input[name="q"]');

        branchSearch?.addEventListener('input', () => {
            window.clearTimeout(branchSearchTimeout);
            activeBranchFilterRequest?.abort();
            activeBranchFilterRequest = null;
            branchManagement.querySelector('.branches-results-card')?.setAttribute('aria-busy', 'true');
            branchFilterProgress.hidden = false;
            branchFilterError.hidden = true;
            branchSearchTimeout = window.setTimeout(applyBranchFilters, 300);
        });

        branchFilters.querySelectorAll('select').forEach((select) => {
            select.addEventListener('change', () => {
                window.clearTimeout(branchSearchTimeout);
                applyBranchFilters();
            });
        });

        branchManagement.addEventListener('submit', (event) => {
            const form = event.target;

            if (!(form instanceof HTMLFormElement)
                || (form.id !== 'branches-filter-form' && !form.classList.contains('branches-pagination__size'))) {
                return;
            }

            event.preventDefault();
            window.clearTimeout(branchSearchTimeout);
            applyBranchFilters();
        });
    }

}

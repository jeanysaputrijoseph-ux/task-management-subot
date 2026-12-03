const branchManagement = document.querySelector('[data-branch-management]');
const branchDetailDialog = document.querySelector('#branch-detail-dialog');

if (branchManagement && branchDetailDialog) {
    const branchFilters = branchManagement.querySelector('#branches-filter-form');
    const branchFilterProgress = branchManagement.querySelector('[data-branch-filter-progress]');
    const branchFilterError = branchManagement.querySelector('[data-branch-filter-error]');
    const branchDetailHeader = document.querySelector('#branch-detail-dialog-header');
    const branchDetailContent = document.querySelector('#branch-detail-dialog-content');
    let activeBranchFilterRequest = null;
    let activeBranchDetailRequest = null;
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
                throw new Error(`Branch filter request failed with status ${response.status}.`);
            }

            const responseDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextResults = responseDocument.querySelector('.branches-results-card');
            const nextSummary = responseDocument.querySelector('.branches-filter-panel .task-filter-summary');
            const currentSummary = branchManagement.querySelector('.branches-filter-panel .task-filter-summary');

            if (!nextResults || !nextSummary || !currentResults || !currentSummary) {
                throw new Error('The branch filter response did not contain the expected results.');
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

    async function openBranchDetails(url) {
        activeBranchDetailRequest?.abort();

        const controller = new AbortController();
        activeBranchDetailRequest = controller;
        branchDetailHeader.replaceChildren();
        branchDetailContent.innerHTML = '<div class="loading-state" role="status">Memuat detail cabang…</div>';
        branchDetailDialog.showModal();

        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });

            if (!response.ok) {
                throw new Error(`Branch detail request failed with status ${response.status}.`);
            }

            const responseDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
            const detailPage = responseDocument.querySelector('.branch-detail-page');
            const sourceHeader = detailPage?.querySelector('.branches-page__heading');
            const sourceTitle = sourceHeader?.querySelector('h1');
            const sourceSummary = detailPage?.querySelector('.branches-summary-grid');
            const sourceOverview = detailPage?.querySelector('.branch-overview-grid');

            if (!sourceHeader || !sourceTitle || !sourceSummary || !sourceOverview) {
                throw new Error('The branch detail response did not contain the expected detail content.');
            }

            const heading = document.createElement('div');
            const title = document.createElement('h1');
            title.id = 'branch-detail-dialog-title';
            title.textContent = 'Branch Details';

            const subtitle = document.createElement('p');
            subtitle.textContent = sourceTitle.textContent.trim();
            heading.append(title, subtitle);

            const actions = document.createElement('div');
            actions.className = 'task-detail-header-actions';

            const sourceEditLink = sourceHeader.querySelector('.branch-header-actions a[href]');
            if (sourceEditLink) {
                const editLink = sourceEditLink.cloneNode(true);
                const editIcon = editLink.querySelector('.material-symbols-outlined');
                editLink.className = 'button button--primary-blue task-detail-header-action';
                editLink.setAttribute('aria-label', 'Ubah Cabang');
                editLink.title = 'Ubah Cabang';
                if (editIcon) {
                    editLink.replaceChildren(editIcon);
                }
                actions.append(editLink);
            }

            const closeButton = document.createElement('button');
            closeButton.className = 'icon-button users-details-close task-detail-header-action';
            closeButton.type = 'button';
            closeButton.setAttribute('aria-label', 'Tutup detail cabang');
            closeButton.dataset.closeDialog = '';
            closeButton.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">close</span>';
            actions.append(closeButton);

            branchDetailDialog.setAttribute('aria-labelledby', title.id);
            branchDetailHeader.replaceChildren(heading, actions);

            const summary = sourceSummary.cloneNode(true);
            const overview = sourceOverview.cloneNode(true);
            overview.querySelector('.branch-section-heading > a[href*="/edit"]')?.remove();
            branchDetailContent.replaceChildren(summary, overview);
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            console.error('Unable to load branch details.', error);
            const message = document.createElement('p');
            message.className = 'users-feedback users-feedback-errors';
            message.setAttribute('role', 'alert');
            message.textContent = 'Detail cabang gagal dimuat. Silakan coba buka halaman detail.';

            const fallbackLink = document.createElement('a');
            fallbackLink.className = 'button button--subtle';
            fallbackLink.href = url;
            fallbackLink.textContent = 'Buka halaman detail';
            branchDetailContent.replaceChildren(message, fallbackLink);
        } finally {
            if (activeBranchDetailRequest === controller) {
                activeBranchDetailRequest = null;
            }
        }
    }

    branchDetailDialog.addEventListener('close', () => {
        activeBranchDetailRequest?.abort();
        activeBranchDetailRequest = null;
    });

    branchManagement.addEventListener('click', (event) => {
        const target = event.target instanceof Element
            ? event.target.closest('[data-action="view-branch-details"]')
            : null;

        if (!(target instanceof HTMLButtonElement)) {
            return;
        }

        const url = target.dataset.url;
        if (!url) {
            return;
        }

        event.preventDefault();
        openBranchDetails(url);
    });
}

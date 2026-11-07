import './task-management.js';

const drawer = document.querySelector('#mobile-drawer');
const drawerBackdrop = document.querySelector('#drawer-backdrop');

function openDialog(id) {
    const dialog = document.getElementById(id);
    if (dialog && !dialog.open) dialog.showModal();
}

function closeDrawer() {
    if (!drawer || !drawerBackdrop) return;

    drawer.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    drawer.inert = true;
    drawerBackdrop.hidden = true;
    document.body.style.overflow = '';
}

function submitFilters(form) {
    form?.requestSubmit();
}

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const action = target?.closest('[data-action]')?.dataset.action;

    if (target?.closest('[data-close-dialog]')) {
        target.closest('dialog')?.close();
        return;
    }

    if (target?.closest('[data-period]')) {
        const button = target.closest('[data-period]');
        const form = button.closest('form');
        const period = form?.querySelector('input[name="period"]');
        if (period) period.value = button.dataset.period;
        for (const option of form?.querySelectorAll('[data-period]') ?? []) {
            const selected = option === button;
            option.classList.toggle('is-selected', selected);
            option.setAttribute('aria-pressed', String(selected));
        }

        const customRange = form?.querySelector('#custom-range');
        if (customRange) {
            customRange.hidden = button.dataset.period !== 'custom';
            for (const input of customRange.querySelectorAll('input')) {
                input.required = button.dataset.period === 'custom';
            }
        }

        if (button.dataset.period !== 'custom') submitFilters(form);
        return;
    }

    if (target?.closest('[data-branch-select]')) {
        const branch = target.closest('[data-branch-select]').dataset.branchSelect;
        const filter = document.querySelector('#branch-filter');
        if (filter) {
            filter.value = branch;
            submitFilters(filter.form);
        }
        return;
    }

    if (action === 'open-task-form') {
        openDialog('create-task-dialog');
        return;
    }

    if (action === 'open-users') {
        openDialog('users-dialog');
        return;
    }

    if (action === 'open-drawer' && drawer && drawerBackdrop) {
        drawer.inert = false;
        drawer.setAttribute('aria-hidden', 'false');
        drawer.classList.add('is-open');
        drawerBackdrop.hidden = false;
        document.body.style.overflow = 'hidden';
        drawer.querySelector('button, a')?.focus();
    } else if (action === 'close-drawer' || target === drawerBackdrop) {
        closeDrawer();
    } else if (action === 'toggle-sidebar') {
        document.body.classList.toggle('sidebar-collapsed');
    } else if (action === 'reset-filters') {
        window.location.assign(document.querySelector('#dashboard-filters')?.action ?? '/dashboard-super-admin');
    }

    if (target?.closest('a[href^="#"]') && drawer && !drawer.inert) closeDrawer();
});

document.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLSelectElement)) return;

    if (target.id === 'branch-sort') {
        const rows = [...document.querySelectorAll('[data-branch-row]')];
        rows.sort((a, b) => {
            if (target.value === 'name') return a.dataset.branchName.localeCompare(b.dataset.branchName, 'id');
            if (target.value === 'tasks') return Number(b.dataset.branchTotal) - Number(a.dataset.branchTotal);
            return Number(b.dataset.branchCompletion) - Number(a.dataset.branchCompletion);
        }).forEach((row) => row.parentElement.append(row));
        return;
    }

    if (target.form?.id === 'dashboard-filters' || target.form?.classList.contains('task-list-filters')) {
        submitFilters(target.form);
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && drawer && !drawer.inert) closeDrawer();
});

if (drawerBackdrop) {
    drawerBackdrop.addEventListener('click', closeDrawer);
}

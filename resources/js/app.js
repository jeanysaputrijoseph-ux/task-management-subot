import './task-management.js';
import './user-management.js';
import { initializeTaskFormEnhancements } from './task-form.js';

const drawer = document.querySelector('#mobile-drawer');
const drawerBackdrop = document.querySelector('#drawer-backdrop');

initializeTaskFormEnhancements();

for (const deadline of document.querySelectorAll('#task-due, #task-form [name="due_at"]')) {
    const now = new Date(Date.now() + 60_000);
    const localNow = new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
    deadline.min = localNow;
}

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

const dashboardFilterScrollTargetKey = 'dashboard-filter-scroll-target';
const dashboardFilterScrollPositionKey = 'dashboard-filter-scroll-position';

function rememberDashboardFilterScroll(target) {
    sessionStorage.setItem(dashboardFilterScrollTargetKey, `${target.pathname}${target.search}`);
    sessionStorage.setItem(dashboardFilterScrollPositionKey, String(window.scrollY));
}

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || form.id !== 'dashboard-filters') return;

    const target = new URL(form.action, window.location.href);
    const query = new URLSearchParams();

    for (const [name, value] of new FormData(form)) {
        if (typeof value === 'string') query.append(name, value);
    }

    target.search = query.toString();
    rememberDashboardFilterScroll(target);
});

window.addEventListener('pageshow', () => {
    const expectedTarget = sessionStorage.getItem(dashboardFilterScrollTargetKey);
    const savedPosition = sessionStorage.getItem(dashboardFilterScrollPositionKey);

    if (expectedTarget === null || savedPosition === null) return;

    sessionStorage.removeItem(dashboardFilterScrollTargetKey);
    sessionStorage.removeItem(dashboardFilterScrollPositionKey);

    if (expectedTarget !== `${window.location.pathname}${window.location.search}`) return;

    const scrollPosition = Number(savedPosition);

    if (Number.isFinite(scrollPosition) && scrollPosition >= 0) {
        window.requestAnimationFrame(() => window.scrollTo(0, scrollPosition));
    }
}, { once: true });

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const action = target?.closest('[data-action]')?.dataset.action;

    if (target?.closest('[data-close-dialog]')) {
        target.closest('dialog')?.close();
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
        const form = document.querySelector('#dashboard-filters');
        const target = new URL(form?.action ?? '/dashboard-super-admin', window.location.href);
        rememberDashboardFilterScroll(target);
        window.location.assign(target.href);
    }

    if (target?.closest('a[href^="#"]') && drawer && !drawer.inert) closeDrawer();
});

document.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLSelectElement)) return;

    if (target.id === 'period-filter') {
        const customRange = target.form?.querySelector('#custom-range');
        const isCustomRange = target.value === 'custom';

        if (customRange) {
            customRange.hidden = !isCustomRange;
            for (const input of customRange.querySelectorAll('input[type="date"]')) {
                input.required = isCustomRange;
            }
        }

        if (!isCustomRange) submitFilters(target.form);
        return;
    }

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

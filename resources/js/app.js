import './tab-session.js';
import './task-management.js';
import './user-management.js';
import './branch-management.js';
import './notification-center.js';
import { initializeTaskFormEnhancements } from './task-form.js';

const dashboardLoadScreen = document.querySelector('#dashboard-load-screen');
if (dashboardLoadScreen
    && document.documentElement.classList.contains('dashboard-navigation-loading')) {
    let isDismissed = false;
    const main = document.querySelector('#dashboard');
    if (document.documentElement.classList.contains('dashboard-navigation-loading')) {
        main?.setAttribute('aria-busy', 'true');
    }

    const dismiss = () => {
        if (isDismissed) return;
        isDismissed = true;
        window.clearTimeout(fallbackTimer);
        document.documentElement.classList.remove('dashboard-navigation-loading');
        if (main) main.setAttribute('aria-busy', 'false');
    };
    const fallbackTimer = window.setTimeout(dismiss, 8000);
    const dismissWhenReady = () => {
        const fontsReady = document.fonts?.ready ?? Promise.resolve();
        fontsReady.then(() => {
            window.requestAnimationFrame(() => window.requestAnimationFrame(dismiss));
        });
    };

    if (document.readyState === 'complete') {
        dismissWhenReady();
    } else {
        window.addEventListener('load', dismissWhenReady, { once: true });
    }

}

window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;

    document.documentElement.classList.remove('dashboard-navigation-loading');
    document.querySelector('#dashboard')?.setAttribute('aria-busy', 'false');
});

const drawer = document.querySelector('#mobile-drawer');
const drawerBackdrop = document.querySelector('#drawer-backdrop');
const sidebarCollapseKey = 'sidebar-collapsed';
const sidebarFlyoutMode = window.matchMedia('(min-width: 1024px) and (max-width: 1240px)');
const successNoticeTimers = new WeakMap();

function scheduleSuccessNoticeDismissal(notice) {
    const existingTimer = successNoticeTimers.get(notice);
    if (existingTimer !== undefined) window.clearTimeout(existingTimer);

    if (notice.hidden || !notice.textContent.trim()) {
        successNoticeTimers.delete(notice);
        return;
    }

    const timer = window.setTimeout(() => {
        notice.hidden = true;
        successNoticeTimers.delete(notice);
    }, 5000);

    successNoticeTimers.set(notice, timer);
}

document.querySelectorAll('.form-success').forEach((notice) => {
    const observer = new MutationObserver(() => scheduleSuccessNoticeDismissal(notice));
    observer.observe(notice, {
        attributes: true,
        attributeFilter: ['hidden'],
        childList: true,
        characterData: true,
        subtree: true,
    });
    scheduleSuccessNoticeDismissal(notice);
});

function isSidebarFlyoutMode() {
    return sidebarFlyoutMode.matches
        || document.body.classList.contains('sidebar-collapsed')
        || document.documentElement.classList.contains('sidebar-collapsed');
}

function positionSidebarFlyout(menu) {
    if (!menu.open || !isSidebarFlyoutMode()) return;

    const sidebar = document.querySelector('.sidebar');
    const summary = menu.querySelector('summary');
    const submenu = menu.querySelector('.navigation__branch-submenu');

    if (!sidebar || !summary || !submenu) return;

    const sidebarBounds = sidebar.getBoundingClientRect();
    const summaryBounds = summary.getBoundingClientRect();
    const submenuHeight = submenu.getBoundingClientRect().height;
    const top = Math.min(
        Math.max(12, summaryBounds.top),
        Math.max(12, window.innerHeight - submenuHeight - 12),
    );

    submenu.style.left = `${Math.round(sidebarBounds.right + 8)}px`;
    submenu.style.top = `${Math.round(top)}px`;
}

function updateDashboardDateRange(form) {
    const period = form.querySelector('#period-filter');
    const customRange = form.querySelector('#custom-range');

    if (!customRange) return;

    const isCustomPeriod = period?.value === 'custom';
    const isAlwaysVisible = form.dataset.dateRangeAlwaysVisible === 'true';
    const dateInputs = [...customRange.querySelectorAll('input[type="date"]')];
    const hasDateRange = dateInputs.some((input) => input.value);

    customRange.hidden = !isCustomPeriod && !isAlwaysVisible;
    dateInputs.forEach((input) => {
        input.required = isCustomPeriod || (isAlwaysVisible && hasDateRange);
    });
}

const dashboardFilterForm = document.querySelector('#dashboard-filters');
if (dashboardFilterForm) {
    updateDashboardDateRange(dashboardFilterForm);
}

document.querySelectorAll('[data-navigation-flyout]').forEach((menu) => {
    menu.addEventListener('toggle', () => positionSidebarFlyout(menu));

    if (menu.open) positionSidebarFlyout(menu);
});

window.addEventListener('resize', () => {
    document.querySelectorAll('[data-navigation-flyout][open]').forEach(positionSidebarFlyout);
});

function syncSidebarCollapseButton() {
    const isCollapsed = document.body.classList.contains('sidebar-collapsed');
    const button = document.querySelector('[data-action="toggle-sidebar"]');

    document.querySelectorAll('.sidebar .navigation__text').forEach((text) => {
        const link = text.closest('a, summary, button');
        if (!link) return;

        if (isCollapsed) {
            link.setAttribute('title', text.textContent.trim());
        } else {
            link.removeAttribute('title');
        }
    });

    if (button) {
        button.setAttribute('aria-label', isCollapsed ? 'Luaskan sidebar' : 'Ciutkan sidebar');
        button.setAttribute('title', isCollapsed ? 'Luaskan sidebar' : 'Ciutkan sidebar');
    }
}

if (localStorage.getItem(sidebarCollapseKey) === 'true') {
    document.body.classList.add('sidebar-collapsed');
    document.documentElement.classList.add('sidebar-collapsed');
} else {
    document.documentElement.classList.remove('sidebar-collapsed');
}

syncSidebarCollapseButton();

initializeTaskFormEnhancements();

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const toggle = target?.closest('[data-password-toggle]');

    if (!(toggle instanceof HTMLButtonElement)) return;

    const input = toggle.closest('[data-password-control]')?.querySelector('input');
    if (!(input instanceof HTMLInputElement)) return;

    const isPasswordVisible = input.type === 'password';

    input.type = isPasswordVisible ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(isPasswordVisible));
    toggle.setAttribute('aria-label', isPasswordVisible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    toggle.querySelector('[data-password-eye]')?.toggleAttribute('hidden', isPasswordVisible);
    toggle.querySelector('[data-password-eye-off]')?.toggleAttribute('hidden', !isPasswordVisible);
});

const reportsPeriodMode = document.querySelector('#reports-period-mode');
const reportsMonthField = document.querySelector('.reports-period-month');
const reportsYearField = document.querySelector('.reports-period-year');
const reportsDateRange = document.querySelector('.reports-date-range');

function syncReportsPeriodFields() {
    if (!reportsPeriodMode) return;

    const periodMode = reportsPeriodMode.value;
    const isMonthly = periodMode === 'monthly';
    const isCustom = periodMode === 'custom';

    if (reportsMonthField) {
        reportsMonthField.hidden = !isMonthly;
        const monthSelect = reportsMonthField.querySelector('select');
        if (monthSelect) monthSelect.disabled = !isMonthly;
    }

    if (reportsYearField) {
        reportsYearField.hidden = isCustom;
        const yearInput = reportsYearField.querySelector('input');
        if (yearInput) yearInput.disabled = isCustom;
    }

    if (reportsDateRange) {
        reportsDateRange.hidden = !isCustom;
        reportsDateRange.querySelectorAll('input[type="date"]').forEach((input) => {
            input.required = isCustom;
            input.disabled = !isCustom;
        });
    }
}

reportsPeriodMode?.addEventListener('change', syncReportsPeriodFields);
syncReportsPeriodFields();

for (const deadline of document.querySelectorAll('#task-due, #task-form [name="due_at"]')) {
    const now = new Date(Date.now() + 60_000);
    const localNow = new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
    deadline.min = localNow;
}

function openDialog(id) {
    const dialog = document.getElementById(id);
    if (dialog && !dialog.open) dialog.showModal();
}

function updateTaskStatusPreview(form) {
    const nameInput = form.querySelector('[data-status-name]');
    const colorInput = form.querySelector('[data-status-color]');
    const progressSelect = form.querySelector('[data-status-progress]');
    const preview = form.querySelector('[data-status-preview]');
    const categoryPreview = form.querySelector('[data-status-preview-category]');

    if (!(nameInput instanceof HTMLInputElement)
        || !(colorInput instanceof HTMLInputElement)
        || !(progressSelect instanceof HTMLSelectElement)
        || !(preview instanceof HTMLElement)
        || !(categoryPreview instanceof HTMLElement)) {
        return;
    }

    preview.textContent = nameInput.value.trim() || 'Nama status';
    preview.style.setProperty('--status-color', colorInput.value);
    categoryPreview.textContent = progressSelect.selectedOptions[0]?.textContent.trim() || '';

    form.querySelectorAll('[data-status-color-preset]').forEach((preset) => {
        preset.setAttribute(
            'aria-pressed',
            String(preset.dataset.statusColorPreset?.toLowerCase() === colorInput.value.toLowerCase()),
        );
    });
}

document.querySelectorAll('[data-task-status-form]').forEach((form) => {
    if (!(form instanceof HTMLFormElement)) return;

    updateTaskStatusPreview(form);
    const dialog = form.closest('dialog[data-open-on-load]');
    if (dialog instanceof HTMLDialogElement) openDialog(dialog.id);
});

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const preset = target?.closest('[data-status-color-preset]');
    if (!preset) return;

    const form = preset.closest('[data-task-status-form]');
    const colorInput = form?.querySelector('[data-status-color]');
    if (!(form instanceof HTMLFormElement) || !(colorInput instanceof HTMLInputElement)) return;

    colorInput.value = preset.dataset.statusColorPreset;
    updateTaskStatusPreview(form);
});

const employeeReportDetailDialog = document.querySelector('[data-reports-detail-dialog]');
if (employeeReportDetailDialog instanceof HTMLDialogElement && !employeeReportDetailDialog.open) {
    employeeReportDetailDialog.showModal();
}

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const assignmentTrigger = target?.closest('[data-report-assignment-open]');
    if (assignmentTrigger) {
        const record = assignmentTrigger.closest('[data-report-assignment-record]');
        const dialog = document.querySelector('#assignment-report-detail-dialog');
        if (!record || !(dialog instanceof HTMLDialogElement)) return;

        const fields = {
            title: record.dataset.assignmentTitle,
            status: record.dataset.assignmentStatus,
            creator: record.dataset.assignmentCreator,
            created: record.dataset.assignmentCreated,
            priority: record.dataset.assignmentPriority,
            assignee: record.dataset.assignmentAssignee,
            branch: record.dataset.assignmentBranch,
            division: record.dataset.assignmentDivision,
            deadline: record.dataset.assignmentDeadline,
            completed: record.dataset.assignmentCompleted,
            timeliness: record.dataset.assignmentTimeliness,
            lifecycle: record.dataset.assignmentLifecycle,
        };

        Object.entries(fields).forEach(([name, value]) => {
            const field = dialog.querySelector(`[data-assignment-detail-field="${name}"]`);
            if (field) field.textContent = value || '—';
        });

        openDialog(dialog.id);
        return;
    }

    const trigger = target?.closest('[data-schedule-report-open]');
    if (!trigger) return;

    const record = trigger.closest('[data-schedule-report-record]');
    const dialog = document.querySelector('#schedule-report-detail-dialog');
    if (!record || !(dialog instanceof HTMLDialogElement)) return;

    const fields = {
        title: record.dataset.eventTitle,
        type: record.dataset.eventType,
        date: record.dataset.eventDate,
        time: record.dataset.eventTime,
        branch: record.dataset.eventBranch,
        creator: record.dataset.eventCreator,
        owner: record.dataset.eventOwner,
        participants: record.dataset.eventParticipants
            ? `${record.dataset.eventParticipants} (${record.dataset.eventParticipantsCount} peserta)`
            : `${record.dataset.eventParticipantsCount || '0'} peserta`,
        source: record.dataset.eventSource,
        status: record.dataset.eventStatus,
        description: record.dataset.eventDescription || 'Tidak ada deskripsi.',
    };

    Object.entries(fields).forEach(([name, value]) => {
        const field = dialog.querySelector(`[data-event-detail-field="${name}"]`);
        if (field) field.textContent = value || '—';
    });

    const meetingLink = dialog.querySelector('[data-event-detail-meeting]');
    if (meetingLink instanceof HTMLAnchorElement) {
        const meetingUrl = record.dataset.eventMeetingUrl || '';
        let isSafeMeetingUrl = false;

        if (meetingUrl !== '') {
            try {
                const parsedUrl = new URL(meetingUrl);
                isSafeMeetingUrl = ['http:', 'https:'].includes(parsedUrl.protocol);
            } catch {
                isSafeMeetingUrl = false;
            }
        }

        meetingLink.href = isSafeMeetingUrl ? meetingUrl : '#';
        meetingLink.hidden = !isSafeMeetingUrl;
    }

    openDialog(dialog.id);
});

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

const filterScrollTargetKey = 'filter-scroll-target';
const filterScrollPositionKey = 'filter-scroll-position';

function rememberFilterScroll(target) {
    sessionStorage.setItem(filterScrollTargetKey, `${target.pathname}${target.search}`);
    sessionStorage.setItem(filterScrollPositionKey, String(window.scrollY));
}

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) return;

    if (form.dataset.confirmMessage && !window.confirm(form.dataset.confirmMessage)) {
        event.preventDefault();
        return;
    }

    if (form.matches('.reports-filters, .reports-subfilters')) {
        form.setAttribute('aria-busy', 'true');
        const submitButton = event.submitter instanceof HTMLButtonElement
            ? event.submitter
            : form.querySelector('button[type="submit"]');

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = submitButton.dataset.loadingText || 'Memuat…';
        }

    }

    if (event.defaultPrevented
        || form.method.toLowerCase() !== 'get'
        || (form.target && form.target.toLowerCase() !== '_self')) {
        return;
    }

    const target = new URL(form.action, window.location.href);
    const query = new URLSearchParams();

    for (const [name, value] of new FormData(form)) {
        if (typeof value === 'string') query.append(name, value);
    }

    target.search = query.toString();
    rememberFilterScroll(target);
});

window.addEventListener('pageshow', () => {
    const expectedTarget = sessionStorage.getItem(filterScrollTargetKey);
    const savedPosition = sessionStorage.getItem(filterScrollPositionKey);

    if (expectedTarget === null || savedPosition === null) return;

    sessionStorage.removeItem(filterScrollTargetKey);
    sessionStorage.removeItem(filterScrollPositionKey);

    if (expectedTarget !== `${window.location.pathname}${window.location.search}`) return;

    const scrollPosition = Number(savedPosition);

    if (Number.isFinite(scrollPosition) && scrollPosition >= 0) {
        window.requestAnimationFrame(() => window.scrollTo({ top: scrollPosition, behavior: 'instant' }));
    }
});

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const action = target?.closest('[data-action]')?.dataset.action;
    const navigationFlyoutToggle = target?.closest('.sidebar .navigation__branch-toggle');
    const navigationLink = target?.closest('.sidebar .navigation__link, .sidebar .navigation__branch-link');
    const pageLink = target?.closest('a[href]');

    if (pageLink instanceof HTMLAnchorElement
        && !event.defaultPrevented
        && event.button === 0
        && !event.metaKey
        && !event.ctrlKey
        && !event.shiftKey
        && !event.altKey
        && !pageLink.hasAttribute('download')
        && (!pageLink.target || pageLink.target === '_self')) {
        const destination = new URL(pageLink.href, window.location.href);
        const isDifferentPage = destination.pathname !== window.location.pathname
            || destination.search !== window.location.search;

        if (destination.origin === window.location.origin && isDifferentPage) {
            sessionStorage.setItem('dashboard-navigation-loading', 'true');
            document.documentElement.classList.add('dashboard-navigation-loading');
            document.querySelector('#dashboard')?.setAttribute('aria-busy', 'true');
        }
    }

    if (navigationFlyoutToggle) {
        const selectedMenu = navigationFlyoutToggle.closest('[data-navigation-flyout]');

        document.querySelectorAll('.sidebar [data-navigation-flyout][open]').forEach((menu) => {
            if (menu !== selectedMenu) menu.open = false;
        });
    }

    if (navigationLink && !navigationFlyoutToggle) {
        document.querySelectorAll('.sidebar [data-navigation-flyout][open]').forEach((menu) => {
            menu.open = false;
        });
    } else if (target && !target.closest('.sidebar [data-navigation-flyout]')) {
        document.querySelectorAll('.sidebar [data-navigation-flyout][open]').forEach((menu) => {
            menu.open = false;
        });
    }

    if (target?.closest('[data-close-dialog]')) {
        target.closest('dialog')?.close();
        return;
    }

    if (action === 'edit-task-status') {
        const statusEditButton = target.closest('[data-action="edit-task-status"]');
        statusEditButton.closest('.task-actions-menu')?.removeAttribute('open');
        openDialog(statusEditButton.dataset.dialog);
        return;
    }

    if (action === 'open-dialog') {
        openDialog(target.closest('[data-action="open-dialog"]').dataset.dialog);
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

    if (action === 'open-edit-branch-dialog') {
        openDialog('edit-branch-dialog');
        return;
    }

    if (action === 'open-add-division-dialog') {
        openDialog('add-division-dialog');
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
        document.documentElement.classList.toggle('sidebar-collapsed');
        localStorage.setItem(sidebarCollapseKey, document.body.classList.contains('sidebar-collapsed') ? 'true' : 'false');
        syncSidebarCollapseButton();
        document.querySelectorAll('.sidebar [data-navigation-flyout][open]').forEach(positionSidebarFlyout);
    } else if (action === 'reset-filters') {
        const form = document.querySelector('#dashboard-filters');
        if (!form) return;

        const target = new URL(window.tabSessionUrl(form.action), window.location.href);
        rememberFilterScroll(target);
        window.location.assign(target.href);
    }

    if (target?.closest('a[href^="#"]') && drawer && !drawer.inert) closeDrawer();
});

document.addEventListener('change', (event) => {
    const target = event.target;
    if (target instanceof HTMLInputElement && target.closest('[data-task-status-form]')) {
        updateTaskStatusPreview(target.closest('[data-task-status-form]'));
        return;
    }

    if (!(target instanceof HTMLSelectElement)) return;

    if (target.closest('[data-task-status-form]')) {
        updateTaskStatusPreview(target.closest('[data-task-status-form]'));
        return;
    }

    if (target.id === 'branches-page-size') {
        submitFilters(target.form);
        return;
    }

    if (target.id === 'period-filter') {
        const isCustomRange = target.value === 'custom';
        if (target.form) updateDashboardDateRange(target.form);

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

document.addEventListener('input', (event) => {
    const target = event.target;

    if (target instanceof HTMLInputElement && target.closest('[data-task-status-form]')) {
        updateTaskStatusPreview(target.closest('[data-task-status-form]'));
    }

    if (target instanceof HTMLInputElement
        && target.type === 'date'
        && target.form?.id === 'dashboard-filters') {
        updateDashboardDateRange(target.form);
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && drawer && !drawer.inert) closeDrawer();

    if (event.key === 'Escape') {
        const openFlyout = document.querySelector('.sidebar [data-navigation-flyout][open]');

        if (openFlyout) {
            openFlyout.open = false;
            openFlyout.querySelector('.navigation__branch-toggle')?.focus();
        }
    }
});

if (drawerBackdrop) {
    drawerBackdrop.addEventListener('click', closeDrawer);
}

/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allow your team to quickly build robust real-time web applications.
 */

import './echo';

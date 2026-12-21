import './echo.js';

const root = document.querySelector('[data-notification-center]');
const toastContainer = document.querySelector('[data-notification-toasts]');

if (root && toastContainer) {
    const elements = {
        toggle: root.querySelector('[data-notification-toggle]'),
        panel: root.querySelector('#notification-panel'),
        list: root.querySelector('[data-notification-list]'),
        status: root.querySelector('[data-notification-status]'),
        count: root.querySelector('[data-notification-count]'),
        readAll: root.querySelector('[data-notification-read-all]'),
        connection: root.querySelector('[data-notification-connection]'),
    };
    const timezone = root.dataset.timezone;
    const state = {
        notifications: [],
        unreadCount: 0,
        ids: new Set(),
        toastTimers: new Map(),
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

    function notificationUrl(value, notification) {
        const fallback = notification?.calendar_event_id ? '/schedule' : '/tasks';
        try {
            const url = new URL(value, window.location.origin);
            return url.origin === window.location.origin ? url.href : fallback;
        } catch {
            return fallback;
        }
    }

    async function request(url, method = 'GET') {
        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        const options = { method, headers, credentials: 'same-origin' };

        if (method !== 'GET') {
            headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
        }

        const response = await fetch(url, options);
        const payload = await response.json();

        if (!response.ok) {
            throw new Error(payload.message || 'Notifikasi tidak dapat dimuat.');
        }

        return payload;
    }

    function setError(message, error = null) {
        elements.status.textContent = message;
        elements.status.hidden = false;
        if (error) {
            console.error(message, error);
        }
    }

    function setUnreadCount(count) {
        state.unreadCount = Math.max(0, Number(count) || 0);
        elements.count.hidden = state.unreadCount === 0;
        elements.count.textContent = state.unreadCount > 99 ? '99+' : String(state.unreadCount);
        elements.count.setAttribute('aria-label', `${state.unreadCount} notifikasi belum dibaca`);
        elements.toggle.setAttribute(
            'aria-label',
            state.unreadCount > 0
                ? `Buka pusat notifikasi, ${state.unreadCount} belum dibaca`
                : 'Buka pusat notifikasi',
        );
        elements.readAll.disabled = state.unreadCount === 0;
    }

    function positionPanel() {
        const bounds = elements.toggle.getBoundingClientRect();
        const panelWidth = elements.panel.getBoundingClientRect().width;
        const left = Math.min(
            Math.max(8, bounds.right - panelWidth),
            window.innerWidth - panelWidth - 8,
        );
        const arrowOffset = bounds.left + bounds.width / 2 - left;

        elements.panel.style.top = `${bounds.bottom + 10}px`;
        elements.panel.style.left = `${left}px`;
        elements.panel.style.right = 'auto';
        elements.panel.style.setProperty('--notification-arrow-offset', `${arrowOffset}px`);
    }

    function dateParts(value) {
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) {
            return null;
        }

        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: timezone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(date);

        return Object.fromEntries(parts.map(({ type, value: partValue }) => [type, partValue]));
    }

    function dateDifferenceInDays(value) {
        const date = dateParts(value);
        const today = dateParts(new Date());
        if (!date || !today) {
            return Number.POSITIVE_INFINITY;
        }

        const dateValue = Date.UTC(Number(date.year), Number(date.month) - 1, Number(date.day));
        const todayValue = Date.UTC(Number(today.year), Number(today.month) - 1, Number(today.day));

        return Math.floor((todayValue - dateValue) / 86_400_000);
    }

    function dateGroup(value) {
        const days = dateDifferenceInDays(value);
        if (days <= 0) {
            return 'Hari ini';
        }
        if (days === 1) {
            return 'Kemarin';
        }
        if (days < 7) {
            return 'Awal pekan ini';
        }

        return 'Lebih lama';
    }

    function relativeTime(value) {
        const timestamp = new Date(value).getTime();
        if (Number.isNaN(timestamp)) {
            return '';
        }

        const elapsedSeconds = Math.max(0, Math.floor((Date.now() - timestamp) / 1000));
        if (elapsedSeconds < 60) {
            return 'Baru saja';
        }
        if (elapsedSeconds < 3600) {
            return `${Math.floor(elapsedSeconds / 60)} menit yang lalu`;
        }
        if (elapsedSeconds < 86_400) {
            return `${Math.floor(elapsedSeconds / 3600)} jam yang lalu`;
        }
        if (dateDifferenceInDays(value) === 1) {
            return 'Kemarin';
        }

        return new Intl.DateTimeFormat('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            timeZone: timezone,
        }).format(new Date(value));
    }

    function renderNotification(notification) {
        const read = Boolean(notification.read_at);
        const url = escapeHtml(notificationUrl(notification.url, notification));
        const contextTitle = notification.schedule_title || notification.task_title || '';
        const sender = notification.sender
            ? `<span class="notification-item__sender">${escapeHtml(notification.sender)}</span>`
            : '';

        return `
            <article class="notification-item${read ? '' : ' is-unread'}" data-notification-item="${escapeHtml(notification.id)}">
                <span class="notification-item__indicator" aria-hidden="true"></span>
                <div class="notification-item__content">
                    <a href="${url}" data-notification-open="${escapeHtml(notification.id)}">
                        <strong>${escapeHtml(notification.title)}</strong>
                        <span>${escapeHtml(notification.description)}</span>
                        <small>${escapeHtml(contextTitle)}${sender ? ` · ${sender}` : ''}</small>
                    </a>
                    <div class="notification-item__footer">
                        <time datetime="${escapeHtml(notification.created_at)}">${escapeHtml(relativeTime(notification.created_at))}</time>
                        ${read ? '' : `<button type="button" data-notification-mark-read="${escapeHtml(notification.id)}">Tandai dibaca</button>`}
                    </div>
                </div>
            </article>
        `;
    }

    function renderNotifications() {
        const groups = new Map();
        const ordered = [...state.notifications].sort((first, second) => (
            new Date(second.created_at).getTime() - new Date(first.created_at).getTime()
        ));

        ordered.forEach((notification) => {
            const group = dateGroup(notification.created_at);
            groups.set(group, [...(groups.get(group) ?? []), notification]);
        });

        const groupOrder = ['Hari ini', 'Kemarin', 'Awal pekan ini', 'Lebih lama'];
        const content = groupOrder
            .filter((group) => groups.has(group))
            .map((group) => `
                <section class="notification-group" aria-label="${group}">
                    <h3>${group}</h3>
                    ${groups.get(group).map(renderNotification).join('')}
                </section>
            `)
            .join('');

        elements.list.innerHTML = content || `
            <div class="notification-empty">
                <span class="material-symbols-outlined" aria-hidden="true">notifications_none</span>
                <strong>Belum ada notifikasi</strong>
                <span>Aktivitas tugas dan jadwal yang relevan akan muncul di sini.</span>
            </div>
        `;
    }

    function showToast(notification) {
        const contextTitle = notification.schedule_title || notification.task_title || '';
        const toast = document.createElement('article');
        toast.className = 'notification-toast';
        toast.dataset.notificationToast = notification.id;
        toast.innerHTML = `
            <a class="notification-toast__content" href="${escapeHtml(notificationUrl(notification.url, notification))}" data-notification-open="${escapeHtml(notification.id)}">
                <strong>${escapeHtml(notification.title)}</strong>
                <span>${escapeHtml(notification.description)}</span>
                <small>${escapeHtml(contextTitle)}${notification.sender ? ` · ${escapeHtml(notification.sender)}` : ''}</small>
            </a>
            <button type="button" class="notification-toast__close" data-notification-dismiss="${escapeHtml(notification.id)}" aria-label="Tutup notifikasi">
                <span class="material-symbols-outlined" aria-hidden="true">close</span>
            </button>
        `;
        toastContainer.append(toast);
        state.toastTimers.set(notification.id, window.setTimeout(() => dismissToast(notification.id), 5000));
    }

    function dismissToast(notificationId) {
        window.clearTimeout(state.toastTimers.get(notificationId));
        state.toastTimers.delete(notificationId);
        toastContainer.querySelector(`[data-notification-toast="${CSS.escape(notificationId)}"]`)?.remove();
    }

    function receiveNotification(notification) {
        if (!notification?.id || state.ids.has(String(notification.id))) {
            return;
        }

        const normalized = {
            ...notification.data,
            id: String(notification.id),
            type: notification.type,
            created_at: notification.created_at,
            read_at: notification.read_at,
        };
        state.ids.add(normalized.id);
        state.notifications.unshift(normalized);
        if (!normalized.read_at) {
            setUnreadCount(state.unreadCount + 1);
        }
        renderNotifications();
        showToast(normalized);
    }

    async function loadNotifications() {
        elements.status.textContent = 'Memuat notifikasi…';
        elements.status.hidden = false;

        try {
            const payload = await request(root.dataset.notificationsUrl);
            const serverNotifications = payload.notifications ?? [];
            const serverIds = new Set(serverNotifications.map((notification) => String(notification.id)));
            const newlyReceived = state.notifications.filter((notification) => !serverIds.has(notification.id));
            state.notifications = [...serverNotifications, ...newlyReceived];
            state.ids = new Set(state.notifications.map((notification) => String(notification.id)));
            setUnreadCount(
                payload.unread_count
                + newlyReceived.filter((notification) => !notification.read_at).length,
            );
            renderNotifications();
            elements.status.hidden = true;
        } catch (error) {
            setError('Notifikasi gagal dimuat. Coba buka kembali panel ini.', error);
        }
    }

    async function markAsRead(notificationId) {
        const notification = state.notifications.find((item) => item.id === notificationId);
        if (!notification || notification.read_at) {
            return;
        }

        const url = root.dataset.readUrlTemplate.replace('__notification__', encodeURIComponent(notificationId));
        const payload = await request(url, 'POST');
        Object.assign(notification, payload.notification);
        setUnreadCount(payload.unread_count);
        renderNotifications();
    }

    async function openNotification(link) {
        try {
            await markAsRead(link.dataset.notificationOpen);
        } catch (error) {
            console.error('Notifikasi gagal ditandai sebagai dibaca sebelum navigasi.', error);
        }

        window.location.assign(window.tabSessionUrl(link.href));
    }

    elements.toggle.addEventListener('click', () => {
        const opening = elements.panel.hidden;
        elements.panel.hidden = !opening;
        elements.toggle.setAttribute('aria-expanded', String(opening));
        if (opening) {
            positionPanel();
            elements.list.focus({ preventScroll: true });
        }
    });

    elements.readAll.addEventListener('click', async () => {
        elements.readAll.disabled = true;
        try {
            const payload = await request(root.dataset.readAllUrl, 'POST');
            const readAt = new Date().toISOString();
            state.notifications.forEach((notification) => {
                notification.read_at ??= readAt;
            });
            setUnreadCount(payload.unread_count);
            renderNotifications();
            elements.status.hidden = true;
        } catch (error) {
            setError('Notifikasi tidak dapat ditandai sebagai dibaca.', error);
        } finally {
            elements.readAll.disabled = state.unreadCount === 0;
        }
    });

    root.addEventListener('click', async (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const dismissButton = target?.closest('[data-notification-dismiss]');
        if (dismissButton) {
            dismissToast(dismissButton.dataset.notificationDismiss);
            return;
        }

        const markButton = target?.closest('[data-notification-mark-read]');
        if (markButton) {
            markButton.disabled = true;
            try {
                await markAsRead(markButton.dataset.notificationMarkRead);
                elements.status.hidden = true;
            } catch (error) {
                setError('Notifikasi tidak dapat ditandai sebagai dibaca.', error);
                markButton.disabled = false;
            }
            return;
        }

        const link = target?.closest('[data-notification-open]');
        if (link) {
            event.preventDefault();
            await openNotification(link);
        }
    });

    toastContainer.addEventListener('click', async (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const link = target?.closest('[data-notification-open]');
        if (link) {
            event.preventDefault();
            await openNotification(link);
        }
    });

    document.addEventListener('click', (event) => {
        if (!root.contains(event.target)) {
            elements.panel.hidden = true;
            elements.toggle.setAttribute('aria-expanded', 'false');
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !elements.panel.hidden) {
            elements.panel.hidden = true;
            elements.toggle.setAttribute('aria-expanded', 'false');
            elements.toggle.focus();
        }
    });

    window.addEventListener('resize', () => {
        if (!elements.panel.hidden) {
            positionPanel();
        }
    });

    const echo = window.Echo;
    if (echo) {
        echo.private(`App.Models.User.${root.dataset.userId}`)
            .listen('.task.notification.created', (event) => receiveNotification(event.notification));

        const connection = echo.connector?.pusher?.connection;
        if (connection) {
            connection.bind('state_change', ({ current }) => {
                elements.connection.hidden = current === 'connected';
                if (current !== 'connected') {
                    elements.connection.textContent = 'Menyambungkan notifikasi…';
                }
                elements.connection.dataset.state = current;
            });
        }
    } else {
        setError('Notifikasi waktu nyata tidak tersedia. Periksa konfigurasi Reverb.');
    }

    loadNotifications();
}

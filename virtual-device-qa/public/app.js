const TOKEN_KEY = 'vdqa.token';

const state = {
    token: localStorage.getItem(TOKEN_KEY),
    user: null,
    stream: null,
    devices: [],
    profilesRendered: false,
    targetDirty: false,
};

const $ = (id) => document.getElementById(id);

async function api(path, { method = 'GET', body } = {}) {
    const response = await fetch(path, {
        method,
        headers: {
            ...(body ? { 'Content-Type': 'application/json' } : {}),
            ...(state.token ? { Authorization: `Bearer ${state.token}` } : {}),
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (response.status === 401) {
        signOut();
        throw new Error('Session expired — sign in again.');
    }
    const text = await response.text();
    const payload = text ? JSON.parse(text) : {};
    if (!response.ok) {
        throw new Error(payload.error || `Request failed (${response.status})`);
    }
    return payload;
}

function showError(element, message) {
    element.textContent = message;
    element.hidden = !message;
}

/* ------------------------------- auth ---------------------------------- */

$('login-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    showError($('login-error'), '');
    try {
        const result = await api('/api/auth/login', {
            method: 'POST',
            body: { username: $('login-username').value, password: $('login-password').value },
        });
        state.token = result.token;
        state.user = result.user;
        localStorage.setItem(TOKEN_KEY, result.token);
        enterApp();
    } catch (error) {
        showError($('login-error'), error.message);
    }
});

$('logout').addEventListener('click', signOut);

function signOut() {
    localStorage.removeItem(TOKEN_KEY);
    state.token = null;
    state.user = null;
    state.stream?.close();
    state.stream = null;
    $('app').hidden = true;
    $('login').hidden = false;
}

function enterApp() {
    $('login').hidden = true;
    $('app').hidden = false;
    $('whoami').textContent = `${state.user.username} · ${state.user.role}`;
    applyRole();
    connectStream();
}

function applyRole() {
    const isAdmin = state.user?.role === 'admin';
    document.querySelectorAll('[data-admin]').forEach((element) => {
        element.disabled = !isAdmin;
        element.title = isAdmin ? '' : 'Administrator role required';
    });
}

/* ------------------------------ streaming ------------------------------- */

function connectStream() {
    state.stream?.close();
    const stream = new EventSource(`/api/stream?token=${encodeURIComponent(state.token)}`);
    state.stream = stream;

    stream.addEventListener('open', () => setConnection('live', 'pill-ok'));
    stream.addEventListener('state', (event) => {
        setConnection('live', 'pill-ok');
        render(JSON.parse(event.data));
    });
    // EventSource retries on its own; the server also recycles the stream
    // periodically so a stalled connection recovers without user action.
    stream.addEventListener('error', () => setConnection('reconnecting…', 'pill-warn'));
}

function setConnection(text, className) {
    const pill = $('conn');
    pill.textContent = text;
    pill.className = `pill ${className}`;
}

/* ------------------------------ rendering ------------------------------- */

function render(snapshot) {
    state.devices = snapshot.devices;
    renderStats(snapshot);
    renderProfiles(snapshot);
    renderTarget(snapshot);
    renderDevices(snapshot.devices);
    appendLogs(snapshot.logs);

    $('allowlist-hint').textContent = `Allowlisted: ${snapshot.allowedDomains.join(', ') || 'none configured'}`;
    $('create-count').max = String(snapshot.limits.maxDevices);
}

function renderStats(snapshot) {
    const { total, running, pendingCommands, byStatus } = snapshot.stats;
    const cards = [
        ['Devices', `${total} / ${snapshot.limits.maxDevices}`],
        ['Running', running],
        ['Loading', byStatus.loading || 0],
        ['Ready', byStatus.ready || 0],
        ['Errors', byStatus.error || 0],
        ['Queued commands', pendingCommands],
    ];
    $('stats').innerHTML = cards
        .map(([label, value]) => `<div class="stat"><div class="stat-value">${value}</div><div class="stat-label">${label}</div></div>`)
        .join('');
}

function renderProfiles(snapshot) {
    if (state.profilesRendered) return;
    $('create-profile').innerHTML = snapshot.profiles
        .map((profile) => `<option value="${profile.id}">${escapeHtml(profile.label)} — ${profile.width}×${profile.height}</option>`)
        .join('');
    state.profilesRendered = true;
}

function renderTarget(snapshot) {
    const input = $('target-url');
    if (!state.targetDirty && document.activeElement !== input) {
        input.value = snapshot.targetUrl || '';
    }
}

const STATUS_CLASS = {
    ready: 'pill-ok',
    idle: 'pill-muted',
    loading: 'pill-warn',
    starting: 'pill-warn',
    stopped: 'pill-muted',
    error: 'pill-err',
};

function renderDevices(devices) {
    $('devices-empty').hidden = devices.length > 0;
    const isAdmin = state.user?.role === 'admin';

    $('devices').innerHTML = devices
        .map((device) => {
            const duration = device.sessionDurationMs ? formatDuration(device.sessionDurationMs) : '—';
            const load = device.loadTimeMs ? `${device.loadTimeMs} ms` : '—';
            return `
            <article class="device">
                <div class="device-head">
                    <span class="device-name">${escapeHtml(device.name)}</span>
                    <span class="pill ${STATUS_CLASS[device.status] || 'pill-muted'}">${device.status}</span>
                </div>
                <div class="device-meta">
                    ${escapeHtml(device.profileLabel)} · ${device.viewport ? `${device.viewport.width}×${device.viewport.height}` : '—'}
                    · ${escapeHtml(device.locale)} · ${escapeHtml(device.timezoneId)}
                </div>
                <div class="device-meta">
                    uptime ${duration} · load ${load} · navigations ${device.navigationCount}
                </div>
                <div class="device-url">${device.currentUrl ? escapeHtml(device.currentUrl) : 'no page loaded'}</div>
                ${device.lastError ? `<div class="error-text">${escapeHtml(device.lastError)}</div>` : ''}
                <div class="device-actions">
                    <button class="btn btn-sm" data-action="start" data-id="${device.id}" ${isAdmin ? '' : 'disabled'}>Start</button>
                    <button class="btn btn-sm" data-action="stop" data-id="${device.id}" ${isAdmin ? '' : 'disabled'}>Stop</button>
                    <button class="btn btn-sm" data-action="restart" data-id="${device.id}" ${isAdmin ? '' : 'disabled'}>Restart</button>
                    <button class="btn btn-sm" data-action="remove" data-id="${device.id}" ${isAdmin ? '' : 'disabled'}>Remove</button>
                </div>
            </article>`;
        })
        .join('');
}

let lastLogId = 0;

function appendLogs(entries) {
    if (!entries.length) return;
    const container = $('logs');
    const pinned = container.scrollTop + container.clientHeight >= container.scrollHeight - 40;

    for (const entry of entries) {
        if (entry.id <= lastLogId) continue;
        lastLogId = entry.id;
        const line = document.createElement('div');
        line.className = 'log-line';
        const scope = entry.deviceId ? `[${entry.deviceId}] ` : entry.actor ? `[${entry.actor}] ` : '';
        line.innerHTML = `<span class="log-ts">${new Date(entry.ts).toLocaleTimeString()}</span>` +
            `<span class="log-${entry.level}">${escapeHtml(scope + entry.message)}</span>`;
        container.appendChild(line);
    }

    while (container.childElementCount > 400) {
        container.removeChild(container.firstElementChild);
    }
    if (pinned) container.scrollTop = container.scrollHeight;
}

/* ------------------------------- actions -------------------------------- */

$('target-url').addEventListener('input', () => { state.targetDirty = true; });

$('target-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    showError($('target-error'), '');
    try {
        await api('/api/target', { method: 'POST', body: { url: $('target-url').value } });
        state.targetDirty = false;
    } catch (error) {
        showError($('target-error'), error.message);
    }
});

$('launch').addEventListener('click', async () => {
    showError($('target-error'), '');
    try {
        await api('/api/launch', { method: 'POST', body: { url: $('target-url').value } });
        state.targetDirty = false;
    } catch (error) {
        showError($('target-error'), error.message);
    }
});

$('create-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    showError($('create-error'), '');
    try {
        await api('/api/devices', {
            method: 'POST',
            body: {
                profileId: $('create-profile').value,
                count: Number($('create-count').value) || 1,
                locale: $('create-locale').value.trim() || 'en-US',
                timezoneId: $('create-timezone').value.trim() || 'UTC',
            },
        });
    } catch (error) {
        showError($('create-error'), error.message);
    }
});

$('devices').addEventListener('click', async (event) => {
    const button = event.target.closest('button[data-action]');
    if (!button) return;
    const { action, id } = button.dataset;
    button.disabled = true;
    try {
        if (action === 'remove') {
            await api(`/api/devices/${id}`, { method: 'DELETE' });
        } else {
            await api(`/api/devices/${id}/${action}`, { method: 'POST' });
        }
    } catch (error) {
        showError($('create-error'), error.message);
    } finally {
        button.disabled = false;
    }
});

document.querySelectorAll('[data-fleet]').forEach((button) => {
    button.addEventListener('click', async () => {
        try {
            await api(`/api/fleet/${button.dataset.fleet}`, { method: 'POST' });
        } catch (error) {
            showError($('create-error'), error.message);
        }
    });
});

$('clear-log-view').addEventListener('click', () => { $('logs').innerHTML = ''; });

/* -------------------------------- utils --------------------------------- */

function formatDuration(ms) {
    const seconds = Math.floor(ms / 1000);
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const rest = seconds % 60;
    return hours > 0 ? `${hours}h ${minutes}m` : minutes > 0 ? `${minutes}m ${rest}s` : `${rest}s`;
}

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[char]);
}

/* -------------------------------- boot ---------------------------------- */

(async function boot() {
    if (!state.token) return;
    try {
        const { user } = await api('/api/auth/me');
        state.user = user;
        enterApp();
    } catch {
        signOut();
    }
})();

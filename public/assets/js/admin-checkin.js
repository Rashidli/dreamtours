/*
 * Check-in marks without reloading, and without signal (CRM §11 "temporary offline mode").
 *
 * Loaded on the office roster (/admin/departures/{id}/passengers) and the leader's trip page (/admin/my-trips/{id}).
 * - A mark is sent with fetch; the server answers with the new state (RosterController::attendance).
 * - No signal: the mark is kept on this phone (localStorage, per signed-in user), shown at once as
 *   "waiting to sync", and the counts update. It is sent when the connection is back, in the order tapped,
 *   with the time it was tapped and a client id (a resend counts once).
 * - If someone else changed that passenger after the offline tap, their mark stays and a warning says so.
 * - On My trips a service worker keeps the last copy of the page so it opens again without signal.
 * Without this script the forms still post normally.
 */
(function () {
    'use strict';
    var dataEl = document.getElementById('rs-roster-data');
    if (!dataEl || !window.fetch || !window.JSON) return;
    var cfg;
    try { cfg = JSON.parse(dataEl.textContent); } catch (e) { return; }
    var KEY = 'dt-checkin-queue-' + cfg.user;
    var STATES = ['checked_in', 'no_show', 'boarded', 'not_arrived'];

    /* ---------- Storage (may be unavailable: private mode) ---------- */
    var memQueue = [];
    function load() { try { return JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) { return memQueue; } }
    function save(q) { memQueue = q; try { localStorage.setItem(KEY, JSON.stringify(q)); } catch (e) {} }
    function uuid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) { var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 3 | 8)).toString(16); });
    }
    function token(form) { var t = form && form.querySelector('input[name=_token]'); return t ? t.value : ((document.querySelector('meta[name=csrf-token]') || {}).content || ''); }
    function label(s) { return s === 'expected' || !s ? 'Expected' : (cfg.statuses[s] ? cfg.statuses[s][0] : s); }
    function isUndo(from, to) { return from !== to && (cfg.forward[from === 'expected' ? '' : from] || []).indexOf(to) === -1; }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
    function toast(msg, tone) { if (window.dtToast) window.dtToast(msg, tone ? { tone: tone, delay: 0 } : {}); }

    /* ---------- Counts (summary table, stat tiles, progress bar) ---------- */
    function counts(ids) {
        var c = { expected: 0, arrived: 0, boarded: 0, missing: 0, no_show: 0 };
        ids.forEach(function (id) {
            var s = cfg.pax[id][1];
            c.expected++;
            if (s === 'checked_in' || s === 'boarded') c.arrived++;
            if (s === 'boarded') c.boarded++;
            if (s === 'expected' || s === 'not_arrived') c.missing++;
            if (s === 'no_show') c.no_show++;
        });
        return c;
    }
    function setCell(el, key, n) {
        if (key === 'missing' && el.tagName === 'TD' && el.hasAttribute('data-href')) {
            el.innerHTML = n ? '<a class="text-danger" href="' + esc(el.getAttribute('data-href')) + '">' + n + '</a>' : '0';
            el.classList.toggle('text-danger', !!n); el.classList.toggle('text-muted', !n); el.classList.toggle('fw-normal', !n);
            var row = el.closest('tr');
            if (row && row.hasAttribute('data-sum-row')) row.classList.toggle('is-done', !n && parseInt((row.querySelector('[data-sum$=":expected"]') || {}).textContent || '0', 10) > 0);
            return;
        }
        el.textContent = n;
    }
    function refreshCounts() {
        var ids = Object.keys(cfg.pax), byStop = {};
        ids.forEach(function (id) { var st = cfg.pax[id][0]; (byStop[st] = byStop[st] || []).push(id); });
        var total = counts(ids);
        document.querySelectorAll('[data-sum]').forEach(function (el) {
            var parts = el.getAttribute('data-sum').split(':'), c = parts[0] === 'total' ? total : counts(byStop[parts[0]] || []);
            setCell(el, parts[1], c[parts[1]]);
        });
        document.querySelectorAll('[data-sum-boarded-note]').forEach(function (el) { el.textContent = total.boarded + ' boarded'; });
        document.querySelectorAll('[data-sum-missing-text]').forEach(function (el) { el.textContent = total.missing ? total.missing + ' still missing' : 'Everyone is here'; });
        var tile = document.querySelector('.rs-stat[data-stat="missing"]');
        if (tile) { tile.classList.toggle('is-danger', !!total.missing); tile.classList.toggle('is-done', !total.missing && total.expected > 0); }
        var bar = document.querySelector('[data-seg-bar]');
        if (bar) {
            var pct = function (n) { return total.expected ? Math.round(n / total.expected * 10000) / 100 : 0; };
            var set = function (k, n) { var s = bar.querySelector('[data-seg="' + k + '"]'); if (s) s.style.width = pct(n) + '%'; };
            set('boarded', total.boarded); set('checked', total.arrived - total.boarded); set('noshow', total.no_show);
            bar.setAttribute('aria-label', total.arrived + ' of ' + total.expected + ' arrived, ' + total.no_show + ' no-show');
        }
    }

    /* ---------- One passenger's mark ---------- */
    function rowOf(pax) { return document.getElementById('p-' + pax); }
    function markOf(pax) { return document.querySelector('.rs-mark[data-pax="' + pax + '"]'); }
    function setRowState(pax, status) {
        var row = rowOf(pax);
        if (row) {
            row.className = row.className.replace(/\bis-(expected|checked_in|boarded|not_arrived|no_show|noshow)\b/g, '').replace(/\btable-danger\b/g, '').replace(/\s+/g, ' ').trim();
            row.classList.add('is-' + status);
            if (status === 'no_show') row.classList.add(row.tagName === 'TR' ? 'table-danger' : 'is-noshow');
        }
        if (cfg.pax[pax]) cfg.pax[pax][1] = status;
    }
    // Server-rendered mark (after a successful send).
    function showServer(pax, html) {
        var old = markOf(pax);
        if (!old) return;
        var wrap = document.createElement('div'); wrap.innerHTML = html.trim();
        var fresh = wrap.firstElementChild;
        if (fresh) old.replaceWith(fresh);
    }
    // A mark waiting on this phone: same buttons the server would offer, with an Undo for your own mark.
    function showPending(item) {
        var old = markOf(item.pax);
        if (!old) return;
        var s = item.status, size = old.getAttribute('data-size') || '', meta = cfg.statuses[s];
        var t = new Date(item.at), time = t.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        var state = s === 'expected'
            ? '<span class="badge rounded-pill bg-light text-body">Expected</span>'
            : '<span class="badge rounded-pill bg-' + meta[1] + '"><i class="' + meta[2] + ' me-1"></i>' + esc(meta[0]) + '</span>';
        state += '<span class="text-muted ms-1 rs-state-when">' + esc(time) + ' · <span class="rs-pending"><i class="ri-cloud-off-line"></i> waiting to sync</span></span>';
        if (item.note) state += '<span class="sub rs-state-note">“' + esc(item.note) + '”</span>';
        var btn = function (v, cls, text, title) { return '<button class="btn ' + size + ' ' + cls + '" name="status" value="' + v + '"' + (title ? ' title="' + title + '"' : '') + '>' + text + '</button>'; };
        var forward = STATES.filter(function (v) { return v !== s && !isUndo(s, v); });
        var back = STATES.filter(function (v) { return v !== s && isUndo(s, v); });
        var html = '<div class="rs-mark" data-pax="' + item.pax + '" data-status="' + s + '" data-size="' + esc(size) + '" data-pending="1"><div class="rs-state">' + state + '</div>'
            + '<form method="post" action="' + esc(item.url) + '" class="mt-2 d-print-none rs-mark-form"><input type="hidden" name="_token" value="' + esc(item.token) + '">';
        [forward.slice(0, 2), forward.slice(2)].forEach(function (group, gi) {
            if (!group.length) return;
            html += '<div class="d-flex flex-wrap gap-1 ' + (gi ? 'rs-alt-row' : 'rs-go-row') + '">' + group.map(function (v) {
                var m = cfg.statuses[v];
                return btn(v, 'btn-outline-' + m[1] + ' rs-go rs-go-' + v + ' ' + (gi ? 'rs-go-alt' : 'rs-go-main'), '<i class="' + m[2] + ' me-1"></i>' + esc(m[0]));
            }).join('') + '</div>';
        });
        if (s !== 'expected') {
            html += '<div class="d-flex flex-wrap align-items-center gap-1 mt-1 rs-back-row">' + btn('expected', 'btn-light rs-undo', '<i class="ri-arrow-go-back-line me-1"></i>Undo', 'Back to expected (clears this mark)');
            if (back.length) html += '<span class="text-muted rs-back-label">or change to</span>' + back.map(function (v) { return btn(v, 'btn-link rs-back', esc(label(v)), 'Undo: changes the earlier mark'); }).join('');
            html += '</div>';
        }
        html += '<details class="mt-1 rs-note"><summary class="text-muted" style="cursor:pointer">Add a note</summary><div class="input-group mt-1"><input class="form-control" name="note" maxlength="255" placeholder="e.g. Called, 5 min late" aria-label="Note">'
            + btn(s === 'expected' ? 'checked_in' : s, 'btn-outline-primary', s === 'expected' ? 'Save &amp; check in' : 'Save') + '</div></details>';
        html += '</form></div>';
        var wrap = document.createElement('div'); wrap.innerHTML = html;
        old.replaceWith(wrap.firstElementChild);
    }

    /* ---------- Sync bar ---------- */
    var bar = document.createElement('div');
    bar.className = 'dt-sync'; bar.setAttribute('role', 'status'); bar.setAttribute('aria-live', 'polite'); bar.hidden = true;
    document.body.appendChild(bar);
    var syncing = false, sessionLost = false;
    function showBar() {
        var n = load().length;
        if (sessionLost && n) {
            bar.className = 'dt-sync is-critical';
            bar.innerHTML = '<i class="ri-lock-line"></i><span>Signed out. ' + n + ' check-in ' + (n === 1 ? 'mark is' : 'marks are') + ' kept on this phone — <a href="' + location.pathname + '">sign in again</a> to send ' + (n === 1 ? 'it' : 'them') + '.</span>';
        } else if (!navigator.onLine) {
            bar.className = 'dt-sync is-offline';
            bar.innerHTML = '<i class="ri-wifi-off-line"></i><span>No connection. ' + (n ? n + ' ' + (n === 1 ? 'mark' : 'marks') + ' waiting — sent automatically when the signal is back.' : 'You can keep checking people in.') + '</span>';
        } else if (n) {
            bar.className = 'dt-sync';
            bar.innerHTML = '<i class="ri-refresh-line' + (syncing ? ' dt-spin' : '') + '"></i><span>' + (syncing ? 'Sending ' : '') + n + ' ' + (n === 1 ? 'mark' : 'marks') + (syncing ? '…' : ' waiting to sync.') + '</span>' + (syncing ? '' : '<button type="button" class="btn btn-sm btn-light" data-dt-sync-now>Send now</button>');
        } else { bar.hidden = true; document.body.classList.remove('has-dt-sync'); return; }
        bar.hidden = false; document.body.classList.add('has-dt-sync');
    }
    bar.addEventListener('click', function (e) { if (e.target.closest('[data-dt-sync-now]')) flush(); });

    /* ---------- Sending ---------- */
    function send(item) {
        var body = new FormData();
        body.append('_token', item.token);
        body.append('status', item.status);
        if (item.note) body.append('note', item.note);
        body.append('client_id', item.id);
        body.append('client_at', item.at);
        body.append('base', item.base);
        body.append('size', item.size || '');
        return fetch(item.url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                if (r.redirected || r.status === 401 || r.status === 419) return { kind: 'session' };
                return r.json().catch(function () { return {}; }).then(function (j) { return { kind: r.ok ? 'ok' : 'rejected', status: r.status, body: j }; });
            }, function () { return { kind: 'network' }; });
    }
    function rejectionText(res) {
        var b = res.body || {};
        if (b.errors) { var k = Object.keys(b.errors)[0]; if (k) return b.errors[k][0]; }
        if (res.status === 403) return 'You can no longer check in passengers on this trip.';
        if (res.status === 404) return 'This passenger is no longer on the trip.';
        return b.message || 'The mark could not be saved.';
    }
    function handle(item, res) {
        if (res.kind === 'ok') {
            var b = res.body;
            showServer(item.pax, b.html);
            setRowState(item.pax, b.status);
            if (b.result === 'conflict') toast(b.message, 'warning');
            else if (!item.queued) toast(b.message);
            return true;
        }
        if (res.kind === 'rejected') {
            toast(item.name + ': ' + rejectionText(res), 'critical');
            return true; // drop it: sending again would fail the same way
        }
        return false;
    }
    function scheduleCacheRefresh() {
        // Keep the offline copy of this page current (the service worker stores what the network returns).
        if (!cfg.offlinePages || !navigator.serviceWorker || !navigator.serviceWorker.controller) return;
        clearTimeout(scheduleCacheRefresh.t);
        scheduleCacheRefresh.t = setTimeout(function () { fetch(location.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } }).catch(function () {}); }, 4000);
    }
    function flush() {
        if (syncing) return;
        var q = load();
        if (!q.length) { showBar(); return; }
        syncing = true; showBar();
        var step = function () {
            var queue = load();
            if (!queue.length) { syncing = false; showBar(); toast('All check-in marks are sent.'); refreshCounts(); scheduleCacheRefresh(); return; }
            var item = queue[0];
            item.queued = true;
            send(item).then(function (res) {
                if (res.kind === 'session') { sessionLost = true; syncing = false; showBar(); return; }
                if (res.kind === 'network') { syncing = false; showBar(); return; }
                sessionLost = false;
                handle(item, res);
                save(load().filter(function (x) { return x.id !== item.id; }));
                reapplyPending();
                refreshCounts();
                step();
            });
        };
        step();
    }
    // Marks still waiting are drawn over what the page shows (also after reopening the page offline).
    function reapplyPending() {
        var last = {};
        load().forEach(function (item) { if (String(item.departure) === String(cfg.departure)) last[item.pax] = item; });
        Object.keys(last).forEach(function (pax) { showPending(last[pax]); setRowState(pax, last[pax].status); });
    }

    /* ---------- Taps ---------- */
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains('rs-mark-form')) return;
        var submitter = e.submitter || form.querySelector('button[name=status]');
        if (!submitter || !submitter.value) return;
        e.preventDefault();
        var mark = form.closest('.rs-mark'), pax = mark.getAttribute('data-pax');
        var nameEl = rowOf(pax) && rowOf(pax).querySelector('.mt-pax-name, .rs-name, td .fw-semibold');
        var noteEl = form.querySelector('input[name=note]');
        var item = {
            id: uuid(), url: form.action, token: token(form), departure: cfg.departure, pax: pax,
            status: submitter.value, note: noteEl && noteEl.value.trim() ? noteEl.value.trim() : '',
            at: new Date().toISOString(), base: mark.getAttribute('data-status') || 'expected',
            size: mark.getAttribute('data-size') || '', name: nameEl ? nameEl.textContent.trim() : 'Passenger'
        };
        var waiting = load().some(function (x) { return x.pax === pax; });
        var queueIt = function () {
            item.queued = true;
            var q = load(); q.push(item); save(q);
            showPending(item); setRowState(pax, item.status); refreshCounts(); showBar();
        };
        // Earlier marks for this person still waiting: keep the order, queue this one behind them.
        if (!navigator.onLine || waiting || load().length) { queueIt(); if (navigator.onLine) flush(); return; }
        form.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
        send(item).then(function (res) {
            if (res.kind === 'network') { queueIt(); return; }
            if (res.kind === 'session') { queueIt(); sessionLost = true; showBar(); return; }
            form.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
            handle(item, res);
            refreshCounts(); scheduleCacheRefresh();
        });
    });

    window.addEventListener('online', function () { sessionLost = false; flush(); });
    window.addEventListener('offline', showBar);
    setInterval(function () { if (navigator.onLine && load().length && !sessionLost) flush(); }, 20000);
    reapplyPending(); refreshCounts(); showBar();
    if (navigator.onLine) flush();

    /* ---------- Offline copy of My trips ---------- */
    if (cfg.offlinePages && navigator.serviceWorker && location.protocol === 'https:') {
        navigator.serviceWorker.register('/my-trips-sw.js', { scope: '/admin/my-trips' }).catch(function () {});
    }
})();

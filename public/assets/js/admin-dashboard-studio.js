/* Customizable dashboard + Dashboard Settings Studio (Alpine.js component, no build step).
 * The panel edits `dash` (a copy of the saved configuration); every change re-renders the dashboard at once and,
 * when it changes what is counted, re-queries the server in one batch. Save stores the whole copy.
 * Figures are computed on the server with the person's access; this script only formats them. */
(function () {
  'use strict';

  const BAD_WHEN_UP = ['sales_cancelled_bookings', 'sales_unanswered_leads', 'sales_pending_bookings', 'sales_expiring_holds', 'fin_outstanding_balances', 'fin_overdue_payments',
    'fin_pending_deposits', 'fin_overdue_instalments', 'fin_refunds_issued', 'fin_pending_refunds', 'fin_total_expenses', 'mkt_advertising_spend', 'mkt_cost_per_lead', 'mkt_cost_per_booking',
    'ops_cancelled_trips', 'ops_low_occupancy', 'ops_below_min_pax', 'ops_unassigned_vehicles', 'ops_unassigned_drivers', 'ops_unassigned_leaders', 'ops_missing_passenger_info',
    'ops_unassigned_seats', 'mkt_dnc_requests', 'mkt_privacy_requests', 'web_draft_tours', 'web_expired_tours', 'web_seo_issues', 'web_missing_tour_info', 'web_failed_emails', 'web_pending_emails', 'web_pending_admin_tasks', 'sales_contact_requests', 'sales_visa_enquiries'];
  const SLOTS = ['var(--series-1)', 'var(--series-2)', 'var(--series-3)', 'var(--series-4)', 'var(--series-5)', 'var(--series-6)', 'var(--series-7)'];
  const VALUE_KEYS = ['type_key', 'display', 'date_range', 'date_basis', 'filters', 'show_comparison', 'comparison_period'];
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const clone = (o) => JSON.parse(JSON.stringify(o));
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  // Owner preview ("see as a role"): figures and alerts are fetched as that role; nothing can be saved.
  let previewRole = null;
  function api(url, method, body, signal) {
    if (previewRole) {
      const readOnly = method === 'GET' || /\/query$/.test(url);
      if (!readOnly) return Promise.reject(new Error('This is a preview. Leave the preview to make changes.'));
      if (method === 'GET') url += (url.includes('?') ? '&' : '?') + 'as_role=' + encodeURIComponent(previewRole);
      else body = Object.assign({}, body, { as_role: previewRole });
    }
    return fetch(url, {
      method, signal, credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: body ? JSON.stringify(body) : undefined,
    }).then(async (r) => {
      const data = await r.json().catch(() => ({}));
      if (!r.ok) {
        const msg = data.message || (data.errors && Object.values(data.errors)[0]?.[0]) || ('Request failed (' + r.status + ')');
        throw Object.assign(new Error(msg), { status: r.status });
      }
      return data;
    });
  }

  window.dashStudio = function (boot) {
    return {
      boot,
      dash: clone(boot.dashboard),
      savedJson: JSON.stringify(boot.dashboard),
      saveUrl: boot.urls.save,
      dashboards: boot.dashboards,
      results: {},
      loading: true,
      lastUpdated: null,
      filters: { date_range: 'this_month', from: '', to: '', category: '', location: '', currency: 'CAD' },
      calShiftBy: {},
      ui: { panel: false, wide: false, tab: 'general', edit: false, modal: null, search: '', tourSearch: '', module: '', addTo: '', confirm: null, toast: null, saving: false, newName: '', newPreset: 'custom', newCompany: false, mobileOrder: false, accessRole: '', staffSearch: '' },
      modalCopy: null,
      accessDraft: boot.access ? JSON.parse(JSON.stringify(boot.access.matrix)) : {},
      accessSaving: false,
      vw: 0,
      alerts: boot.alerts || [],
      alertRules: boot.alertRules || [],
      alertsOpen: {},
      ruleCopy: null,
      checking: false,
      dragRef: null, dropRef: null, dropSection: null,
      seq: 0, timer: null, refreshTimer: null, controller: null, systemDark: false,
      undoStack: [], undoLast: null, undoAt: 0, undoing: false, adminTheme: 'light', adminDark: false,
      versions: null, versionsLoading: false,

      init() {
        previewRole = this.boot.preview || null;
        document.body.classList.add('ds-page');
        if (this.boot.previewRoles && this.boot.previewRoles.length) document.body.classList.add('ds-has-dock');
        this.systemDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', (e) => { this.systemDark = e.matches; });
        this.narrow = window.matchMedia('(max-width: 767px)').matches;
        window.matchMedia('(max-width: 767px)').addEventListener?.('change', (e) => { this.narrow = e.matches; });
        this.dash.widgets.forEach((w) => { w.ref = w.ref || 'w' + w.id; });
        const folded = localStorage.getItem('dt-dash-alerts-folded');
        this.alertsFolded = folded === null ? this.narrow : folded === '1';
        this.applyFilterDefaults(true);
        if (boot.tab) { this.ui.panel = true; this.ui.tab = boot.tab; }
        // The open Studio tab is in the address (?tab=…) so a reload or a shared link opens it; each tab starts at its top.
        this.$watch('ui.tab', () => { this.syncTabUrl(); const body = document.querySelector('.ds-panel-body'); if (body) body.scrollTop = 0; });
        this.$watch('ui.panel', () => this.syncTabUrl());
        this.ui.addTo = this.dash.sections[0]?.id ?? '';
        this.query();
        this.setupRefresh();
        document.addEventListener('visibilitychange', () => { if (!document.hidden && this.stale) { this.stale = false; this.query(true); } });
        window.addEventListener('beforeunload', (e) => { if (this.dirty) { e.preventDefault(); e.returnValue = ''; } });
        // Charts measure their box: tell them when the panel opens, closes or changes width.
        this.$watch('ui.panel', () => setTimeout(() => window.dispatchEvent(new Event('resize')), 360));
        this.$watch('ui.wide', () => setTimeout(() => window.dispatchEvent(new Event('resize')), 360));
        this.$watch('dash.settings.refresh_minutes', () => this.setupRefresh());
        // Charts are drawn at their card's real width: redraw when the window or the panel changes size.
        let rt;
        window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(() => { this.vw++; }, 120); });
        this.$watch('dash.settings.hide_money', () => this.query(true));
        // Appearance is each person's admin-wide choice (top bar switch); the dashboard follows it.
        this.adminTheme = window.adminTheme ? window.adminTheme.get() : 'light';
        this.adminDark = window.adminTheme ? window.adminTheme.isDark() : false;
        document.addEventListener('admin-theme', (e) => { this.adminTheme = e.detail.theme; this.adminDark = e.detail.dark; setTimeout(() => { this.vw++; }, 50); });
        // Undo: every change to the layout is remembered (quick typing counts as one step).
        this.undoLast = JSON.stringify(this.dash);
        this.$watch('dash', () => this.trackUndo());
        document.addEventListener('keydown', (e) => {
          if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 'z' || e.shiftKey) return;
          if (e.target.closest('input, textarea, select, [contenteditable]') || !this.undoStack.length || !this.canEdit) return;
          e.preventDefault();
          this.undo();
        });
      },
      trackUndo() {
        if (this.undoing) return;
        const now = JSON.stringify(this.dash);
        if (now === this.undoLast) return;
        if (Date.now() - this.undoAt > 700) {
          this.undoStack.push(this.undoLast);
          if (this.undoStack.length > 40) this.undoStack.shift();
        }
        this.undoAt = Date.now();
        this.undoLast = now;
      },
      resetUndo() { this.undoStack = []; this.undoLast = JSON.stringify(this.dash); this.undoAt = 0; },
      undo() {
        if (!this.undoStack.length || !this.canEdit) return;
        const prev = this.undoStack.pop();
        this.undoing = true;
        this.dash = JSON.parse(prev);
        this.undoLast = prev;
        this.$nextTick(() => { this.undoing = false; });
        this.query();
        this.toast('Undone' + (this.undoStack.length ? ' · ' + this.undoStack.length + ' more' : ''));
      },
      // ── Version history (kept on the server before each save, reset and restore) ─────────
      loadVersions() {
        this.versionsLoading = true;
        api(this.boot.urls.base + '/' + this.dash.id + '/versions', 'GET')
          .then((data) => { this.versions = data.versions; this.versionsLoading = false; })
          .catch((e) => { this.versionsLoading = false; this.toast(e.message, true); });
      },
      restoreVersion(v) {
        if (!this.canEdit) return this.readOnly();
        this.ui.confirm = {
          title: 'Restore the version of ' + v.atText + '?',
          text: 'The layout goes back to how it was then (' + v.sections + ' sections, ' + v.widgets + ' widgets). Today\'s layout is kept in the history, so you can switch back. Bookings, payments and other records are not affected.',
          action: () => api(this.boot.urls.base + '/' + this.dash.id + '/versions/' + v.id + '/restore', 'POST').then((data) => {
            data.dashboard.widgets.forEach((w) => { w.ref = 'w' + w.id; });
            this.dash = data.dashboard;
            this.savedJson = JSON.stringify(this.dash);
            this.versions = data.versions;
            this.resetUndo();
            this.results = {};
            this.query();
            this.toast(data.message || 'Restored');
          }).catch((e) => this.toast(e.message, true)),
        };
      },

      // ── State helpers ─────────────────────────────────────────────────────────────────────
      get s() { return this.dash.settings; },
      get dirty() { return JSON.stringify(this.dash) !== this.savedJson; },
      get dark() { return this.adminDark; },
      setTheme(theme) { if (window.adminTheme) window.adminTheme.set(theme); },
      get rootClass() { return { 'ds-dark': this.dark, 'ds-compact': this.s.compact, 'settings-open': this.ui.panel, 'is-editing': this.ui.edit }; },
      get locked() { return !!this.s.layout_locked; },
      // A locked layout cannot be rearranged: not by dragging, arrows, width, sections, adding or removing cards.
      // A refresh interval that is not one of the presets (Custom…).
      refreshCustom() { const m = this.s.refresh_minutes; return m != null && !this.boot.refresh.some((o) => o.value === m); },
      moreFilterCount() {
        const f = (this.modalCopy && this.modalCopy.filters) || {};
        return (f.tours || []).length + (f.destinations || []).length + (f.payment_status || []).length + (f.currency ? 1 : 0);
      },
      syncTabUrl() {
        if (this.boot.preview) return;
        const u = new URL(location.href);
        if (this.ui.panel) u.searchParams.set('tab', this.ui.tab); else u.searchParams.delete('tab');
        history.replaceState(history.state, '', u);
      },
      blockedByLock() { if (!this.locked) return false; this.toast('The layout is locked. Turn off "Lock layout" to move, resize, add or remove cards.'); return true; },
      get canEdit() { return !!this.dash.editable && !this.boot.preview; },
      def(key) { return key === 'custom_chart' ? this.boot.chartDef : (this.boot.catalog.find((c) => c.key === key) || null); },
      title(w) { return (w.title && w.title.trim()) || this.def(w.type_key)?.label || w.type_key; },
      sectionWidgets(section) {
        let list = this.dash.widgets.filter((w) => String(w.section_id) === String(section.id));
        if (this.narrow && !this.ui.edit) {
          list = list.filter((w) => !w.mobile_hidden).slice().sort((a, b) => (a.mobile_position ?? 9999) - (b.mobile_position ?? 9999));
        }
        return list;
      },
      visibleWidgets(section) {
        return this.sectionWidgets(section).filter((w) => {
          if (this.ui.edit) return true;
          if (!w.enabled) return false;
          const r = this.results[w.ref];
          if (r && r.restricted) return false;
          if (!this.s.show_zero && r && !r.unavailable && (r.value === 0 || r.value === 0.0) && ['count', 'money', 'percent'].includes(r.unit)) return false;
          return true;
        });
      },
      sectionShown(section) {
        if (this.ui.edit) return true;
        if (!section.visible) return false;
        // A section with nothing this person may see collapses away (guide §7), whatever the setting.
        if (this.visibleWidgets(section).length === 0) return false;
        return true;
      },
      roleLabel() {
        if (this.boot.can.owner) return 'Owner';
        if (this.boot.preview) return 'View only';
        return this.dash.personal ? 'Personal' : (this.canEdit ? 'Manager' : 'View only');
      },

      // ── Filters ───────────────────────────────────────────────────────────────────────────
      applyFilterDefaults(first) {
        const saved = first && this.s.remember_filters ? (this.readLocalFilters() || this.boot.savedFilters) : null;
        this.filters = Object.assign({ date_range: this.s.date_range, from: '', to: '', category: this.s.category ?? '', location: this.s.location ?? '', currency: this.s.currency }, saved || {});
        if (!this.boot.currencies.find((c) => c.code === this.filters.currency && c.rate)) this.filters.currency = 'CAD';
      },
      readLocalFilters() {
        try { return JSON.parse(localStorage.getItem('dt-dash-filters-' + this.dash.id) || 'null'); } catch (e) { return null; }
      },
      filtersChanged() {
        if (this.filters.date_range === 'custom' && (!this.filters.from || !this.filters.to)) return;
        if (this.s.remember_filters) {
          try { localStorage.setItem('dt-dash-filters-' + this.dash.id, JSON.stringify(this.filters)); } catch (e) { /* private mode */ }
          clearTimeout(this.prefTimer);
          if (!this.boot.preview) this.prefTimer = setTimeout(() => api(this.boot.urls.prefs, 'POST', { dashboard_id: this.dash.id, filters: this.filters }).catch(() => {}), 800);
        }
        this.query();
      },
      periodText() {
        if (this.filters.date_range === 'custom' && this.filters.from && this.filters.to) return this.filters.from + ' – ' + this.filters.to;
        return this.boot.ranges[this.filters.date_range] || '';
      },

      // ── Querying (one batch for every widget on the dashboard) ───────────────────────────
      specs(only) {
        return this.dash.widgets.filter((w) => w.enabled && (!only || only.includes(w.ref))).map((w) => ({
          ref: w.ref, type_key: w.type_key, display: w.display, date_range: w.date_range, date_basis: w.date_basis, filters: w.filters,
          show_comparison: w.show_comparison, comparison_period: w.comparison_period,
        }));
      },
      queueQuery(only) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.query(false, only), 280);
      },
      query(fresh, only) {
        const widgets = this.specs(only);
        if (!widgets.length) { this.loading = false; return Promise.resolve(); }
        if (this.controller && !only) this.controller.abort(); // a newer full request replaces the one in flight
        const controller = new AbortController();
        if (!only) this.controller = controller;
        const seq = ++this.seq;
        if (!only) this.loading = true;
        const global = Object.assign({}, this.filters, { compare: this.s.compare, mask: !!this.s.hide_money });
        if (global.date_range !== 'custom') { delete global.from; delete global.to; }
        if (global.date_range === 'custom' && global.from && global.to && global.from > global.to) {
          // A reversed range: say so in plain words and keep the figures of the last valid period.
          this.loading = false;
          this.toast('The end date is before the start date. Choose an end date on or after ' + global.from + '.', true);
          return Promise.resolve();
        }
        ['category', 'location'].forEach((k) => { if (!global[k]) delete global[k]; });
        return api(this.boot.urls.query, 'POST', { widgets, global, fresh: !!fresh }, controller.signal).then((data) => {
          if (!only && seq !== this.seq) return;
          if (fresh && !only) this.loadAlerts();
          this.results = Object.assign({}, this.results, data.results);
          this.lastUpdated = new Date();
          this.loading = false;
          this.$nextTick(() => { this.vw++; });
        }).catch((e) => {
          if (e.name === 'AbortError') return;
          this.loading = false;
          this.toast(e.message || 'Could not load the figures', true);
        });
      },
      setupRefresh() {
        clearInterval(this.refreshTimer);
        const min = parseInt(this.s.refresh_minutes || 0, 10);
        if (min > 0) {
          this.refreshTimer = setInterval(() => {
            if (document.hidden) { this.stale = true; return; } // paused while the tab is hidden
            this.query(true);
          }, min * 60000);
        }
      },
      updatedText() {
        if (!this.lastUpdated) return '';
        return 'Updated ' + this.lastUpdated.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
      },

      // ── Formatting ────────────────────────────────────────────────────────────────────────
      money(v, cur, short) {
        if (v == null || isNaN(v)) return '—';
        if (short && Math.abs(v) >= 1000) return new Intl.NumberFormat('en-CA', { style: 'currency', currency: cur || this.filters.currency || 'CAD', notation: 'compact', maximumFractionDigits: 1 }).format(v);
        const whole = Math.abs(v) >= 1000 || Number.isInteger(v);
        return new Intl.NumberFormat('en-CA', { style: 'currency', currency: cur || this.filters.currency || 'CAD', minimumFractionDigits: whole ? 0 : 2, maximumFractionDigits: whole ? 0 : 2 }).format(v);
      },
      fmt(v, unit, r) {
        if (r && r.masked && (unit === 'money')) return '••••';
        if (v == null || v === '' || (typeof v === 'number' && isNaN(v))) return '—';
        if (typeof v === 'string' && isNaN(Number(v))) return v;
        if (unit === 'money') return this.money(Number(v), r && r.currency);
        if (unit === 'percent') return (Math.round(Number(v) * 10) / 10).toLocaleString('en-CA') + '%';
        return Number(v).toLocaleString('en-CA');
      },
      mainValue(w) {
        const r = this.results[w.ref];
        if (!r) return '';
        const unit = r.valueUnit || r.unit;
        if (this.s.hide_money && (unit === 'money')) return '••••';
        return this.fmt(r.value, unit, r);
      },
      delta(w) {
        const r = this.results[w.ref];
        if (!r || r.previous == null || r.value == null || !w.show_comparison || this.s.compare === 'off' || (this.s.hide_money && r.unit === 'money')) return null;
        const prev = Number(r.previous), cur = Number(r.value);
        let text, dir;
        if (r.unit === 'percent') {
          const d = Math.round((cur - prev) * 10) / 10;
          dir = d === 0 ? 0 : (d > 0 ? 1 : -1);
          text = (d > 0 ? '+' : '') + d + ' pts';
        } else if (prev === 0) {
          if (cur === 0) { dir = 0; text = 'no change'; } else { dir = 1; text = 'new'; }
        } else {
          const pct = Math.round(((cur - prev) / Math.abs(prev)) * 1000) / 10;
          dir = pct === 0 ? 0 : (pct > 0 ? 1 : -1);
          text = Math.abs(pct) + '%';
        }
        const bad = BAD_WHEN_UP.includes(w.type_key);
        const cls = dir === 0 ? 'flat' : ((dir > 0) !== bad ? 'good' : 'bad');
        return { text, cls, icon: dir > 0 ? 'ri-arrow-up-line' : (dir < 0 ? 'ri-arrow-down-line' : 'ri-subtract-line'), label: 'vs ' + (r.previousLabel || 'previous period'), prev: this.fmt(prev, r.unit, r) };
      },
      progress(w) {
        const r = this.results[w.ref];
        if (!r) return 0;
        if (r.progress && r.progress[1] > 0) return Math.max(0, Math.min(100, (r.progress[0] / r.progress[1]) * 100));
        if (r.unit === 'percent' && r.value != null) return Math.max(0, Math.min(100, r.value));
        return 0;
      },
      cardLink(w) {
        if (this.ui.edit) return null;
        const r = this.results[w.ref];
        return w.click_url || (r && r.url) || null;
      },
      open(w, ev) {
        const url = this.cardLink(w);
        if (!url || ev.target.closest('a,button,select,input')) return;
        if (ev.metaKey || ev.ctrlKey) window.open(url, '_blank'); else window.location.href = url;
      },
      colour(w) { return w.colour || null; },

      // Breakdown charts: HTML bars and an SVG donut. Colour follows the row (fixed slot order), never its rank.
      rows(w) {
        const r = this.results[w.ref];
        return (r && r.rows) || [];
      },
      barsHtml(w) {
        const rows = this.rows(w).filter((x) => typeof x.value === 'number' || x.masked);
        if (!rows.length) return '<div class="ds-zero-note">Nothing in this period.</div>';
        const max = Math.max(...rows.map((x) => Math.abs(Number(x.value) || 0)), 1);
        return '<div class="ds-bars" role="list">' + rows.map((x) => {
          const pct = x.masked ? 0 : Math.max(1, (Math.abs(Number(x.value)) / max) * 100);
          const val = this.fmt(x.value, x.unit, x);
          return '<div class="ds-bar-row" role="listitem" data-tip="' + esc('<b>' + esc(x.label) + '</b><br>' + esc(val) + (x.sub ? ' · ' + esc(x.sub) : '')) + '">' +
            '<span class="lbl" title="' + esc(x.label) + '">' + esc(x.label) + '</span><span class="ds-bar-track"><span class="ds-bar-fill" style="display:block;width:' + pct.toFixed(1) + '%"></span></span>' +
            '<span class="val">' + esc(val) + '</span></div>';
        }).join('') + '</div>';
      },
      donutHtml(w, pie) { return this.donutFrom(this.rows(w), pie, this.title(w)); },
      donutFrom(rows, pie, title) {
        rows = rows.filter((x) => Number(x.value) > 0 || x.masked);
        if (!rows.length) return '<div class="ds-zero-note">Nothing in this period.</div>';
        // At most 7 named slices; the rest fold into "Other".
        if (rows.length > 7) {
          const rest = rows.slice(6);
          rows = rows.slice(0, 6).concat([{ label: 'Other (' + rest.length + ')', value: rest.reduce((a, x) => a + Number(x.value || 0), 0), unit: rest[0].unit, other: true }]);
        }
        const total = rows.reduce((a, x) => a + Number(x.value || 0), 0) || 1;
        const R = 52, r = pie ? 0 : 32, C = 60;
        let angle = -Math.PI / 2;
        const masked = rows.some((x) => x.masked);
        const paths = rows.map((x, i) => {
          const frac = masked ? 1 / rows.length : Number(x.value) / total;
          const a0 = angle, a1 = angle + frac * Math.PI * 2;
          angle = a1;
          const large = a1 - a0 > Math.PI ? 1 : 0;
          const p = (rad, ang) => [C + rad * Math.cos(ang), C + rad * Math.sin(ang)].map((n) => n.toFixed(2)).join(' ');
          const full = frac >= 0.9999;
          const d = full
            ? (pie ? `M ${C - R} ${C} A ${R} ${R} 0 1 1 ${C + R} ${C} A ${R} ${R} 0 1 1 ${C - R} ${C} Z` : `M ${C - R} ${C} A ${R} ${R} 0 1 1 ${C + R} ${C} A ${R} ${R} 0 1 1 ${C - R} ${C} M ${C - r} ${C} A ${r} ${r} 0 1 0 ${C + r} ${C} A ${r} ${r} 0 1 0 ${C - r} ${C} Z`)
            : (pie ? `M ${C} ${C} L ${p(R, a0)} A ${R} ${R} 0 ${large} 1 ${p(R, a1)} Z` : `M ${p(R, a0)} A ${R} ${R} 0 ${large} 1 ${p(R, a1)} L ${p(r, a1)} A ${r} ${r} 0 ${large} 0 ${p(r, a0)} Z`);
          const fill = x.other ? 'var(--series-other)' : SLOTS[i % SLOTS.length];
          const share = masked ? '' : ' · ' + Math.round(frac * 100) + '%';
          return '<path d="' + d + '" fill="' + fill + '" fill-rule="evenodd" data-tip="' + esc('<b>' + esc(x.label) + '</b><br>' + esc(this.fmt(x.value, x.unit, x)) + share) + '"></path>';
        }).join('');
        const legend = rows.map((x, i) => '<li><span class="sw" style="background:' + (x.other ? 'var(--series-other)' : SLOTS[i % SLOTS.length]) + '"></span><span class="lbl" title="' + esc(x.label) + '">' + esc(x.label) + '</span><span class="val">' + esc(this.fmt(x.value, x.unit, x)) + (masked ? '' : ' <small style="color:var(--ds-muted);font-weight:500">' + Math.round(Number(x.value) / total * 100) + '%</small>') + '</span></li>').join('');
        return '<div class="ds-donut"><svg width="120" height="120" viewBox="0 0 120 120" role="img" aria-label="' + esc(title) + '">' + paths + '</svg><ul class="ds-legend">' + legend + '</ul></div>';
      },
      // Calendar display (guide: "Calendar"): a month grid with each day's departures or money due, plus that month's list.
      calendarHtml(w) {
        const r = this.results[w.ref] || {};
        const events = (r.events || []).filter((e) => e.date);
        const masked = !!r.masked;
        const pad = (n) => String(n).padStart(2, '0');
        const iso = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
        const now = new Date();
        const shift = this.calShiftBy[w.ref] || 0;
        const first = new Date(now.getFullYear(), now.getMonth() + shift, 1);
        const days = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
        const lead = (first.getDay() + 6) % 7; // weeks start on Monday
        const today = iso(now);
        const byDay = {};
        events.forEach((e) => { (byDay[e.date] = byDay[e.date] || []).push(e); });
        const monthKey = first.getFullYear() + '-' + pad(first.getMonth() + 1);
        const inMonth = events.filter((e) => e.date.startsWith(monthKey));
        const isMoney = inMonth.some((e) => e.amount !== undefined);
        const title = first.toLocaleDateString('en-CA', { month: 'long', year: 'numeric' });
        const ref = esc(JSON.stringify(w.ref));
        let cells = '';
        for (let i = 0; i < lead; i++) cells += '<span class="ds-cal-day is-out" aria-hidden="true"></span>';
        for (let d = 1; d <= days; d++) {
          const key = monthKey + '-' + pad(d);
          const list = byDay[key] || [];
          const cls = 'ds-cal-day' + (key === today ? ' is-today' : '') + (key < today ? ' is-past' : '') + (list.length ? ' has-events' : '');
          if (!list.length) { cells += '<span class="' + cls + '"><b>' + d + '</b></span>'; continue; }
          const sum = list.reduce((t, e) => t + (Number(e.amount) || 0), 0);
          const tip = '<b>' + esc(new Date(key + 'T12:00:00').toLocaleDateString('en-CA', { weekday: 'short', month: 'short', day: 'numeric' })) + '</b><br>'
            + list.slice(0, 5).map((e) => esc(e.label) + (e.amount !== undefined ? ' · ' + (masked ? '••••' : esc(this.money(e.amount, r.currency))) : (e.sub ? ' · ' + esc(e.sub) : ''))).join('<br>') + (list.length > 5 ? '<br>+' + (list.length - 5) + ' more' : '');
          const tag = isMoney ? (masked ? '••' : esc(this.money(sum, r.currency, true))) : String(list.length);
          cells += '<a class="' + cls + '" href="' + esc(list.length === 1 || isMoney ? (list[0].url || '#') : (r.url || '#')) + '" data-tip="' + esc(tip) + '" aria-label="' + esc(key + ': ' + list.map((e) => e.label).join(', ')) + '"><b>' + d + '</b><em>' + tag + '</em></a>';
        }
        const agenda = inMonth.slice(0, 6).map((e) => '<li><a href="' + esc(e.url || '#') + '"><span class="d">' + esc(new Date(e.date + 'T12:00:00').toLocaleDateString('en-CA', { month: 'short', day: 'numeric' })) + '</span><span class="l">' + esc(e.label) + (e.sub ? '<small>' + esc(e.sub) + '</small>' : '') + '</span>' + (e.amount !== undefined ? '<span class="a">' + (masked ? '••••' : esc(this.money(e.amount, r.currency))) + '</span>' : '') + '</a></li>').join('');
        return '<div class="ds-cal">'
          + '<div class="ds-cal-head"><button type="button" class="ds-icon-btn" aria-label="Previous month" x-on:click="calShift(' + ref + ', -1)"' + (shift <= -1 ? ' disabled' : '') + '><i class="ri-arrow-left-s-line"></i></button><strong>' + esc(title) + '</strong><button type="button" class="ds-icon-btn" aria-label="Next month" x-on:click="calShift(' + ref + ', 1)"' + (shift >= 12 ? ' disabled' : '') + '><i class="ri-arrow-right-s-line"></i></button></div>'
          + '<div class="ds-cal-grid" role="grid"><span class="ds-cal-wd">Mon</span><span class="ds-cal-wd">Tue</span><span class="ds-cal-wd">Wed</span><span class="ds-cal-wd">Thu</span><span class="ds-cal-wd">Fri</span><span class="ds-cal-wd">Sat</span><span class="ds-cal-wd">Sun</span>' + cells + '</div>'
          + (inMonth.length ? '<ul class="ds-cal-agenda">' + agenda + '</ul>' + (inMonth.length > 6 ? '<div class="ds-cal-more">+' + (inMonth.length - 6) + ' more this month</div>' : '') : '<div class="ds-zero-note">Nothing this month' + (r.calendarTo && monthKey > r.calendarTo.slice(0, 7) ? ' — this widget looks ahead to ' + esc(r.calendarTo) : '') + '.</div>')
          + '</div>';
      },
      calShift(ref, by) {
        this.calShiftBy = Object.assign({}, this.calShiftBy, { [ref]: Math.max(-1, Math.min(12, (this.calShiftBy[ref] || 0) + by)) });
      },
      tableHtml(w) {
        const r = this.results[w.ref];
        const rows = this.rows(w);
        if (!rows.length) return '<div class="ds-zero-note">Nothing to show.</div>';
        const cols = (r && r.columns) || { label: 'Item', value: 'Value' };
        const keys = Object.keys(cols);
        const head = '<tr>' + keys.map((k, i) => '<th class="' + (i > 0 ? 'r' : '') + '">' + esc(cols[k]) + '</th>').join('') + '</tr>';
        const body = rows.map((row) => '<tr>' + keys.map((k, i) => {
          if (k === 'label') return '<td>' + (row.url ? '<a href="' + esc(row.url) + '" style="color:inherit;font-weight:600">' + esc(row.label) + '</a>' : '<strong style="font-weight:600">' + esc(row.label) + '</strong>') + (row.sub ? '<small>' + esc(row.sub) + '</small>' : '') + '</td>';
          if (k === 'occupancy') {
            const occ = Number(row.occupancy) || 0;
            const col = occ >= 85 ? '#10B981' : (occ >= 70 ? '#F1267B' : '#F59E0B');
            return '<td class="r"><span class="ds-occ"><span class="ds-progress"><span style="width:' + Math.min(100, occ) + '%;--ds-occ:' + col + ';background:' + col + '"></span></span><b>' + occ + '%</b></span></td>';
          }
          const v = row[k];
          const cu = r && r.columnUnits && r.columnUnits[k];
          if (cu === 'money') {
            const masked = this.s.hide_money || (v == null && r.masked);
            return '<td class="r"' + (k === 'profit' ? ' style="color:' + (Number(v) < 0 ? 'var(--ds-bad)' : '#059669') + ';font-weight:700"' : ' style="color:var(--ds-muted)"') + '>' + (masked || (v == null && r.masked) ? '••••' : esc(this.fmt(v, 'money', { currency: r.currency }))) + '</td>';
          }
          if (cu === 'percent') {
            const tone = v == null ? '' : (Number(v) < 0 ? 'bad' : (Number(v) >= 35 ? 'good' : 'warn'));
            return '<td class="r">' + (v == null ? '—' : '<span class="ds-margin ' + tone + '">' + esc(String(v)) + '%</span>') + '</td>';
          }
          const shown = k === 'value' ? this.fmt(v, row.unit, row) : (typeof v === 'number' ? v.toLocaleString('en-CA') : esc(v ?? '—'));
          const warn = k === 'free' && Number(v) <= 3 ? ' style="color:var(--ds-brand);font-weight:700"' : '';
          return '<td class="' + (i > 0 ? 'r' : '') + '"' + warn + '>' + shown + '</td>';
        }).join('') + '</tr>').join('');
        return '<div class="ds-table-wrap"><table class="ds-table"><thead>' + head + '</thead><tbody>' + body + '</tbody></table></div>';
      },
      collectionHtml(w) {
        const r = this.results[w.ref];
        if (!r || !r.buckets) return '';
        const masked = !!r.masked || this.s.hide_money;
        const cols = { overdue: '#F43F5E', today: '#F59E0B', week: '#F1267B', month: '#3B82F6', later: '#94A3B8' };
        const total = r.buckets.reduce((a, b) => a + (Number(b.value) || 0), 0);
        const bar = total > 0 && !masked ? r.buckets.filter((b) => Number(b.value) > 0).map((b) => '<span style="flex:' + Number(b.value) + ';background:' + cols[b.key] + '" data-tip="' + esc('<b>' + esc(b.label) + '</b><br>' + esc(this.fmt(b.value, 'money', { currency: r.currency })) + ' · ' + Math.round(b.value / total * 100) + '%') + '"></span>').join('') : '<span style="flex:1;background:var(--ds-track)"></span>';
        const boxes = r.buckets.map((b) => '<a class="ds-bucket" href="' + esc(b.url || '#') + '"><span class="lbl"><i style="background:' + cols[b.key] + '"></i>' + esc(b.label) + '</span><strong style="color:' + (b.key === 'later' ? 'var(--ds-text)' : cols[b.key]) + '">' + (masked ? '••••' : esc(this.fmt(b.value, 'money', { currency: r.currency }))) + '</strong></a>').join('');
        return '<div class="ds-collection"><div class="ds-collection-top"><span>Follows each booking\'s own payment schedule</span><strong>Total outstanding: <em>' + (masked ? '••••' : esc(this.fmt(r.value, 'money', { currency: r.currency }))) + '</em></strong></div>' +
          '<div class="ds-collection-bar">' + bar + '</div><div class="ds-buckets">' + boxes + '</div></div>';
      },
      listHtml(w) {
        const rows = this.rows(w);
        if (!rows.length) return '<div class="ds-zero-note">Nothing to show.</div>';
        return '<ul class="ds-rows">' + rows.map((row) => {
          const label = row.url ? '<a href="' + esc(row.url) + '">' + esc(row.label) + '</a>' : esc(row.label);
          const val = row.value == null ? '' : '<span class="val">' + esc(this.fmt(row.value, row.unit, row)) + '</span>';
          const extra = row.date ? ' · ' + esc(row.date) : '';
          const ico = row.icon ? '<span class="ico" aria-hidden="true"><i class="' + esc(row.icon) + '"></i></span>' : '';
          const when = row.when ? '<span class="when">' + esc(row.when) + '</span>' : '';
          return '<li>' + ico + '<span class="lbl">' + label + (row.sub || extra ? '<small>' + esc(row.sub || '') + extra + '</small>' : '') + '</span>' + val + when + '</li>';
        }).join('') + '</ul>' + (this.results[w.ref]?.url && rows.some((x) => x.when) ? '<a class="ds-view-all" href="' + esc(this.results[w.ref].url) + '">View all activity <i class="ri-arrow-right-line"></i></a>' : '');
      },
      tip(ev) {
        const el = ev.target.closest('[data-tip]');
        let tip = document.getElementById('ds-tip');
        if (!el) { if (tip) tip.hidden = true; return; }
        if (!tip) { tip = document.createElement('div'); tip.id = 'ds-tip'; tip.className = 'ds-tip'; tip.setAttribute('role', 'tooltip'); document.body.appendChild(tip); }
        tip.innerHTML = el.getAttribute('data-tip');
        tip.hidden = false;
        const x = Math.min(window.innerWidth - tip.offsetWidth - 8, ev.clientX + 12);
        tip.style.left = x + 'px';
        tip.style.top = Math.max(8, ev.clientY - tip.offsetHeight - 10) + 'px';
      },
      hideTip() { const t = document.getElementById('ds-tip'); if (t) t.hidden = true; },

      // ── Widgets ───────────────────────────────────────────────────────────────────────────
      newRef() { return 'n' + Date.now().toString(36) + Math.floor(Math.random() * 1000); },
      instances(key) { return this.dash.widgets.filter((w) => w.type_key === key).length; },
      catalogList() {
        const q = this.ui.search.trim().toLowerCase();
        return this.boot.catalog.filter((c) => (!this.ui.module || c.module === this.ui.module) && (!q || (c.label + ' ' + c.about + ' ' + c.key).toLowerCase().includes(q)));
      },
      addWidget(key) {
        if (this.blockedByLock()) return;
        if (!this.canEdit) return this.readOnly();
        const def = this.def(key);
        let section = this.dash.sections.find((s) => String(s.id) === String(this.ui.addTo)) || this.dash.sections[0];
        if (!section) section = this.addSection('My widgets');
        const w = { id: null, ref: this.newRef(), section_id: section.id, type_key: key, enabled: true, title: null, display: def.displays[0], date_basis: null, date_range: 'default', filters: {}, show_customer_count: false, show_comparison: true, comparison_period: 'previous_period', colour: null, width: def.width, click_url: null, visible_roles: [], mobile_position: null, mobile_hidden: false, is_locked: false };
        const lastIdx = this.dash.widgets.map((x) => String(x.section_id)).lastIndexOf(String(section.id));
        this.dash.widgets.splice(lastIdx + 1, 0, w);
        section.collapsed = false;
        this.query(false, [w.ref]);
        this.toast('Added "' + def.label + '" to ' + section.title);
        this.$nextTick(() => document.querySelector('[data-ref="' + w.ref + '"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
      },
      duplicate(w) {
        if (this.blockedByLock()) return;
        if (!this.canEdit) return this.readOnly();
        const copy = clone(w);
        copy.id = null; copy.ref = this.newRef(); copy.title = this.title(w) + ' (copy)';
        const i = this.dash.widgets.indexOf(w);
        this.dash.widgets.splice(i + 1, 0, copy); // right next to the original
        this.results[copy.ref] = this.results[w.ref];
        return copy;
      },
      remove(w) {
        if (this.blockedByLock()) return;
        if (!this.canEdit) return this.readOnly();
        this.dash.widgets = this.dash.widgets.filter((x) => x !== w);
        this.toast('Widget removed from the layout (no data is deleted). Save to keep the change.');
      },
      move(w, step) {
        if (this.blockedByLock()) return;
        const list = this.dash.widgets;
        const same = list.filter((x) => String(x.section_id) === String(w.section_id));
        const pos = same.indexOf(w), target = same[pos + step];
        if (!target) return;
        const a = list.indexOf(w), b = list.indexOf(target);
        list.splice(a, 1, target); list.splice(b, 1, w);
      },
      moveToSection(w, sectionId) {
        if (this.blockedByLock()) return;
        const list = this.dash.widgets;
        list.splice(list.indexOf(w), 1);
        w.section_id = sectionId;
        const lastIdx = list.map((x) => String(x.section_id)).lastIndexOf(String(sectionId));
        list.splice(lastIdx + 1, 0, w);
      },
      resize(w, step) {
        if (this.blockedByLock()) return;
        const keys = this.boot.widths.map((x) => x.key);
        const i = Math.max(0, Math.min(keys.length - 1, keys.indexOf(w.width) + step));
        w.width = keys[i];
      },

      // Native drag and drop (cards and empty sections), with the arrow buttons as the keyboard alternative.
      dragStart(w, ev) { if (!this.ui.edit || this.locked) return ev.preventDefault(); this.dragRef = w.ref; ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData('text/plain', w.ref); },
      dragOver(w, ev) { if (!this.dragRef || this.dragRef === w.ref) return; ev.preventDefault(); this.dropRef = w.ref; },
      dropOn(w, ev) {
        ev.preventDefault();
        const moving = this.dash.widgets.find((x) => x.ref === this.dragRef);
        if (moving && moving !== w) {
          const list = this.dash.widgets;
          list.splice(list.indexOf(moving), 1);
          moving.section_id = w.section_id;
          list.splice(list.indexOf(w), 0, moving);
        }
        this.dragEnd();
      },
      dropOnSection(section, ev) {
        ev.preventDefault();
        const moving = this.dash.widgets.find((x) => x.ref === this.dragRef);
        if (moving) this.moveToSection(moving, section.id);
        this.dragEnd();
      },
      dragEnd() { this.dragRef = null; this.dropRef = null; this.dropSection = null; },

      openWidget(w) {
        this.modalCopy = clone(w);
        if (Array.isArray(this.modalCopy.filters) || !this.modalCopy.filters) this.modalCopy.filters = {};
        this.ui.modal = w.ref;
      },
      modalWidget() { return this.dash.widgets.find((x) => x.ref === this.ui.modal) || null; },
      modalDef() { return this.modalCopy ? this.def(this.modalCopy.type_key) : null; },
      liveModal() {
        // The open widget previews the modal's values right away (copied back on every input).
        const w = this.modalWidget();
        if (!w || !this.modalCopy) return;
        const before = JSON.stringify(VALUE_KEYS.map((k) => w[k]));
        Object.assign(w, clone(this.modalCopy));
        if (JSON.stringify(VALUE_KEYS.map((k) => w[k])) !== before) this.queueQuery([w.ref]);
      },
      closeModal(save) {
        const w = this.modalWidget();
        if (w && !save && this.modalIsNew) { this.dash.widgets = this.dash.widgets.filter((x) => x !== w); } // a chart just built and cancelled goes away
        else if (w && !save && this.modalBackup) Object.assign(w, this.modalBackup);
        this.modalIsNew = false;
        this.ui.modal = null; this.modalCopy = null; this.modalBackup = null;
      },
      startModal(w) { this.modalBackup = clone(w); this.openWidget(w); },
      modalDuplicate() { const w = this.modalWidget(); if (!w) return; this.liveModal(); const copy = this.duplicate(w); this.closeModal(true); if (copy) this.startModal(copy); },
      modalRemove() { const w = this.modalWidget(); if (!w || this.blockedByLock()) return; this.closeModal(true); this.remove(w); },
      // ── Roles & Visibility (owner) ───────────────────────────────────────────────────────
      previewUrl(role, id) {
        return this.boot.urls.home + '?as_role=' + encodeURIComponent(role) + '&dashboard=' + (id || this.dash.id);
      },
      accessRole() {
        const a = this.boot.access;
        return a && (a.roles.find((r) => r.name === this.ui.accessRole) || a.roles[0]);
      },
      accessCell(role, domain) { return this.accessDraft[role]?.[domain]; },
      setAccess(role, domain, level) { this.accessDraft[role][domain] = level; },
      accessChanged(role, domain) { return this.accessDraft[role]?.[domain] !== this.boot.access.matrix[role]?.[domain]; },
      accessChanges() {
        const out = [];
        const a = this.boot.access;
        if (!a) return out;
        a.roles.forEach((r) => a.domains.forEach((d) => { if (this.accessChanged(r.name, d.key)) out.push(r.name + ' · ' + d.label); }));
        return out;
      },
      levelLabel(key) { return (this.boot.access.levels.find((l) => l.key === key) || {}).label || key; },
      levelAbout(key) { return (this.boot.access.levels.find((l) => l.key === key) || {}).about || ''; },
      notDefault(role, domain) { return this.accessDraft[role.name][domain] !== role.defaults[domain]; },
      saveAccess() {
        const n = this.accessChanges().length;
        if (!n) return;
        this.ui.confirm = {
          title: 'Change who sees what?',
          text: n + ' change' + (n === 1 ? '' : 's') + ' to dashboard access. People in these roles see the result the next time their dashboard loads. The change is recorded in the activity history.',
          action: () => {
            this.accessSaving = true;
            api(this.boot.urls.access, 'PUT', { matrix: this.accessDraft }).then((data) => {
              this.boot.access = data.access; this.accessDraft = clone(data.access.matrix);
              this.toast(data.message);
            }).catch((e) => this.toast(e.message, true)).finally(() => { this.accessSaving = false; });
          },
        };
      },
      resetAccess(role) {
        this.ui.confirm = {
          title: role ? 'Reset ' + role + '?' : 'Reset every role?',
          text: 'Puts ' + (role || 'every role') + ' back to the recommended access from the dashboard guide. Permissions in Roles & Permissions are not touched.',
          action: () => api(this.boot.urls.accessReset, 'POST', { role: role || null }).then((data) => {
            this.boot.access = data.access; this.accessDraft = clone(data.access.matrix); this.toast(data.message);
          }).catch((e) => this.toast(e.message, true)),
        };
      },
      staffList() {
        const q = (this.ui.staffSearch || '').toLowerCase();
        return (this.boot.staff || []).filter((u) => !q || (u.name + ' ' + u.email + ' ' + u.roles).toLowerCase().includes(q)).slice(0, 40);
      },
      staffName(id) { return (this.boot.staff || []).find((u) => u.id === id)?.name || ('#' + id); },
      toggleUser(id) { const l = this.dash.shared_users, i = l.indexOf(id); if (i >= 0) l.splice(i, 1); else l.push(id); },
      // A note without the amounts it quotes when money is hidden ("9 trips run · overhead CA$0" → "9 trips run").
      noteText(w) {
        const r = this.results[w.ref];
        const n = (r && r.note) || '';
        if (!n || !(this.s.hide_money || r.masked) || !/\$/.test(n)) return n;
        return n.split(' · ').filter((part) => !/\$/.test(part)).join(' · ');
      },
      exportCsv() {
        const hide = !!this.s.hide_money;
        const money = (v, unit) => (hide && unit === 'money' && v !== '' && v != null ? '••••' : v);
        const cell = (v) => '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"';
        const lines = [['Section', 'Widget', 'Period', 'Value', 'Compared with'].map(cell).join(',')];
        this.dash.sections.forEach((sec) => this.visibleWidgets(sec).forEach((w) => {
          const r = this.results[w.ref];
          if (!r || r.restricted || r.unavailable) return;
          if (r.chart && w.display !== 'line_chart') {
            r.chart.labels.forEach((l, i) => r.chart.series.forEach((sr) => lines.push([sec.title, this.title(w) + ' · ' + sr.label, l, money(sr.data[i] == null ? '' : sr.data[i], sr.unit || r.chart.unit), ''].map(cell).join(','))));
            return;
          }
          if (Array.isArray(r.rows) && ['list', 'table', 'bar_chart', 'donut_chart', 'pie_chart'].includes(w.display)) {
            const units = r.columnUnits || {};
            r.rows.forEach((row) => {
              const extra = Object.keys(units).filter((k) => row[k] != null).map((k) => k + ' ' + money(row[k], units[k])).join(' · ');
              const v = row.value != null ? ': ' + money(row.value, row.unit || r.unit) : '';
              lines.push([sec.title, this.title(w), r.period || '', (row.label || row.name || '') + v + (extra ? ' · ' + extra : ''), ''].map(cell).join(','));
            });
            return;
          }
          const d = this.delta(w);
          lines.push([sec.title, this.title(w), r.period || '', this.mainValue(w), d ? d.prev : ''].map(cell).join(','));
        }));
        const blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = (this.dash.name || 'dashboard').replace(/[^\w-]+/g, '-').toLowerCase() + '-' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
      },
      // Card identity colours from the owner's design: a fixed colour for the headline figures, then a cycle.
      cardColour(w, section) {
        if (w.colour) return w.colour;
        if (w.type_key === 'sales_new_leads' && section && /market/i.test(section.title || '')) return '#F1267B';
        const fixed = {
          fin_total_sales_value: '#F1267B', fin_payments_received: '#10B981', fin_outstanding_balances: '#F59E0B', fin_net_profit: 'ink',
          sales_new_bookings: '#F1267B', sales_total_passengers: 'ink', sales_new_leads: '#3B82F6', ops_avg_occupancy_rate: '#10B981',
          sales_converted_leads: '#10B981', sales_conversion_rate: '#8B5CF6', sales_new_customers: '#3B82F6', sales_returning_customers: '#8B5CF6',
          fin_overdue_payments: '#E11D48', fin_upcoming_instalments: '#F59E0B', fin_expected_payments: '#3B82F6', fin_pending_deposits: '#F1267B',
        };
        const c = fixed[w.type_key] || ['#F1267B', '#10B981', '#F59E0B', 'ink', '#3B82F6', '#8B5CF6'][Math.max(0, this.visibleWidgets(section).indexOf(w)) % 6];
        return c === 'ink' ? 'var(--ds-ink)' : c;
      },
      // A section holding one wide widget named like the section (e.g. Upcoming departures) shows no second title.
      soloCard(w, section) {
        return !this.ui.edit && this.visibleWidgets(section).length === 1 && this.title(w).trim().toLowerCase() === String(section.title).trim().toLowerCase();
      },
      alertHeadline(g) {
        if (g.count === 1 && g.items[0]) return g.name + ': ' + g.items[0].label;
        const nouns = { departure: ['trip', 'trips'], balance: ['booking', 'bookings'], lead: ['lead', 'leads'], hold: ['seat hold', 'seat holds'], email: ['email', 'emails'] };
        const n = nouns[g.subject] || ['item', 'items'];
        return g.name + ': ' + g.count + ' ' + (g.count === 1 ? n[0] : n[1]);
      },
      toggleRole(list, role) { const i = list.indexOf(role); if (i >= 0) list.splice(i, 1); else list.push(role); },
      filterKeys(def) {
        if (!def) return [];
        const keys = [];
        if (def.kind === 'upcoming' || ['fin_expected_payments', 'fin_upcoming_instalments'].includes(def.key)) keys.push(['days', 'Days ahead', 'number']);
        if (def.key === 'ops_low_occupancy') keys.push(['threshold', 'Occupancy threshold (%)', 'number']);
        if (def.key === 'ops_below_min_pax') keys.push(['min_passengers', 'Minimum passengers', 'number']);
        if (def.key === 'sales_expiring_holds') keys.push(['minutes', 'Expiring within (minutes)', 'number']);
        if (['ops_upcoming_trips', 'mkt_bestselling_tours', 'mkt_popular_destinations', 'web_staff_activity'].includes(def.key)) keys.push(['limit', 'Rows to show', 'number']);
        return keys;
      },

      // ── Sections ──────────────────────────────────────────────────────────────────────────
      addSection(title) {
        if (this.blockedByLock()) return;
        const s = { id: 'new-' + Date.now().toString(36), key: '', title: title || 'New section', collapsed: false, visible: true };
        this.dash.sections.push(s);
        this.ui.addTo = s.id;
        return s;
      },
      moveSection(s, step) {
        if (this.blockedByLock()) return;
        const list = this.dash.sections, i = list.indexOf(s), j = i + step;
        if (j < 0 || j >= list.length) return;
        list.splice(i, 1); list.splice(j, 0, s);
      },
      removeSection(s) {
        if (this.blockedByLock()) return;
        if (this.dash.sections.length <= 1) return this.toast('A dashboard needs at least one section.', true);
        const others = this.dash.sections.filter((x) => x !== s);
        const target = others[0];
        this.dash.widgets.filter((w) => String(w.section_id) === String(s.id)).forEach((w) => { w.section_id = target.id; });
        this.dash.sections = others;
        this.toast('Section removed; its widgets moved to "' + target.title + '".');
      },
      sectionTitle(id) { return this.dash.sections.find((s) => String(s.id) === String(id))?.title || ''; },
      mobileList() {
        return this.dash.widgets.slice().sort((a, b) => (a.mobile_position ?? (1000 + this.dash.widgets.indexOf(a))) - (b.mobile_position ?? (1000 + this.dash.widgets.indexOf(b))));
      },
      moveMobile(w, step) {
        if (this.blockedByLock()) return;
        const list = this.mobileList();
        list.forEach((x, i) => { x.mobile_position = i; });
        const i = list.indexOf(w), j = i + step;
        if (j < 0 || j >= list.length) return;
        list[i].mobile_position = j; list[j].mobile_position = i;
      },

      // ── Saving, switching, saved dashboards ──────────────────────────────────────────────
      readOnly() {
        this.toast(this.dash.personal ? 'This dashboard belongs to someone else.' : 'Company dashboards are changed by managers. Clone it (Saved tab) to make your own.', true);
      },
      save(close) {
        if (!this.canEdit) return this.readOnly();
        this.ui.saving = true;
        return api(this.saveUrl, 'PUT', this.dash).then((data) => {
          const refs = {};
          // New widgets get their database ids; keep their results under the new refs.
          data.dashboard.widgets.forEach((w, i) => { const old = this.dash.widgets[i]; if (old && this.results[old.ref]) refs['w' + w.id] = this.results[old.ref]; w.ref = 'w' + w.id; });
          this.dash = data.dashboard;
          this.results = Object.assign({}, this.results, refs);
          this.savedJson = JSON.stringify(this.dash);
          this.resetUndo();
          this.versions = null;
          const entry = this.dashboards.find((d) => d.id === this.dash.id);
          if (entry) entry.name = this.dash.name;
          this.ui.saving = false;
          this.toast('Dashboard saved');
          if (close) this.ui.panel = false;
          this.ui.addTo = this.dash.sections[0]?.id ?? '';
        }).catch((e) => { this.ui.saving = false; this.toast(e.message, true); });
      },
      discard() {
        this.dash = JSON.parse(this.savedJson);
        this.$nextTick(() => this.resetUndo());
        this.applyFilterDefaults(false);
        this.query();
      },
      guard(action) {
        if (!this.dirty) return action();
        this.ui.confirm = { action };
      },
      confirmChoice(choice) {
        const c = this.ui.confirm;
        this.ui.confirm = null;
        if (!c || choice === 'keep') return;
        if (choice === 'discard') { this.discard(); c.action(); }
        if (choice === 'save') { const p = this.save(); if (p) p.then(() => { if (!this.dirty) c.action(); }); }
      },
      done() { this.guard(() => { this.ui.panel = false; this.ui.edit = false; }); },
      switchTo(id) {
        id = parseInt(id, 10);
        if (!id || id === this.dash.id) return;
        if (this.boot.preview) { window.location.href = this.previewUrl(this.boot.preview, id); return; }
        this.guard(() => {
          api(this.boot.urls.base + '/' + id, 'GET').then((data) => this.load(data.dashboard, data.save)).catch((e) => this.toast(e.message, true));
        });
      },
      load(dashboard, saveUrl) {
        dashboard.widgets.forEach((w) => { w.ref = 'w' + w.id; });
        this.dash = dashboard;
        this.savedJson = JSON.stringify(dashboard);
        this.$nextTick(() => this.resetUndo());
        this.versions = null;
        this.saveUrl = saveUrl;
        this.results = {};
        this.ui.addTo = dashboard.sections[0]?.id ?? '';
        this.applyFilterDefaults(true);
        this.setupRefresh();
        history.replaceState(null, '', this.boot.urls.home + '?dashboard=' + dashboard.id);
        this.query();
      },
      createDashboard(cloneId) {
        const name = (this.ui.newName || '').trim() || (cloneId ? this.dash.name + ' (copy)' : 'My dashboard');
        const body = { name, clone_from: cloneId || null, preset: cloneId ? null : this.ui.newPreset, company: !!this.ui.newCompany };
        this.guard(() => api(this.boot.urls.base, 'POST', body).then((data) => {
          this.dashboards.push({ id: data.id, name: data.dashboard.name, purpose: data.dashboard.purpose, personal: data.dashboard.personal, is_default: false, editable: true, preset_key: data.dashboard.preset_key });
          this.ui.newName = '';
          this.load(data.dashboard, data.save);
          this.toast('Dashboard "' + name + '" created');
        }).catch((e) => this.toast(e.message, true)));
      },
      deleteDashboard(d) {
        this.ui.confirm = {
          title: 'Delete "' + d.name + '"?', text: 'Only this dashboard\'s layout is deleted. Bookings, payments, customers and tours are not affected.', danger: true,
          action: () => api(this.boot.urls.base + '/' + d.id, 'DELETE').then((data) => {
            this.dashboards = this.dashboards.filter((x) => x.id !== d.id);
            this.toast('Dashboard deleted');
            if (d.id === this.dash.id) { this.savedJson = JSON.stringify(this.dash); this.switchTo(data.next); }
          }).catch((e) => this.toast(e.message, true)),
        };
      },
      confirmDanger() { const c = this.ui.confirm; this.ui.confirm = null; c && c.action(); },
      makeDefault() {
        if (!this.canEdit || this.dash.personal) return;
        api(this.saveUrl, 'PUT', Object.assign({}, this.dash, { make_default: true })).then((data) => {
          this.dashboards.forEach((d) => { d.is_default = d.id === this.dash.id; });
          this.dash.is_default = true;
          this.savedJson = JSON.stringify(Object.assign({}, this.dash));
          this.toast('"' + this.dash.name + '" is now the company default');
        }).catch((e) => this.toast(e.message, true));
      },
      resetDefaults() {
        if (!this.canEdit) return this.readOnly();
        this.ui.confirm = {
          title: 'Reset this dashboard?', text: this.dash.preset_key ? 'Sections, widgets and preferences go back to the "' + this.dash.preset_key + '" preset. CRM data is not affected.' : 'Widgets and preferences go back to a blank dashboard.', danger: true,
          action: () => api(this.boot.urls.base + '/' + this.dash.id + '/reset', 'POST').then((data) => { this.load(data.dashboard, this.saveUrl); this.toast('Dashboard reset'); }).catch((e) => this.toast(e.message, true)),
        };
      },
      saveRates() {
        const rates = {};
        this.boot.currencies.forEach((c) => { if (c.code !== 'CAD') rates[c.code] = c.rate || null; });
        api(this.boot.urls.rates, 'POST', { rates }).then((data) => {
          this.boot.currencies.forEach((c) => { if (data.rates[c.code]) { Object.assign(c, data.rates[c.code]); } else if (c.code !== 'CAD') { c.rate = null; c.date = null; } });
          this.toast('Typed rates saved for today');
          this.query(true);
        }).catch((e) => this.toast(e.message, true));
      },
      rateAge(c) {
        if (!c.date) return 'No rate yet: CBAR could not be reached. Type one to use this currency.';
        const days = Math.floor((Date.now() - new Date(c.date + 'T12:00:00').getTime()) / 86400000);
        const from = c.source === 'manual' ? 'typed' + (c.by ? ' by ' + c.by : '') : 'CBAR';
        const when = days >= 1 ? c.date + (days > 1 ? ' — ' + days + ' days old' : '') : 'today';
        return from + ', ' + when + (c.stale ? '. Old rate: CBAR could not be reached since.' : '');
      },

      // ── Statistics & Charts ──────────────────────────────────────────────────────────────
      chartSubtitle(w) {
        const cfg = (w.filters && w.filters.chart) || {};
        const src = this.chartSource(cfg.source);
        const cat = this.boot.categories.find((c) => String(c.id) === String(this.filters.category));
        return [src ? src.label : '', this.results[w.ref]?.period || '', cat ? cat.name : 'All'].filter(Boolean).join(' • ');
      },
      chartWidth(w) {
        void this.vw; // redraw on resize
        const el = document.querySelector('[data-ref="' + w.ref + '"] .ds-chart');
        const width = el ? el.clientWidth : 0;
        return width > 120 ? width : 560;
      },
      niceTicks(min, max, count) {
        if (max === min) { max = min + 1; }
        const raw = (max - min) / count;
        const mag = Math.pow(10, Math.floor(Math.log10(raw)));
        const step = [1, 2, 2.5, 5, 10].map((m) => m * mag).find((x) => x >= raw) || raw;
        const lo = Math.floor(min / step) * step, hi = Math.ceil(max / step) * step;
        const ticks = [];
        for (let v = lo; v <= hi + step / 2; v += step) ticks.push(Math.round(v * 1e6) / 1e6);
        return ticks;
      },
      shortNum(v, unit, masked) {
        if (masked) return '';
        const a = Math.abs(v);
        const n = a >= 1e6 ? (v / 1e6).toFixed(1).replace(/\.0$/, '') + 'M' : a >= 1e4 ? Math.round(v / 1e3) + 'k' : a >= 1e3 ? (v / 1e3).toFixed(1).replace(/\.0$/, '') + 'k' : String(Math.round(v * 10) / 10);
        return unit === 'money' ? '$' + n : unit === 'percent' ? n + '%' : n;
      },
      chartHtml(w) {
        const r = this.results[w.ref];
        const c = r && r.chart;
        if (!c) return '';
        if (r.empty) return '<div class="ds-zero-note">Nothing to chart for this period.</div>';
        const masked = !!c.masked || (this.s.hide_money && c.unit === 'money');
        const fmt = (v) => (masked ? '••••' : (v == null ? '—' : this.fmt(v, c.unit, { currency: r.currency })));
        const single = c.series.length === 1;
        const col = (i) => (single ? (w.colour || 'var(--ds-brand)') : SLOTS[i % SLOTS.length]);
        const legend = c.show_legend !== false && c.type !== 'hbar' || (!single && c.show_legend) ? '<ul class="ds-chart-legend">' + c.series.map((s, i) => '<li><span class="sw" style="background:' + col(i) + '"></span>' + esc(s.label) + '</li>').join('') + '</ul>' : '';
        if (c.type === 'pie' || c.type === 'donut') {
          const rows = c.labels.length === 1 && !single
            ? c.series.map((s) => ({ label: s.label, value: s.data[0], unit: s.unit, masked }))
            : c.labels.map((l, i) => ({ label: l, value: c.series[0].data[i], unit: c.unit, masked }));
          return this.donutFrom(rows, c.type === 'pie', this.title(w));
        }
        const n = c.labels.length;
        const totals = c.labels.map((_, i) => c.series.reduce((a, s) => a + (Number(s.data[i]) || 0), 0));
        const share = (v, i) => (c.show_percent && !masked && totals[i] ? ' (' + Math.round((Number(v) || 0) / totals[i] * 100) + '%)' : '');
        if (c.type === 'hbar') {
          const max = Math.max(1e-9, ...c.series.flatMap((s) => s.data.map((v) => Math.abs(Number(v) || 0))));
          const rows = c.labels.map((l, i) => '<div class="ds-hbar-row" data-tip="' + esc('<b>' + esc(l) + '</b>' + c.series.map((s) => '<br>' + esc(s.label) + ': ' + esc(fmt(s.data[i])) + share(s.data[i], i)).join('')) + '">' +
            '<span class="lbl" title="' + esc(l) + '">' + esc(l) + '</span><span class="bars">' +
            c.series.map((s, k) => '<span class="ds-bar-track"><span class="ds-bar-fill" style="display:block;width:' + Math.max(0.5, Math.abs(Number(s.data[i]) || 0) / max * 100).toFixed(1) + '%;background:' + col(k) + '"></span></span>').join('') +
            '</span><span class="val">' + (single ? esc(fmt(c.series[0].data[i])) : '') + '</span></div>').join('');
          return '<div class="ds-chart">' + legend + '<div class="ds-hbars">' + rows + '</div></div>';
        }
        // Vertical: bar, stacked bar, line, area — one value axis.
        const W = this.chartWidth(w), H = this.s.compact ? 190 : 230;
        const pl = masked ? 10 : 46, pr = 10, pt = 12, pb = 30;
        const pw = W - pl - pr, ph = H - pt - pb;
        const stacked = c.type === 'stacked_bar';
        const vals = stacked ? totals.concat(0) : c.series.flatMap((s) => s.data.map((v) => Number(v) || 0)).concat(0);
        if (c.threshold != null) vals.push(Number(c.threshold));
        const ticks = this.niceTicks(Math.min(...vals), Math.max(...vals), 4);
        const lo = ticks[0], hi = ticks[ticks.length - 1];
        const y = (v) => pt + ph - ((v - lo) / (hi - lo || 1)) * ph;
        const band = pw / Math.max(1, n);
        let svg = '';
        ticks.forEach((t) => {
          svg += '<line x1="' + pl + '" x2="' + (W - pr) + '" y1="' + y(t).toFixed(1) + '" y2="' + y(t).toFixed(1) + '" stroke="var(--ds-grid)" stroke-width="1"' + (t === 0 ? '' : ' stroke-dasharray="2 3"') + '/>';
          if (!masked) svg += '<text x="' + (pl - 6) + '" y="' + (y(t) + 4).toFixed(1) + '" text-anchor="end" class="ax">' + esc(this.shortNum(t, c.unit, masked)) + '</text>';
        });
        const every = Math.max(1, Math.ceil(n / Math.max(1, Math.floor(pw / 64))));
        c.labels.forEach((l, i) => {
          if (i % every) return;
          const max = Math.max(4, Math.floor(band * every / 6.5));
          svg += '<text x="' + (pl + band * (i + 0.5)).toFixed(1) + '" y="' + (H - 10) + '" text-anchor="middle" class="ax"><title>' + esc(l) + '</title>' + esc(l.length > max ? l.slice(0, max - 1) + '…' : l) + '</text>';
        });
        const zero = y(Math.max(lo, Math.min(0, hi)));
        const bar = (x, top, bw, h, fill, round) => {
          if (h <= 0.5) return '';
          const rr = round ? Math.min(3, bw / 2, h) : 0;
          return '<path d="M' + x.toFixed(1) + ' ' + (top + h).toFixed(1) + 'V' + (top + rr).toFixed(1) + 'Q' + x.toFixed(1) + ' ' + top.toFixed(1) + ' ' + (x + rr).toFixed(1) + ' ' + top.toFixed(1) + 'H' + (x + bw - rr).toFixed(1) +
            'Q' + (x + bw).toFixed(1) + ' ' + top.toFixed(1) + ' ' + (x + bw).toFixed(1) + ' ' + (top + rr).toFixed(1) + 'V' + (top + h).toFixed(1) + 'Z" fill="' + fill + '"/>';
        };
        const showVals = c.show_values && !masked && n * (stacked ? 1 : c.series.length) <= 24;
        if (c.type === 'bar' || stacked) {
          const gw = Math.min(band * 0.72, 64 * (stacked ? 1 : c.series.length));
          c.labels.forEach((_, i) => {
            const x0 = pl + band * i + (band - gw) / 2;
            if (stacked) {
              let acc = 0;
              c.series.forEach((s, k) => {
                const v = Math.max(0, Number(s.data[i]) || 0);
                if (!v) return;
                const top = y(acc + v), bottom = y(acc);
                const last = !c.series.slice(k + 1).some((x) => Number(x.data[i]) > 0);
                svg += bar(x0, top, gw, Math.max(0, bottom - top - (acc > 0 ? 2 : 0)), col(k), last); // 2px surface gap between segments
                acc += v;
              });
              if (showVals && totals[i]) svg += '<text x="' + (x0 + gw / 2).toFixed(1) + '" y="' + (y(totals[i]) - 5).toFixed(1) + '" text-anchor="middle" class="vl">' + esc(this.shortNum(totals[i], c.unit)) + '</text>';
            } else {
              const bw = (gw - 2 * (c.series.length - 1)) / c.series.length;
              c.series.forEach((s, k) => {
                const v = Number(s.data[i]) || 0;
                const x = x0 + k * (bw + 2);
                if (v >= 0) svg += bar(x, y(v), bw, zero - y(v), col(k), true);
                else svg += '<rect x="' + x.toFixed(1) + '" y="' + zero.toFixed(1) + '" width="' + bw.toFixed(1) + '" height="' + (y(v) - zero).toFixed(1) + '" rx="2" fill="' + col(k) + '"/>';
                if (showVals && v) svg += '<text x="' + (x + bw / 2).toFixed(1) + '" y="' + ((v >= 0 ? y(v) - 5 : y(v) + 12)).toFixed(1) + '" text-anchor="middle" class="vl">' + esc(this.shortNum(v, c.unit)) + '</text>';
              });
            }
          });
        } else {
          c.series.forEach((s, k) => {
            const pts = s.data.map((v, i) => (v == null ? null : [pl + band * (i + 0.5), y(Number(v))]));
            let d = '', area = '', firstX = null, lastX = 0, prev = null;
            // Smooth curve (Catmull-Rom as cubic Béziers), control points clamped so it never overshoots a value.
            pts.forEach((p, i) => {
              if (!p) { prev = null; return; }
              if (!prev) { d += 'M' + p[0].toFixed(1) + ' ' + p[1].toFixed(1); }
              else {
                const p0 = pts[i - 2] || prev, p3 = pts[i + 1] || p;
                const lo = Math.min(prev[1], p[1]), hi = Math.max(prev[1], p[1]);
                const c1y = Math.min(hi, Math.max(lo, prev[1] + (p[1] - p0[1]) / 6)), c2y = Math.min(hi, Math.max(lo, p[1] - (p3[1] - prev[1]) / 6));
                const c1x = prev[0] + (p[0] - p0[0]) / 6, c2x = p[0] - (p3[0] - prev[0]) / 6;
                d += 'C' + c1x.toFixed(1) + ' ' + c1y.toFixed(1) + ' ' + c2x.toFixed(1) + ' ' + c2y.toFixed(1) + ' ' + p[0].toFixed(1) + ' ' + p[1].toFixed(1);
              }
              if (firstX === null) firstX = p[0];
              lastX = p[0];
              prev = p;
            });
            if ((c.type === 'area' || (c.type === 'line' && k === 0)) && d && firstX !== null && !d.slice(1).includes('M')) {
              area = d + 'L' + lastX.toFixed(1) + ' ' + zero.toFixed(1) + 'L' + firstX.toFixed(1) + ' ' + zero.toFixed(1) + 'Z';
              svg += '<path d="' + area + '" fill="' + col(k) + '" fill-opacity="' + (c.type === 'area' ? 0.16 : 0.1) + '"/>';
            }
            svg += '<path d="' + d + '" fill="none" stroke="' + col(k) + '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>';
            if (n <= 31) pts.forEach((p) => { if (p) svg += '<circle cx="' + p[0].toFixed(1) + '" cy="' + p[1].toFixed(1) + '" r="4" fill="' + col(k) + '" stroke="var(--ds-card)" stroke-width="1.5"/>'; });
            if (showVals) pts.forEach((p, i) => { if (p && s.data[i]) svg += '<text x="' + p[0].toFixed(1) + '" y="' + (p[1] - 9).toFixed(1) + '" text-anchor="middle" class="vl">' + esc(this.shortNum(Number(s.data[i]), c.unit)) + '</text>'; });
          });
        }
        if (c.threshold != null) {
          const ty = y(Number(c.threshold)).toFixed(1);
          svg += '<line x1="' + pl + '" x2="' + (W - pr) + '" y1="' + ty + '" y2="' + ty + '" stroke="var(--ds-text)" stroke-width="1.5" stroke-dasharray="5 4"/>' +
            '<text x="' + (W - pr) + '" y="' + (Number(ty) - 5) + '" text-anchor="end" class="vl">' + esc('Target ' + this.shortNum(Number(c.threshold), c.unit)) + '</text>';
        }
        // Hover targets: one full-height band per point, wider than the marks.
        c.labels.forEach((l, i) => {
          const tip = '<b>' + esc(l) + '</b>' + c.series.map((s, k) => '<br><span style="display:inline-block;width:8px;height:8px;border-radius:2px;background:' + col(k) + ';margin-right:5px"></span>' + esc(s.label) + ': ' + esc(fmt(s.data[i])) + share(s.data[i], i)).join('') + (stacked && !single ? '<br>Total: ' + esc(fmt(totals[i])) : '');
          svg += '<rect class="hit" x="' + (pl + band * i).toFixed(1) + '" y="' + pt + '" width="' + band.toFixed(1) + '" height="' + ph + '" fill="transparent" data-tip="' + esc(tip) + '"/>';
        });
        return '<div class="ds-chart">' + legend + '<svg width="' + W + '" height="' + H + '" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + esc(this.title(w)) + '">' + svg + '</svg></div>';
      },
      chartTableHtml(w) {
        const r = this.results[w.ref];
        const c = r && r.chart;
        if (!c || !c.labels.length) return '<div class="ds-zero-note">Nothing to show.</div>';
        const masked = !!c.masked || (this.s.hide_money && c.unit === 'money');
        const fmt = (v) => (masked ? '••••' : (v == null ? '—' : this.fmt(v, c.unit, { currency: r.currency })));
        return '<div class="ds-table-wrap"><table class="ds-table"><thead><tr><th>' + esc(this.boot.chartMeta.groups[c.group] || '') + '</th>' + c.series.map((s) => '<th class="r">' + esc(s.label) + '</th>').join('') + '</tr></thead><tbody>' +
          c.labels.map((l, i) => '<tr><td>' + esc(l) + '</td>' + c.series.map((s) => '<td class="r">' + esc(fmt(s.data[i])) + '</td>').join('') + '</tr>').join('') + '</tbody></table></div>';
      },
      chartSource(key) { return this.boot.chartMeta.sources.find((x) => x.key === key) || this.boot.chartMeta.sources[0]; },
      chartMetrics(cfg) {
        const src = this.chartSource(cfg.source);
        const first = src.metrics.find((m) => m.key === (cfg.metrics || [])[0]);
        return src.metrics.map((m) => Object.assign({}, m, { sameUnit: !first || m.unit === first.unit }));
      },
      maxMetrics(cfg) { return ['pie', 'donut'].includes(cfg.type) && cfg.group !== 'total' ? 1 : 3; }, // ungrouped pie: one slice per measure
      toggleMetric(cfg, key) {
        const i = cfg.metrics.indexOf(key);
        if (i >= 0) { if (cfg.metrics.length > 1) cfg.metrics.splice(i, 1); }
        else if (this.maxMetrics(cfg) === 1) cfg.metrics = [key]; // pie / donut: picking another replaces it
        else if (cfg.metrics.length < 3) cfg.metrics.push(key);
        this.liveModal();
      },
      chartTypeChanged(cfg) {
        if (cfg.metrics.length > this.maxMetrics(cfg)) {
          cfg.metrics = cfg.metrics.slice(0, 1);
          this.toast('Pie and donut charts grouped by a field show one measure (pick "Total" to compare measures as slices): kept "' + (this.chartSource(cfg.source).metrics.find((m) => m.key === cfg.metrics[0])?.label || cfg.metrics[0]) + '".');
        }
        this.liveModal();
      },
      chartSourceChanged(cfg) {
        const src = this.chartSource(cfg.source);
        const m = src.metrics.find((x) => x.allowed) || src.metrics[0];
        cfg.metrics = [m.key];
        if (!src.groups.includes(cfg.group)) cfg.group = src.groups[0];
        this.liveModal();
      },
      addChart(tpl) {
        if (!this.canEdit) return this.readOnly();
        let section = this.dash.sections.find((s) => String(s.id) === String(this.ui.addTo)) || this.dash.sections[0];
        if (!section) section = this.addSection('Charts');
        const chart = tpl ? clone(tpl.chart) : { source: 'bookings', metrics: ['count'], group: 'month', type: 'bar', show_legend: true };
        const w = { id: null, ref: this.newRef(), section_id: section.id, type_key: 'custom_chart', enabled: true, title: tpl ? tpl.name : 'New chart', display: 'chart', date_basis: null,
          date_range: tpl ? tpl.date_range : 'this_year', filters: { chart }, show_customer_count: false, show_comparison: false, comparison_period: 'previous_period', colour: null,
          width: tpl ? tpl.width : 'w-lg', click_url: null, visible_roles: [], mobile_position: null, mobile_hidden: false, is_locked: false };
        const lastIdx = this.dash.widgets.map((x) => String(x.section_id)).lastIndexOf(String(section.id));
        this.dash.widgets.splice(lastIdx + 1, 0, w);
        section.collapsed = false;
        this.query(false, [w.ref]);
        this.$nextTick(() => document.querySelector('[data-ref="' + w.ref + '"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        if (!tpl) { this.startModal(w); this.modalIsNew = true; } else this.toast('Added "' + tpl.name + '" to ' + section.title);
      },
      chartCount() { return this.dash.widgets.filter((w) => w.type_key === 'custom_chart').length; },

      // ── Quick actions ────────────────────────────────────────────────────────────────────
      shownActions() { return (this.dash.quick_actions || []).filter((a) => a.enabled && a.allowed && a.url); },
      moveAction(a, step) {
        const list = this.dash.quick_actions, i = list.indexOf(a), j = i + step;
        if (j < 0 || j >= list.length) return;
        list.splice(i, 1); list.splice(j, 0, a);
      },

      // ── Alerts & Reminders ───────────────────────────────────────────────────────────────
      alertsFolded: false,
      foldAlerts() { this.alertsFolded = !this.alertsFolded; try { localStorage.setItem('dt-dash-alerts-folded', this.alertsFolded ? '1' : '0'); } catch (e) { /* private mode */ } },
      get alertTotal() { return this.alerts.reduce((a, g) => a + g.count, 0); },
      prioIcon(p) { return { critical: 'ri-error-warning-fill', high: 'ri-alarm-warning-line', medium: 'ri-information-line', low: 'ri-notification-3-line' }[p] || 'ri-information-line'; },
      loadAlerts(check) {
        return api(this.boot.urls.alerts + (check ? '?check=1' : ''), 'GET').then((data) => {
          this.alerts = data.alerts; this.alertRules = data.rules; this.setBadge(data.badge);
        }).catch((e) => this.toast(e.message, true));
      },
      checkNow() {
        this.checking = true;
        this.loadAlerts(true).then(() => { this.checking = false; this.toast('Alert rules checked: ' + this.alertTotal + ' open'); });
      },
      setBadge(n) {
        // Keeps the "Dashboard" menu badge in step without a reload.
        const link = document.querySelector('#side-menu a[href="' + this.boot.urls.home + '"]') || document.querySelector('.vertical-menu a[href="' + this.boot.urls.home + '"]');
        if (!link) return;
        let b = link.querySelector('.badge');
        if (!n) { if (b) b.remove(); return; }
        if (!b) { b = document.createElement('span'); b.className = 'badge rounded-pill bg-danger float-end'; b.title = 'Dashboard alerts that need attention'; link.insertBefore(b, link.querySelector('span')); }
        b.textContent = n;
      },
      dismissAlert(item) {
        api(this.boot.urls.alertEvents + '/' + item.id + '/dismiss', 'POST', {}).then((data) => {
          this.alerts = data.alerts; this.setBadge(this.alerts.filter((g) => g.sidebar).reduce((a, g) => a + g.count, 0));
          this.toast('Hidden until the situation changes');
        }).catch((e) => this.toast(e.message, true));
      },
      subjectMeta(key) { return this.boot.alertMeta.subjects.find((x) => x.key === key) || null; },
      fieldMeta(subject, key) { return (this.subjectMeta(subject)?.fields || []).find((f) => f.key === key) || null; },
      choiceOptions(field) {
        if (!field) return [];
        if (field.key === 'trip_category') return this.boot.categories.map((c) => ({ value: String(c.id), label: c.name }));
        if (field.key === 'source') return Object.entries(this.boot.alertMeta.sources).map(([value, label]) => ({ value, label }));
        return [];
      },
      operatorsFor(field) {
        const all = this.boot.alertMeta.operators;
        const keys = !field || field.type === 'number' ? Object.keys(all) : ['eq', 'neq'];
        return keys.map((k) => ({ value: k, label: all[k] }));
      },
      valueText(field, v) {
        if (!field) return String(v);
        if (field.type === 'bool') return v === true || v === 'true' || v === 1 || v === '1' ? 'Yes' : 'No';
        if (field.type === 'choice') return this.choiceOptions(field).find((o) => String(o.value) === String(v))?.label || String(v);
        if (field.unit === 'CAD') return this.money(Number(v), 'CAD');
        const unit = field.unit && Number(v) === 1 ? field.unit.replace(/s$/, '') : field.unit;
        return v + (unit ? (unit === '%' ? '%' : ' ' + unit) : '');
      },
      ruleSummary(rule) {
        if (rule.unavailable) return rule.unavailable;
        const c = rule.conditions || {};
        const parts = (c.clauses || []).map((cl) => {
          const f = this.fieldMeta(c.subject, cl.field);
          return (f ? f.label : cl.field) + ' ' + (this.boot.alertMeta.operators[cl.operator] || cl.operator) + ' ' + this.valueText(f, cl.value);
        });
        const cat = rule.category_id ? ' · only ' + (this.boot.categories.find((x) => x.id === rule.category_id)?.name || 'one category') : '';
        return (this.subjectMeta(c.subject)?.label || '') + ': ' + parts.join(c.logic === 'OR' ? ' OR ' : ' AND ') + cat;
      },
      newRule() {
        const subject = 'departure';
        this.ruleCopy = { id: null, key: null, name: '', priority: 'medium', colour: null, category_id: null, enabled: true, show_on_dashboard: true, show_sidebar_badge: true, email_notification: false,
          recipients: { roles: ['superadmin'], users: [] }, repeat_frequency: 'daily', conditions: { subject, logic: 'AND', clauses: [{ field: 'days_until_departure', operator: 'lte', value: 7 }] } };
      },
      editRule(rule) {
        this.ruleCopy = clone(rule);
        if (!this.ruleCopy.conditions.clauses) this.ruleCopy.conditions.clauses = [];
        this.ruleCopy.conditions.clauses.forEach((c) => { if (typeof c.value === 'boolean') c.value = c.value ? 'true' : 'false'; });
      },
      subjectChanged() {
        const f = this.subjectMeta(this.ruleCopy.conditions.subject).fields[0];
        this.ruleCopy.conditions.clauses = [{ field: f.key, operator: f.type === 'number' ? 'gte' : 'eq', value: f.type === 'bool' ? 'false' : '' }];
      },
      addClause() {
        const f = this.subjectMeta(this.ruleCopy.conditions.subject).fields[0];
        this.ruleCopy.conditions.clauses.push({ field: f.key, operator: f.type === 'number' ? 'gte' : 'eq', value: f.type === 'bool' ? 'false' : '' });
      },
      clauseFieldChanged(cl) {
        const f = this.fieldMeta(this.ruleCopy.conditions.subject, cl.field);
        if (f.type !== 'number') cl.operator = 'eq';
        cl.value = f.type === 'bool' ? 'false' : (f.type === 'choice' ? (this.choiceOptions(f)[0]?.value ?? '') : '');
      },
      quickToggle(rule) {
        if (!this.boot.can.manage || rule.unavailable) return;
        const copy = clone(rule); copy.enabled = !rule.enabled;
        this.saveRule(copy, true);
      },
      saveRule(rule, quiet) {
        rule = rule || this.ruleCopy;
        const url = rule.id ? this.boot.urls.alertRules + '/' + rule.id : this.boot.urls.alertRules;
        return api(url, rule.id ? 'PUT' : 'POST', rule).then((data) => {
          this.alertRules = data.rules; this.alerts = data.alerts; this.ruleCopy = null;
          this.setBadge(this.alerts.filter((g) => g.sidebar).reduce((a, g) => a + g.count, 0));
          this.toast(quiet ? '"' + data.rule.name + '" ' + (data.rule.enabled ? 'switched on' : 'switched off') : 'Alert rule saved and checked: ' + data.rule.active + ' open');
        }).catch((e) => this.toast(e.message, true));
      },
      deleteRule() {
        const rule = this.ruleCopy;
        this.ui.confirm = {
          title: 'Delete the rule "' + rule.name + '"?', text: 'Its open alerts disappear. CRM records are not affected.', danger: true,
          action: () => api(this.boot.urls.alertRules + '/' + rule.id, 'DELETE').then((data) => { this.alertRules = data.rules; this.alerts = data.alerts; this.ruleCopy = null; this.toast('Rule deleted'); }).catch((e) => this.toast(e.message, true)),
        };
      },

      toast(text, error) {
        this.ui.toast = { text, error: !!error };
        clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(() => { this.ui.toast = null; }, error ? 5000 : 2600);
      },
    };
  };
})();

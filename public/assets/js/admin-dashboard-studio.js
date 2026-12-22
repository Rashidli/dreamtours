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
  const VALUE_KEYS = ['type_key', 'date_range', 'date_basis', 'filters', 'show_comparison', 'comparison_period'];
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const clone = (o) => JSON.parse(JSON.stringify(o));
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  function api(url, method, body, signal) {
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
      ui: { panel: false, wide: false, tab: 'general', edit: false, modal: null, search: '', module: '', addTo: '', confirm: null, toast: null, saving: false, newName: '', newPreset: 'custom', newCompany: false, mobileOrder: false },
      modalCopy: null,
      alerts: boot.alerts || [],
      alertRules: boot.alertRules || [],
      alertsOpen: {},
      ruleCopy: null,
      checking: false,
      dragRef: null, dropRef: null, dropSection: null,
      seq: 0, timer: null, refreshTimer: null, controller: null, systemDark: false,

      init() {
        this.systemDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', (e) => { this.systemDark = e.matches; });
        this.narrow = window.matchMedia('(max-width: 767px)').matches;
        window.matchMedia('(max-width: 767px)').addEventListener?.('change', (e) => { this.narrow = e.matches; });
        this.dash.widgets.forEach((w) => { w.ref = w.ref || 'w' + w.id; });
        const folded = localStorage.getItem('dt-dash-alerts-folded');
        this.alertsFolded = folded === null ? this.narrow : folded === '1';
        this.applyFilterDefaults(true);
        if (boot.tab) { this.ui.panel = true; this.ui.tab = boot.tab; }
        this.ui.addTo = this.dash.sections[0]?.id ?? '';
        this.query();
        this.setupRefresh();
        document.addEventListener('visibilitychange', () => { if (!document.hidden && this.stale) { this.stale = false; this.query(true); } });
        window.addEventListener('beforeunload', (e) => { if (this.dirty) { e.preventDefault(); e.returnValue = ''; } });
        // Charts measure their box: tell them when the panel opens, closes or changes width.
        this.$watch('ui.panel', () => setTimeout(() => window.dispatchEvent(new Event('resize')), 360));
        this.$watch('ui.wide', () => setTimeout(() => window.dispatchEvent(new Event('resize')), 360));
        this.$watch('dash.settings.refresh_minutes', () => this.setupRefresh());
        this.$watch('dash.settings.hide_money', (v) => { if (!v) this.query(true); });
      },

      // ── State helpers ─────────────────────────────────────────────────────────────────────
      get s() { return this.dash.settings; },
      get dirty() { return JSON.stringify(this.dash) !== this.savedJson; },
      get dark() { return this.s.appearance === 'dark' || (this.s.appearance === 'system' && this.systemDark); },
      get rootClass() { return { 'ds-dark': this.dark, 'ds-compact': this.s.compact, 'settings-open': this.ui.panel }; },
      get locked() { return !!this.s.layout_locked; },
      get canEdit() { return !!this.dash.editable; },
      def(key) { return this.boot.catalog.find((c) => c.key === key) || null; },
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
        if (this.s.hide_empty_sections && this.visibleWidgets(section).length === 0) return false;
        return true;
      },
      roleLabel() {
        if (this.boot.can.owner) return 'Owner';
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
          this.prefTimer = setTimeout(() => api(this.boot.urls.prefs, 'POST', { dashboard_id: this.dash.id, filters: this.filters }).catch(() => {}), 800);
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
          ref: w.ref, type_key: w.type_key, date_range: w.date_range, date_basis: w.date_basis, filters: w.filters,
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
        ['category', 'location'].forEach((k) => { if (!global[k]) delete global[k]; });
        return api(this.boot.urls.query, 'POST', { widgets, global, fresh: !!fresh }, controller.signal).then((data) => {
          if (!only && seq !== this.seq) return;
          if (fresh && !only) this.loadAlerts();
          this.results = Object.assign({}, this.results, data.results);
          this.lastUpdated = new Date();
          this.loading = false;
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
      money(v, cur) {
        if (v == null || isNaN(v)) return '—';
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
      donutHtml(w, pie) {
        let rows = this.rows(w).filter((x) => Number(x.value) > 0 || x.masked);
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
        return '<div class="ds-donut"><svg width="120" height="120" viewBox="0 0 120 120" role="img" aria-label="' + esc(this.title(w)) + '">' + paths + '</svg><ul class="ds-legend">' + legend + '</ul></div>';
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
            const col = occ >= 90 ? 'var(--series-3)' : (occ >= 60 ? 'var(--series-1)' : 'var(--series-4)');
            return '<td class="r"><span class="ds-occ"><span class="ds-progress"><span style="width:' + Math.min(100, occ) + '%;--ds-occ:' + col + ';background:' + col + '"></span></span><b>' + occ + '%</b></span></td>';
          }
          const v = row[k];
          const shown = k === 'value' ? this.fmt(v, row.unit, row) : (typeof v === 'number' ? v.toLocaleString('en-CA') : esc(v ?? '—'));
          const warn = k === 'free' && Number(v) <= 3 ? ' style="color:var(--ds-bad);font-weight:700"' : '';
          return '<td class="' + (i > 0 ? 'r' : '') + '"' + warn + '>' + shown + '</td>';
        }).join('') + '</tr>').join('');
        return '<div class="ds-table-wrap"><table class="ds-table"><thead>' + head + '</thead><tbody>' + body + '</tbody></table></div>';
      },
      listHtml(w) {
        const rows = this.rows(w);
        if (!rows.length) return '<div class="ds-zero-note">Nothing to show.</div>';
        return '<ul class="ds-rows">' + rows.map((row) => {
          const label = row.url ? '<a href="' + esc(row.url) + '">' + esc(row.label) + '</a>' : esc(row.label);
          const val = row.value == null ? '' : '<span class="val">' + esc(this.fmt(row.value, row.unit, row)) + '</span>';
          const extra = row.date ? ' · ' + esc(row.date) : '';
          return '<li><span class="lbl">' + label + (row.sub || extra ? '<small>' + esc(row.sub || '') + extra + '</small>' : '') + '</span>' + val + '</li>';
        }).join('') + '</ul>';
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
        if (!this.canEdit) return this.readOnly();
        const copy = clone(w);
        copy.id = null; copy.ref = this.newRef(); copy.title = this.title(w) + ' (copy)';
        const i = this.dash.widgets.indexOf(w);
        this.dash.widgets.splice(i + 1, 0, copy); // right next to the original
        this.results[copy.ref] = this.results[w.ref];
        return copy;
      },
      remove(w) {
        if (!this.canEdit) return this.readOnly();
        this.dash.widgets = this.dash.widgets.filter((x) => x !== w);
        this.toast('Widget removed from the layout (no data is deleted). Save to keep the change.');
      },
      move(w, step) {
        const list = this.dash.widgets;
        const same = list.filter((x) => String(x.section_id) === String(w.section_id));
        const pos = same.indexOf(w), target = same[pos + step];
        if (!target) return;
        const a = list.indexOf(w), b = list.indexOf(target);
        list.splice(a, 1, target); list.splice(b, 1, w);
      },
      moveToSection(w, sectionId) {
        const list = this.dash.widgets;
        list.splice(list.indexOf(w), 1);
        w.section_id = sectionId;
        const lastIdx = list.map((x) => String(x.section_id)).lastIndexOf(String(sectionId));
        list.splice(lastIdx + 1, 0, w);
      },
      resize(w, step) {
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
        if (w && !save && this.modalBackup) Object.assign(w, this.modalBackup);
        this.ui.modal = null; this.modalCopy = null; this.modalBackup = null;
      },
      startModal(w) { this.modalBackup = clone(w); this.openWidget(w); },
      modalDuplicate() { const w = this.modalWidget(); if (!w) return; this.liveModal(); const copy = this.duplicate(w); this.closeModal(true); if (copy) this.startModal(copy); },
      modalRemove() { const w = this.modalWidget(); if (!w) return; this.closeModal(true); this.remove(w); },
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
        const s = { id: 'new-' + Date.now().toString(36), key: '', title: title || 'New section', collapsed: false, visible: true };
        this.dash.sections.push(s);
        this.ui.addTo = s.id;
        return s;
      },
      moveSection(s, step) {
        const list = this.dash.sections, i = list.indexOf(s), j = i + step;
        if (j < 0 || j >= list.length) return;
        list.splice(i, 1); list.splice(j, 0, s);
      },
      removeSection(s) {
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
        this.guard(() => {
          api(this.boot.urls.base + '/' + id, 'GET').then((data) => this.load(data.dashboard, data.save)).catch((e) => this.toast(e.message, true));
        });
      },
      load(dashboard, saveUrl) {
        dashboard.widgets.forEach((w) => { w.ref = 'w' + w.id; });
        this.dash = dashboard;
        this.savedJson = JSON.stringify(dashboard);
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
          this.boot.currencies.forEach((c) => { if (data.rates[c.code]) { c.rate = data.rates[c.code].rate; c.date = data.rates[c.code].date; } else if (c.code !== 'CAD') { c.rate = null; c.date = null; } });
          this.toast('Exchange rates saved');
          this.query(true);
        }).catch((e) => this.toast(e.message, true));
      },
      rateAge(c) {
        if (!c.date) return '';
        const days = Math.floor((Date.now() - new Date(c.date + 'T12:00:00').getTime()) / 86400000);
        return days >= 1 ? 'set ' + c.date + (days > 1 ? ' — ' + days + ' days old' : '') : 'set today';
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

@include('admin.includes.header')
<link rel="stylesheet" href="{{ asset('assets/css/admin-dashboard-studio.css') }}?v={{ @filemtime(public_path('assets/css/admin-dashboard-studio.css')) }}">
<script>window.__dashBoot = @json($boot);</script>
<script src="{{ asset('assets/js/admin-dashboard-studio.js') }}?v={{ @filemtime(public_path('assets/js/admin-dashboard-studio.js')) }}"></script>
<div class="main-content"><div class="page-content ds-page">
<div class="ds-root" x-data="dashStudio(window.__dashBoot)" x-bind:class="rootClass" x-on:keydown.escape.window="ui.confirm ? ui.confirm = null : (ruleCopy ? ruleCopy = null : (ui.modal ? closeModal(false) : null))">
<div class="ds-split">
  {{-- ── Live dashboard ─────────────────────────────────────────────────────────────── --}}
  <main class="ds-main" aria-live="polite" x-on:mousemove="tip($event)" x-on:mouseleave="hideTip()">
    <template x-if="boot.preview">
      <div class="ds-preview-bar" role="status">
        <i class="ri-eye-line" aria-hidden="true"></i>
        <div class="txt"><strong x-text="'Previewing as ' + boot.preview"></strong><span>What a person with only this role sees: their dashboards, figures, alerts and quick actions. Read only.</span></div>
        <select class="ds-select" aria-label="Preview another role" x-on:change="window.location.href = previewUrl($event.target.value)">
          <template x-for="r in boot.previewRoles" :key="r"><option x-bind:value="r" x-text="r" x-bind:selected="r === boot.preview"></option></template>
        </select>
        <a class="ds-btn ds-btn-dark" x-bind:href="boot.urls.home + '?tab=roles'"><i class="ri-close-line"></i> Leave preview</a>
      </div>
    </template>
    <div class="ds-head">
      <div>
        <h1 class="ds-title"><span x-text="dash.name"></span><span class="ds-chip" x-text="roleLabel()"></span></h1>
        <p class="ds-sub"><span x-text="'Hello ' + boot.user.first + ' · ' + boot.today"></span> · <span x-text="periodText()"></span><template x-if="dash.purpose"><span x-text="' · ' + dash.purpose"></span></template></p>
      </div>
      <div class="ds-actions">
        <button type="button" class="ds-icon-btn" x-bind:class="{ 'is-on': s.hide_money }" x-show="boot.can.money" x-on:click="s.hide_money = !s.hide_money" x-bind:aria-pressed="s.hide_money" x-bind:title="s.hide_money ? 'Show amounts' : 'Hide financial amounts (privacy mode)'"><i x-bind:class="s.hide_money ? 'ri-eye-off-line' : 'ri-eye-line'"></i><span class="visually-hidden">Hide financial amounts</span></button>
        <button type="button" class="ds-icon-btn" x-on:click="setTheme(dark ? 'light' : 'dark')" x-bind:title="dark ? 'Light mode' : 'Dark mode'"><i x-bind:class="dark ? 'ri-sun-line' : 'ri-moon-line'"></i><span class="visually-hidden">Toggle dark mode</span></button>
        <button type="button" class="ds-icon-btn" x-on:click="query(true)" title="Refresh figures"><i class="ri-refresh-line" x-bind:class="{ 'ri-spin': loading }"></i><span class="visually-hidden">Refresh</span></button>
        <a class="ds-icon-btn" href="{{ route('home.classic') }}" title="Classic view: the earlier fixed dashboard"><i class="ri-layout-2-line"></i><span class="visually-hidden">Classic view</span></a>
        <button type="button" class="ds-btn" x-on:click="exportCsv()" title="Download the figures on screen as a spreadsheet (CSV)"><i class="ri-download-2-line"></i> Export</button>
        <button type="button" class="ds-btn ds-btn-primary" x-show="!boot.preview" x-on:click="ui.panel ? done() : (ui.panel = true)"><i class="ri-equalizer-line"></i> <span x-text="ui.panel ? 'Close settings' : 'Customize dashboard'"></span></button>
      </div>
    </div>

    <div class="ds-toolbar" role="group" aria-label="Dashboard filters">
      <select class="ds-select" aria-label="Saved dashboard" x-bind:value="dash.id" x-on:change="switchTo($event.target.value); $event.target.value = dash.id">
        <template x-for="d in dashboards" :key="d.id"><option x-bind:value="d.id" x-text="d.name + (d.is_default ? ' ★' : '') + (d.personal ? ' (personal)' : '')" x-bind:selected="d.id === dash.id"></option></template>
      </select>
      <select class="ds-select" aria-label="Date range" x-model="filters.date_range" x-on:change="filtersChanged()">
        <template x-for="(label, key) in boot.ranges" :key="key"><option x-bind:value="key" x-text="label" x-bind:selected="key === filters.date_range"></option></template>
      </select>
      <template x-if="filters.date_range === 'custom'">
        <span style="display:inline-flex;gap:6px;align-items:center">
          <input type="date" class="ds-input" aria-label="From" x-model="filters.from" x-on:change="filtersChanged()">
          <span class="ds-stamp">to</span>
          <input type="date" class="ds-input" aria-label="To" x-model="filters.to" x-on:change="filtersChanged()">
        </span>
      </template>
      <select class="ds-select" aria-label="Trip category" x-model="filters.category" x-on:change="filtersChanged()">
        <option value="">All trip categories</option>
        <template x-for="c in boot.categories" :key="c.id"><option x-bind:value="c.id" x-text="c.name" x-bind:selected="String(c.id) === String(filters.category)"></option></template>
      </select>
      <select class="ds-select" aria-label="Departure location" x-model="filters.location" x-on:change="filtersChanged()" x-show="boot.locations.length">
        <option value="">All departure points</option>
        <template x-for="l in boot.locations" :key="l.id"><option x-bind:value="l.id" x-text="l.name" x-bind:selected="String(l.id) === String(filters.location)"></option></template>
      </select>
      <select class="ds-select" aria-label="Currency" x-model="filters.currency" x-on:change="filtersChanged()" x-show="boot.can.money && boot.currencies.filter(c => c.rate).length > 1" style="min-width:90px">
        <template x-for="c in boot.currencies.filter(c => c.rate)" :key="c.code"><option x-bind:value="c.code" x-text="c.code" x-bind:selected="c.code === filters.currency"></option></template>
      </select>
      <span class="ds-spacer"></span>
      <span class="ds-stamp" x-text="loading ? 'Loading…' : updatedText()"></span>
      <button type="button" class="ds-btn" x-show="!boot.preview" x-bind:class="{ 'is-on': ui.edit }" x-on:click="canEdit ? (ui.edit = !ui.edit) : readOnly()" x-bind:aria-pressed="ui.edit"><i class="ri-layout-grid-line"></i> <span x-text="ui.edit ? 'Done editing' : 'Edit layout'"></span></button>
      <button type="button" class="ds-btn" x-show="(ui.edit || ui.panel) && canEdit && undoStack.length" x-on:click="undo()" title="Undo the last change (Ctrl+Z)"><i class="ri-arrow-go-back-line"></i> Undo</button>
    </div>

    <template x-if="ui.edit">
      <div class="ds-box" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:16px">
        <i class="ri-drag-move-2-line" style="color:var(--ds-brand);font-size:1.2rem"></i>
        <span style="flex:1;min-width:220px;font-size:.86rem" x-text="locked ? 'The layout is locked: cards cannot be moved, resized, added or removed. Turn off Lock layout to change it.' : 'Drag cards to reorder or move them between sections, or use the arrow buttons. Width buttons change the card size. Disabled widgets show dashed.'"></span>
        <label class="ds-switch-row" style="border:0;padding:0;gap:8px"><span class="txt"><strong>Lock layout</strong></span><span class="ds-switch"><input type="checkbox" x-model="s.layout_locked"><span></span></span></label>
        <button type="button" class="ds-btn ds-btn-primary" x-on:click="save()" x-bind:disabled="!dirty || ui.saving"><i class="ri-save-line"></i> Save layout</button>
      </div>
    </template>

    <template x-if="s.show_quick_actions && shownActions().length">
      <nav class="ds-actions-bar" aria-label="Quick actions">
        <span class="ds-actions-label">Quick actions</span>
        <template x-for="a in shownActions()" :key="a.key">
          <a class="ds-qa" x-bind:href="a.url" x-bind:title="a.hint || a.label" x-bind:style="'--ds-qa:' + (a.colour || '#F1267B')"><i x-bind:class="a.icon" aria-hidden="true"></i><span x-text="a.label"></span></a>
        </template>
        <button type="button" class="ds-qa-edit" x-show="canEdit" x-on:click="ui.panel = true; ui.tab = 'actions'" title="Choose quick actions" aria-label="Choose quick actions"><i class="ri-settings-3-line"></i></button>
      </nav>
    </template>



    <div class="ds-canvas">
    {{-- Needs your attention (alert rules): one row per rule, as in the owner's design --}}
    <template x-if="s.show_alerts && alerts.length">
      <section class="ds-section ds-attention" aria-label="Needs your attention" x-bind:style="{ order: dash.sections.length > 1 ? 3 : 1 }">
        <div class="ds-section-head">
          <button type="button" class="ds-section-toggle" x-on:click="foldAlerts()" x-bind:aria-expanded="!alertsFolded">
            <i class="ri-arrow-down-s-line" x-bind:style="alertsFolded ? 'transform:rotate(-90deg)' : ''"></i><span>Needs your attention</span>
          </button>
          <span class="ds-count" x-show="alertsFolded" x-text="alertTotal + (alertTotal === 1 ? ' item' : ' items')"></span>
          <span class="ds-spacer"></span>
          <button type="button" class="ds-head-link" x-show="boot.can.manage" x-on:click="ui.panel = true; ui.tab = 'alerts'"><i class="ri-equalizer-line"></i> <span>Configure rules</span></button>
        </div>
        <div class="ds-alert-list" x-show="!alertsFolded">
          <template x-for="g in alerts" :key="g.rule_id">
            <div class="ds-alert-row" x-bind:data-p="g.priority" x-bind:class="{ 'is-open': alertsOpen[g.rule_id] }">
              <button type="button" class="ds-alert-main" x-on:click="alertsOpen[g.rule_id] = !alertsOpen[g.rule_id]" x-bind:aria-expanded="!!alertsOpen[g.rule_id]">
                <span class="ds-alert-dot" aria-hidden="true"></span>
                <span class="ds-prio-pill" x-text="g.priorityLabel"></span>
                <span class="ds-alert-text"><strong x-text="alertHeadline(g)"></strong> <small x-show="g.summary" x-text="'· ' + g.summary"></small></span>
              </button>
              <template x-if="g.action"><a class="ds-alert-go" x-bind:href="g.action.url"><span x-text="g.action.label"></span> <i class="ri-arrow-right-line"></i></a></template>
              <ul class="ds-alert-items" x-show="alertsOpen[g.rule_id]">
                <template x-for="item in g.items" :key="item.id">
                  <li>
                    <div class="txt"><a x-bind:href="item.url || '#'" x-text="item.label"></a><small x-text="item.message"></small></div>
 <button type="button" x-show="!boot.preview" x-on:click="dismissAlert(item)" title="Hide until the situation changes" aria-label="Hide this alert"><i class="ri-close-line"></i></button>
                  </li>
                </template>
                <template x-if="g.count > g.items.length"><li class="ds-help" x-text="'and ' + (g.count - g.items.length) + ' more'"></li></template>
              </ul>
            </div>
          </template>
        </div>
      </section>
    </template>
      <template x-for="(section, si) in dash.sections" :key="section.id">
        <section class="ds-section" x-bind:style="{ order: si * 2 }" x-show="sectionShown(section)" x-bind:class="{ 'is-collapsed': section.collapsed }" x-bind:aria-label="section.title">
          <div class="ds-section-head">
            <button type="button" class="ds-section-toggle" x-on:click="section.collapsed = !section.collapsed" x-bind:aria-expanded="!section.collapsed"><i class="ri-arrow-down-s-line"></i><span x-text="section.title"></span></button>
            <span class="ds-count" x-text="visibleWidgets(section).length + (visibleWidgets(section).length === 1 ? ' widget' : ' widgets')"></span>
            <template x-if="ui.edit && !section.visible"><span class="ds-chip muted">Hidden section</span></template>
            <template x-if="canEdit && visibleWidgets(section).some((w) => w.type_key === 'custom_chart')"><button type="button" class="ds-head-link" style="margin-left:auto" x-on:click="ui.addTo = section.id; ui.panel = true; ui.tab = 'charts'"><i class="ri-add-line"></i> <span>Add chart</span></button></template>
          </div>
          <div class="ds-grid" x-show="!section.collapsed">
            <template x-for="w in visibleWidgets(section)" :key="w.ref">
              <article class="ds-card" x-bind:data-ref="w.ref"
                x-bind:class="{ [w.width]: true, 'is-solo': soloCard(w, section), 'is-ink': cardColour(w, section) === 'var(--ds-ink)', 'is-chart': w.type_key === 'custom_chart', 'is-link': !!cardLink(w), 'is-disabled': !w.enabled, 'is-dragging': dragRef === w.ref, 'is-drop-before': dropRef === w.ref }"
                x-bind:style="'--ds-dot:' + cardColour(w, section)"
                x-bind:draggable="ui.edit && !locked" x-on:dragstart="dragStart(w, $event)" x-on:dragover="dragOver(w, $event)" x-on:drop="dropOn(w, $event)" x-on:dragend="dragEnd()"
                x-on:click="open(w, $event)" x-bind:tabindex="cardLink(w) ? 0 : -1" x-on:keydown.enter="open(w, $event)">
                <div class="ds-card-top">
                  <span class="ds-dot" aria-hidden="true"></span>
                  <div class="ds-card-title"><span x-text="title(w)"></span>
                    <small x-show="results[w.ref]?.period && (w.type_key === 'custom_chart' || (w.date_range && w.date_range !== 'default' && w.date_range !== filters.date_range))" x-text="w.type_key === 'custom_chart' ? chartSubtitle(w) : results[w.ref]?.period"></small>
                  </div>
                  <div class="ds-card-tools" x-show="!boot.preview">
                    <template x-if="ui.edit && !locked"><button type="button" class="ds-handle" title="Drag to move" aria-hidden="true" tabindex="-1"><i class="ri-drag-move-2-line"></i></button></template>
                    <button type="button" x-on:click.stop="canEdit ? startModal(w) : readOnly()" x-bind:title="'Settings for ' + title(w)"><i class="ri-settings-3-line"></i><span class="visually-hidden">Widget settings</span></button>
                  </div>
                </div>

                {{-- Value area by display type --}}
                <template x-if="!results[w.ref] && loading"><div class="ds-skeleton"></div></template>
                <template x-if="results[w.ref]?.unavailable"><div class="ds-unavailable"><i class="ri-plug-line"></i><span x-text="results[w.ref].unavailable"></span></div></template>
                <template x-if="results[w.ref] && !results[w.ref].unavailable">
                  <div>
                    <template x-if="w.type_key !== 'custom_chart' && (['number_card','percentage_card','progress_bar'].includes(w.display) || (!['list','table','bar_chart','donut_chart','pie_chart','chart','collection_bar'].includes(w.display)))">
                      <div>
                        <div class="ds-value-row">
                          <span class="ds-value" x-bind:class="{ 'ds-masked': mainValue(w) === '••••' }" x-text="mainValue(w)"></span>
                          <template x-if="delta(w)"><span class="ds-delta" x-bind:class="delta(w).cls" x-bind:title="delta(w).label + ': ' + delta(w).prev"><i x-bind:class="delta(w).icon" aria-hidden="true"></i><span x-text="delta(w).text"></span></span></template>
                        </div>
                        <template x-if="w.display === 'progress_bar' || w.display === 'percentage_card'"><div class="ds-progress" role="progressbar" x-bind:aria-valuenow="Math.round(progress(w))" aria-valuemin="0" aria-valuemax="100"><span x-bind:style="'width:' + progress(w) + '%'"></span></div></template>
                        <div class="ds-note">
                          <template x-if="w.show_customer_count && results[w.ref].customers != null"><span x-text="results[w.ref].customers + ' customers · '"></span></template>
                          <span x-text="noteText(w)"></span>
                          <template x-if="delta(w)"><span x-text="(noteText(w) || (w.show_customer_count && results[w.ref].customers != null) ? ' · ' : '') + delta(w).label + ' (' + delta(w).prev + ')'"></span></template>
                        </div>
                      </div>
                    </template>
                    <template x-if="w.display === 'line_chart'"><div x-html="chartHtml(w)"></div></template>
                    <template x-if="w.type_key === 'custom_chart' && w.display !== 'table'"><div x-html="chartHtml(w)"></div></template>
                    <template x-if="w.type_key === 'custom_chart' && w.display === 'table'"><div x-html="chartTableHtml(w)"></div></template>
                    <template x-if="w.type_key === 'custom_chart' && noteText(w)"><div class="ds-note" x-text="noteText(w)"></div></template>
                    <template x-if="w.display === 'collection_bar'"><div x-html="collectionHtml(w)"></div></template>
                    <template x-if="w.display === 'list'"><div x-html="listHtml(w)"></div></template>
                    <template x-if="w.display === 'table'"><div x-html="tableHtml(w)"></div></template>
                    <template x-if="w.display === 'calendar'"><div x-html="calShiftBy && calendarHtml(w)"></div></template>
                    <template x-if="w.display === 'bar_chart'"><div x-html="barsHtml(w)"></div></template>
                    <template x-if="w.display === 'donut_chart' || w.display === 'pie_chart'"><div x-html="donutHtml(w, w.display === 'pie_chart')"></div></template>
                    <template x-if="['list','table','bar_chart','donut_chart','pie_chart'].includes(w.display) && noteText(w)"><div class="ds-note" x-text="noteText(w)"></div></template>
                  </div>
                </template>

                <template x-if="ui.edit && locked">
                  <div class="ds-edit-bar ds-edit-locked"><i class="ri-lock-line" aria-hidden="true"></i> Layout locked</div>
                </template>
                <template x-if="ui.edit && !locked">
                  <div class="ds-edit-bar">
                    <button type="button" x-on:click.stop="move(w, -1)" title="Move earlier" aria-label="Move earlier"><i class="ri-arrow-left-line"></i></button>
                    <button type="button" x-on:click.stop="move(w, 1)" title="Move later" aria-label="Move later"><i class="ri-arrow-right-line"></i></button>
                    <button type="button" x-on:click.stop="resize(w, -1)" title="Narrower" aria-label="Narrower"><i class="ri-subtract-line"></i></button>
                    <button type="button" x-on:click.stop="resize(w, 1)" title="Wider" aria-label="Wider"><i class="ri-add-line"></i></button>
                    <select x-on:click.stop x-on:change="moveToSection(w, $event.target.value)" aria-label="Move to section">
                      <template x-for="sec in dash.sections" :key="sec.id"><option x-bind:value="sec.id" x-text="sec.title" x-bind:selected="String(sec.id) === String(w.section_id)"></option></template>
                    </select>
                    <button type="button" x-on:click.stop="blockedByLock() || (w.enabled = !w.enabled)" x-bind:title="w.enabled ? 'Disable' : 'Enable'"><i x-bind:class="w.enabled ? 'ri-eye-line' : 'ri-eye-off-line'"></i></button>
                    <button type="button" x-on:click.stop="duplicate(w)" title="Duplicate" aria-label="Duplicate"><i class="ri-file-copy-line"></i></button>
                    <button type="button" x-on:click.stop="remove(w)" title="Remove from layout" aria-label="Remove from layout"><i class="ri-delete-bin-line"></i></button>
                  </div>
                </template>
              </article>
            </template>
            <template x-if="visibleWidgets(section).length === 0">
              <div class="ds-empty-section" x-bind:class="{ 'is-over': dropSection === section.id }" x-on:dragover.prevent="dropSection = section.id" x-on:dragleave="dropSection = null" x-on:drop="dropOnSection(section, $event)">
                <span x-text="ui.edit ? 'Drop a widget here, or add one from Customize dashboard → Widgets.' : 'No widgets to show here for this period.'"></span>
              </div>
            </template>
          </div>
        </section>
      </template>
      <template x-if="!dash.sections.length || !dash.widgets.length">
        <div class="ds-box" style="text-align:center;padding:36px">
          <h2 style="font-size:1.1rem;font-weight:700">This dashboard is empty</h2>
          <p class="ds-sub" style="margin-bottom:14px">Add widgets from the catalog: sales, money, trips, marketing and website figures.</p>
          <button type="button" class="ds-btn ds-btn-primary" x-on:click="ui.panel = true; ui.tab = 'widgets'"><i class="ri-add-line"></i> Add widgets</button>
        </div>
      </template>
    </div>
  </main>

  {{-- ── Settings Studio (beside the live dashboard) ─────────────────────────────────── --}}
  <template x-if="ui.panel"><div class="ds-backdrop" x-on:click="done()"></div></template>
  <aside class="ds-panel" x-show="ui.panel" x-cloak x-bind:class="{ 'is-wide': ui.wide }" aria-label="Dashboard Settings Studio">
    <div class="ds-panel-head">
      <div class="ds-panel-top">
        <div>
          <span class="ds-live"><span class="ds-live-dot"></span> Live preview</span>
          <h2 class="ds-panel-title">Dashboard Settings Studio</h2>
          <p class="ds-panel-sub" x-text="canEdit ? 'Changes show on the dashboard at once. Save to keep them.' : 'View only — clone this dashboard (Saved tab) to customise your own copy.'"></p>
        </div>
        <div style="display:flex;gap:6px">
          <button type="button" class="ds-mini-btn d-none d-lg-inline-flex" x-on:click="ui.wide = !ui.wide" x-text="ui.wide ? 'Compact' : 'Wide'"></button>
          <button type="button" class="ds-icon-btn" style="width:30px;height:30px" x-on:click="done()" aria-label="Close settings"><i class="ri-close-line"></i></button>
        </div>
      </div>
      <nav class="ds-tabs" role="tablist">
        <button type="button" role="tab" class="ds-tab" x-bind:class="{ 'is-active': ui.tab === 'general' }" x-on:click="ui.tab = 'general'"><i class="ri-equalizer-line"></i> General</button>
        <button type="button" role="tab" class="ds-tab" x-bind:class="{ 'is-active': ui.tab === 'widgets' }" x-on:click="ui.tab = 'widgets'"><i class="ri-apps-2-line"></i> Widgets <span class="ds-chip" x-text="boot.catalog.length"></span></button>
        <button type="button" role="tab" class="ds-tab" x-bind:class="{ 'is-active': ui.tab === 'charts' }" x-on:click="ui.tab = 'charts'"><i class="ri-bar-chart-2-line"></i> Charts</button>
        <button type="button" role="tab" class="ds-tab" x-bind:class="{ 'is-active': ui.tab === 'layout' }" x-on:click="ui.tab = 'layout'"><i class="ri-layout-grid-line"></i> Layout</button>
        <button type="button" role="tab" class="ds-tab" x-bind:class="{ 'is-active': ui.tab === 'alerts' }" x-on:click="ui.tab = 'alerts'"><i class="ri-alarm-warning-line"></i> Alerts <span class="ds-chip" x-show="alertTotal" x-text="alertTotal"></span></button>
        <button type="button" role="tab" class="ds-tab" x-bind:class="{ 'is-active': ui.tab === 'actions' }" x-on:click="ui.tab = 'actions'"><i class="ri-flashlight-line"></i> Actions</button>
        <button type="button" role="tab" class="ds-tab" x-show="boot.access" x-bind:class="{ 'is-active': ui.tab === 'roles' }" x-on:click="ui.tab = 'roles'"><i class="ri-shield-user-line"></i> Roles <span class="ds-chip" x-show="accessChanges().length" x-text="accessChanges().length"></span></button>
        <button type="button" role="tab" class="ds-tab" x-bind:class="{ 'is-active': ui.tab === 'saved' }" x-on:click="ui.tab = 'saved'"><i class="ri-bookmark-line"></i> Saved</button>
      </nav>
    </div>

    <div class="ds-panel-body">
      {{-- General --}}
      <div x-show="ui.tab === 'general'">
        <div class="ds-box">
          <h3 class="ds-box-title"><i class="ri-dashboard-line"></i> Dashboard</h3>
          <div class="ds-fields">
            <div class="ds-field full"><label for="ds-name">Dashboard name</label><input id="ds-name" class="ds-input" maxlength="120" x-model="dash.name" x-bind:disabled="!canEdit"></div>
            <div class="ds-field full"><label for="ds-purpose">Purpose</label><input id="ds-purpose" class="ds-input" maxlength="255" x-model="dash.purpose" x-bind:disabled="!canEdit" placeholder="What this dashboard is for"></div>
          </div>
        </div>
        <div class="ds-box">
          <h3 class="ds-box-title"><i class="ri-filter-3-line"></i> Default filters</h3>
          <div class="ds-fields">
            <div class="ds-field"><label>Default date range</label>
              <select class="ds-select" x-model="s.date_range" x-on:change="filters.date_range = s.date_range; filtersChanged()">
                <template x-for="(label, key) in boot.ranges" :key="key"><option x-show="key !== 'custom'" x-bind:value="key" x-text="label" x-bind:selected="key === s.date_range"></option></template>
              </select></div>
            <div class="ds-field" x-show="boot.can.money"><label>Default currency</label>
              <select class="ds-select" x-model="s.currency" x-on:change="filters.currency = s.currency; filtersChanged()">
                <template x-for="c in boot.currencies" :key="c.code"><option x-bind:value="c.code" x-text="c.label + (c.rate ? '' : ' — no rate')" x-bind:disabled="!c.rate" x-bind:selected="c.code === s.currency"></option></template>
              </select></div>
            <div class="ds-field"><label>Default trip category</label>
              <select class="ds-select" x-model="s.category" x-on:change="filters.category = s.category; filtersChanged()">
                <option value="">All categories</option>
                <template x-for="c in boot.categories" :key="c.id"><option x-bind:value="c.id" x-text="c.name" x-bind:selected="String(c.id) === String(s.category)"></option></template>
              </select></div>
            <div class="ds-field"><label>Default departure location</label>
              <select class="ds-select" x-model="s.location" x-on:change="filters.location = s.location; filtersChanged()">
                <option value="">All</option>
                <template x-for="l in boot.locations" :key="l.id"><option x-bind:value="l.id" x-text="l.name" x-bind:selected="String(l.id) === String(s.location)"></option></template>
              </select></div>
            <div class="ds-field"><label>Compare statistics</label>
              <select class="ds-select" x-model="s.compare" x-on:change="query()">
                <template x-for="(label, key) in boot.compare" :key="key"><option x-bind:value="key" x-text="label" x-bind:selected="key === s.compare"></option></template>
              </select></div>
            <div class="ds-field"><label>Automatic refresh</label>
              <select class="ds-select" x-on:change="$event.target.value === 'custom' ? (s.refresh_minutes = (refreshCustom() ? s.refresh_minutes : 15)) : (s.refresh_minutes = $event.target.value ? parseInt($event.target.value, 10) : null)">
                <template x-for="o in boot.refresh" :key="String(o.value)"><option x-bind:value="o.value ?? ''" x-text="o.label" x-bind:selected="!refreshCustom() && (o.value ?? null) === (s.refresh_minutes ?? null)"></option></template>
                <option value="custom" x-bind:selected="refreshCustom()">Custom…</option>
              </select>
              <template x-if="refreshCustom()">
                <div class="d-flex align-items-center gap-2 mt-2"><span class="ds-help m-0">Every</span><input type="number" class="ds-input" style="width:90px" min="1" max="240" step="1" x-bind:value="s.refresh_minutes" x-on:change="s.refresh_minutes = Math.max(1, Math.min(240, parseInt($event.target.value, 10) || 15)); $event.target.value = s.refresh_minutes" aria-label="Refresh every N minutes"><span class="ds-help m-0">minutes (1–240)</span></div>
              </template>
              <div class="ds-help">Pauses while the browser tab is hidden.</div></div>
          </div>
        </div>
        <template x-if="boot.can.manage">
          <div class="ds-box">
            <h3 class="ds-box-title"><i class="ri-exchange-dollar-line"></i> Exchange rates</h3>
            <p class="ds-help" style="margin:-4px 0 10px">Amounts are stored in CAD. Rates come every day from the Central Bank of Azerbaijan (CBAR official rates, worked out through AZN). You can type a different rate: it is used for today, then the next CBAR rate takes over.</p>
            <div class="ds-fields">
              <template x-for="c in boot.currencies.filter(c => c.code !== 'CAD')" :key="c.code">
                <div class="ds-field"><label x-text="'1 CAD = ? ' + c.code"></label><input type="number" min="0" step="0.0001" class="ds-input" x-model.number="c.rate" placeholder="Not set"><div class="ds-help" x-bind:style="c.stale ? 'color:var(--ds-bad);font-weight:600' : ''" x-text="rateAge(c)"></div></div>
              </template>
            </div>
            <button type="button" class="ds-mini-btn" style="margin-top:10px" x-on:click="saveRates()"><i class="ri-save-line"></i> Save typed rates</button>
          </div>
        </template>
        <div class="ds-box">
          <h3 class="ds-box-title"><i class="ri-palette-line"></i> Appearance &amp; display</h3>
          <label class="ds-label">Appearance <span style="font-weight:500;color:var(--ds-muted)">· yours, on every admin page</span></label>
          <div class="ds-seg" style="margin-bottom:12px">
            <button type="button" x-bind:class="{ 'is-on': adminTheme === 'light' }" x-on:click="setTheme('light')">Light</button>
            <button type="button" x-bind:class="{ 'is-on': adminTheme === 'dark' }" x-on:click="setTheme('dark')">Dark</button>
            <button type="button" x-bind:class="{ 'is-on': adminTheme === 'system' }" x-on:click="setTheme('system')">Same as device</button>
          </div>
          <label class="ds-switch-row"><span class="txt"><strong>Compact mode</strong><span>Tighter cards, more on screen</span></span><span class="ds-switch"><input type="checkbox" x-model="s.compact"><span></span></span></label>
          <label class="ds-switch-row" x-show="boot.can.money"><span class="txt"><strong>Hide financial amounts</strong><span>Shows •••• instead of money (for screen sharing)</span></span><span class="ds-switch"><input type="checkbox" x-model="s.hide_money"><span></span></span></label>
          <label class="ds-switch-row"><span class="txt"><strong>Show zero values</strong><span>Off: cards with 0 are hidden</span></span><span class="ds-switch"><input type="checkbox" x-model="s.show_zero"><span></span></span></label>
          <label class="ds-switch-row"><span class="txt"><strong>Hide empty sections</strong><span>Sections with nothing to show collapse away</span></span><span class="ds-switch"><input type="checkbox" x-model="s.hide_empty_sections"><span></span></span></label>
          <label class="ds-switch-row"><span class="txt"><strong>Show quick actions</strong><span>Shortcut buttons under the filters</span></span><span class="ds-switch"><input type="checkbox" x-model="s.show_quick_actions"><span></span></span></label>
          <label class="ds-switch-row"><span class="txt"><strong>Show "Needs attention"</strong><span>Open alerts at the top of this dashboard</span></span><span class="ds-switch"><input type="checkbox" x-model="s.show_alerts"><span></span></span></label>
          <label class="ds-switch-row"><span class="txt"><strong>Remember last filters</strong><span>Keep my date range and filters next time</span></span><span class="ds-switch"><input type="checkbox" x-model="s.remember_filters"><span></span></span></label>
        </div>
        <template x-if="boot.can.manage && !dash.personal">
          <div class="ds-box">
            <h3 class="ds-box-title"><i class="ri-share-line"></i> Who sees this company dashboard</h3>
            <p class="ds-help" style="margin:-4px 0 10px">No role ticked = everyone with the dashboard. Each person still sees only the figures their role allows.</p>
            <div class="ds-roles">
              <template x-for="r in boot.roles" :key="r"><label><input type="checkbox" x-bind:checked="dash.shared_roles.includes(r)" x-on:change="toggleRole(dash.shared_roles, r)"> <span x-text="r"></span></label></template>
            </div>
            <div class="ds-field" style="margin-top:12px"><label for="ds-staff">And these people</label>
              <div class="ds-chips-picked" x-show="dash.shared_users.length">
                <template x-for="id in dash.shared_users" :key="id"><button type="button" class="ds-chip" x-on:click="toggleUser(id)" x-bind:aria-label="'Remove ' + staffName(id)"><span x-text="staffName(id)"></span> <i class="ri-close-line"></i></button></template>
              </div>
              <input id="ds-staff" type="search" class="ds-input" x-model="ui.staffSearch" placeholder="Search staff by name, email or role">
              <ul class="ds-staff-list" x-show="ui.staffSearch">
                <template x-for="u in staffList()" :key="u.id">
                  <li><label><input type="checkbox" x-bind:checked="dash.shared_users.includes(u.id)" x-on:change="toggleUser(u.id)"> <span><strong x-text="u.name"></strong><small x-text="u.roles"></small></span></label></li>
                </template>
                <template x-if="!staffList().length"><li class="ds-help">No staff match.</li></template>
              </ul>
            </div>
            <div style="margin-top:12px;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
              <template x-if="dash.is_default"><span class="ds-chip">★ Company default</span></template>
              <template x-if="!dash.is_default"><button type="button" class="ds-mini-btn" x-on:click="makeDefault()"><i class="ri-star-line"></i> Make company default</button></template>
            </div>
          </div>
        </template>
      </div>

      {{-- Widgets --}}
      <div x-show="ui.tab === 'widgets'">
        <div class="ds-field" style="margin-bottom:8px"><label for="ds-search">Search the catalog</label><input id="ds-search" type="search" class="ds-input" x-model="ui.search" placeholder="e.g. overdue, occupancy, leads"></div>
        <div class="ds-filter-chips">
          <button type="button" x-bind:class="{ 'is-on': !ui.module }" x-on:click="ui.module = ''">All</button>
          <template x-for="(label, key) in boot.modules" :key="key"><button type="button" x-bind:class="{ 'is-on': ui.module === key }" x-on:click="ui.module = key" x-text="label"></button></template>
        </div>
        <div class="ds-field" style="margin-bottom:10px"><label>Add to section</label>
          <select class="ds-select" x-model="ui.addTo"><template x-for="sec in dash.sections" :key="sec.id"><option x-bind:value="sec.id" x-text="sec.title"></option></template></select>
        </div>
        <p class="ds-help" x-text="catalogList().length + ' of ' + boot.catalog.length + ' widgets you can use. The same widget can be added several times with different filters.'"></p>
        <ul class="ds-catalog">
          <template x-for="c in catalogList()" :key="c.key">
            <li>
              <div class="txt"><strong x-text="c.label"></strong><span x-text="c.about"></span>
                <div class="meta"><span class="ds-chip muted" x-text="c.moduleLabel"></span><template x-if="instances(c.key)"><span class="ds-chip" x-text="instances(c.key) + ' on dashboard'"></span></template></div>
              </div>
              <button type="button" class="ds-mini-btn primary" x-on:click="addWidget(c.key)" x-bind:aria-label="'Add ' + c.label"><i class="ri-add-line"></i> Add</button>
            </li>
          </template>
        </ul>
      </div>

      {{-- Statistics & Charts --}}
      <div x-show="ui.tab === 'charts'">
        <div class="ds-box">
          <h3 class="ds-box-title"><i class="ri-bar-chart-2-line"></i> Statistics &amp; charts</h3>
          <p class="ds-help" style="margin:-4px 0 10px">Charts sit on the dashboard like widgets: drag them, resize them, give each its own date range and categories. Click a chart's gear to change what it shows.</p>
          <div class="ds-field" style="margin-bottom:10px"><label>Add to section</label>
            <select class="ds-select" x-model="ui.addTo"><template x-for="sec in dash.sections" :key="sec.id"><option x-bind:value="sec.id" x-text="sec.title"></option></template></select>
          </div>
          <button type="button" class="ds-mini-btn primary" x-on:click="addChart(null)"><i class="ri-add-line"></i> Build a chart</button>
          <span class="ds-help" style="margin-left:8px" x-text="chartCount() + ' on this dashboard'"></span>
        </div>
        <h3 class="ds-box-title" style="margin:6px 0 4px">Recommended charts</h3>
        <ul class="ds-catalog">
          <template x-for="t in boot.chartMeta.templates.filter(t => t.allowed)" :key="t.key">
            <li>
              <div class="txt"><strong x-text="t.name"></strong>
                <span x-text="chartSource(t.chart.source).label + ' · ' + t.chart.metrics.map(m => chartSource(t.chart.source).metrics.find(x => x.key === m)?.label).join(' & ') + ' by ' + (boot.chartMeta.groups[t.chart.group] || '').toLowerCase()"></span>
                <div class="meta"><span class="ds-chip muted" x-text="t.type"></span><template x-if="dash.widgets.some(w => w.type_key === 'custom_chart' && w.title === t.name)"><span class="ds-chip">On dashboard</span></template></div>
              </div>
              <button type="button" class="ds-mini-btn primary" x-on:click="addChart(t)" x-bind:aria-label="'Add ' + t.name"><i class="ri-add-line"></i> Add</button>
            </li>
          </template>
        </ul>
      </div>

      {{-- Quick actions --}}
      <div x-show="ui.tab === 'actions'">
        <div class="ds-box">
          <h3 class="ds-box-title"><i class="ri-flashlight-line"></i> Quick actions</h3>
          <p class="ds-help" style="margin:-4px 0 10px">Shortcut buttons under the filters. Pick which show, their order, names and colours. Each person only sees the actions they are allowed to do.</p>
          <label class="ds-switch-row"><span class="txt"><strong>Show quick actions</strong></span><span class="ds-switch"><input type="checkbox" x-model="s.show_quick_actions"><span></span></span></label>
        </div>
        <ul class="ds-order-list">
          <template x-for="a in dash.quick_actions" :key="a.key">
            <li x-bind:style="a.allowed ? '' : 'opacity:.55'">
              <label class="ds-switch" x-bind:title="a.allowed ? '' : 'Your role cannot do this action'"><input type="checkbox" x-model="a.enabled" x-bind:aria-label="'Show ' + a.default_label"><span></span></label>
              <i x-bind:class="a.icon" style="font-size:1.05rem;color:var(--ds-muted)" aria-hidden="true"></i>
              <input class="ds-input" style="flex:1;min-height:30px;padding:3px 8px" maxlength="60" x-model="a.label" x-bind:placeholder="a.default_label" x-bind:aria-label="'Label for ' + a.default_label">
              <input type="color" x-bind:value="a.colour || '#F1267B'" x-on:input="a.colour = $event.target.value" style="width:30px;height:30px;border:1px solid var(--ds-border);border-radius:6px;padding:1px;background:var(--ds-card)" aria-label="Colour">
              <button type="button" class="ds-mini-btn" x-on:click="moveAction(a, -1)" aria-label="Move up"><i class="ri-arrow-up-line"></i></button>
              <button type="button" class="ds-mini-btn" x-on:click="moveAction(a, 1)" aria-label="Move down"><i class="ri-arrow-down-line"></i></button>
            </li>
          </template>
        </ul>
      </div>

      {{-- Layout --}}
      <div x-show="ui.tab === 'layout'">
        <div class="ds-box">
          <h3 class="ds-box-title"><i class="ri-layout-row-line"></i> Sections and order</h3>
          <div class="ds-seg" style="margin-bottom:12px">
            <button type="button" x-bind:class="{ 'is-on': !ui.mobileOrder }" x-on:click="ui.mobileOrder = false"><i class="ri-computer-line"></i> Desktop</button>
            <button type="button" x-bind:class="{ 'is-on': ui.mobileOrder }" x-on:click="ui.mobileOrder = true"><i class="ri-smartphone-line"></i> Mobile</button>
          </div>
          <template x-if="!ui.mobileOrder">
            <ul class="ds-order-list">
              <template x-for="sec in dash.sections" :key="sec.id">
                <li style="display:block;border:0;padding:0">
                  <div class="ds-order-list" style="display:flex;gap:6px;align-items:center" >
                    <input class="ds-input" style="flex:1" x-model="sec.title" aria-label="Section title">
                    <button type="button" class="ds-mini-btn" x-on:click="moveSection(sec, -1)" aria-label="Move section up"><i class="ri-arrow-up-line"></i></button>
                    <button type="button" class="ds-mini-btn" x-on:click="moveSection(sec, 1)" aria-label="Move section down"><i class="ri-arrow-down-line"></i></button>
                    <button type="button" class="ds-mini-btn" x-on:click="sec.visible = !sec.visible" x-bind:title="sec.visible ? 'Hide section' : 'Show section'"><i x-bind:class="sec.visible ? 'ri-eye-line' : 'ri-eye-off-line'"></i></button>
                    <button type="button" class="ds-mini-btn danger" x-on:click="removeSection(sec)" aria-label="Remove section"><i class="ri-delete-bin-line"></i></button>
                  </div>
                  <ul class="ds-order-list" style="margin:4px 0 12px 10px">
                    <template x-for="w in dash.widgets.filter(x => String(x.section_id) === String(sec.id))" :key="w.ref">
                      <li>
                        <span class="lbl" x-text="title(w)" x-bind:style="w.enabled ? '' : 'opacity:.5;text-decoration:line-through'"></span>
                        <select class="ds-select" style="min-height:28px;padding:2px 26px 2px 8px;font-size:.78rem" x-model="w.width" aria-label="Width">
                          <template x-for="o in boot.widths" :key="o.key"><option x-bind:value="o.key" x-text="o.label" x-bind:selected="o.key === w.width"></option></template>
                        </select>
                        <button type="button" class="ds-mini-btn" x-on:click="move(w, -1)" aria-label="Move up"><i class="ri-arrow-up-line"></i></button>
                        <button type="button" class="ds-mini-btn" x-on:click="move(w, 1)" aria-label="Move down"><i class="ri-arrow-down-line"></i></button>
                        <button type="button" class="ds-mini-btn" x-on:click="startModal(w)" aria-label="Widget settings"><i class="ri-settings-3-line"></i></button>
                      </li>
                    </template>
                  </ul>
                </li>
              </template>
            </ul>
          </template>
          <template x-if="ui.mobileOrder">
            <div>
              <p class="ds-help" style="margin:-4px 0 8px">On phones the dashboard is one column in this order. Hidden widgets still show on larger screens.</p>
              <ul class="ds-order-list">
                <template x-for="w in mobileList()" :key="w.ref">
                  <li>
                    <span class="lbl"><span x-text="title(w)"></span> <small style="color:var(--ds-muted)" x-text="'· ' + sectionTitle(w.section_id)"></small></span>
                    <button type="button" class="ds-mini-btn" x-on:click="moveMobile(w, -1)" aria-label="Earlier on mobile"><i class="ri-arrow-up-line"></i></button>
                    <button type="button" class="ds-mini-btn" x-on:click="moveMobile(w, 1)" aria-label="Later on mobile"><i class="ri-arrow-down-line"></i></button>
                    <button type="button" class="ds-mini-btn" x-on:click="w.mobile_hidden = !w.mobile_hidden" x-bind:title="w.mobile_hidden ? 'Show on mobile' : 'Hide on mobile'"><i x-bind:class="w.mobile_hidden ? 'ri-eye-off-line' : 'ri-smartphone-line'"></i></button>
                  </li>
                </template>
              </ul>
            </div>
          </template>
          <button type="button" class="ds-mini-btn" style="margin-top:6px" x-on:click="addSection()"><i class="ri-add-line"></i> Add section</button>
        </div>
        <div class="ds-box">
          <label class="ds-switch-row"><span class="txt"><strong>Lock layout</strong><span>Nothing can be moved, resized, added or removed until you unlock it</span></span><span class="ds-switch"><input type="checkbox" x-model="s.layout_locked"><span></span></span></label>
          <label class="ds-switch-row"><span class="txt"><strong>Edit layout on the dashboard</strong><span>Drag cards, change widths, move between sections</span></span><span class="ds-switch"><input type="checkbox" x-model="ui.edit"><span></span></span></label>
        </div>
      </div>

      {{-- Alerts & Reminders --}}
      <div x-show="ui.tab === 'alerts'">
        <div class="ds-box">
          <h3 class="ds-box-title"><i class="ri-alarm-warning-line"></i> Alerts &amp; reminders</h3>
          <p class="ds-help" style="margin:-4px 0 10px">Rules watch bookings, payments, trips, leads, seat holds and emails. When a rule matches, the item shows under "Needs attention" and on the Dashboard menu badge; it disappears by itself once it is fixed in the CRM. Rules are company-wide<span x-show="!boot.can.manage"> and changed by managers</span>.</p>
          <p class="ds-help" style="margin:0 0 10px"><i class="ri-time-line"></i> <span x-text="'Checked every ' + boot.alertMeta.checkMinutes + ' minutes while the dashboard is open. Email notifications need the server scheduler (cron), which is not switched on yet.'"></span></p>
          <div style="display:flex;gap:8px;flex-wrap:wrap" x-show="boot.can.manage">
            <button type="button" class="ds-mini-btn primary" x-on:click="newRule()"><i class="ri-add-line"></i> New rule</button>
            <button type="button" class="ds-mini-btn" x-on:click="checkNow()" x-bind:disabled="checking"><i class="ri-refresh-line" x-bind:class="{ 'ri-spin': checking }"></i> Check now</button>
          </div>
        </div>
        <ul class="ds-rule-list">
          <template x-for="rule in alertRules" :key="rule.id">
            <li x-bind:class="{ 'is-off': !rule.enabled }">
              <label class="ds-switch" style="margin-top:2px" x-bind:title="rule.unavailable ? 'Not available yet' : (rule.enabled ? 'Switch off' : 'Switch on')">
                <input type="checkbox" x-bind:checked="rule.enabled" x-bind:disabled="!boot.can.manage || !!rule.unavailable" x-on:change="quickToggle(rule)" x-bind:aria-label="'Rule ' + rule.name"><span></span>
              </label>
              <div class="txt">
                <strong><span x-text="rule.name"></span>
                  <span class="ds-prio" x-bind:data-p="rule.priority"><i x-bind:class="prioIcon(rule.priority)" aria-hidden="true"></i><span x-text="boot.alertMeta.priorities[rule.priority]"></span></span>
                  <template x-if="rule.active && rule.enabled"><span class="ds-chip" x-text="rule.active + ' open'"></span></template>
                  <template x-if="rule.email_notification"><i class="ri-mail-line" title="Email notification on" style="color:var(--ds-muted)"></i></template>
                  <template x-if="rule.unavailable"><span class="ds-chip muted">Not available yet</span></template>
                  <template x-if="!rule.key"><span class="ds-chip muted">Custom</span></template>
                </strong>
                <span class="sum" x-text="ruleSummary(rule)"></span>
                <template x-if="rule.hint && !rule.enabled"><span class="sum" style="color:var(--ds-warn)" x-text="rule.hint"></span></template>
              </div>
              <button type="button" class="ds-mini-btn" x-show="boot.can.manage && !rule.unavailable" x-on:click="editRule(rule)" x-bind:aria-label="'Edit ' + rule.name"><i class="ri-pencil-line"></i></button>
            </li>
          </template>
        </ul>
      </div>

      {{-- Roles & Visibility (owner only) --}}
      <template x-if="boot.access">
      <div x-show="ui.tab === 'roles'">
        <div class="ds-box">
          <h3 class="ds-box-title"><i class="ri-shield-user-line"></i> Roles &amp; visibility</h3>
          <p class="ds-help" style="margin:-4px 0 8px">Which kinds of figures each role sees on dashboards, in alerts and in charts. Checked on the server: hidden figures never leave it.</p>
          <p class="ds-help" style="margin:0">Two locks must both be open: the role's permission in <a href="{{ url('admin/roles') }}" target="_blank" rel="noopener">Roles &amp; Permissions</a>, and this table. This table can only narrow what a permission allows, never widen it.</p>
        </div>
        <div class="ds-filter-chips" role="tablist" aria-label="Role">
          <template x-for="r in boot.access.roles" :key="r.name">
            <button type="button" x-bind:class="{ 'is-on': accessRole().name === r.name }" x-on:click="ui.accessRole = r.name">
              <span x-text="r.name"></span> <small x-text="r.users"></small>
              <template x-if="boot.access.domains.some(d => accessChanged(r.name, d.key))"><span class="ds-unsaved-dot" title="Unsaved changes"></span></template>
            </button>
          </template>
        </div>
        <template x-if="accessRole()">
          <div>
            <div class="ds-role-head">
              <div><strong x-text="accessRole().name"></strong>
                <span x-text="(accessRole().users === 1 ? '1 person' : accessRole().users + ' people') + ' · ' + (accessRole().guide ? 'recommended settings for ' + accessRole().guide + ' roles' : 'not in the guide: follows its permissions')"></span></div>
              <a class="ds-mini-btn" x-bind:href="previewUrl(accessRole().name)"><i class="ri-eye-line"></i> Preview as this role</a>
            </div>
            <ul class="ds-access-list">
              <template x-for="d in boot.access.domains" :key="d.key">
                <li x-bind:class="{ 'is-changed': accessChanged(accessRole().name, d.key) }">
                  <div class="lbl"><strong x-text="d.label"></strong>
                    <template x-if="!accessRole().permitted[d.key]"><span class="ds-lock"><i class="ri-lock-line"></i> No permission in Roles &amp; Permissions, so hidden whatever is chosen here</span></template>
                    <template x-if="accessRole().permitted[d.key] && notDefault(accessRole(), d.key)"><span class="ds-help" x-text="'Recommended: ' + levelLabel(accessRole().defaults[d.key])"></span></template>
                  </div>
                  <div class="ds-seg ds-seg-sm" x-bind:class="{ 'is-locked': !accessRole().permitted[d.key] }" role="radiogroup" x-bind:aria-label="d.label">
                    <template x-for="l in d.levels" :key="l">
                      <button type="button" role="radio" x-bind:aria-checked="accessCell(accessRole().name, d.key) === l" x-bind:class="{ 'is-on': accessCell(accessRole().name, d.key) === l, 'is-off': l === 'none' }" x-bind:title="levelAbout(l)" x-on:click="setAccess(accessRole().name, d.key, l)" x-text="levelLabel(l)"></button>
                    </template>
                  </div>
                </li>
              </template>
            </ul>
            <div class="ds-access-foot">
              <button type="button" class="ds-mini-btn" x-on:click="resetAccess(accessRole().name)"><i class="ri-arrow-go-back-line"></i> Reset this role</button>
              <button type="button" class="ds-mini-btn" x-show="accessChanges().length" x-on:click="accessDraft = JSON.parse(JSON.stringify(boot.access.matrix))">Undo changes</button>
              <button type="button" class="ds-btn ds-btn-primary" x-bind:disabled="!accessChanges().length || accessSaving" x-on:click="saveAccess()"><i class="ri-save-line"></i> <span x-text="accessChanges().length ? 'Save access (' + accessChanges().length + ')' : 'Saved'"></span></button>
            </div>
          </div>
        </template>
        <details class="ds-box ds-levels">
          <summary>What the levels mean</summary>
          <dl><template x-for="l in boot.access.levels" :key="l.key"><div><dt x-text="l.label"></dt><dd x-text="l.about"></dd></div></template></dl>
        </details>
        <details class="ds-box">
          <summary>Compare all roles</summary>
          <div class="ds-table-wrap" style="margin-top:8px">
            <table class="ds-table ds-access-table">
              <thead><tr><th>Domain</th><template x-for="r in boot.access.roles" :key="r.name"><th x-text="r.name"></th></template></tr></thead>
              <tbody>
                <template x-for="d in boot.access.domains" :key="d.key">
                  <tr><td x-text="d.label"></td>
                    <template x-for="r in boot.access.roles" :key="r.name">
                      <td x-bind:class="{ 'is-none': !r.permitted[d.key] || accessCell(r.name, d.key) === 'none', 'is-changed': accessChanged(r.name, d.key) }" x-text="r.permitted[d.key] ? levelLabel(accessCell(r.name, d.key)) : 'No permission'"></td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
          <button type="button" class="ds-mini-btn" style="margin-top:10px" x-on:click="resetAccess(null)"><i class="ri-arrow-go-back-line"></i> Reset every role to the recommended settings</button>
        </details>
      </div>
      </template>

      {{-- Saved dashboards --}}
      <div x-show="ui.tab === 'saved'">
        <ul class="ds-dash-list">
          <template x-for="d in dashboards" :key="d.id">
            <li x-bind:class="{ 'is-active': d.id === dash.id }">
              <div class="txt"><strong x-text="d.name + (d.is_default ? ' ★' : '')"></strong><span x-text="(d.personal ? 'Personal' : 'Company') + (d.purpose ? ' · ' + d.purpose : '')"></span></div>
              <div class="acts">
                <template x-if="d.id !== dash.id"><button type="button" class="ds-mini-btn" x-on:click="switchTo(d.id)">Open</button></template>
                <button type="button" class="ds-mini-btn" x-on:click="createDashboard(d.id)" title="Make a copy you can change"><i class="ri-file-copy-line"></i> Clone</button>
                <template x-if="d.editable && !d.is_default"><button type="button" class="ds-mini-btn danger" x-on:click="deleteDashboard(d)" aria-label="Delete dashboard"><i class="ri-delete-bin-line"></i></button></template>
              </div>
            </li>
          </template>
        </ul>
        <div class="ds-box" x-show="canEdit">
          <h3 class="ds-box-title"><i class="ri-history-line"></i> Version history</h3>
          <p class="ds-help" style="margin:0 0 10px">The layout of "<span x-text="dash.name"></span>" is kept before every save, reset and restore (last 30). Restore puts an earlier one back.</p>
          <template x-if="versions === null"><button type="button" class="ds-mini-btn" x-on:click="loadVersions()" x-bind:disabled="versionsLoading"><i class="ri-time-line"></i> <span x-text="versionsLoading ? 'Loading…' : 'Show earlier versions'"></span></button></template>
          <template x-if="versions !== null && !versions.length"><p class="ds-help" style="margin:0">No earlier versions yet. One is kept the next time you save.</p></template>
          <template x-if="versions && versions.length">
            <ul class="ds-version-list">
              <template x-for="v in versions" :key="v.id">
                <li>
                  <div class="txt"><strong x-text="v.atText"></strong><span x-text="(v.by ? v.by + ' · ' : '') + v.sections + ' sections · ' + v.widgets + ' widgets' + (v.summary ? ' · ' + v.summary.toLowerCase() : '')"></span></div>
                  <button type="button" class="ds-mini-btn" x-on:click="restoreVersion(v)"><i class="ri-restart-line"></i> Restore</button>
                </li>
              </template>
            </ul>
          </template>
        </div>
        <div class="ds-box">
          <h3 class="ds-box-title"><i class="ri-add-box-line"></i> New dashboard</h3>
          <div class="ds-fields">
            <div class="ds-field full"><label for="ds-new-name">Name</label><input id="ds-new-name" class="ds-input" maxlength="120" x-model="ui.newName" placeholder="e.g. Monday sales review"></div>
            <div class="ds-field full"><label>Start from</label>
              <select class="ds-select" x-model="ui.newPreset">
                <option value="custom">Blank dashboard</option>
                <option value="owner">Owner dashboard</option><option value="operations">Daily operations</option><option value="sales">Sales dashboard</option>
                <option value="finance">Financial dashboard</option><option value="marketing">Marketing dashboard</option><option value="collection">Payment collection</option>
                <option value="tours">Tour performance</option><option value="partners">Partner dashboard</option>
              </select></div>
            <template x-if="boot.can.manage"><label class="ds-switch-row full"><span class="txt"><strong>Company dashboard</strong><span>Off: personal, only you see it</span></span><span class="ds-switch"><input type="checkbox" x-model="ui.newCompany"><span></span></span></label></template>
          </div>
          <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap">
            <button type="button" class="ds-mini-btn primary" x-on:click="createDashboard(null)"><i class="ri-add-line"></i> Create</button>
            <button type="button" class="ds-mini-btn" x-on:click="createDashboard(dash.id)"><i class="ri-file-copy-line"></i> Clone current dashboard</button>
          </div>
        </div>
      </div>
    </div>

    <div class="ds-panel-foot">
      <button type="button" class="ds-mini-btn" x-on:click="resetDefaults()" x-show="canEdit">Reset defaults</button>
      <span class="ds-spacer"></span>
      <button type="button" class="ds-mini-btn" x-show="canEdit" x-on:click="undo()" x-bind:disabled="!undoStack.length" title="Undo the last change (Ctrl+Z)"><i class="ri-arrow-go-back-line"></i> Undo</button>
      <span class="ds-dirty" x-show="dirty && canEdit">Unsaved changes</span>
      <button type="button" class="ds-btn ds-btn-primary" x-on:click="save()" x-bind:disabled="!canEdit || !dirty || ui.saving"><i class="ri-check-line"></i> <span x-text="ui.saving ? 'Saving…' : 'Save changes'"></span></button>
      <button type="button" class="ds-btn ds-btn-dark" x-on:click="done()">Done</button>
    </div>
  </aside>
</div>

{{-- ── Widget settings (slide-over) ────────────────────────────────────────────────── --}}
<template x-if="ui.modal && modalCopy">
  <div class="ds-modal-back" x-on:click.self="closeModal(false)">
    <div class="ds-modal" role="dialog" aria-modal="true" aria-labelledby="ds-modal-title">
      <div class="ds-modal-head">
        <div style="flex:1"><h2 id="ds-modal-title" x-text="'Widget settings — ' + (modalDef()?.label || '')"></h2><p x-text="modalDef()?.about || ''"></p></div>
        <button type="button" class="ds-icon-btn" style="width:30px;height:30px" x-on:click="closeModal(false)" aria-label="Close"><i class="ri-close-line"></i></button>
      </div>
      <div class="ds-modal-body" x-on:input="liveModal()" x-on:change="liveModal()">
        <label class="ds-switch-row"><span class="txt"><strong>Enabled</strong><span>Disabled widgets stay in the layout but are not shown</span></span><span class="ds-switch"><input type="checkbox" x-model="modalCopy.enabled"><span></span></span></label>
        <div class="ds-fields" style="margin-top:8px">
          <div class="ds-field full"><label for="ds-w-title">Custom title</label><input id="ds-w-title" class="ds-input" maxlength="120" x-model="modalCopy.title" x-bind:placeholder="modalDef()?.label"></div>
          <div class="ds-field"><label>Display type</label>
            <select class="ds-select" x-model="modalCopy.display"><template x-for="d in modalDef()?.displays || []" :key="d"><option x-bind:value="d" x-text="boot.displays[d]" x-bind:selected="d === modalCopy.display"></option></template></select></div>
          <div class="ds-field"><label>Width</label>
            <select class="ds-select" x-model="modalCopy.width"><template x-for="o in boot.widths" :key="o.key"><option x-bind:value="o.key" x-text="o.label + ' (' + Math.round(o.span / 12 * 100) + '%)'" x-bind:selected="o.key === modalCopy.width"></option></template></select></div>
          <template x-if="modalCopy.type_key === 'custom_chart' && modalCopy.filters.chart">
            <div class="ds-field full ds-box" style="margin:4px 0">
              <h3 class="ds-box-title"><i class="ri-bar-chart-2-line"></i> Chart</h3>
              <div class="ds-fields">
                <div class="ds-field"><label>Data source</label>
                  <select class="ds-select" x-model="modalCopy.filters.chart.source" x-on:change="chartSourceChanged(modalCopy.filters.chart)">
                    <template x-for="src in boot.chartMeta.sources.filter(x => x.metrics.some(m => m.allowed))" :key="src.key"><option x-bind:value="src.key" x-text="src.label" x-bind:selected="src.key === modalCopy.filters.chart.source"></option></template>
                  </select><div class="ds-help" x-text="chartSource(modalCopy.filters.chart.source).note"></div></div>
                <div class="ds-field"><label>Chart type</label>
                  <select class="ds-select" x-model="modalCopy.filters.chart.type" x-on:change="chartTypeChanged(modalCopy.filters.chart)"><template x-for="(label, key) in boot.chartMeta.types" :key="key"><option x-bind:value="key" x-text="label" x-bind:selected="key === modalCopy.filters.chart.type"></option></template></select></div>
                <div class="ds-field full"><label x-text="maxMetrics(modalCopy.filters.chart) === 1 ? 'Measure (pie and donut show one)' : 'Measure (up to 3, same unit)'">Measure (up to 3, same unit)</label>
                  <div class="ds-roles">
                    <template x-for="m in chartMetrics(modalCopy.filters.chart)" :key="m.key">
                      <label x-bind:style="m.allowed && m.sameUnit ? '' : 'opacity:.45'"><input type="checkbox" x-bind:checked="modalCopy.filters.chart.metrics.includes(m.key)" x-bind:disabled="!m.allowed || !m.sameUnit" x-on:change="toggleMetric(modalCopy.filters.chart, m.key)"> <span x-text="m.label"></span></label>
                    </template>
                  </div></div>
                <div class="ds-field"><label>Group by</label>
                  <select class="ds-select" x-model="modalCopy.filters.chart.group" x-on:change="chartTypeChanged(modalCopy.filters.chart)"><template x-for="g in chartSource(modalCopy.filters.chart.source).groups" :key="g"><option x-bind:value="g" x-text="boot.chartMeta.groups[g]" x-bind:selected="g === modalCopy.filters.chart.group"></option></template></select></div>
                <div class="ds-field" x-show="['category','destination','tour','staff','partner','status','method','source','departure','expense_category'].includes(modalCopy.filters.chart.group)"><label>Show at most</label>
                  <input type="number" min="3" max="30" class="ds-input" x-model.number="modalCopy.filters.chart.limit" placeholder="15"></div>
                <div class="ds-field" x-show="modalCopy.filters.chart.source === 'forecast'"><label>Days ahead</label>
                  <input type="number" min="1" max="365" class="ds-input" x-model.number="modalCopy.filters.chart.days" placeholder="30"></div>
                <div class="ds-field" x-show="['bar','line','area','stacked_bar'].includes(modalCopy.filters.chart.type)"><label>Target line</label>
                  <input type="number" step="any" class="ds-input" x-model="modalCopy.filters.chart.threshold" placeholder="None"></div>
                <div class="ds-field" x-show="modalCopy.filters.chart.source === 'bookings'"><label>Bookings</label>
                  <select class="ds-select" x-model="modalCopy.filters.chart.status"><option value="all">All</option><option value="active">Not cancelled</option><option value="confirmed">Confirmed</option><option value="cancelled">Cancelled</option></select></div>
                <label class="ds-switch-row full"><span class="txt"><strong>Show values</strong><span>Numbers on bars and points</span></span><span class="ds-switch"><input type="checkbox" x-model="modalCopy.filters.chart.show_values"><span></span></span></label>
                <label class="ds-switch-row full" x-show="modalCopy.filters.chart.metrics.length === 1 && ['day','week','month'].includes(modalCopy.filters.chart.group) && ['line','area','bar'].includes(modalCopy.filters.chart.type)"><span class="txt"><strong>Compare with last year</strong><span>A second line for the same months a year earlier</span></span><span class="ds-switch"><input type="checkbox" x-model="modalCopy.filters.chart.compare_year" x-on:change="liveModal()"><span></span></span></label>
                <label class="ds-switch-row full"><span class="txt"><strong>Show percentage share</strong><span>In tooltips</span></span><span class="ds-switch"><input type="checkbox" x-model="modalCopy.filters.chart.show_percent"><span></span></span></label>
                <label class="ds-switch-row full"><span class="txt"><strong>Show legend</strong><span>For charts with two or three measures</span></span><span class="ds-switch"><input type="checkbox" x-model="modalCopy.filters.chart.show_legend"><span></span></span></label>
              </div>
            </div>
          </template>
          <template x-if="modalDef()?.kind === 'range'">
            <div class="ds-field"><label>Date range</label>
              <select class="ds-select" x-model="modalCopy.date_range">
                <option value="default">Dashboard filter</option>
                <template x-for="(label, key) in boot.ranges" :key="key"><option x-show="key !== 'custom'" x-bind:value="key" x-text="label" x-bind:selected="key === modalCopy.date_range"></option></template>
              </select></div>
          </template>
          <template x-if="modalDef()?.key === 'fin_total_sales_value'">
            <div class="ds-field"><label>Date basis</label>
              <select class="ds-select" x-model="modalCopy.date_basis"><option value="">Booking date</option><option value="departure_date">Departure date</option></select></div>
          </template>
          <template x-if="modalDef()?.kind !== 'range'"><div class="ds-field full"><div class="ds-help"><i class="ri-information-line"></i> <span x-text="modalDef()?.kind === 'upcoming' ? 'Counts trips in the days ahead (set below); the dashboard date range does not apply.' : 'Shows the situation right now; the dashboard date range does not apply.'"></span></div></div></template>
          <div class="ds-field full"><label>Trip categories</label>
            <div class="ds-roles">
              <template x-for="c in boot.categories" :key="c.id"><label><input type="checkbox" x-bind:checked="(modalCopy.filters.categories || []).includes(c.id)" x-on:change="modalCopy.filters.categories = modalCopy.filters.categories || []; toggleRole(modalCopy.filters.categories, c.id); liveModal()"> <span x-text="c.name"></span></label></template>
            </div><div class="ds-help">None ticked = the dashboard's category filter.</div></div>
          {{-- The guide's other widget filters: specific tours, destinations, payment status and a display currency. --}}
          <details class="ds-field full ds-more" x-bind:open="moreFilterCount() > 0">
            <summary>More filters <span class="ds-count" x-show="moreFilterCount()" x-text="moreFilterCount()"></span></summary>
            <label class="mt-2">Tours</label>
            <input type="search" class="ds-input" placeholder="Find a tour" x-model="ui.tourSearch" aria-label="Find a tour">
            <div class="ds-roles ds-pick-list">
              <template x-for="t in boot.tours.filter(t => !ui.tourSearch || t.name.toLowerCase().includes(ui.tourSearch.toLowerCase()))" :key="t.id"><label><input type="checkbox" x-bind:checked="(modalCopy.filters.tours || []).includes(t.id)" x-on:change="modalCopy.filters.tours = modalCopy.filters.tours || []; toggleRole(modalCopy.filters.tours, t.id); liveModal()"> <span x-text="t.name"></span></label></template>
            </div>
            <div class="ds-help">None ticked = every tour.</div>
            <template x-if="boot.destinations.length">
              <div><label class="mt-2">Destinations</label>
                <div class="ds-roles">
                  <template x-for="d in boot.destinations" :key="d.id"><label><input type="checkbox" x-bind:checked="(modalCopy.filters.destinations || []).includes(d.id)" x-on:change="modalCopy.filters.destinations = modalCopy.filters.destinations || []; toggleRole(modalCopy.filters.destinations, d.id); liveModal()"> <span x-text="d.name"></span></label></template>
                </div></div>
            </template>
            <template x-if="['sales', 'finance', 'charts'].includes(modalDef()?.module)">
              <div><label class="mt-2">Payment status</label>
                <div class="ds-roles">
                  <template x-for="p in boot.paymentStatuses" :key="p.key"><label><input type="checkbox" x-bind:checked="(modalCopy.filters.payment_status || []).includes(p.key)" x-on:change="modalCopy.filters.payment_status = modalCopy.filters.payment_status || []; toggleRole(modalCopy.filters.payment_status, p.key); liveModal()"> <span x-text="p.label"></span></label></template>
                </div><div class="ds-help">Counts only bookings in these payment states. None ticked = all.</div></div>
            </template>
            <template x-if="boot.can.money">
              <div><label class="mt-2">Currency</label>
                <select class="ds-select" x-on:change="modalCopy.filters.currency = $event.target.value || undefined; liveModal()">
                  <option value="" x-bind:selected="!modalCopy.filters.currency">Dashboard currency</option>
                  <template x-for="c in boot.currencies" :key="c.code"><option x-bind:value="c.code" x-text="c.label + (c.rate ? '' : ' — no rate')" x-bind:disabled="!c.rate" x-bind:selected="modalCopy.filters.currency === c.code"></option></template>
                </select></div>
            </template>
          </details>
          <template x-for="f in filterKeys(modalDef())" :key="f[0]">
            <div class="ds-field"><label x-text="f[1]"></label><input type="number" min="0" class="ds-input" x-model.number="modalCopy.filters[f[0]]"></div>
          </template>
          <template x-if="modalDef()?.key === 'ops_upcoming_trips'">
            <div class="ds-field"><label>Sort</label><select class="ds-select" x-model="modalCopy.filters.sort"><option value="date">Departure date</option><option value="occupancy">Occupancy %</option><option value="free">Fewest seats left</option></select></div>
          </template>
          <template x-if="['count','money','percent'].includes(modalDef()?.unit) && modalDef()?.kind === 'range' && modalCopy.type_key !== 'custom_chart'">
            <div class="ds-field full">
              <label class="ds-switch-row"><span class="txt"><strong>Show comparison</strong><span>Change against the comparison period</span></span><span class="ds-switch"><input type="checkbox" x-model="modalCopy.show_comparison"><span></span></span></label>
              <select class="ds-select" x-model="modalCopy.comparison_period" x-show="modalCopy.show_comparison" style="margin-top:6px"><option value="previous_period">Dashboard comparison setting</option><option value="previous_year">Same period last year</option></select>
            </div>
          </template>
          <template x-if="['fin_outstanding_balances','fin_overdue_payments','fin_pending_deposits'].includes(modalDef()?.key)">
            <label class="ds-switch-row full"><span class="txt"><strong>Show customer count</strong></span><span class="ds-switch"><input type="checkbox" x-model="modalCopy.show_customer_count"><span></span></span></label>
          </template>
          <div class="ds-field"><label>Colour</label>
            <div style="display:flex;gap:6px;align-items:center"><input type="color" x-bind:value="modalCopy.colour || '#F1267B'" x-on:input="modalCopy.colour = $event.target.value" style="width:44px;height:34px;border:1px solid var(--ds-border);border-radius:8px;padding:2px;background:var(--ds-card)" aria-label="Colour"><button type="button" class="ds-mini-btn" x-on:click="modalCopy.colour = null; liveModal()">Default</button></div></div>
          <div class="ds-field"><label for="ds-w-link">Opens when clicked</label><input id="ds-w-link" class="ds-input" x-model="modalCopy.click_url" placeholder="Default: the matching records"><div class="ds-help">A page of this site, e.g. /admin/payments</div></div>
          <template x-if="boot.can.manage && !dash.personal">
            <div class="ds-field full"><label>Visible to roles</label>
              <div class="ds-roles"><template x-for="r in boot.roles" :key="r"><label><input type="checkbox" x-bind:checked="modalCopy.visible_roles.includes(r)" x-on:change="toggleRole(modalCopy.visible_roles, r); liveModal()"> <span x-text="r"></span></label></template></div>
              <div class="ds-help">None ticked = everyone who may see this kind of figure. Hidden figures are never sent to the browser.</div></div>
          </template>
          <label class="ds-switch-row full"><span class="txt"><strong>Hide on phones</strong></span><span class="ds-switch"><input type="checkbox" x-model="modalCopy.mobile_hidden"><span></span></span></label>
        </div>
      </div>
      <div class="ds-modal-foot">
        <button type="button" class="ds-mini-btn" x-on:click="modalDuplicate()"><i class="ri-file-copy-line"></i> Duplicate widget</button>
        <button type="button" class="ds-mini-btn danger" x-on:click="modalRemove()"><i class="ri-delete-bin-line"></i> Remove widget</button>
        <span class="ds-spacer"></span>
        <button type="button" class="ds-btn" x-on:click="closeModal(false)">Cancel</button>
        <button type="button" class="ds-btn ds-btn-primary" x-on:click="liveModal(); closeModal(true)">Apply</button>
      </div>
    </div>
  </div>
</template>

{{-- ── Alert rule editor ───────────────────────────────────────────────────────────── --}}
<template x-if="ruleCopy">
  <div class="ds-modal-back" x-on:click.self="ruleCopy = null">
    <div class="ds-modal" role="dialog" aria-modal="true" aria-labelledby="ds-rule-title">
      <div class="ds-modal-head">
        <div style="flex:1"><h2 id="ds-rule-title" x-text="ruleCopy.id ? 'Alert rule — ' + ruleCopy.name : 'New alert rule'"></h2><p>Alert when a record meets the conditions below. It clears by itself once it no longer does.</p></div>
        <button type="button" class="ds-icon-btn" style="width:30px;height:30px" x-on:click="ruleCopy = null" aria-label="Close"><i class="ri-close-line"></i></button>
      </div>
      <div class="ds-modal-body">
        <label class="ds-switch-row"><span class="txt"><strong>Enabled</strong></span><span class="ds-switch"><input type="checkbox" x-model="ruleCopy.enabled"><span></span></span></label>
        <div class="ds-fields" style="margin-top:8px">
          <div class="ds-field full"><label for="ds-r-name">Rule name</label><input id="ds-r-name" class="ds-input" maxlength="120" x-model="ruleCopy.name" placeholder="e.g. International trip filling slowly"></div>
          <div class="ds-field"><label>Looks at</label>
            <select class="ds-select" x-model="ruleCopy.conditions.subject" x-on:change="subjectChanged()" x-bind:disabled="!!ruleCopy.key">
              <template x-for="sub in boot.alertMeta.subjects" :key="sub.key"><option x-bind:value="sub.key" x-text="sub.label" x-bind:selected="sub.key === ruleCopy.conditions.subject"></option></template>
            </select></div>
          <div class="ds-field"><label>Priority</label>
            <select class="ds-select" x-model="ruleCopy.priority"><template x-for="(label, key) in boot.alertMeta.priorities" :key="key"><option x-bind:value="key" x-text="label" x-bind:selected="key === ruleCopy.priority"></option></template></select></div>
          <div class="ds-field full">
            <label>Conditions</label>
            <div class="ds-seg" style="margin-bottom:8px" x-show="ruleCopy.conditions.clauses.length > 1">
              <button type="button" x-bind:class="{ 'is-on': ruleCopy.conditions.logic !== 'OR' }" x-on:click="ruleCopy.conditions.logic = 'AND'">All must match</button>
              <button type="button" x-bind:class="{ 'is-on': ruleCopy.conditions.logic === 'OR' }" x-on:click="ruleCopy.conditions.logic = 'OR'">Any can match</button>
            </div>
            <template x-for="(cl, i) in ruleCopy.conditions.clauses" :key="i">
              <div class="ds-cond">
                <select class="ds-select" x-model="cl.field" x-on:change="clauseFieldChanged(cl)" aria-label="Field">
                  <template x-for="f in subjectMeta(ruleCopy.conditions.subject)?.fields || []" :key="f.key"><option x-bind:value="f.key" x-text="f.label" x-bind:selected="f.key === cl.field"></option></template>
                </select>
                <select class="ds-select" x-model="cl.operator" aria-label="Comparison">
                  <template x-for="o in operatorsFor(fieldMeta(ruleCopy.conditions.subject, cl.field))" :key="o.value"><option x-bind:value="o.value" x-text="o.label" x-bind:selected="o.value === cl.operator"></option></template>
                </select>
                <template x-if="fieldMeta(ruleCopy.conditions.subject, cl.field)?.type === 'number'">
                  <input type="number" step="any" class="ds-input" x-model="cl.value" aria-label="Value" x-bind:placeholder="fieldMeta(ruleCopy.conditions.subject, cl.field)?.unit">
                </template>
                <template x-if="fieldMeta(ruleCopy.conditions.subject, cl.field)?.type === 'bool'">
                  <select class="ds-select" x-model="cl.value" aria-label="Value"><option value="true" x-bind:selected="cl.value === 'true'">Yes</option><option value="false" x-bind:selected="cl.value === 'false'">No</option></select>
                </template>
                <template x-if="fieldMeta(ruleCopy.conditions.subject, cl.field)?.type === 'choice'">
                  <select class="ds-select" x-model="cl.value" aria-label="Value"><template x-for="o in choiceOptions(fieldMeta(ruleCopy.conditions.subject, cl.field))" :key="o.value"><option x-bind:value="o.value" x-text="o.label" x-bind:selected="String(o.value) === String(cl.value)"></option></template></select>
                </template>
                <button type="button" class="ds-mini-btn danger" x-on:click="ruleCopy.conditions.clauses.splice(i, 1)" x-bind:disabled="ruleCopy.conditions.clauses.length <= 1" aria-label="Remove condition"><i class="ri-close-line"></i></button>
              </div>
            </template>
            <button type="button" class="ds-mini-btn" x-on:click="addClause()" x-show="ruleCopy.conditions.clauses.length < 8"><i class="ri-add-line"></i> Add condition</button>
          </div>
          <div class="ds-field"><label>Only for trip category</label>
            <select class="ds-select" x-on:change="ruleCopy.category_id = $event.target.value ? parseInt($event.target.value, 10) : null">
              <option value="">All categories</option>
              <template x-for="c in boot.categories" :key="c.id"><option x-bind:value="c.id" x-text="c.name" x-bind:selected="c.id === ruleCopy.category_id"></option></template>
            </select></div>
          <div class="ds-field"><label>Colour</label>
            <div style="display:flex;gap:6px;align-items:center"><input type="color" x-bind:value="ruleCopy.colour || '#c2410c'" x-on:input="ruleCopy.colour = $event.target.value" style="width:44px;height:34px;border:1px solid var(--ds-border);border-radius:8px;padding:2px;background:var(--ds-card)" aria-label="Colour"><button type="button" class="ds-mini-btn" x-on:click="ruleCopy.colour = null">By priority</button></div></div>
          <label class="ds-switch-row full"><span class="txt"><strong>Show on dashboards</strong><span>Under "Needs attention"</span></span><span class="ds-switch"><input type="checkbox" x-model="ruleCopy.show_on_dashboard"><span></span></span></label>
          <label class="ds-switch-row full"><span class="txt"><strong>Count in the menu badge</strong><span>Red number next to "Dashboard"</span></span><span class="ds-switch"><input type="checkbox" x-model="ruleCopy.show_sidebar_badge"><span></span></span></label>
          <label class="ds-switch-row full"><span class="txt"><strong>Email notification</strong><span>A summary email to the people below (needs the scheduler / cron)</span></span><span class="ds-switch"><input type="checkbox" x-model="ruleCopy.email_notification"><span></span></span></label>
          <template x-if="ruleCopy.email_notification">
            <div class="ds-field full">
              <label>Send to roles</label>
              <div class="ds-roles">
                <label><input type="checkbox" x-bind:checked="ruleCopy.recipients.roles.includes('superadmin')" x-on:change="toggleRole(ruleCopy.recipients.roles, 'superadmin')"> <span>Owner (superadmin)</span></label>
                <template x-for="r in boot.roles" :key="r"><label><input type="checkbox" x-bind:checked="ruleCopy.recipients.roles.includes(r)" x-on:change="toggleRole(ruleCopy.recipients.roles, r)"> <span x-text="r"></span></label></template>
              </div>
              <div class="ds-help">Only people whose role may see this kind of figure receive it.</div>
              <label style="margin-top:10px">Repeat</label>
              <select class="ds-select" x-model="ruleCopy.repeat_frequency"><template x-for="(label, key) in boot.alertMeta.repeat" :key="key"><option x-bind:value="key" x-text="label" x-bind:selected="key === ruleCopy.repeat_frequency"></option></template></select>
            </div>
          </template>
        </div>
      </div>
      <div class="ds-modal-foot">
        <template x-if="ruleCopy.id && !ruleCopy.key"><button type="button" class="ds-mini-btn danger" x-on:click="deleteRule()"><i class="ri-delete-bin-line"></i> Delete rule</button></template>
        <span class="ds-spacer"></span>
        <button type="button" class="ds-btn" x-on:click="ruleCopy = null">Cancel</button>
        <button type="button" class="ds-btn ds-btn-primary" x-on:click="saveRule()"><i class="ri-check-line"></i> Save rule</button>
      </div>
    </div>
  </div>
</template>

{{-- ── Confirm dialogs (unsaved changes, delete, reset) ─────────────────────────────── --}}
<template x-if="ui.confirm">
  <div class="ds-confirm-back" x-on:click.self="ui.confirm = null">
    <div class="ds-confirm" role="alertdialog" aria-modal="true">
      <template x-if="!ui.confirm.title">
        <div><h3>You have unsaved changes</h3><p>Save them before leaving, discard them, or keep editing.</p>
          <div class="btns"><button type="button" class="ds-btn" x-on:click="confirmChoice('discard')">Discard</button><button type="button" class="ds-btn" x-on:click="confirmChoice('keep')">Keep editing</button><button type="button" class="ds-btn ds-btn-primary" x-on:click="confirmChoice('save')" x-show="canEdit">Save</button></div></div>
      </template>
      <template x-if="ui.confirm.title">
        <div><h3 x-text="ui.confirm.title"></h3><p x-text="ui.confirm.text"></p>
          <div class="btns"><button type="button" class="ds-btn" x-on:click="ui.confirm = null">Cancel</button><button type="button" class="ds-btn ds-btn-primary" x-on:click="confirmDanger()">Continue</button></div></div>
      </template>
    </div>
  </div>
</template>
<template x-if="boot.previewRoles && boot.previewRoles.length">
  <div class="ds-role-dock">
    <div class="top"><span>Active role view</span><span class="live" x-text="s.refresh_minutes ? s.refresh_minutes + (s.refresh_minutes == 1 ? ' minute' : ' minutes') : 'Manual refresh'"></span></div>
    <select aria-label="See the dashboard as a role" x-on:change="window.location.href = $event.target.value ? previewUrl($event.target.value) : boot.urls.home">
      <option value="" x-bind:selected="!boot.preview">Owner (Full access)</option>
      <template x-for="r in boot.previewRoles" :key="r"><option x-bind:value="r" x-text="r" x-bind:selected="r === boot.preview"></option></template>
    </select>
  </div>
</template>
<template x-if="ui.toast"><div class="ds-toast" role="status" x-bind:class="{ 'is-error': ui.toast.error }" x-text="ui.toast.text"></div></template>
</div>
</div></div>
@include('admin.includes.footer')

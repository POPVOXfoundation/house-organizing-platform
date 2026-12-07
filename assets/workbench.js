(() => {
  const REPO_URL = 'https://github.com/POPVOXfoundation/house-organizing-platform';
  const cache = new Map();

  const state = {
    page: 'workbench', // 'workbench' | 'directory'
    committeeId: 'HSIF',
    view: 'D',
    tab: 'overview',
    oversightFilter: 'all',
    directorySearch: '',
    jurisdictionSearch: '',
    knowledgeSearch: '',
    witnessSearch: '',
    overview: null,
    workbench: null,
    meta: null,
    error: null,
  };

  function esc(val) {
    if (val === null || val === undefined) return '';
    return String(val)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function plural(word, count) {
    return count === 1 ? word : word + 's';
  }

  function titleCase(str) {
    return String(str || '')
      .replace(/_/g, ' ')
      .replace(/\b\w/g, (c) => c.toUpperCase());
  }

  function formatDateTime(iso) {
    if (!iso) return '';
    try {
      const d = new Date(iso);
      return d.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        timeZoneName: 'short',
      });
    } catch {
      return iso;
    }
  }

  function normalizeTab(t) {
    const aliases = { rosters: 'roster', actions: 'overview', kb: 'knowledge' };
    const clean = aliases[(t || '').toLowerCase().trim()] || (t || '').toLowerCase().trim();
    const allowed = ['overview', 'roster', 'jurisdiction', 'hearings', 'oversight', 'knowledge'];
    return allowed.includes(clean) ? clean : 'overview';
  }

  function readRouteFromUrl() {
    const params = new URLSearchParams(window.location.search);
    const hash = window.location.hash || '';
    if (hash === '#/committees' || params.get('page') === 'directory') {
      state.page = 'directory';
    } else {
      state.page = 'workbench';
    }
    if (params.get('committee')) {
      state.committeeId = params.get('committee').toUpperCase();
    }
    const v = (params.get('view') || 'D').toUpperCase();
    state.view = v === 'R' ? 'R' : 'D';
    state.tab = normalizeTab(params.get('tab') || 'overview');
    const feed = params.get('feed') || 'all';
    const allowedFeeds = ['all', 'regulations', 'court_cases', 'reports_due', 'gao_reports', 'crs_reports', 'cbo_reports', 'letters'];
    state.oversightFilter = allowedFeeds.includes(feed) ? feed : 'all';
  }

  function syncUrl() {
    const params = new URLSearchParams();
    if (state.page === 'directory') {
      params.set('page', 'directory');
      params.set('view', state.view);
    } else {
      params.set('committee', state.committeeId);
      params.set('view', state.view);
      if (state.tab !== 'overview') params.set('tab', state.tab);
      if (state.tab === 'oversight' && state.oversightFilter !== 'all') {
        params.set('feed', state.oversightFilter);
      }
    }
    const next = `${window.location.pathname}?${params.toString()}`;
    window.history.replaceState(null, '', next);
  }

  async function fetchJson(path) {
    if (cache.has(path)) return cache.get(path);
    const res = await fetch(path);
    if (!res.ok) throw new Error(`Failed to load ${path} (HTTP ${res.status})`);
    const json = await res.json();
    cache.set(path, json);
    return json;
  }

  async function loadData() {
    state.error = null;
    try {
      if (!state.overview) {
        state.overview = await fetchJson('./data/overview.json');
      }
      if (state.page === 'workbench') {
        const payload = await fetchJson(`./data/committees/${state.committeeId}-${state.view}.json`);
        state.workbench = payload.data;
        state.meta = payload.meta;
        document.title = `${state.workbench.committee.name} — 120th Congress Committee Workbench`;
      } else {
        document.title = 'House Committees — 120th Congress Committee Workbench';
      }
    } catch (err) {
      state.error = err.message || 'Unable to load committee snapshot.';
    }
    render();
  }

  function renderDirectory() {
    const isMajority = state.view === 'D';
    const all = state.overview?.data || [];
    const q = state.directorySearch.trim().toLowerCase();
    const filtered = q
      ? all.filter((c) => c.name.toLowerCase().includes(q) || c.id.toLowerCase().includes(q))
      : all;

    return `
      <header class="bg-white border-b border-stone-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div class="flex flex-wrap items-center justify-between gap-4 py-4">
            <div class="flex items-center gap-3">
              <div class="w-9 h-9 rounded-lg bg-zinc-900 text-white flex items-center justify-center font-semibold text-sm tracking-tight">120</div>
              <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500">POPVOX Foundation · Institutional AI Demonstration</div>
                <h1 class="text-lg font-semibold text-zinc-900 tracking-tight leading-tight">120th Congress House Committee Workbench</h1>
              </div>
            </div>
            <div class="inline-flex items-center rounded-lg border border-stone-200 bg-stone-100 p-1">
              <button data-set-view="D" class="px-3 py-1.5 text-xs font-semibold rounded-md transition cursor-pointer ${isMajority ? 'bg-blue-700 text-white shadow-xs' : 'text-zinc-600 hover:text-zinc-900'}">D · Majority (Chair)</button>
              <button data-set-view="R" class="px-3 py-1.5 text-xs font-semibold rounded-md transition cursor-pointer ${!isMajority ? 'bg-red-700 text-white shadow-xs' : 'text-zinc-600 hover:text-zinc-900'}">R · Minority (Ranking Member)</button>
            </div>
          </div>
        </div>
      </header>

      <div class="bg-stone-100 border-b border-stone-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-600">
          <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <span class="inline-flex items-center gap-1.5 font-medium text-zinc-800">
              <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
              Public Read-Only Explorer · No Login · Zero Data Retention
            </span>
            <span>Scenario branch: <code class="font-mono text-zinc-800">120-organizing</code></span>
          </div>
          <div>
            Default open perspective:
            <span class="font-semibold ${isMajority ? 'text-blue-700' : 'text-red-700'}">
              ${isMajority ? 'Democratic Majority (house + party_d)' : 'Republican Minority (house + party_r)'}
            </span>
          </div>
        </div>
      </div>

      <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-6">
          <div>
            <h2 class="text-2xl font-semibold text-zinc-900 tracking-tight">Select a House Committee</h2>
            <p class="text-sm text-zinc-600 mt-1 max-w-2xl">
              Explore any of the ${all.length} standing and select committees using real 119th Congress rosters,
              House Rule X jurisdictions, 2026 election results, live oversight feeds, and isolated D/R organizing workspaces.
            </p>
          </div>
          <div class="w-full sm:w-72">
            <input id="dir-search" type="search" value="${esc(state.directorySearch)}" placeholder="Filter committees (e.g. Energy, HSIF)..." class="w-full rounded-lg border border-stone-300 bg-white px-3.5 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none" />
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          ${filtered.map((c) => {
            const seats = c.seats_119 || {};
            return `
              <div class="bg-white rounded-xl border border-stone-200 hover:border-stone-400 transition p-5 flex flex-col justify-between shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                <div>
                  <div class="flex items-center justify-between gap-2">
                    <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-stone-100 text-zinc-700 border border-stone-200">${esc(c.id)}</span>
                    <span class="text-xs text-zinc-500">${c.subcommittee_count} ${plural('subcommittee', c.subcommittee_count)}</span>
                  </div>
                  <h3 class="mt-3 text-base font-semibold text-zinc-900 leading-snug">
                    <button data-open-committee="${esc(c.id)}" data-open-view="${esc(state.view)}" class="text-left hover:underline cursor-pointer">${esc(c.name)}</button>
                  </h3>
                  ${seats.total > 0 ? `
                    <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
                      <div class="rounded-lg bg-blue-50/70 border border-blue-100 px-2.5 py-2">
                        <div class="font-semibold text-blue-900">D · ${seats.D_returning || 0}/${seats.D || 0}</div>
                        <div class="text-blue-700/80 text-[11px]">returning in 120th</div>
                      </div>
                      <div class="rounded-lg bg-red-50/70 border border-red-100 px-2.5 py-2">
                        <div class="font-semibold text-red-900">R · ${seats.R_returning || 0}/${seats.R || 0}</div>
                        <div class="text-red-700/80 text-[11px]">returning in 120th</div>
                      </div>
                    </div>
                  ` : `
                    <div class="mt-4 text-xs text-zinc-500 bg-stone-50 border border-stone-200/80 rounded-lg px-2.5 py-2">
                      Select committee / 120th roster pending appointment
                    </div>
                  `}
                </div>
                <div class="mt-5 pt-3 border-t border-stone-100 flex items-center gap-2">
                  <button data-open-committee="${esc(c.id)}" data-open-view="D" class="flex-1 text-center text-xs font-semibold px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 text-blue-800 hover:bg-blue-700 hover:text-white transition cursor-pointer">D Majority View</button>
                  <button data-open-committee="${esc(c.id)}" data-open-view="R" class="flex-1 text-center text-xs font-semibold px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 text-red-800 hover:bg-red-700 hover:text-white transition cursor-pointer">R Minority View</button>
                </div>
              </div>
            `;
          }).join('')}
        </div>
      </main>
      ${renderFooter()}
    `;
  }

  function renderOverviewTab(wb, isMajority) {
    const p = wb.perspective;
    return `
      <div class="space-y-8">
        <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
          <div class="px-5 py-4 border-b border-stone-200 flex flex-wrap items-center justify-between gap-2 bg-stone-50/70">
            <div>
              <h2 class="text-base font-semibold text-zinc-900">Committee Actions &amp; Authority Boundaries</h2>
              <p class="text-xs text-zinc-600 mt-0.5">Every institutional act is enforced by the backbone against House Rules and the active office role. Public explorer is read-only.</p>
            </div>
            <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full ${isMajority ? 'bg-blue-100 text-blue-900' : 'bg-red-100 text-red-900'}">
              ${isMajority ? 'Chair Controls Active (Demo Preview)' : 'Minority View · Chair Acts Read-Only'}
            </span>
          </div>
          <div class="divide-y divide-stone-100">
            ${(p.actions || []).map((a) => `
              <div class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-0.5">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold text-zinc-900">${esc(a.label)}</span>
                    <code class="text-[11px] font-mono px-1.5 py-0.5 rounded bg-stone-100 text-zinc-600">${esc(a.act_type)}</code>
                    <span class="text-[11px] font-mono px-1.5 py-0.5 rounded ${a.store === 'house' ? 'bg-slate-100 text-slate-700' : (isMajority ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-red-50 text-red-800 border border-red-200')}">store: ${esc(a.store)}</span>
                  </div>
                  <div class="text-xs text-zinc-500">
                    ${esc(a.authority_citation)}${a.delegable_by ? ` · <span class="text-zinc-700">Delegable by ${esc(a.delegable_by)}</span>` : ''}
                  </div>
                </div>
                <div class="shrink-0">
                  ${a.authorized_in_view
                    ? `<span class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200"><span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Authorized in ${esc(p.party_name)} View</span>`
                    : `<span class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-stone-100 text-zinc-600 border border-stone-200">Locked · Majority Chair Only</span>`}
                </div>
              </div>
            `).join('')}
          </div>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <section class="lg:col-span-2 space-y-4">
            <div class="flex items-center justify-between">
              <div>
                <h2 class="text-base font-semibold text-zinc-900">Subcommittees</h2>
                <p class="text-xs text-zinc-500">Permanent House identifiers preserve history across renames and Congresses.</p>
              </div>
              <span class="text-xs font-mono text-zinc-500">store: house</span>
            </div>
            ${wb.subcommittees.length === 0 ? `
              <div class="bg-white rounded-xl border border-stone-200 p-6 text-sm text-zinc-600">This committee operates at the full-committee level without standing subcommittees in the current record.</div>
            ` : `
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                ${wb.subcommittees.map((sub) => `
                  <div class="bg-white rounded-xl border border-stone-200 p-4 flex flex-col justify-between shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                    <div>
                      <div class="flex items-center justify-between gap-2">
                        <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-stone-100 text-zinc-700 border border-stone-200">${esc(sub.id)}</span>
                        <span class="text-xs text-zinc-500">${sub.referred_bill_count} ${plural('bill', sub.referred_bill_count)} referred</span>
                      </div>
                      <h3 class="mt-2.5 text-sm font-semibold text-zinc-900 leading-snug">${esc(sub.name)}</h3>
                      ${sub.jurisdiction ? `<p class="mt-1.5 text-xs text-zinc-600">${esc(sub.jurisdiction)}</p>` : ''}
                    </div>
                    ${(sub.contacts || []).length ? `
                      <div class="mt-3 pt-2.5 border-t border-stone-100">
                        ${sub.contacts.map((ct) => `<div class="text-xs"><span class="font-medium ${isMajority ? 'text-blue-900' : 'text-red-900'}">${esc(ct.name)}</span><span class="text-zinc-500"> · ${esc(ct.role_title)}</span></div>`).join('')}
                      </div>
                    ` : ''}
                  </div>
                `).join('')}
              </div>
            `}
          </section>

          <section class="space-y-4">
            <div class="flex items-center justify-between">
              <div>
                <h2 class="text-base font-semibold text-zinc-900">${isMajority ? 'Majority Staff Contacts' : 'Minority Staff Contacts'}</h2>
                <p class="text-xs text-zinc-500">Isolated in ${esc(p.party_store)} (invisible to ${esc(p.inaccessible_store)}).</p>
              </div>
              <span class="text-[11px] font-mono px-2 py-0.5 rounded ${isMajority ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-red-50 text-red-800 border border-red-200'}">${esc(p.party_store)}</span>
            </div>
            <div class="space-y-3">
              ${(wb.contacts || []).length === 0 ? `
                <div class="rounded-xl border border-dashed p-5 text-xs space-y-1.5 ${isMajority ? 'bg-blue-50/30 border-blue-200 text-blue-950' : 'bg-red-50/30 border-red-200 text-red-950'}">
                  <div class="font-semibold">No 120th staff contacts entered yet</div>
                  <p class="opacity-80 leading-relaxed">Populated by the incoming ${isMajority ? 'Chair’s' : 'Ranking Member’s'} office inside the isolated <code class="font-mono">${esc(p.party_store)}</code> store once committee staff are appointed.</p>
                </div>
              ` : (wb.contacts || []).map((ct) => `
                <div class="rounded-xl border p-4 ${isMajority ? 'bg-blue-50/40 border-blue-200/80' : 'bg-red-50/40 border-red-200/80'}">
                  <div class="text-sm font-semibold text-zinc-900">${esc(ct.name)}</div>
                  <div class="text-xs font-medium ${isMajority ? 'text-blue-800' : 'text-red-800'} mt-0.5">${esc(ct.role_title)}</div>
                  ${ct.portfolio ? `<p class="text-xs text-zinc-600 mt-1.5">${esc(ct.portfolio)}</p>` : ''}
                  <div class="mt-2.5 pt-2 border-t border-black/5 space-y-0.5 text-[11px] text-zinc-600 font-mono">
                    ${ct.room ? `<div>Room: ${esc(ct.room)}</div>` : ''}
                    ${ct.phone ? `<div>Phone: ${esc(ct.phone)}</div>` : ''}
                    ${ct.email ? `<div class="truncate">${esc(ct.email)}</div>` : ''}
                  </div>
                </div>
              `).join('')}
            </div>
          </section>
        </div>

        <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
          <div class="px-5 py-4 border-b border-stone-200 flex flex-wrap items-center justify-between gap-2 bg-stone-50/70">
            <div>
              <h2 class="text-base font-semibold text-zinc-900">Bills Referred to Committee &amp; Subcommittees</h2>
              <p class="text-xs text-zinc-600 mt-0.5">Tracks official Speaker referrals (Rule XII), Chair subcommittee referrals (Rule XI), and clearly separated AI routing advice.</p>
            </div>
            <span class="text-xs font-mono text-zinc-500">${wb.bills.length} bills on scenario branch</span>
          </div>
          <div class="divide-y divide-stone-100">
            ${wb.bills.length === 0 ? `<div class="p-6 text-xs text-zinc-600 space-y-1"><div class="font-semibold text-zinc-800">No 120th Congress bills referred yet</div><p>Bills populate automatically from the Clerk’s legislative feed after the 120th Congress convenes and adopts House Rules on January 3, 2027.</p></div>` : wb.bills.map((bill) => `
              <div class="p-5 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-zinc-900 text-white">${esc(bill.number)}</span>
                      <span class="text-xs font-medium px-2 py-0.5 rounded bg-stone-100 text-zinc-700 capitalize">${esc(bill.referral_type)} referral</span>
                      <span class="text-xs text-zinc-500">v${esc(bill.version)}</span>
                    </div>
                    <h3 class="mt-1.5 text-sm font-semibold text-zinc-900">${esc(bill.title)}</h3>
                  </div>
                  <div class="text-right">
                    ${(bill.subcommittee_referrals || []).length
                      ? bill.subcommittee_referrals.map((sr) => `<span class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200">Referred to ${esc(sr.subcommittee_id)} · ${esc(sr.subcommittee_name)}</span>`).join(' ')
                      : `<span class="inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-200">Pending Chair Subcommittee Referral</span>`}
                  </div>
                </div>
                ${(bill.ai_advice || []).map((adv) => {
                  const run = adv.run || {};
                  const out = adv.output || {};
                  const sources = (Array.isArray(run.sources) ? run.sources : []).map((s) =>
                    typeof s === 'string' ? s : (s?.citation || s?.title || s?.rules_version || s?.name || s?.system || s?.kind || '')
                  ).filter(Boolean);
                  const unc = typeof run.uncertainty === 'object' && run.uncertainty !== null
                    ? (run.uncertainty.note || run.uncertainty.level || 'noted')
                    : (run.uncertainty || 'noted');
                  const suggested = out.suggested_subcommittee_name || out.primary_committee || '';
                  const rationale = out.rationale || out.summary || '';
                  return `
                    <div class="rounded-lg border border-amber-200 bg-amber-50/60 px-4 py-3 text-xs">
                      <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                          <span class="font-semibold uppercase tracking-wider text-[10px] px-2 py-0.5 rounded bg-amber-200/80 text-amber-950">AI Advice Only · Never Changes State</span>
                          <span class="font-mono text-[11px] text-amber-900">${esc(run.provider || 'model')}/${esc(run.model || run.method || 'computed')}</span>
                        </div>
                        <span class="text-[11px] text-amber-800">Confidence: ${typeof out.confidence === 'number' ? Math.round(out.confidence * 100) + '%' : 'n/a'}</span>
                      </div>
                      ${(suggested || rationale) ? `<p class="mt-1.5 text-amber-950">${suggested ? `<strong>Suggested routing:</strong> ${esc(suggested)}${out.suggested_subcommittee_id ? ` (${esc(out.suggested_subcommittee_id)})` : ''}${rationale ? ' — ' : ''}` : ''}${esc(rationale)}</p>` : ''}
                      <div class="mt-1 text-[11px] text-amber-800/90">Sources: ${esc(sources.join(', ') || 'recorded in event log')} · Uncertainty: ${esc(unc)}</div>
                    </div>
                  `;
                }).join('')}
              </div>
            `).join('')}
          </div>
        </section>
      </div>
    `;
  }

  function renderRosterTab(wb, isMajority) {
    const r = wb.roster;
    const s = r.summary;
    const blocks = isMajority
      ? [
          { label: 'Democratic Roster (120th Majority)', members: r.democratic, isD: true, active: true },
          { label: 'Republican Roster (120th Minority)', members: r.republican, isD: false, active: false },
        ]
      : [
          { label: 'Republican Roster (120th Minority)', members: r.republican, isD: false, active: true },
          { label: 'Democratic Roster (120th Majority)', members: r.democratic, isD: true, active: false },
        ];

    return `
      <div class="space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div class="bg-white rounded-xl border border-stone-200 p-4">
            <div class="text-xs font-medium text-zinc-500">119th Committee Size</div>
            <div class="mt-1 text-2xl font-semibold text-zinc-900 tabular-nums">${s.total_119}</div>
            <div class="mt-1 text-xs text-zinc-500">${s.d_119} Democrats · ${s.r_119} Republicans</div>
          </div>
          <div class="bg-white rounded-xl border border-blue-200/80 p-4">
            <div class="text-xs font-medium text-blue-800">Democratic Transition (120th)</div>
            <div class="mt-1 text-2xl font-semibold text-blue-950 tabular-nums">${s.d_returning} returning</div>
            <div class="mt-1 text-xs text-blue-700">${s.d_departing} open/departing · Senior: ${esc(s.d_senior_returning || 'TBD')}</div>
          </div>
          <div class="bg-white rounded-xl border border-red-200/80 p-4">
            <div class="text-xs font-medium text-red-800">Republican Transition (120th)</div>
            <div class="mt-1 text-2xl font-semibold text-red-950 tabular-nums">${s.r_returning} returning</div>
            <div class="mt-1 text-xs text-red-700">${s.r_departing} open/departing · Senior: ${esc(s.r_senior_returning || 'TBD')}</div>
          </div>
          <div class="bg-white rounded-xl border border-stone-200 p-4">
            <div class="text-xs font-medium text-zinc-500">120th Party Ratio Status</div>
            ${s.ratio_agreed
              ? `<div class="mt-1 text-2xl font-semibold text-zinc-900 tabular-nums">${s.ratio_agreed.D}D – ${s.ratio_agreed.R}R</div><div class="mt-1 text-xs text-emerald-700">Agreed by both leaders</div>`
              : `<div class="mt-1 text-lg font-semibold text-zinc-900">Pending Negotiation</div><div class="mt-1 text-xs text-zinc-500">Requires 2-leader signature (<code class="font-mono">ratio.agreed</code>)</div>`}
          </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
          ${blocks.map((b) => `
            <section class="bg-white rounded-xl border ${b.active ? (b.isD ? 'border-blue-300 ring-1 ring-blue-100' : 'border-red-300 ring-1 ring-red-100') : 'border-stone-200'} overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
              <div class="px-5 py-3.5 border-b border-stone-200 flex items-center justify-between ${b.isD ? 'bg-blue-50/60' : 'bg-red-50/60'}">
                <div class="flex items-center gap-2">
                  <span class="w-2.5 h-2.5 rounded-full ${b.isD ? 'bg-blue-700' : 'bg-red-700'}"></span>
                  <h3 class="text-sm font-semibold text-zinc-900">${esc(b.label)}</h3>
                </div>
                <span class="text-xs font-mono text-zinc-600">${b.members.length} seats (119th)</span>
              </div>
              ${b.members.length === 0 ? `<div class="p-6 text-sm text-zinc-500">No observed 119th seats for this party on this committee.</div>` : `
                <div class="overflow-x-auto">
                  <table class="w-full text-left text-xs">
                    <thead class="bg-stone-50 text-zinc-500 border-b border-stone-200">
                      <tr>
                        <th class="py-2.5 px-4 font-semibold">119th</th>
                        <th class="py-2.5 px-3 font-semibold">120th Proj.</th>
                        <th class="py-2.5 px-3 font-semibold">Member</th>
                        <th class="py-2.5 px-4 font-semibold text-right">2026 Election</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                      ${b.members.map((m) => `
                        <tr class="${m.election_status !== 'returning' ? 'bg-stone-50/60 text-zinc-500' : 'hover:bg-stone-50/50'}">
                          <td class="py-2.5 px-4 font-mono tabular-nums text-zinc-500">#${m.rank_119 ?? '—'}</td>
                          <td class="py-2.5 px-3 font-mono tabular-nums font-semibold ${m.projected_rank_120 ? 'text-zinc-900' : 'text-zinc-400'}">${m.projected_rank_120 ? '#' + m.projected_rank_120 : '—'}</td>
                          <td class="py-2.5 px-3">
                            <div class="font-semibold ${m.election_status === 'returning' ? 'text-zinc-900' : 'text-zinc-500 line-through'}">${esc(m.name)}</div>
                            <div class="text-[11px] text-zinc-500">
                              ${esc(m.state)}-${esc(m.district)}${m.position_119 && m.position_119 !== 'member' ? ` · <span class="font-medium text-zinc-700">${esc(titleCase(m.position_119))} (119th)</span>` : ''}${m.house_terms ? ` · ${m.house_terms} ${plural('term', m.house_terms)}` : ''}
                            </div>
                          </td>
                          <td class="py-2.5 px-4 text-right">
                            ${m.election_status === 'returning'
                              ? `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-emerald-50 text-emerald-800 border border-emerald-200">Returning</span>`
                              : m.election_status === 'uncalled'
                                ? `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-800 border border-amber-200">Uncalled</span>`
                                : `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-stone-200/80 text-zinc-700" title="${esc(m.election_note)}">Departing</span>`}
                          </td>
                        </tr>
                      `).join('')}
                    </tbody>
                  </table>
                </div>
              `}
            </section>
          `).join('')}
        </div>
      </div>
    `;
  }

  function renderJurisdictionTab(wb) {
    const q = state.jurisdictionSearch.trim().toLowerCase();
    const list = q
      ? wb.jurisdiction.filter((j) => (j.text || '').toLowerCase().includes(q) || (j.citation || '').toLowerCase().includes(q))
      : wb.jurisdiction;

    return `
      <div class="space-y-5">
        <div class="bg-white rounded-xl border border-stone-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div>
            <h2 class="text-base font-semibold text-zinc-900">House Rule X Jurisdiction Guide</h2>
            <p class="text-xs text-zinc-600 mt-0.5">Official subject-matter jurisdiction sourced from the GPO House Manual and versioned against the adopted Rules package.</p>
          </div>
          <div class="w-full sm:w-72">
            <input id="jur-search" type="search" value="${esc(state.jurisdictionSearch)}" placeholder="Search jurisdiction clauses..." class="w-full rounded-lg border border-stone-300 bg-stone-50 px-3 py-1.5 text-sm focus:bg-white focus:border-zinc-900 focus:outline-none" />
          </div>
        </div>
        ${list.length === 0 ? `
          <div class="bg-white rounded-xl border border-stone-200 p-8 text-center text-sm text-zinc-500">
            ${wb.jurisdiction.length === 0
              ? 'Jurisdiction for this select or special committee is established by its authorizing House resolution rather than standing Rule X, clause 1.'
              : `No jurisdiction entries match "${esc(state.jurisdictionSearch)}".`}
          </div>
        ` : `
          <div class="bg-white rounded-xl border border-stone-200 divide-y divide-stone-100 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
            ${list.map((j) => `
              <div class="p-5 flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                <div class="space-y-1.5">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-stone-100 text-zinc-800 border border-stone-200">${esc(j.citation)}</span>
                    <span class="text-[11px] font-mono text-zinc-500">${esc(j.rules_version)}</span>
                  </div>
                  <p class="text-sm text-zinc-900 leading-relaxed">${esc(j.text)}</p>
                </div>
                <div class="shrink-0 text-[11px] font-mono text-zinc-400">event: ${esc((j.basis_event_id || '').slice(0, 8))}</div>
              </div>
            `).join('')}
          </div>
        `}
      </div>
    `;
  }

  function renderHearingsTab(wb, isMajority) {
    const p = wb.perspective;
    const q = state.witnessSearch.trim().toLowerCase();
    const matchW = (w) => !q || `${w.name || ''} ${w.organization || ''} ${(w.topics || []).join(' ')}`.toLowerCase().includes(q);
    const pubW = (wb.witnesses.published || []).filter(matchW);
    const partyW = (wb.witnesses.party_bench || []).filter(matchW);

    return `
      <div class="space-y-8">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <section class="lg:col-span-2 space-y-4">
            <div class="flex items-center justify-between">
              <div>
                <h2 class="text-base font-semibold text-zinc-900">Published Committee Meetings &amp; Hearings</h2>
                <p class="text-xs text-zinc-500">Public institutional schedule noticed under House Rule XI, clause 2(g)(3).</p>
              </div>
              <span class="text-xs font-mono text-zinc-500">store: house · public</span>
            </div>
            <div class="space-y-4">
              ${(wb.hearings.published || []).length === 0 ? `
                <div class="bg-white rounded-xl border border-dashed border-stone-300 p-6 text-xs text-zinc-600 space-y-1">
                  <div class="font-semibold text-zinc-800">No 120th Congress hearings noticed yet</div>
                  <p>Official hearing and markup notices publish into the <code class="font-mono">house</code> store under House Rule XI, clause 2(g)(3) once the committee organizes in January 2027.</p>
                </div>
              ` : (wb.hearings.published || []).map((m) => `
                <article class="bg-white rounded-xl border border-stone-200 p-5 shadow-[0_1px_2px_rgba(0,0,0,0.03)] space-y-3">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="text-[11px] font-semibold uppercase tracking-wide px-2 py-0.5 rounded bg-zinc-900 text-white">${esc(titleCase(m.kind))}</span>
                      <span class="text-xs font-medium text-zinc-600">${esc(m.subcommittee_name)}</span>
                    </div>
                    <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200">${esc(m.rule_citation || 'Noticed')}</span>
                  </div>
                  <h3 class="text-base font-semibold text-zinc-900">${esc(m.title)}</h3>
                  <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-zinc-600">
                    <span><strong>Scheduled:</strong> ${esc(formatDateTime(m.scheduled_at))}</span>
                    <span><strong>Location:</strong> ${esc(m.location)}</span>
                  </div>
                  ${m.summary ? `<p class="text-xs text-zinc-600 leading-relaxed">${esc(m.summary)}</p>` : ''}
                  ${(m.witnesses || []).length ? `
                    <div class="pt-2 border-t border-stone-100">
                      <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500 mb-1.5">Noticed Witness Panel</div>
                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        ${m.witnesses.map((w) => `
                          <div class="text-xs rounded-lg bg-stone-50 border border-stone-200/70 px-3 py-2">
                            <div class="flex items-center justify-between gap-2">
                              <span class="font-semibold text-zinc-900">${esc(w.name)}</span>
                              <span class="text-[10px] uppercase font-semibold px-1.5 py-0.5 rounded ${w.invited_by === 'minority' ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800'}">${esc(w.invited_by || 'panel')}</span>
                            </div>
                            <div class="text-[11px] text-zinc-500 mt-0.5">${esc(w.role || '')}</div>
                          </div>
                        `).join('')}
                      </div>
                    </div>
                  ` : ''}
                  ${(m.documents || []).length ? `
                    <div class="pt-2 border-t border-stone-100 flex flex-wrap gap-2">
                      ${m.documents.map((d) => `<span class="inline-flex items-center gap-1.5 text-[11px] px-2.5 py-1 rounded-md bg-stone-100 text-zinc-700 border border-stone-200">📄 ${esc(d.title)}</span>`).join('')}
                    </div>
                  ` : ''}
                </article>
              `).join('')}
            </div>
          </section>

          <section class="space-y-4">
            <div class="flex items-center justify-between">
              <div>
                <h2 class="text-base font-semibold text-zinc-900">${isMajority ? 'Majority Draft Schedule' : 'Minority Hearing Requests'}</h2>
                <p class="text-xs text-zinc-500">${isMajority ? 'Pre-notice drafts kept private in party_d until published.' : 'Rule XI cl. 2(j)(1) requests kept private in party_r.'}</p>
              </div>
              <span class="text-[11px] font-mono px-2 py-0.5 rounded ${isMajority ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-red-50 text-red-800 border border-red-200'}">${esc(p.party_store)}</span>
            </div>
            <div class="space-y-3">
              ${(wb.hearings.party_drafts || []).length === 0 ? `
                <div class="rounded-xl border border-dashed p-5 text-xs space-y-1 ${isMajority ? 'bg-blue-50/30 border-blue-200 text-blue-950' : 'bg-red-50/30 border-red-200 text-red-950'}">
                  <div class="font-semibold">${isMajority ? 'No Majority draft hearings yet' : 'No Minority hearing requests yet'}</div>
                  <p class="opacity-80 leading-relaxed">${isMajority ? 'Pre-notice hearing plans live privately in party_d until formally noticed to the House store.' : 'Rule XI cl. 2(j)(1) minority witness day requests and hearing proposals live privately in party_r.'}</p>
                </div>
              ` : (wb.hearings.party_drafts || []).map((d) => `
                <div class="rounded-xl border p-4 space-y-2 ${isMajority ? 'bg-blue-50/40 border-blue-200' : 'bg-red-50/40 border-red-200'}">
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded ${isMajority ? 'bg-blue-200/70 text-blue-950' : 'bg-red-200/70 text-red-950'}">${esc(titleCase(d.status))}</span>
                    ${d.target_date ? `<span class="text-xs font-mono text-zinc-600">Target: ${esc(d.target_date)}</span>` : ''}
                  </div>
                  <h3 class="text-sm font-semibold text-zinc-900">${esc(d.title)}</h3>
                  <div class="text-xs text-zinc-600">${esc(d.subcommittee_name)}</div>
                  ${d.notes ? `<p class="text-xs text-zinc-600 leading-relaxed pt-1 border-t border-black/5">${esc(d.notes)}</p>` : ''}
                </div>
              `).join('')}
            </div>
          </section>
        </div>

        <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
          <div class="px-5 py-4 border-b border-stone-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-stone-50/70">
            <div>
              <h2 class="text-base font-semibold text-zinc-900">Witness Directory</h2>
              <p class="text-xs text-zinc-600 mt-0.5">Published hearing witness archive (<code class="font-mono">house</code>) alongside ${esc(p.party_name)} vetted witness bench (<code class="font-mono">${esc(p.party_store)}</code>).</p>
            </div>
            <div class="w-full sm:w-64">
              <input id="wit-search" type="search" value="${esc(state.witnessSearch)}" placeholder="Filter witnesses or topics..." class="w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs focus:border-zinc-900 focus:outline-none" />
            </div>
          </div>
          <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
            ${(partyW.length === 0 && pubW.length === 0) ? `
              <div class="md:col-span-2 rounded-xl border border-dashed border-stone-300 p-6 text-xs text-zinc-600 space-y-1">
                <div class="font-semibold text-zinc-800">No 120th witnesses recorded yet</div>
                <p>Published hearing witnesses populate into the <code class="font-mono">house</code> store from official hearing records, while each party’s vetted witness bench stays isolated in <code class="font-mono">${esc(p.party_store)}</code>.</p>
              </div>
            ` : ''}
            ${partyW.map((w) => `
              <div class="rounded-xl border p-4 space-y-2 ${isMajority ? 'bg-blue-50/40 border-blue-200' : 'bg-red-50/40 border-red-200'}">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded ${isMajority ? 'bg-blue-200/70 text-blue-950' : 'bg-red-200/70 text-red-950'}">${esc(p.party_store)} · ${esc(titleCase(w.status))}</span>
                  <span class="text-[11px] text-zinc-500">${esc(titleCase(w.category))}</span>
                </div>
                <div>
                  <div class="text-sm font-semibold text-zinc-900">${esc(w.name)}</div>
                  <div class="text-xs text-zinc-600">${esc(w.title)} · ${esc(w.organization)}</div>
                </div>
                ${w.notes ? `<p class="text-xs text-zinc-600">${esc(w.notes)}</p>` : ''}
                <div class="flex flex-wrap gap-1.5 pt-1">
                  ${(w.topics || []).map((t) => `<span class="text-[11px] px-2 py-0.5 rounded bg-white/80 border border-black/10 text-zinc-700">${esc(t)}</span>`).join('')}
                </div>
              </div>
            `).join('')}
            ${pubW.map((w) => `
              <div class="rounded-xl border border-stone-200 bg-white p-4 space-y-2">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-stone-100 text-zinc-700">house · published witness</span>
                  <span class="text-[11px] text-zinc-500">${esc(titleCase(w.category))}</span>
                </div>
                <div>
                  <div class="text-sm font-semibold text-zinc-900">${esc(w.name)}</div>
                  <div class="text-xs text-zinc-600">${esc(w.title)} · ${esc(w.organization)}</div>
                </div>
                ${w.bio ? `<p class="text-xs text-zinc-600">${esc(w.bio)}</p>` : ''}
                <div class="flex flex-wrap gap-1.5 pt-1">
                  ${(w.topics || []).map((t) => `<span class="text-[11px] px-2 py-0.5 rounded bg-stone-100 text-zinc-700">${esc(t)}</span>`).join('')}
                </div>
              </div>
            `).join('')}
          </div>
        </section>
      </div>
    `;
  }

  function liveBadge(item) {
    const isLive = Boolean(item.live || item.metadata?.live);
    return isLive
      ? `<span class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200"><span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Live</span>`
      : `<span class="text-[10px] font-medium px-1.5 py-0.5 rounded bg-stone-100 text-zinc-500">Sample</span>`;
  }

  function renderOversightTab(wb, isMajority) {
    const o = wb.oversight;
    const p = wb.perspective;
    const crs = o.crs_reports || [];
    const cbo = o.cbo_reports || [];
    const lettersCount = (o.letters?.committee?.length || 0) + (o.letters?.party?.length || 0);
    const filters = [
      ['all', 'All Oversight'],
      ['regulations', `Regs.gov (${o.regulations.length})`],
      ['court_cases', `CourtListener (${o.court_cases.length})`],
      ['gao_reports', `GAO (${o.gao_reports.length})`],
      ['crs_reports', `CRS (${crs.length})`],
      ['cbo_reports', `CBO (${cbo.length})`],
      ['reports_due', `Reports Due (${o.reports_due.length})`],
      ['letters', `Letter Tracker (${lettersCount})`],
    ];
    const show = (k) => state.oversightFilter === 'all' || state.oversightFilter === k;

    const statusBadgeClass = (st) => {
      if (st === 'received') return 'bg-emerald-50 text-emerald-800 border border-emerald-200';
      if (st === 'partial_response') return 'bg-blue-50 text-blue-800 border border-blue-200';
      if (st === 'overdue') return 'bg-red-100 text-red-900 border border-red-300';
      return 'bg-amber-50 text-amber-900 border border-amber-200';
    };

    return `
      <div class="space-y-6">
        <div class="flex flex-wrap items-center gap-2">
          ${filters.map(([k, label]) => `
            <button data-set-feed="${esc(k)}" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer ${state.oversightFilter === k ? 'bg-zinc-900 text-white' : 'bg-white border border-stone-200 text-zinc-600 hover:text-zinc-900 hover:border-stone-300'}">${esc(label)}</button>
          `).join('')}
        </div>

        ${show('letters') ? `
          <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
            <div class="px-5 py-4 border-b border-stone-200 bg-stone-50/70">
              <h2 class="text-base font-semibold text-zinc-900">Oversight Letter Tracker</h2>
              <p class="text-xs text-zinc-600 mt-0.5">Registers letters requesting agency information, due dates, and whether/when responses arrive — separating official full-committee letters (<code class="font-mono">house</code>) from ${esc(p.party_name)} correspondence (<code class="font-mono">${esc(p.party_store)}</code>).</p>
            </div>
            <div class="divide-y divide-stone-100">
              ${(o.letters.party.length === 0 && o.letters.committee.length === 0) ? `
                <div class="p-6 text-xs text-zinc-600 space-y-1">
                  <div class="font-semibold text-zinc-800">No 120th Congress oversight letters logged yet</div>
                  <p>Official bipartisan and full-committee letters record in the <code class="font-mono">house</code> store; ${esc(p.party_name)} oversight letters and response tracking stay isolated in <code class="font-mono">${esc(p.party_store)}</code>.</p>
                </div>
              ` : ''}
              ${(o.letters.party || []).map((l) => `
                <div class="p-5 ${isMajority ? 'bg-blue-50/30' : 'bg-red-50/30'}">
                  <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="space-y-1">
                      <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded ${isMajority ? 'bg-blue-200/80 text-blue-950' : 'bg-red-200/80 text-red-950'}">${esc(p.party_store)} · ${isMajority ? 'Majority Letter' : 'Minority Letter'}</span>
                        <span class="text-xs text-zinc-500">${esc(l.recipient_agency)}</span>
                      </div>
                      <h3 class="text-sm font-semibold text-zinc-900">${esc(l.subject)}</h3>
                      <p class="text-xs text-zinc-600">${esc(l.summary)}</p>
                      <div class="text-[11px] text-zinc-500 pt-1"><strong>To:</strong> ${esc(l.recipient)} · <strong>Signatories:</strong> ${esc((l.signatories || []).join(', '))}</div>
                    </div>
                    <div class="shrink-0 text-right space-y-1">
                      <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold ${statusBadgeClass(l.response_status)}">${esc(titleCase(l.response_status))}</span>
                      <div class="text-[11px] font-mono text-zinc-500">Sent: ${esc(l.sent_on || 'Draft')}${l.due_on ? ` · Due: ${esc(l.due_on)}` : ''}</div>
                      ${l.responded_on ? `<div class="text-[11px] font-mono text-emerald-700">Response: ${esc(l.responded_on)}</div>` : ''}
                    </div>
                  </div>
                </div>
              `).join('')}
              ${(o.letters.committee || []).map((l) => `
                <div class="p-5">
                  <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="space-y-1">
                      <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-stone-200 text-zinc-800">house · ${l.bipartisan ? 'Bipartisan Committee Letter' : 'Full Committee Letter'}</span>
                        <span class="text-xs text-zinc-500">${esc(l.recipient_agency)}</span>
                      </div>
                      <h3 class="text-sm font-semibold text-zinc-900">${esc(l.subject)}</h3>
                      <p class="text-xs text-zinc-600">${esc(l.summary)}</p>
                      <div class="text-[11px] text-zinc-500 pt-1"><strong>To:</strong> ${esc(l.recipient)} · <strong>Signatories:</strong> ${esc((l.signatories || []).join(', '))}</div>
                    </div>
                    <div class="shrink-0 text-right space-y-1">
                      <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold ${statusBadgeClass(l.response_status)}">${esc(titleCase(l.response_status))}</span>
                      <div class="text-[11px] font-mono text-zinc-500">Sent: ${esc(l.sent_on)}${l.due_on ? ` · Due: ${esc(l.due_on)}` : ''}</div>
                    </div>
                  </div>
                </div>
              `).join('')}
            </div>
          </section>
        ` : ''}

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          ${show('regulations') ? `
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
              <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                <div><h3 class="text-sm font-semibold text-zinc-900">Regs.gov / Federal Register Feed</h3><p class="text-[11px] text-zinc-500">Proposed &amp; final rules in committee jurisdiction</p></div>
                <span class="text-[11px] font-mono text-zinc-500">federalregister.gov</span>
              </div>
              <div class="divide-y divide-stone-100">
                ${o.regulations.map((r) => `
                  <div class="p-4 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <div class="flex items-center gap-1.5"><span class="font-mono text-xs font-semibold text-zinc-800">${esc(r.external_id)}</span>${liveBadge(r)}</div>
                      <div class="flex items-center gap-1.5">
                        ${r.metadata?.significant ? `<span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200">Significant</span>` : ''}
                        ${r.metadata?.cra_window ? `<span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-purple-50 text-purple-800 border border-purple-200">CRA Lookback</span>` : ''}
                        <span class="text-[10px] font-semibold uppercase px-2 py-0.5 rounded bg-stone-100 text-zinc-700">${esc((r.status || '').replace(/_/g, ' '))}</span>
                      </div>
                    </div>
                    <div class="text-sm font-semibold text-zinc-900">${r.url ? `<a href="${esc(r.url)}" target="_blank" rel="noopener" class="hover:underline">${esc(r.title)}</a>` : esc(r.title)}</div>
                    <div class="text-xs text-zinc-500">${esc(r.agency_or_court)}</div>
                    <p class="text-xs text-zinc-600 leading-relaxed">${esc(r.summary)}</p>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                      <span class="font-mono text-zinc-500">Published: ${esc(r.item_date)}${r.due_date ? ` · Comments close: ${esc(r.due_date)}` : ''}</span>
                      <div class="flex items-center gap-3">
                        ${r.metadata?.regulations_gov_url ? `<a href="${esc(r.metadata.regulations_gov_url)}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">Regulations.gov ↗</a>` : ''}
                        ${r.metadata?.federal_register_url ? `<a href="${esc(r.metadata.federal_register_url)}" target="_blank" rel="noopener" class="font-medium text-zinc-600 hover:text-zinc-900 hover:underline">Federal Register ↗</a>` : ''}
                      </div>
                    </div>
                  </div>
                `).join('')}
              </div>
            </section>
          ` : ''}

          ${show('court_cases') ? `
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
              <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                <div><h3 class="text-sm font-semibold text-zinc-900">CourtListener Case Feed</h3><p class="text-[11px] text-zinc-500">Federal litigation affecting committee statutes</p></div>
                <span class="text-[11px] font-mono text-zinc-500">courtlistener.com</span>
              </div>
              <div class="divide-y divide-stone-100">
                ${o.court_cases.map((c) => `
                  <div class="p-4 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <div class="flex items-center gap-1.5"><span class="font-mono text-xs font-semibold text-zinc-800">${esc(c.external_id)}</span>${liveBadge(c)}</div>
                      <span class="text-[10px] font-semibold uppercase px-2 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200">${esc((c.status || '').replace(/_/g, ' '))}</span>
                    </div>
                    <div class="text-sm font-semibold text-zinc-900">${c.url ? `<a href="${esc(c.url)}" target="_blank" rel="noopener" class="hover:underline">${esc(c.title)}</a>` : esc(c.title)}</div>
                    <div class="text-xs text-zinc-500">${esc(c.agency_or_court)}</div>
                    <p class="text-xs text-zinc-600 leading-relaxed">${esc(c.summary)}</p>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                      <span class="text-zinc-500"><strong>Jurisdiction:</strong> ${esc(c.jurisdiction_citation)} · Filed: <span class="font-mono">${esc(c.item_date)}</span></span>
                      ${c.url ? `<a href="${esc(c.url)}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">CourtListener ↗</a>` : ''}
                    </div>
                  </div>
                `).join('')}
              </div>
            </section>
          ` : ''}

          ${show('reports_due') ? `
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
              <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                <div><h3 class="text-sm font-semibold text-zinc-900">Statutory Reports Due</h3><p class="text-[11px] text-zinc-500">Mandated executive branch reports owed to the committee</p></div>
                <span class="text-[11px] font-mono text-zinc-500">statutory-reports</span>
              </div>
              <div class="divide-y divide-stone-100">
                ${o.reports_due.length === 0 ? `<div class="p-5 text-xs text-zinc-500">Mandated executive branch reporting deadlines populate from the Clerk’s <em>Reports to Be Made to Congress</em> (H. Doc. 119-4) once ingested for this committee.</div>` : o.reports_due.map((r) => `
                  <div class="p-4 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <div class="flex items-center gap-1.5"><span class="font-mono text-xs text-zinc-700">${esc(r.external_id)}</span><span class="text-[10px] font-medium px-1.5 py-0.5 rounded bg-stone-100 text-zinc-500">Scenario</span></div>
                      <span class="text-[10px] font-semibold uppercase px-2 py-0.5 rounded ${r.status === 'overdue' ? 'bg-red-100 text-red-900 border border-red-300' : 'bg-amber-50 text-amber-900 border border-amber-200'}">${esc((r.status || '').replace(/_/g, ' '))}</span>
                    </div>
                    <div class="text-sm font-semibold text-zinc-900">${esc(r.title)}</div>
                    <div class="text-xs text-zinc-500">${esc(r.agency_or_court)}</div>
                    <p class="text-xs text-zinc-600">${esc(r.summary)}</p>
                    <div class="text-[11px] font-mono text-zinc-500 pt-1">Due: ${esc(r.due_date)} · Frequency: ${esc(r.metadata?.frequency || 'Mandated')}</div>
                  </div>
                `).join('')}
              </div>
            </section>
          ` : ''}

          ${show('gao_reports') ? `
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
              <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                <div><h3 class="text-sm font-semibold text-zinc-900">GAO Reports in Jurisdiction</h3><p class="text-[11px] text-zinc-500">Audits &amp; recommendations mapped to committee scope</p></div>
                <span class="text-[11px] font-mono text-zinc-500">gao.gov</span>
              </div>
              <div class="divide-y divide-stone-100">
                ${o.gao_reports.length === 0 ? `<div class="p-5 text-xs text-zinc-500">No recent GAO reports matched this committee’s jurisdiction keywords in the latest RSS feed.</div>` : o.gao_reports.map((g) => `
                  <div class="p-4 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <div class="flex items-center gap-1.5"><span class="font-mono text-xs font-semibold text-zinc-800">${esc(g.external_id)}</span>${liveBadge(g)}</div>
                      ${g.metadata?.open_recommendations
                        ? `<span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">${g.metadata.open_recommendations} Open Recs (${g.metadata.priority_recommendations || 0} Priority)</span>`
                        : (g.metadata?.matched_keywords?.length ? `<span class="text-[10px] font-medium px-2 py-0.5 rounded bg-stone-100 text-zinc-600">Matched: ${esc(g.metadata.matched_keywords.slice(0, 2).join(', '))}</span>` : '')}
                    </div>
                    <div class="text-sm font-semibold text-zinc-900">${g.url ? `<a href="${esc(g.url)}" target="_blank" rel="noopener" class="hover:underline">${esc(g.title)}</a>` : esc(g.title)}</div>
                    <p class="text-xs text-zinc-600 leading-relaxed">${esc(g.summary)}</p>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                      <span class="font-mono text-zinc-500">Issued: ${esc(g.item_date)} · ${esc(g.jurisdiction_citation)}</span>
                      ${g.url ? `<a href="${esc(g.url)}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">GAO Report ↗</a>` : ''}
                    </div>
                  </div>
                `).join('')}
              </div>
            </section>
          ` : ''}

          ${show('crs_reports') ? `
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
              <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                <div><h3 class="text-sm font-semibold text-zinc-900">CRS Reports in Jurisdiction</h3><p class="text-[11px] text-zinc-500">Congressional Research Service reports, In Focus &amp; Legal Sidebars</p></div>
                <span class="text-[11px] font-mono text-zinc-500">congress.gov / crs</span>
              </div>
              <div class="divide-y divide-stone-100">
                ${crs.length === 0 ? `<div class="p-5 text-xs text-zinc-500">No recent CRS reports matched this committee's keywords yet.</div>` : crs.map((item) => `
                  <div class="p-4 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <div class="flex items-center gap-1.5"><span class="font-mono text-xs font-semibold text-zinc-800">${esc(item.external_id)}</span>${liveBadge(item)}</div>
                      <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200">${esc(item.metadata?.product_type || 'CRS Report')}</span>
                    </div>
                    <div class="text-sm font-semibold text-zinc-900">${item.url ? `<a href="${esc(item.url)}" target="_blank" rel="noopener" class="hover:underline">${esc(item.title)}</a>` : esc(item.title)}</div>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                      <span class="font-mono text-zinc-500">Updated: ${esc(item.item_date)}${item.metadata?.matched_keywords?.length ? ` · Matched: ${esc(item.metadata.matched_keywords.slice(0, 2).join(', '))}` : ''}</span>
                      <div class="flex items-center gap-3">
                        ${item.metadata?.congress_gov_url ? `<a href="${esc(item.metadata.congress_gov_url)}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">Congress.gov ↗</a>` : ''}
                        ${item.metadata?.everycrsreport_url ? `<a href="${esc(item.metadata.everycrsreport_url)}" target="_blank" rel="noopener" class="font-medium text-zinc-600 hover:text-zinc-900 hover:underline">EveryCRSReport ↗</a>` : ''}
                      </div>
                    </div>
                  </div>
                `).join('')}
              </div>
            </section>
          ` : ''}

          ${show('cbo_reports') ? `
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
              <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                <div><h3 class="text-sm font-semibold text-zinc-900">CBO Reports &amp; Cost Estimates</h3><p class="text-[11px] text-zinc-500">Congressional Budget Office analyses &amp; bill scores</p></div>
                <span class="text-[11px] font-mono text-zinc-500">cbo.gov</span>
              </div>
              <div class="divide-y divide-stone-100">
                ${cbo.length === 0 ? `<div class="p-5 text-xs text-zinc-500">No recent CBO publications matched this committee's keywords yet.</div>` : cbo.map((item) => `
                  <div class="p-4 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <div class="flex items-center gap-1.5"><span class="font-mono text-xs font-semibold text-zinc-800">${esc(item.external_id)}</span>${liveBadge(item)}</div>
                      <span class="text-[10px] font-semibold px-2 py-0.5 rounded ${item.status === 'cost_estimate' ? 'bg-teal-50 text-teal-800 border border-teal-200' : 'bg-stone-100 text-zinc-700'}">${esc(item.metadata?.publication_type || 'CBO Analysis')}</span>
                    </div>
                    <div class="text-sm font-semibold text-zinc-900">${item.url ? `<a href="${esc(item.url)}" target="_blank" rel="noopener" class="hover:underline">${esc(item.title)}</a>` : esc(item.title)}</div>
                    ${item.summary ? `<p class="text-xs text-zinc-600 leading-relaxed">${esc(item.summary)}</p>` : ''}
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                      <span class="font-mono text-zinc-500">Published: ${esc(item.item_date)} · ${esc(item.jurisdiction_citation)}</span>
                      ${item.url ? `<a href="${esc(item.url)}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">CBO.gov ↗</a>` : ''}
                    </div>
                  </div>
                `).join('')}
              </div>
            </section>
          ` : ''}
        </div>
      </div>
    `;
  }

  function renderKnowledgeTab(wb, isMajority) {
    const p = wb.perspective;
    const q = state.knowledgeSearch.trim().toLowerCase();
    const match = (x) => !q || `${x.title || ''} ${x.summary || ''} ${x.body || ''}`.toLowerCase().includes(q);
    const partyMemos = (wb.knowledge_base.party_memos || []).filter(match);
    const inst = (wb.knowledge_base.institutional || []).filter(match);

    return `
      <div class="space-y-6">
        <div class="bg-white rounded-xl border border-stone-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div>
            <h2 class="text-base font-semibold text-zinc-900">Committee Knowledge Base</h2>
            <p class="text-xs text-zinc-600 mt-0.5">Shared institutional rules and precedents (<code class="font-mono">house</code>) alongside ${esc(p.party_name)} organizing playbooks (<code class="font-mono">${esc(p.party_store)}</code>).</p>
          </div>
          <div class="w-full sm:w-72">
            <input id="kb-search" type="search" value="${esc(state.knowledgeSearch)}" placeholder="Search rules, memos, precedents..." class="w-full rounded-lg border border-stone-300 bg-stone-50 px-3 py-1.5 text-sm focus:bg-white focus:border-zinc-900 focus:outline-none" />
          </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <section class="space-y-4">
            <div class="flex items-center justify-between">
              <h3 class="text-sm font-semibold text-zinc-900">${isMajority ? 'Majority Playbooks & Transition Memos' : 'Minority Playbooks & Continuity Memos'}</h3>
              <span class="text-[11px] font-mono px-2 py-0.5 rounded ${isMajority ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-red-50 text-red-800 border border-red-200'}">${esc(p.party_store)} only</span>
            </div>
            ${partyMemos.map((m) => `
              <article class="rounded-xl border p-5 space-y-3 ${isMajority ? 'bg-blue-50/40 border-blue-200' : 'bg-red-50/40 border-red-200'}">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded ${isMajority ? 'bg-blue-200/80 text-blue-950' : 'bg-red-200/80 text-red-950'}">${esc(m.category)}</span>
                  <span class="text-[11px] font-mono text-zinc-500">event: ${esc((m.basis_event_id || '').slice(0, 8))}</span>
                </div>
                <h4 class="text-base font-semibold text-zinc-900">${esc(m.title)}</h4>
                <p class="text-xs font-medium text-zinc-700">${esc(m.summary)}</p>
                <div class="text-xs text-zinc-700 whitespace-pre-line leading-relaxed pt-2 border-t border-black/5">${esc(m.body)}</div>
                <div class="flex flex-wrap gap-1.5 pt-1">${(m.tags || []).map((t) => `<span class="text-[11px] px-2 py-0.5 rounded bg-white/80 border border-black/10 text-zinc-700">${esc(t)}</span>`).join('')}</div>
              </article>
            `).join('')}
          </section>

          <section class="space-y-4">
            <div class="flex items-center justify-between">
              <h3 class="text-sm font-semibold text-zinc-900">Shared Institutional Rules &amp; Precedents</h3>
              <span class="text-[11px] font-mono px-2 py-0.5 rounded bg-stone-100 text-zinc-700 border border-stone-200">house · public</span>
            </div>
            ${inst.map((e) => `
              <article class="bg-white rounded-xl border border-stone-200 p-5 space-y-3 shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-stone-100 text-zinc-700">${esc(e.category)}</span>
                  ${e.citation ? `<span class="text-[11px] font-mono text-zinc-500">${esc(e.citation)}</span>` : ''}
                </div>
                <h4 class="text-base font-semibold text-zinc-900">${esc(e.title)}</h4>
                <p class="text-xs font-medium text-zinc-700">${esc(e.summary)}</p>
                <div class="text-xs text-zinc-600 whitespace-pre-line leading-relaxed pt-2 border-t border-stone-100">${esc(e.body)}</div>
                <div class="flex flex-wrap gap-1.5 pt-1">${(e.tags || []).map((t) => `<span class="text-[11px] px-2 py-0.5 rounded bg-stone-100 text-zinc-700">${esc(t)}</span>`).join('')}</div>
              </article>
            `).join('')}
          </section>
        </div>
      </div>
    `;
  }

  function renderFooter() {
    return `
      <footer class="border-t border-stone-200 bg-white mt-auto">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500">
          <div>
            POPVOX Foundation · Apache 2.0 Reference Architecture · Real 119th House record, 2026 election results, and live public oversight feeds (Federal Register, CourtListener, GAO, CRS &amp; CBO) · Zero fictional data.
          </div>
          <div class="flex items-center gap-4">
            <span>Read-only public explorer · No login · Zero data retained</span>
            <a href="${REPO_URL}" target="_blank" rel="noopener" class="font-medium text-zinc-700 hover:text-zinc-900 underline">GitHub Source ↗</a>
          </div>
        </div>
      </footer>
    `;
  }

  function renderWorkbench() {
    const isMajority = state.view === 'D';
    const allCommittees = state.overview?.data || [];
    const wb = state.workbench;

    if (state.error || !wb) {
      return `
        <div class="max-w-4xl mx-auto px-4 py-12 w-full">
          <div class="rounded-xl border border-amber-300 bg-amber-50 p-6 text-sm text-amber-950">
            <h2 class="font-semibold text-base">Unable to load committee workbench</h2>
            <p class="mt-2">${esc(state.error || 'Committee snapshot not found.')}</p>
            <button data-go-directory="1" class="mt-4 text-xs font-semibold underline cursor-pointer">Return to Committee Directory</button>
          </div>
        </div>
      `;
    }

    const c = wb.committee;
    const p = wb.perspective;
    const r = wb.roster;
    const o = wb.oversight;
    const v = wb.ledger_verification;
    const oversightCount =
      o.regulations.length +
      o.court_cases.length +
      o.reports_due.length +
      o.gao_reports.length +
      (o.crs_reports?.length || 0) +
      (o.cbo_reports?.length || 0) +
      o.letters.committee.length +
      o.letters.party.length;
    const hearingCount = wb.hearings.published.length + wb.hearings.party_drafts.length;
    const kbCount = wb.knowledge_base.institutional.length + wb.knowledge_base.party_memos.length;

    const tabs = [
      ['overview', 'Actions & Subcommittees', wb.subcommittees.length],
      ['roster', 'Rosters & Seniority', r.summary.total_119],
      ['jurisdiction', 'Rule X Jurisdiction', wb.jurisdiction.length],
      ['hearings', 'Hearings & Witnesses', hearingCount],
      ['oversight', 'Oversight Hub', oversightCount],
      ['knowledge', 'Knowledge Base', kbCount],
    ];

    let tabHtml = '';
    if (state.tab === 'overview') tabHtml = renderOverviewTab(wb, isMajority);
    else if (state.tab === 'roster') tabHtml = renderRosterTab(wb, isMajority);
    else if (state.tab === 'jurisdiction') tabHtml = renderJurisdictionTab(wb);
    else if (state.tab === 'hearings') tabHtml = renderHearingsTab(wb, isMajority);
    else if (state.tab === 'oversight') tabHtml = renderOversightTab(wb, isMajority);
    else if (state.tab === 'knowledge') tabHtml = renderKnowledgeTab(wb, isMajority);

    return `
      <header class="bg-white border-b border-stone-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div class="flex flex-wrap items-center justify-between gap-4 py-3.5">
            <div class="flex flex-wrap items-center gap-3">
              <button data-go-directory="1" class="flex items-center gap-2.5 group cursor-pointer text-left">
                <div class="w-8 h-8 rounded-lg bg-zinc-900 text-white flex items-center justify-center font-semibold text-xs tracking-tight">120</div>
                <div class="hidden sm:block">
                  <div class="text-[10px] font-semibold uppercase tracking-wider text-zinc-500">POPVOX Foundation · Institutional AI</div>
                  <div class="text-sm font-semibold text-zinc-900 group-hover:underline leading-tight">Committee Workbench</div>
                </div>
              </button>
              <span class="text-stone-300 hidden sm:inline">/</span>
              <div class="flex items-center gap-2">
                <select id="committee-switcher" class="max-w-[260px] sm:max-w-[340px] rounded-lg border border-stone-300 bg-stone-50 px-3 py-1.5 text-sm font-medium text-zinc-900 focus:border-zinc-900 focus:bg-white focus:outline-none cursor-pointer">
                  ${allCommittees.map((item) => `<option value="${esc(item.id)}" ${item.id === state.committeeId ? 'selected' : ''}>${esc(item.id)} — ${esc(item.name)}</option>`).join('')}
                </select>
                <button data-go-directory="1" class="hidden md:inline-flex items-center px-2.5 py-1.5 rounded-lg border border-stone-200 text-xs font-medium text-zinc-600 hover:bg-stone-100 hover:text-zinc-900 transition cursor-pointer">All ${allCommittees.length}</button>
              </div>
            </div>
            <div class="inline-flex items-center rounded-lg border border-stone-200 bg-stone-100 p-1">
              <button data-set-view="D" class="px-3 py-1.5 text-xs font-semibold rounded-md transition cursor-pointer ${isMajority ? 'bg-blue-700 text-white shadow-xs' : 'text-zinc-600 hover:text-zinc-900'}">D · Majority (Chair)</button>
              <button data-set-view="R" class="px-3 py-1.5 text-xs font-semibold rounded-md transition cursor-pointer ${!isMajority ? 'bg-red-700 text-white shadow-xs' : 'text-zinc-600 hover:text-zinc-900'}">R · Minority (Ranking Member)</button>
            </div>
          </div>
        </div>
      </header>

      <div class="${isMajority ? 'bg-blue-950 text-blue-50' : 'bg-red-950 text-red-50'} border-b border-black/10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
          <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <span class="font-semibold tracking-wide uppercase text-[11px] px-2 py-0.5 rounded ${isMajority ? 'bg-blue-800 text-blue-100' : 'bg-red-800 text-red-100'}">${esc(p.role_label)}</span>
            <span class="opacity-90">Public Read-Only Explorer · No Login · Zero Data Retention</span>
          </div>
          <div class="flex flex-wrap items-center gap-x-4 gap-y-1 font-mono text-[11px]">
            <span>Stores: <strong>house</strong> + <strong>${esc(p.party_store)}</strong> <span class="opacity-70">(${esc(p.inaccessible_store)} excluded)</span></span>
            ${v?.house?.ok && v?.party?.ok ? `<span class="inline-flex items-center gap-1 text-emerald-300"><span>●</span>Ledger verified (${v.house.checked} house · ${v.party.checked} ${esc(p.party_store)})</span>` : ''}
          </div>
        </div>
      </div>

      <section class="bg-white border-b border-stone-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
          <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 pb-5">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-stone-100 text-zinc-700 border border-stone-200">${esc(c.id)}</span>
                <span class="text-xs text-zinc-500">${esc(titleCase(c.kind))} Committee · 120th Congress Organizing</span>
                ${c.url ? `<a href="${esc(c.url)}" target="_blank" rel="noopener" class="text-xs text-zinc-500 hover:text-zinc-900 underline">Official House Site ↗</a>` : ''}
              </div>
              <h1 class="mt-2 text-2xl sm:text-3xl font-semibold text-zinc-900 tracking-tight">${esc(c.name)}</h1>
              <p class="mt-2 text-sm text-zinc-600 max-w-3xl leading-relaxed">${esc(p.authority_summary)}</p>
            </div>
            <div class="grid grid-cols-3 gap-2.5 shrink-0">
              <div class="rounded-lg border border-stone-200 bg-stone-50 px-3.5 py-2.5 text-center">
                <div class="text-lg font-semibold text-zinc-900 tabular-nums">${wb.subcommittees.length}</div>
                <div class="text-[11px] text-zinc-500">Subcommittees</div>
              </div>
              <div class="rounded-lg border border-blue-200/80 bg-blue-50/50 px-3.5 py-2.5 text-center">
                <div class="text-lg font-semibold text-blue-900 tabular-nums">${r.summary.d_returning}<span class="text-xs font-normal text-blue-700">/${r.summary.d_119}</span></div>
                <div class="text-[11px] text-blue-800">D Returning</div>
              </div>
              <div class="rounded-lg border border-red-200/80 bg-red-50/50 px-3.5 py-2.5 text-center">
                <div class="text-lg font-semibold text-red-900 tabular-nums">${r.summary.r_returning}<span class="text-xs font-normal text-red-700">/${r.summary.r_119}</span></div>
                <div class="text-[11px] text-red-800">R Returning</div>
              </div>
            </div>
          </div>

          <nav class="-mb-px flex gap-1 overflow-x-auto" aria-label="Committee tools">
            ${tabs.map(([id, label, count]) => {
              const active = state.tab === id;
              return `
                <button data-set-tab="${esc(id)}" class="whitespace-nowrap px-3.5 py-2.5 text-sm font-medium border-b-2 transition inline-flex items-center gap-2 cursor-pointer ${active ? (isMajority ? 'border-blue-700 text-blue-900' : 'border-red-700 text-red-900') : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-stone-300'}">
                  <span>${esc(label)}</span>
                  <span class="text-[11px] font-mono px-1.5 py-0.5 rounded-full ${active ? 'bg-stone-200/80 text-zinc-900' : 'bg-stone-100 text-zinc-500'}">${count}</span>
                </button>
              `;
            }).join('')}
          </nav>
        </div>
      </section>

      <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-7">
        ${tabHtml}
      </main>
      ${renderFooter()}
    `;
  }

  function render() {
    const root = document.getElementById('app');
    root.innerHTML = state.page === 'directory' ? renderDirectory() : renderWorkbench();
    bindEvents();
  }

  function bindEvents() {
    document.querySelectorAll('[data-set-view]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const next = btn.getAttribute('data-set-view');
        if (next && next !== state.view) {
          state.view = next;
          syncUrl();
          loadData();
        }
      });
    });

    document.querySelectorAll('[data-set-tab]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.tab = normalizeTab(btn.getAttribute('data-set-tab'));
        syncUrl();
        render();
      });
    });

    document.querySelectorAll('[data-set-feed]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.oversightFilter = btn.getAttribute('data-set-feed') || 'all';
        syncUrl();
        render();
      });
    });

    document.querySelectorAll('[data-go-directory]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.page = 'directory';
        syncUrl();
        render();
      });
    });

    document.querySelectorAll('[data-open-committee]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.committeeId = btn.getAttribute('data-open-committee');
        state.view = btn.getAttribute('data-open-view') || state.view;
        state.page = 'workbench';
        syncUrl();
        loadData();
      });
    });

    const switcher = document.getElementById('committee-switcher');
    if (switcher) {
      switcher.addEventListener('change', (e) => {
        state.committeeId = e.target.value;
        syncUrl();
        loadData();
      });
    }

    const bindInput = (id, key) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('input', (e) => {
        state[key] = e.target.value;
        const pos = e.target.selectionStart;
        render();
        const nextEl = document.getElementById(id);
        if (nextEl) {
          nextEl.focus();
          nextEl.setSelectionRange(pos, pos);
        }
      });
    };
    bindInput('dir-search', 'directorySearch');
    bindInput('jur-search', 'jurisdictionSearch');
    bindInput('wit-search', 'witnessSearch');
    bindInput('kb-search', 'knowledgeSearch');
  }

  readRouteFromUrl();
  syncUrl();
  loadData();
})();

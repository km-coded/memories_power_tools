(function () {
    'use strict';

    var UNKNOWN = '__unknown__';
    var TABS = [['overview', 'Overview'], ['gear', 'Equipment'], ['stats', 'Statistics']];
    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    var DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    /** Tiny DOM helper. Everything user-derived goes through textContent (EXIF strings are untrusted). */
    function h(tag, props, children) {
        var e = document.createElement(tag);
        Object.keys(props || {}).forEach(function (k) {
            var v = props[k];
            if (v === null || v === undefined || v === false) { return; }
            if (k === 'class') { e.className = v; }
            else if (k === 'text') { e.textContent = v; }
            else if (k.indexOf('on') === 0 && typeof v === 'function') { e.addEventListener(k.slice(2), v); }
            else { e.setAttribute(k, v === true ? '' : v); }
        });
        [].concat(children === undefined ? [] : children).forEach(function (c) {
            if (c === null || c === undefined || c === false) { return; }
            e.append(c.nodeType ? c : document.createTextNode(String(c)));
        });
        return e;
    }

    var fmtInt = function (n) { return Number(n).toLocaleString(); };
    var fmtPct = function (x) { return (x * 100).toFixed(x < 0.1 ? 1 : 0) + '%'; };
    var fmtMm = function (v) { return v === null || v === undefined ? '–' : (Math.round(v * 10) / 10) + ' mm'; };
    var dash = function (v, suffix) { return v === null || v === undefined ? '–' : v + (suffix || ''); };

    function init() {
        var root = document.getElementById('mpt-root');
        if (!root) { return; }
        var urlAnalytics = root.dataset.urlAnalytics;
        var version = root.dataset.version || '';
        var token = (document.head && document.head.dataset.requesttoken) || '';

        var state = {
            tab: 'overview',
            filters: { body: '', lens: '', year: '', scope: 'timeline' },
            equiv: false,
            data: null,
            error: null,
            loading: false,
        };

        function load(refresh) {
            var p = new URLSearchParams();
            ['body', 'lens', 'year', 'scope'].forEach(function (k) {
                if (state.filters[k]) { p.set(k, state.filters[k]); }
            });
            if (refresh) { p.set('refresh', '1'); }
            state.loading = true;
            state.error = null;
            render();

            fetch(urlAnalytics + '?' + p.toString(), {
                credentials: 'same-origin',
                headers: { requesttoken: token, Accept: 'application/json' },
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (body) {
                    if (!r.ok) { throw new Error(body.message || ('HTTP ' + r.status)); }
                    return body;
                });
            }).then(function (data) {
                state.data = data;
            }).catch(function (e) {
                state.error = e.message || String(e);
            }).then(function () {
                state.loading = false;
                render();
            });
        }

        function setFilter(key, value) {
            state.filters[key] = value;
            load(false);
        }

        // ---------- building blocks ----------

        function card(title, hint, body, extra) {
            return h('section', { class: 'mpt-card' + (extra ? ' ' + extra : '') }, [
                h('header', { class: 'mpt-card-head' }, [
                    h('h2', { text: title }),
                    hint ? h('span', { class: 'mpt-hint', text: hint }) : null,
                ]),
                body,
            ]);
        }

        function kpi(label, value, sub) {
            return h('div', { class: 'mpt-kpi' }, [
                h('div', { class: 'mpt-kpi-value', text: value }),
                h('div', { class: 'mpt-kpi-label', text: label }),
                sub ? h('div', { class: 'mpt-kpi-sub', text: sub }) : null,
            ]);
        }

        function barChart(items, tall) {
            if (!items || !items.length) { return h('p', { class: 'mpt-empty', text: 'No data.' }); }
            var max = Math.max.apply(null, items.map(function (i) { return i.count; })) || 1;
            var wrap = h('div', { class: 'mpt-bars' + (tall ? ' mpt-bars-tall' : '') });
            wrap.style.setProperty('--n', String(items.length));
            items.forEach(function (it) {
                var fill = h('div', { class: 'mpt-bar-fill' });
                fill.style.height = (it.count / max * 100) + '%';
                wrap.append(h('div', { class: 'mpt-bar', title: it.label + ': ' + fmtInt(it.count) }, [
                    h('div', { class: 'mpt-bar-track' }, fill),
                    h('div', { class: 'mpt-bar-label', text: it.label }),
                ]));
            });
            return wrap;
        }

        function hbars(rows, onClick) {
            if (!rows.length) { return h('p', { class: 'mpt-empty', text: 'No data.' }); }
            var max = Math.max.apply(null, rows.map(function (r) { return r.count; })) || 1;
            return h('div', { class: 'mpt-hbars' }, rows.map(function (r) {
                var fill = h('div', { class: 'mpt-hbar-fill' });
                fill.style.width = (r.count / max * 100) + '%';
                return h('div', { class: 'mpt-hbar' + (onClick ? ' mpt-clickable' : ''), onclick: onClick ? function () { onClick(r); } : null }, [
                    h('div', { class: 'mpt-hbar-name', text: r.name, title: r.name }),
                    h('div', { class: 'mpt-hbar-track' }, fill),
                    h('div', { class: 'mpt-hbar-count', text: fmtInt(r.count) + (r.share !== undefined ? ' · ' + fmtPct(r.share) : '') }),
                ]);
            }));
        }

        function select(label, value, options, onChange) {
            var sel = h('select', { 'aria-label': label, onchange: function (e) { onChange(e.target.value); } },
                options.map(function (o) {
                    var opt = h('option', { value: o[0], text: o[1] });
                    if (o[0] === value) { opt.selected = true; }
                    return opt;
                }));
            sel.disabled = state.loading;
            return h('label', { class: 'mpt-field' }, [h('span', { text: label }), sel]);
        }

        // ---------- sections ----------

        function renderFilters() {
            var g = state.data ? state.data.gear : { bodies: [], lenses: [], years: [] };
            var bodyOpts = [['', 'All bodies']].concat(g.bodies.map(function (b) { return [b.key, b.name + ' (' + fmtInt(b.count) + ')']; }));
            var lensOpts = [['', 'All lenses']].concat(g.lenses.map(function (l) { return [l.key, l.name + ' (' + fmtInt(l.count) + ')']; }));
            var yearOpts = [['', 'All years']].concat(g.years.slice().reverse().map(function (y) { return [String(y.year), String(y.year)]; }));
            var scopeOpts = [['timeline', 'Memories timeline folder(s)'], ['all', 'All my files']];

            return h('div', { class: 'mpt-filters' }, [
                select('Body', state.filters.body, bodyOpts, function (v) { setFilter('body', v); }),
                select('Lens', state.filters.lens, lensOpts, function (v) { setFilter('lens', v); }),
                select('Year', state.filters.year, yearOpts, function (v) { setFilter('year', v); }),
                select('Scope', state.filters.scope, scopeOpts, function (v) { setFilter('scope', v); }),
                h('button', { class: 'mpt-btn', type: 'button', onclick: function () { load(true); }, text: 'Refresh' }),
                (state.filters.body || state.filters.lens || state.filters.year)
                    ? h('button', {
                        class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Clear filters',
                        onclick: function () { state.filters.body = ''; state.filters.lens = ''; state.filters.year = ''; load(false); },
                    })
                    : null,
            ]);
        }

        function renderMeta() {
            if (!state.data) { return null; }
            var m = state.data.meta;
            var scope = m.scope.mode === 'all' ? 'all files' : 'timeline: ' + m.scope.paths.join(', ');
            var when = new Date(m.generated_at).toLocaleTimeString();
            return h('p', { class: 'mpt-meta', text:
                fmtInt(m.analyzed) + ' photos with EXIF analysed (' + scope + ')' +
                (m.skipped_no_exif ? ' · ' + fmtInt(m.skipped_no_exif) + ' without EXIF skipped' : '') +
                ' · ' + (m.cached ? 'cached ' : 'computed ') + when +
                (m.cached ? '' : ' in ' + m.duration_ms + ' ms') });
        }

        function showStatsFor(kind, key) {
            state.filters[kind] = key;
            state.tab = 'stats';
            load(false);
        }

        function renderOverview() {
            var d = state.data, s = d.stats, sum = s.summary, g = d.gear;
            var realBodies = g.bodies.filter(function (b) { return b.key !== UNKNOWN; });
            var realLenses = g.lenses.filter(function (l) { return l.key !== UNKNOWN; });
            var filtered = state.filters.body || state.filters.lens || state.filters.year;

            var kpis = h('div', { class: 'mpt-kpis' }, [
                kpi('Photos', fmtInt(s.total), filtered ? 'matching filters' : 'with EXIF'),
                kpi('Period', sum.first ? sum.first.slice(0, 4) + '–' + sum.last.slice(0, 4) : '–', sum.first ? sum.first + ' → ' + sum.last : null),
                kpi('Bodies', String(realBodies.length)),
                kpi('Lenses', String(realLenses.length), g.unknown_lens ? fmtInt(g.unknown_lens) + ' without lens info' : null),
                kpi('Median focal length', dash(sum.median_focal, ' mm'), sum.median_focal35 !== null ? '35mm-equiv. ' + sum.median_focal35 + ' mm' : null),
                kpi('Favourite focal length', dash(sum.favorite_focal, ' mm')),
                kpi('Median aperture', dash(sum.median_aperture)),
                kpi('Median ISO', dash(sum.median_iso)),
                kpi('Median shutter', dash(sum.median_shutter)),
                kpi('Typical light', sum.median_ev === null ? '–' : 'EV ' + sum.median_ev, 'scene brightness @ ISO 100'),
            ]);

            return h('div', { class: 'mpt-stack' }, [
                kpis,
                h('div', { class: 'mpt-two' }, [
                    card('Top bodies', 'click for statistics', hbars(g.bodies.slice(0, 6).map(function (b) { return { key: b.key, name: b.name, count: b.count, share: b.share }; }),
                        function (r) { showStatsFor('body', r.key); })),
                    card('Top lenses', 'click for statistics', hbars(g.lenses.slice(0, 6).map(function (l) { return { key: l.key, name: l.name, count: l.count, share: l.share }; }),
                        function (r) { showStatsFor('lens', r.key); })),
                ]),
                card('Photos per year', null, barChart(s.years)),
            ]);
        }

        function gearCard(kind, e) {
            var related = e.related.map(function (r) {
                return h('span', { class: 'mpt-chip', title: r.name, text: r.name + ' · ' + fmtInt(r.count) });
            });
            var facts = [];
            if (e.first) { facts.push(e.first + ' → ' + e.last); }
            if (e.focal_min !== null) { facts.push('focal ' + (e.focal_min === e.focal_max ? fmtMm(e.focal_min) : fmtMm(e.focal_min) + ' – ' + fmtMm(e.focal_max))); }
            if (e.aperture_widest !== null) { facts.push('widest used f/' + e.aperture_widest); }
            if (e.median_iso !== null) { facts.push('median ISO ' + e.median_iso); }

            return h('article', { class: 'mpt-gear' }, [
                h('div', { class: 'mpt-gear-head' }, [
                    h('h3', { text: e.name, title: e.name }),
                    h('span', { class: 'mpt-gear-count', text: fmtInt(e.count) + ' · ' + fmtPct(e.share) }),
                ]),
                h('div', { class: 'mpt-hbar-track' }, (function () {
                    var f = h('div', { class: 'mpt-hbar-fill' });
                    f.style.width = Math.min(100, e.share * 100) + '%';
                    return f;
                })()),
                h('p', { class: 'mpt-facts', text: facts.join(' · ') }),
                related.length ? h('div', { class: 'mpt-chips' }, [h('span', { class: 'mpt-chips-label', text: kind === 'body' ? 'Lenses:' : 'Bodies:' })].concat(related)) : null,
                e.years.length > 1 ? barChart(e.years.map(function (y) { return { label: String(y.year), count: y.count }; })) : null,
                h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Show statistics', onclick: function () { showStatsFor(kind, e.key); } }),
            ]);
        }

        function renderGear() {
            var g = state.data.gear;
            return h('div', { class: 'mpt-stack' }, [
                h('p', { class: 'mpt-meta', text: 'Equipment lists always cover the whole scope; they ignore the body/lens/year filters.' }),
                card('Bodies', fmtInt(g.bodies.length) + ' found', h('div', { class: 'mpt-gear-grid' }, g.bodies.map(function (b) { return gearCard('body', b); }))),
                card('Lenses', fmtInt(g.lenses.length) + ' found', h('div', { class: 'mpt-gear-grid' }, g.lenses.map(function (l) { return gearCard('lens', l); }))),
            ]);
        }

        function coverageHint(s, key) {
            return s.total ? fmtInt(s.coverage[key]) + ' of ' + fmtInt(s.total) + ' photos' : null;
        }

        function topList(items) {
            return hbars(items.map(function (i) { return { name: i.value + ' mm', count: i.count }; }));
        }

        function renderStats() {
            var s = state.data.stats;
            if (!s.total) { return h('p', { class: 'mpt-empty', text: 'No photos match the current filters.' }); }

            var focalToggle = h('div', { class: 'mpt-seg' }, [
                h('button', { type: 'button', class: state.equiv ? '' : 'active', text: 'Actual', onclick: function () { state.equiv = false; render(); } }),
                h('button', { type: 'button', class: state.equiv ? 'active' : '', text: '35mm equiv.', onclick: function () { state.equiv = true; render(); } }),
            ]);
            var focalBars = state.equiv ? s.focal35 : s.focal;
            var focalTop = state.equiv ? s.top_focal35 : s.top_focal;

            var hours = s.hour.map(function (c, i) { return { label: String(i).padStart(2, '0'), count: c }; });
            var days = s.weekday.map(function (c, i) { return { label: DAYS[i], count: c }; });
            var months = s.month.map(function (c, i) { return { label: MONTHS[i], count: c }; });

            return h('div', { class: 'mpt-stack' }, [
                card('Focal length', coverageHint(s, state.equiv ? 'focal35' : 'focal'), h('div', {}, [focalToggle, barChart(focalBars, true)])),
                card('Most used focal lengths', 'rounded to full mm', topList(focalTop)),
                h('div', { class: 'mpt-two' }, [
                    card('Aperture', coverageHint(s, 'aperture'), barChart(s.aperture, true)),
                    card('ISO', coverageHint(s, 'iso'), barChart(s.iso, true)),
                ]),
                h('div', { class: 'mpt-two' }, [
                    card('Shutter speed', coverageHint(s, 'shutter'), barChart(s.shutter, true)),
                    card('Light conditions', 'EV @ ISO 100 · ' + (coverageHint(s, 'ev') || ''), barChart(s.ev, true)),
                ]),
                h('div', { class: 'mpt-two' }, [
                    card('Time of day', 'camera local time', barChart(hours)),
                    card('Weekday', null, barChart(days)),
                ]),
                h('div', { class: 'mpt-two' }, [
                    card('Month', null, barChart(months)),
                    card('Per year', null, barChart(s.years)),
                ]),
            ]);
        }

        // ---------- main render ----------

        function render() {
            var content;
            if (state.error) {
                content = h('div', { class: 'mpt-notice mpt-notice-error' }, [h('strong', { text: 'Could not load analytics' }), h('p', { text: state.error })]);
            } else if (!state.data) {
                content = h('p', { class: 'mpt-empty', text: 'Analysing your library…' });
            } else if (!state.data.meta.analyzed) {
                content = h('div', { class: 'mpt-notice' }, [
                    h('strong', { text: 'No photos with EXIF data found' }),
                    h('p', { text: 'Make sure Memories has indexed your library. If your photos live outside the Memories timeline folder, switch the scope to "All my files".' }),
                ]);
            } else if (state.tab === 'gear') {
                content = renderGear();
            } else if (state.tab === 'stats') {
                content = renderStats();
            } else {
                content = renderOverview();
            }

            var tabs = h('nav', { class: 'mpt-tabs', role: 'tablist' }, TABS.map(function (t) {
                return h('button', {
                    type: 'button', role: 'tab', class: 'mpt-tab' + (state.tab === t[0] ? ' active' : ''),
                    'aria-selected': state.tab === t[0] ? 'true' : 'false', text: t[1],
                    onclick: function () { state.tab = t[0]; render(); },
                });
            }));

            var nodes = [
                h('h1', { text: 'Memories Power Tools' }),
                h('p', { class: 'subtitle', text: 'Equipment analytics & photography statistics' + (version ? ' · v' + version : '') }),
                renderFilters(),
                renderMeta(),
                tabs,
                state.loading && state.data ? h('div', { class: 'mpt-loading', text: 'Updating…' }) : null,
                h('div', { class: 'mpt-content' + (state.loading ? ' mpt-dim' : '') }, content),
            ].filter(Boolean); // replaceChildren(null) would render the text "null"
            root.replaceChildren.apply(root, nodes);
        }

        render();
        load(false);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

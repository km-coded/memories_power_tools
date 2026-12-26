(function () {
    'use strict';

    var UNKNOWN = '__unknown__';
    var TABS = [['overview', 'Overview'], ['gear', 'Equipment'], ['stats', 'Statistics'], ['photos', 'Photos'], ['settings', 'Settings']];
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
        var urlSettings = root.dataset.urlSettings;
        var urlDiagnostics = root.dataset.urlDiagnostics;
        var urlGrouping = root.dataset.urlGrouping;
        var urlExifIndex = root.dataset.urlExifindex;
        var urlLensFix = root.dataset.urlLensfix;
        var urlPhotoFix = root.dataset.urlPhotofix;
        var urlPhotoFixRemove = root.dataset.urlPhotofixRemove;
        var urlLensfun = root.dataset.urlLensfun;
        var urlFolders = root.dataset.urlFolders;
        var urlPhotos = root.dataset.urlPhotos;
        var urlPreview = root.dataset.urlPreview;
        var urlFile = root.dataset.urlFile;
        var memoriesBase = (root.dataset.urlMemories || '').replace(/\/+$/, '');

        var state = {
            tab: 'overview',
            filters: { make: '', model: '', lens: '', year: '', scope: 'timeline' },
            equiv: false,
            data: null,
            error: null,
            loading: false,
            settings: null,
            draft: null,
            saved: false,
            savingSettings: false,
            settingsError: null,
            diag: null,
            diagLoading: false,
            diagError: null,
            drill: null,
            folder: '',
            folderSuggest: null,
            selecting: false,
            selected: {},
            meta: null,
            lensfunStatus: null,
            group: { q: '', loading: false, error: null, data: null },
            exifIdx: { loading: false, error: null, data: null },
            lensFix: { rules: [], editing: null, name: '', bodyOnly: false, saving: false, error: null },
            photoSort: 'desc',
            photos: { items: [], total: null, key: null, next: 0, done: false, loading: false, error: null, seq: 0 },
            gridEl: null, statusEl: null, moreEl: null, sentinelEl: null, io: null, lb: null,
        };

        function request(url, init) {
            var opts = Object.assign({ credentials: 'same-origin' }, init || {});
            opts.headers = Object.assign({ requesttoken: token, Accept: 'application/json' }, opts.headers || {});
            return fetch(url, opts).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (body) {
                    if (!r.ok) { throw new Error(body.message || ('HTTP ' + r.status)); }
                    return body;
                });
            });
        }

        function loadSettings() {
            request(urlSettings).then(function (st) {
                state.settings = st;
                state.draft = Object.assign({}, st);
            }).catch(function (e) {
                state.settingsError = e.message || String(e);
            }).then(render);
        }

        function saveSettings() {
            var d = state.draft;
            state.savingSettings = true;
            state.saved = false;
            state.settingsError = null;
            render();
            request(urlSettings, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    mergeOlympusOm: !!d.mergeOlympusOm,
                    excludeSmartphones: !!d.excludeSmartphones,
                    excludeActionCams: !!d.excludeActionCams,
                    lightboxInfo: d.lightboxInfo || 'below',
                    infoFields: d.infoFields || [],
                    openWith: d.openWith || 'files',
                    memoriesLink: d.memoriesLink || '',
                    memoriesRoot: d.memoriesRoot || '',
                    rawMode: d.rawMode || 'separate',
                    editedMode: d.editedMode || 'off',
                    includeShared: d.includeShared !== false,
                    useExifIndex: d.useExifIndex !== false,
                    metaButtonAlways: !!d.metaButtonAlways,
                }),
            }).then(function (st) {
                var before = state.settings || {};
                if (before.mergeOlympusOm !== st.mergeOlympusOm || before.excludeSmartphones !== st.excludeSmartphones
                    || before.excludeActionCams !== st.excludeActionCams
                    || before.rawMode !== st.rawMode || before.editedMode !== st.editedMode
                    || before.includeShared !== st.includeShared || before.useExifIndex !== st.useExifIndex
                    || before.metaButtonAlways !== st.metaButtonAlways) {
                    state.photos.key = null;
                }
                state.settings = st;
                state.draft = Object.assign({}, st);
                state.saved = true;
                // make/model keys may have changed (Olympus merge), so drop equipment filters
                var f = state.filters;
                f.make = ''; f.model = ''; f.lens = '';
                load(false);
            }).catch(function (e) {
                state.settingsError = e.message || String(e);
            }).then(function () {
                state.savingSettings = false;
                render();
            });
        }

        function loadExifIndex() {
            var e = state.exifIdx;
            e.loading = true;
            e.error = null;
            render();
            request(urlExifIndex).then(function (d) {
                e.data = d;
            }).catch(function (err) {
                e.error = err.message || String(err);
            }).then(function () {
                e.loading = false;
                render();
            });
        }

        // ---------- lens corrections ----------

        function loadLensFix() {
            request(urlLensFix).then(function (d) {
                state.lensFix.rules = d.rules || [];
            }).catch(function () {
                state.lensFix.rules = [];
            }).then(render);
        }

        /** After a change the names in the statistics are different: reload everything that shows lens names. */
        function lensFixChanged(res) {
            var fx = state.lensFix;
            fx.rules = res.rules || [];
            fx.editing = null;
            fx.error = null;
            fx.saving = false;
            state.photos.key = null;
            load(false);
        }

        function saveLensFixes(items, name, folder, make, model) {
            var fx = state.lensFix;
            fx.saving = true;
            fx.error = null;
            render();
            var chain = Promise.resolve(null);
            items.forEach(function (it) {
                chain = chain.then(function () {
                    return request(urlLensFix, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ lens: it.match, name: name, folder: it.folder || folder, make: it.make === undefined ? make : it.make, model: it.model === undefined ? model : it.model }),
                    });
                });
            });
            chain.then(lensFixChanged).catch(function (e) {
                fx.saving = false;
                fx.error = e.message || String(e);
                render();
            });
        }

        function removeLensFixes(rules) {
            var fx = state.lensFix;
            fx.saving = true;
            render();
            var chain = Promise.resolve(null);
            rules.forEach(function (r) {
                chain = chain.then(function () { return request(urlLensFix + '/' + encodeURIComponent(r.id), { method: 'DELETE' }); });
            });
            chain.then(lensFixChanged).catch(function (e) {
                fx.saving = false;
                fx.error = e.message || String(e);
                render();
            });
        }

        function ruleScope(r) {
            return r.make === '*' ? 'any body' : (r.make + (r.model !== '*' ? ' ' + r.model : ''));
        }

        function lensFixEditor(e, rulesHere) {
            var fx = state.lensFix;
            var folder = fx.folder || '';
            var input = h('input', {
                type: 'text', class: 'mpt-input', spellcheck: 'false',
                oninput: function (ev) { fx.name = ev.target.value; },
                onkeydown: function (ev) { if (ev.key === 'Enter') { apply(); } },
            });
            input.value = fx.name;
            var folderInput = h('input', {
                type: 'text', class: 'mpt-input', spellcheck: 'false', placeholder: 'e.g. Konzerte/Astro',
                oninput: function (ev) { fx.folder = ev.target.value.trim(); },
            });
            folderInput.value = folder;
            fx.folder = folder;

            function apply() {
                var name = (fx.name || '').trim();
                var fld = (fx.folder || '').trim();
                if (!name) { fx.error = 'Enter the correct lens name.'; render(); return; }
                if (!fld) { fx.error = 'Enter the folder the correction applies to (e.g. Konzerte/Astro).'; render(); return; }
                saveLensFixes([{ match: e.key, folder: fld }], name, fld, '*', '*');
            }

            return h('div', { class: 'mpt-fix' }, [
                h('label', { class: 'mpt-field mpt-field-wide' }, [h('span', { text: 'Folder (this and sub-folders)' }), folderInput]),
                h('label', { class: 'mpt-field mpt-field-wide' }, [h('span', { text: 'Correct name for "' + e.key + '" in this folder' }), input]),
                h('p', { class: 'mpt-meta', text: 'Only the photos in this folder change. Other folders keep the detected name.' }),
                fx.error ? h('p', { class: 'mpt-error-text', text: fx.error }) : null,
                h('div', { class: 'mpt-btn-row' }, [
                    h('button', { class: 'mpt-btn mpt-btn-primary', type: 'button', text: fx.saving ? 'Saving…' : 'Save', onclick: apply }),
                    h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Cancel', onclick: function () { fx.editing = null; fx.error = null; render(); } }),
                ]),
            ]);
        }

        function lensFixCard() {
            var rules = state.lensFix.rules;
            var body = rules.length
                ? h('table', { class: 'mpt-table' }, [
                    h('thead', {}, h('tr', {}, ['Folder', 'Detected as', 'Shown as', 'Body', ''].map(function (t) { return h('th', { text: t }); }))),
                    h('tbody', {}, rules.map(function (r) {
                        return h('tr', {}, [
                            h('td', { text: r.folder === '*' ? 'everywhere (old rule)' : r.folder }),
                            h('td', { text: r.match }),
                            h('td', { text: r.name }),
                            h('td', { text: ruleScope(r) }),
                            h('td', {}, h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Remove', onclick: function () { removeLensFixes([r]); } })),
                        ]);
                    })),
                ])
                : h('p', { class: 'mpt-empty', text: 'No corrections yet. In the Equipment tab, use "Correct name" on a lens whose name is wrong.' });
            return card('Lens corrections', 'wrongly identified lenses', h('div', {}, [
                h('p', { class: 'mpt-meta', text: 'A correction applies to the photos of one folder (and its sub-folders) only. Example: the lens detected as "Sony FE 28-200mm" in Konzerte/Astro is really the Tamron 28-200mm. The photo files are not changed.' }),
                body,
            ]));
        }

        function runGrouping() {
            var g = state.group;
            var q = (g.q || '').trim();
            g.data = null;
            if (q.length < 2) { g.error = 'Enter at least 2 characters of a file name, for example SAM_9677.'; render(); return; }
            g.loading = true;
            g.error = null;
            render();
            request(urlGrouping + '?q=' + encodeURIComponent(q) + '&scope=' + encodeURIComponent(state.filters.scope)).then(function (d) {
                g.data = d;
            }).catch(function (e) {
                g.error = e.message || String(e);
            }).then(function () {
                g.loading = false;
                render();
            });
        }

        function runDiagnostics() {
            state.diagLoading = true;
            state.diag = null;
            state.diagError = null;
            render();
            request(urlDiagnostics + '?scope=' + encodeURIComponent(state.filters.scope)).then(function (d) {
                state.diag = d;
            }).catch(function (e) {
                state.diagError = e.message || String(e);
            }).then(function () {
                state.diagLoading = false;
                render();
            });
        }

        function load(refresh) {
            var p = new URLSearchParams();
            ['make', 'model', 'lens', 'year', 'scope'].forEach(function (k) {
                if (state.filters[k]) { p.set(k, state.filters[k]); }
            });
            if (state.folder) { p.set('folder', state.folder); }
            if (refresh) { p.set('refresh', '1'); }
            state.loading = true;
            state.error = null;
            render();

            request(urlAnalytics + '?' + p.toString()).then(function (data) {
                state.data = data;
            }).catch(function (e) {
                state.error = e.message || String(e);
            }).then(function () {
                state.loading = false;
                render();
                if (state.tab === 'photos' && state.data) { ensurePhotos(); }
            });
        }

        // ---------- make -> model -> lens cascade (derived from what occurs together in the photos) ----------

        /** Flat list of {mk, md, ln} leaves of the tree sent by the server. */
        function leaves() {
            var out = [];
            if (!state.data) { return out; }
            state.data.gear.makes.forEach(function (mk) {
                mk.models.forEach(function (md) {
                    md.lenses.forEach(function (ln) { out.push({ mk: mk, md: md, ln: ln }); });
                });
            });
            return out;
        }

        /** Group leaves by one dimension -> [{key,name,count}] sorted by count. */
        function aggregate(list, pick) {
            var map = {};
            list.forEach(function (l) {
                var o = pick(l);
                if (!map[o.key]) { map[o.key] = { key: o.key, name: o.name, count: 0 }; }
                map[o.key].count += l.ln.count;
            });
            return Object.keys(map).map(function (k) { return map[k]; })
                .sort(function (a, b) { return b.count - a.count || a.name.localeCompare(b.name); });
        }

        // the make list always shows every make, so switching from one make to another is one step
        function makeOptions() {
            return aggregate(leaves(), function (l) { return l.mk; });
        }
        function modelOptions() {
            var f = state.filters;
            if (!f.make) { return []; }
            return aggregate(leaves().filter(function (l) { return l.mk.key === f.make && (!f.lens || l.ln.key === f.lens); }),
                function (l) { return l.md; });
        }
        function lensOptions() {
            var f = state.filters;
            return aggregate(leaves().filter(function (l) {
                return (!f.make || l.mk.key === f.make) && (!f.model || l.md.key === f.model);
            }), function (l) { return l.ln; });
        }

        function setFilter(key, value) {
            var f = state.filters;
            f[key] = value;
            if (key === 'make') { f.model = ''; }
            if (key === 'make' || key === 'model') {
                // drop a lens that does not belong to the new selection
                var ok = lensOptions().some(function (o) { return o.key === f.lens; });
                if (!ok) { f.lens = ''; }
            }
            load(false);
        }

        // gear lists, narrowed to the current make/model/lens selection
        function visibleBodies() {
            var f = state.filters;
            var ls = leaves();
            return state.data.gear.bodies.filter(function (b) {
                if (f.make && b.make !== f.make) { return false; }
                if (f.model && b.model !== f.model) { return false; }
                if (f.lens && !ls.some(function (l) { return l.mk.key === b.make && l.md.key === b.model && l.ln.key === f.lens; })) { return false; }
                return true;
            });
        }
        function visibleLenses() {
            var analyzed = state.data.meta.analyzed || 1;
            var counts = {};
            lensOptions().forEach(function (o) { counts[o.key] = o.count; });
            return state.data.gear.lenses.filter(function (l) { return counts[l.key] !== undefined; })
                .map(function (l) {
                    return Object.assign({}, l, { count: counts[l.key], share: counts[l.key] / analyzed });
                })
                .sort(function (a, b) { return b.count - a.count; });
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

        function barChart(items, tall, onBar) {
            if (!items || !items.length) { return h('p', { class: 'mpt-empty', text: 'No data.' }); }
            var max = Math.max.apply(null, items.map(function (i) { return i.count; })) || 1;
            var wrap = h('div', { class: 'mpt-bars' + (tall ? ' mpt-bars-tall' : '') });
            wrap.style.setProperty('--n', String(items.length));
            items.forEach(function (it) {
                var fill = h('div', { class: 'mpt-bar-fill' });
                fill.style.height = (it.count / max * 100) + '%';
                wrap.append(h('div', {
                    class: 'mpt-bar' + (onBar ? ' mpt-clickable' : ''),
                    title: it.label + ': ' + fmtInt(it.count) + (onBar ? ' – click to show photos' : ''),
                    onclick: onBar ? function () { onBar(it); } : null,
                }, [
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

        function select(label, value, options, onChange, disabled) {
            var sel = h('select', { 'aria-label': label, onchange: function (e) { onChange(e.target.value); } },
                options.map(function (o) {
                    var opt = h('option', { value: o[0], text: o[1] });
                    if (o[0] === value) { opt.selected = true; }
                    return opt;
                }));
            sel.disabled = !!(state.loading || disabled);
            return h('label', { class: 'mpt-field' }, [h('span', { text: label }), sel]);
        }

        // ---------- sections ----------

        var folderTimer = null;
        function searchFolders(q) {
            clearTimeout(folderTimer);
            folderTimer = setTimeout(function () {
                request(urlFolders + '?q=' + encodeURIComponent(q) + '&scope=' + encodeURIComponent(state.filters.scope)).then(function (d) {
                    state.folderSuggest = { q: q, list: d.folders || [] };
                    render();
                }).catch(function () { state.folderSuggest = null; });
            }, 250);
        }
        function setFolder(path) {
            state.folder = path;
            state.folderSuggest = null;
            state.photos.key = null;
            load(false);
        }
        function folderFilter() {
            var sug = state.folderSuggest;
            var input = h('input', {
                type: 'text', class: 'mpt-input', spellcheck: 'false', placeholder: 'any folder',
                oninput: function (e) { searchFolders(e.target.value); },
                onkeydown: function (e) { if (e.key === 'Enter') { setFolder(e.target.value.trim()); } },
            });
            input.value = state.folder;
            var list = sug && sug.list.length ? h('div', { class: 'mpt-suggest' }, sug.list.map(function (f) {
                return h('button', { type: 'button', class: 'mpt-suggest-item', onclick: function () { setFolder(f.path); } }, [
                    h('span', { text: f.path }), h('span', { class: 'mpt-suggest-count', text: fmtInt(f.count) }),
                ]);
            })) : null;
            return h('label', { class: 'mpt-field mpt-field-wide mpt-folder-field' }, [
                h('span', { text: 'Folder (includes sub-folders)' }),
                input,
                list,
                state.folder ? h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Remove folder filter', onclick: function () { setFolder(''); } }) : null,
            ]);
        }

        function renderFilters() {
            var f = state.filters;
            var g = state.data ? state.data.gear : { years: [] };
            var opt = function (o) { return [o.key, o.name + ' (' + fmtInt(o.count) + ')']; };

            var makeOpts = [['', 'All makes']].concat(makeOptions().map(opt));
            var modelOpts = [['', f.make ? 'All models' : 'Select a make first']].concat(modelOptions().map(opt));
            var lensOpts = [['', f.make ? 'All matching lenses' : 'All lenses']].concat(lensOptions().map(opt));
            var yearOpts = [['', 'All years']].concat(g.years.slice().reverse().map(function (y) { return [String(y.year), String(y.year)]; }));
            var scopeOpts = [['timeline', 'Memories timeline folder(s)'], ['all', 'All my files']];

            return h('div', { class: 'mpt-filters' }, [
                select('Make', f.make, makeOpts, function (v) { setFilter('make', v); }),
                select('Model', f.model, modelOpts, function (v) { setFilter('model', v); }, !f.make),
                select('Lens', f.lens, lensOpts, function (v) { setFilter('lens', v); }),
                select('Year', f.year, yearOpts, function (v) { setFilter('year', v); }),
                select('Scope', f.scope, scopeOpts, function (v) { setFilter('scope', v); }),
                h('button', { class: 'mpt-btn', type: 'button', onclick: function () { load(true); }, text: 'Refresh' }),
                (f.make || f.model || f.lens || f.year)
                    ? h('button', {
                        class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Clear filters',
                        onclick: function () { f.make = ''; f.model = ''; f.lens = ''; f.year = ''; load(false); },
                    })
                    : null,
            ]);
        }

        function renderMeta() {
            if (!state.data) { return null; }
            var m = state.data.meta;
            var scope = (m.scope.mode === 'all' ? 'all files' : 'timeline: ' + m.scope.paths.join(', '))
                + (m.scope.shared ? ' + ' + m.scope.shared + ' shared/external folder' + (m.scope.shared === 1 ? '' : 's') : '');
            var when = new Date(m.generated_at).toLocaleTimeString();
            return h('p', { class: 'mpt-meta', text:
                fmtInt(m.analyzed) + ' photos with EXIF analysed (' + scope + ')' +
                (m.skipped_no_exif ? ' · ' + fmtInt(m.skipped_no_exif) + ' without EXIF skipped' : '') +
                (m.excluded && (m.excluded.smartphone || m.excluded.action)
                    ? ' · hidden by settings: ' + fmtInt(m.excluded.smartphone) + ' smartphone, ' + fmtInt(m.excluded.action) + ' action-cam photos'
                    : '') +
                ' · ' + (m.cached ? 'cached ' : 'computed ') + when +
                (m.cached ? '' : ' in ' + m.duration_ms + ' ms') });
        }

        function showStatsFor(kind, entry) {
            var f = state.filters;
            if (kind === 'body') { f.make = entry.make; f.model = entry.model; f.lens = ''; }
            else { f.make = ''; f.model = ''; f.lens = entry.key; }
            state.drill = null;
            state.tab = 'stats';
            load(false);
        }

        function showPhotosFor(kind, entry) {
            var f = state.filters;
            if (kind === 'body') { f.make = entry.make; f.model = entry.model; f.lens = ''; }
            else { f.make = ''; f.model = ''; f.lens = entry.key; }
            state.drill = null;
            state.tab = 'photos';
            load(false);
        }

        function drillInto(param, key, label, equiv) {
            state.drill = { param: param, key: key, label: label, equiv: !!equiv };
            state.tab = 'photos';
            render();
            ensurePhotos();
        }

        function filterYear(it) {
            state.filters.year = String(it.label);
            state.drill = null;
            state.tab = 'photos';
            load(false);
        }

        function renderOverview() {
            var d = state.data, s = d.stats, sum = s.summary, g = d.gear;
            var bodies = visibleBodies(), lenses = visibleLenses();
            var realBodies = bodies.filter(function (b) { return b.key !== UNKNOWN; });
            var realLenses = lenses.filter(function (l) { return l.key !== UNKNOWN; });
            var f = state.filters;
            var filtered = f.make || f.model || f.lens || f.year;
            var unknownLens = lenses.filter(function (l) { return l.key === UNKNOWN; })[0];

            var kpis = h('div', { class: 'mpt-kpis' }, [
                kpi('Photos', fmtInt(s.total), filtered ? 'matching filters' : 'with EXIF'),
                kpi('Period', sum.first ? sum.first.slice(0, 4) + '–' + sum.last.slice(0, 4) : '–', sum.first ? sum.first + ' → ' + sum.last : null),
                kpi('Bodies', String(realBodies.length)),
                kpi('Lenses', String(realLenses.length), unknownLens ? fmtInt(unknownLens.count) + ' without lens info' : null),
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
                    card('Top bodies', 'click for statistics', hbars(bodies.slice(0, 6).map(function (b) { return { entry: b, name: b.name, count: b.count, share: b.share }; }),
                        function (r) { showStatsFor('body', r.entry); })),
                    card('Top lenses', 'click for statistics', hbars(lenses.slice(0, 6).map(function (l) { return { entry: l, name: l.name, count: l.count, share: l.share }; }),
                        function (r) { showStatsFor('lens', r.entry); })),
                ]),
                card('Photos per year', 'click a year to show photos', barChart(s.years, false, filterYear)),
            ]);
        }

        function gearCard(kind, e, allowedPeers) {
            var related = e.related.filter(function (r) { return !allowedPeers || allowedPeers[r.key]; }).map(function (r) {
                return h('span', { class: 'mpt-chip', title: r.name, text: r.name + ' · ' + fmtInt(r.count) });
            });
            var facts = [];
            if (e.first) { facts.push(e.first + ' → ' + e.last); }
            if (e.focal_min !== null) { facts.push('focal ' + (e.focal_min === e.focal_max ? fmtMm(e.focal_min) : fmtMm(e.focal_min) + ' – ' + fmtMm(e.focal_max))); }
            if (e.aperture_widest !== null) { facts.push('widest used f/' + e.aperture_widest); }
            if (e.median_iso !== null) { facts.push('median ISO ' + e.median_iso); }

            var bar = h('div', { class: 'mpt-hbar-fill' });
            bar.style.width = Math.min(100, e.share * 100) + '%';

            var fx = state.lensFix;
            var canFix = kind === 'lens' && e.key !== UNKNOWN;
            var rulesHere = canFix ? fx.rules.filter(function (r) { return r.name === e.key; }) : [];

            return h('article', { class: 'mpt-gear' }, [
                h('div', { class: 'mpt-gear-head' }, [
                    h('h3', { text: e.name, title: e.name }),
                    h('span', { class: 'mpt-gear-count', text: fmtInt(e.count) + ' · ' + fmtPct(e.share) }),
                ]),
                h('div', { class: 'mpt-hbar-track' }, bar),
                h('p', { class: 'mpt-facts', text: facts.join(' · ') }),
                related.length ? h('div', { class: 'mpt-chips' }, [h('span', { class: 'mpt-chips-label', text: kind === 'body' ? 'Lenses:' : 'Bodies:' })].concat(related)) : null,
                e.years.length > 1 ? barChart(e.years.map(function (y) { return { label: String(y.year), count: y.count }; })) : null,
                h('div', { class: 'mpt-btn-row' }, [
                    h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Show statistics', onclick: function () { showStatsFor(kind, e); } }),
                    h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Show photos', onclick: function () { showPhotosFor(kind, e); } }),
                    canFix ? h('button', {
                        class: 'mpt-btn mpt-btn-ghost', type: 'button', text: rulesHere.length ? 'Edit correction' : 'Correct name',
                        onclick: function () {
                            fx.editing = fx.editing === e.key ? null : e.key;
                            fx.name = e.name;
                            fx.folder = '';
                            fx.error = null;
                            render();
                        },
                    }) : null,
                ]),
                canFix && fx.editing === e.key ? lensFixEditor(e, rulesHere) : null,
                rulesHere.length ? h('span', { class: 'mpt-chip', text: 'corrected' }) : null,
            ]);
        }

        function renderGear() {
            var f = state.filters;
            var bodies = visibleBodies(), lenses = visibleLenses();
            var bodyKeys = null;
            if (f.make || f.model) {
                bodyKeys = {};
                bodies.forEach(function (b) { bodyKeys[b.key] = true; });
            }
            var note = (f.make || f.model || f.lens)
                ? 'Showing only equipment that appears together in your photos for the current make/model/lens selection.'
                : 'Lenses are listed with the bodies they were actually used on.';
            return h('div', { class: 'mpt-stack' }, [
                h('p', { class: 'mpt-meta', text: note }),
                card('Bodies', fmtInt(bodies.length) + ' found', h('div', { class: 'mpt-gear-grid' }, bodies.map(function (b) { return gearCard('body', b, null); }))),
                card('Lenses', fmtInt(lenses.length) + ' found', h('div', { class: 'mpt-gear-grid' }, lenses.map(function (l) { return gearCard('lens', l, bodyKeys); }))),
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

            var hours = s.hour.map(function (c, i) { return { key: i, label: String(i).padStart(2, '0'), count: c }; });
            var days = s.weekday.map(function (c, i) { return { key: i, label: DAYS[i], count: c }; });
            var months = s.month.map(function (c, i) { return { key: i, label: MONTHS[i], count: c }; });

            return h('div', { class: 'mpt-stack' }, [
                card('Focal length', coverageHint(s, state.equiv ? 'focal35' : 'focal'), h('div', {}, [focalToggle, barChart(focalBars, true, function (it) { drillInto('focal', it.key, 'Focal length ' + it.label + ' mm' + (state.equiv ? ' (35mm equiv.)' : ''), state.equiv); })])),
                card('Most used focal lengths', 'rounded to full mm', topList(focalTop)),
                h('div', { class: 'mpt-two' }, [
                    card('Aperture', coverageHint(s, 'aperture'), barChart(s.aperture, true, function (it) { drillInto('aperture', it.key, 'Aperture ' + it.label); })),
                    card('ISO', coverageHint(s, 'iso'), barChart(s.iso, true, function (it) { drillInto('iso', it.key, 'ISO ' + it.label); })),
                ]),
                h('div', { class: 'mpt-two' }, [
                    card('Shutter speed', coverageHint(s, 'shutter'), barChart(s.shutter, true, function (it) { drillInto('shutter', it.key, 'Shutter ' + it.label); })),
                    card('Light conditions', 'EV @ ISO 100 · ' + (coverageHint(s, 'ev') || ''), barChart(s.ev, true, function (it) { drillInto('ev', it.key, 'Light ' + it.label); })),
                ]),
                h('div', { class: 'mpt-two' }, [
                    card('Time of day', 'camera local time', barChart(hours, false, function (it) { drillInto('hour', it.key, 'Hour ' + it.label + ':00'); })),
                    card('Weekday', null, barChart(days, false, function (it) { drillInto('weekday', it.key, it.label); })),
                ]),
                h('div', { class: 'mpt-two' }, [
                    card('Month', null, barChart(months, false, function (it) { drillInto('month', it.key, it.label); })),
                    card('Per year', 'click a year to show photos', barChart(s.years, false, filterYear)),
                ]),
            ]);
        }

        // ---------- photos (filtered grid + lightbox) ----------

        var PAGE = 60;

        function previewUrl(id, size) {
            return urlPreview + '?fileId=' + encodeURIComponent(id) + '&x=' + size + '&y=' + size + '&a=1';
        }
        function fileUrl(id) { return (urlFile || '').replace('__ID__', encodeURIComponent(id)); }

        function photoParams() {
            var p = new URLSearchParams();
            ['make', 'model', 'lens', 'year', 'scope'].forEach(function (k) {
                if (state.filters[k]) { p.set(k, state.filters[k]); }
            });
            if (state.folder) { p.set('folder', state.folder); }
            var d = state.drill;
            if (d) {
                p.set(d.param, String(d.key));
                if (d.equiv) { p.set('equiv', '1'); }
            }
            p.set('sort', state.photoSort);
            return p;
        }
        function photoKey() { return photoParams().toString(); }
        function ensurePhotos() { if (state.photos.key !== photoKey()) { loadPhotos(true); } }

        function updatePhotoStatus() {
            var ph = state.photos;
            if (state.statusEl) {
                var t;
                if (ph.error) { t = 'Could not load photos: ' + ph.error; }
                else if (ph.total === null) { t = 'Loading…'; }
                else if (ph.total === 0) { t = 'No photos match the current filters.'; }
                else { t = fmtInt(ph.items.length) + ' of ' + fmtInt(ph.total) + ' photos' + (ph.loading ? ' · loading…' : ''); }
                state.statusEl.textContent = t;
            }
            if (state.moreEl) {
                var hide = !ph.error && (ph.done || ph.total === null || ph.total === 0);
                state.moreEl.style.display = hide ? 'none' : '';
                state.moreEl.textContent = ph.error ? 'Retry' : 'Load more';
            }
        }

        function loadPhotos(reset) {
            var ph = state.photos;
            if (reset) {
                ph.seq++;
                ph.items = []; ph.total = null; ph.next = 0; ph.done = false; ph.error = null;
                ph.key = photoKey();
                if (state.gridEl) { state.gridEl.replaceChildren(); }
            } else if (ph.loading || ph.done || ph.error) {
                return;
            }
            ph.loading = true;
            var seq = ph.seq;
            var p = photoParams();
            p.set('offset', String(ph.next));
            p.set('limit', String(PAGE));
            updatePhotoStatus();

            request(urlPhotos + '?' + p.toString()).then(function (res) {
                if (seq !== ph.seq) { return; }
                ph.total = res.total;
                ph.next = res.next_offset;
                ph.done = !!res.done;
                res.items.forEach(function (it) {
                    ph.items.push(it);
                    if (state.gridEl) { state.gridEl.append(photoTile(it, ph.items.length - 1)); }
                });
            }).catch(function (e) {
                if (seq === ph.seq) { ph.error = e.message || String(e); }
            }).then(function () {
                if (seq !== ph.seq) { return; }
                ph.loading = false;
                updatePhotoStatus();
                // sentinel may still be in view after appending: re-arm the observer
                if (state.io && state.sentinelEl) {
                    state.io.unobserve(state.sentinelEl);
                    state.io.observe(state.sentinelEl);
                }
            });
        }

        function fileExt(name) {
            var m = /\.([A-Za-z0-9]{1,5})$/.exec(String(name || ''));
            return m ? m[1].toUpperCase() : '';
        }

        function photoTile(it, index) {
            var sel = !!state.selected[it.id];
            return h('button', {
                type: 'button', class: 'mpt-tile' + (sel ? ' mpt-tile-selected' : ''),
                title: it.name + (it.taken ? ' · ' + it.taken : ''),
                'aria-pressed': state.selecting ? (sel ? 'true' : 'false') : null,
                onclick: function () {
                    if (state.selecting) { toggleSelect(it); } else { openLightbox(index); }
                },
            }, [
                state.selecting ? h('span', { class: 'mpt-tile-check', text: sel ? '✓' : '' }) : null,
                h('img', { src: previewUrl(it.preview_id || it.id, 256), alt: it.name, loading: 'lazy', decoding: 'async' }),
                fileExt(it.name) ? h('span', { class: 'mpt-tile-ext', text: fileExt(it.name) }) : null,
                (it.badges && it.badges.length) ? h('span', { class: 'mpt-tile-badges' }, it.badges.map(function (b) {
                    return h('span', { class: 'mpt-tile-badge' + (b === 'EDIT' ? ' mpt-tile-badge-edit' : ''), text: b });
                })) : null,
                it.taken ? h('span', { class: 'mpt-tile-date', text: it.taken.slice(0, 10) }) : null,
            ]);
        }

        function closeLightbox() {
            if (!state.lb) { return; }
            document.removeEventListener('keydown', state.lb.onKey);
            state.lb.el.remove();
            state.lb = null;
        }

        function fill(tpl, map) {
            return Object.keys(map).reduce(function (acc, k) { return acc.split('{' + k + '}').join(map[k]); }, tpl);
        }

        /** Where "Open" leads, depending on the Settings (Files or Memories). */
        function openTarget(it) {
            var st = state.settings || {};
            if (st.openWith === 'memories') {
                // Memories addresses folders relative to its root folder, so {folder}/{path} use the relative path
                var full = String(it.path || '').split('/');
                var rel = String(it.rel !== undefined ? it.rel : it.path || '').split('/');
                var enc = function (a) { return a.map(encodeURIComponent).join('/'); };
                var tpl = st.memoriesLink || '{memories}/folders/{folder}';
                var folder = enc(rel.slice(0, -1));
                if (folder === '') { tpl = tpl.split('/{folder}').join(''); }   // photo sits directly in the root
                var noFolderId = tpl.indexOf('{folderid}') !== -1 && !it.folder_id;
                var noDayId = /\{dayid[+-]?\d*\}/.test(tpl) && !it.dayid;
                if (noFolderId || noDayId) { tpl = tpl.split('#')[0]; }          // id unknown: open the folder only
                // {dayid-10} / {dayid+3}: day id shifted by a number of days (for installs where the link day differs from the index)
                tpl = tpl.replace(/\{dayid([+-]\d+)\}/g, function (m, d) { return it.dayid ? String(it.dayid + parseInt(d, 10)) : ''; });
                var url = fill(tpl, {
                    memories: memoriesBase,
                    folder: folder,
                    path: enc(rel),
                    fullfolder: enc(full.slice(0, -1)),
                    fullpath: enc(full),
                    dayid: encodeURIComponent(it.dayid ? it.dayid : ''),
                    folderid: encodeURIComponent(it.folder_id !== undefined ? it.folder_id : ''),
                    name: encodeURIComponent(full[full.length - 1] || ''),
                    id: encodeURIComponent(it.id),
                });
                if (/^(\/|https?:\/\/)/.test(url)) { return { url: url, label: 'Open folder in Memories' }; }
            }
            return { url: fileUrl(it.id), label: 'Open in Files' };
        }

        /** One line of EXIF for the enlarged photo, fields chosen in Settings. */
        function infoLine(it) {
            var fields = (state.settings && state.settings.infoFields) || ['camera', 'lens', 'focal', 'aperture', 'shutter', 'iso'];
            var ex = it.exif || {};
            return fields.map(function (f) { return ex[f]; }).filter(Boolean).join('  ·  ');
        }

        function openLightbox(start) {
            closeLightbox();
            var ph = state.photos;
            var idx = start;
            var pos = (state.settings && state.settings.lightboxInfo) || 'below';
            var img = h('img', { class: 'mpt-lb-img', alt: '' });
            var info = h('div', { class: 'mpt-lb-info' });
            var tech = false;
            var cap = h('div', { class: 'mpt-lb-cap', title: 'Click to show / hide file and folder id', onclick: function () { tech = !tech; show(idx); } });
            var open = h('a', { class: 'mpt-btn', target: '_blank', rel: 'noopener' });
            var openRaw = h('a', { class: 'mpt-btn', target: '_blank', rel: 'noopener', text: 'Open RAW in Files' });
            var editBtn = h('button', { class: 'mpt-btn', type: 'button', text: 'Edit metadata', onclick: function () { editMetaFor([ph.items[idx]]); } });
            var stage = h('div', { class: 'mpt-lb-stage' }, pos === 'above' ? [info, img] : [img, info]);

            function show(i) {
                if (i < 0 || i >= ph.items.length) { return; }
                idx = i;
                var it = ph.items[i];
                img.setAttribute('src', previewUrl(it.preview_id || it.id, 1600));
                img.setAttribute('alt', it.name);
                var line = pos === 'off' ? '' : infoLine(it);
                info.textContent = line;
                info.style.display = line ? '' : 'none';
                cap.textContent = it.name + (it.taken ? ' · ' + it.taken : '') + ' · ' + (i + 1) + ' / ' + fmtInt(ph.total === null ? ph.items.length : ph.total)
                    + (tech ? ' · file ' + it.id + ' · folder ' + (it.folder_id || '?') : '');
                var target = openTarget(it);
                open.textContent = target.label;
                open.setAttribute('href', target.url);
                open.setAttribute('title', target.url);
                var showEdit = needsMeta(it) || (state.settings && state.settings.metaButtonAlways);
                editBtn.style.display = showEdit ? '' : 'none';
                if (it.raw_id) { openRaw.style.display = ''; openRaw.setAttribute('href', fileUrl(it.raw_id)); }
                else { openRaw.style.display = 'none'; }
                if (i >= ph.items.length - 4) { loadPhotos(false); }
            }
            function onKey(e) {
                if (e.key === 'Escape') { closeLightbox(); }
                else if (e.key === 'ArrowRight') { show(idx + 1); }
                else if (e.key === 'ArrowLeft') { show(idx - 1); }
            }

            var el = h('div', {
                class: 'mpt-lb', role: 'dialog', 'aria-modal': 'true',
                onclick: function (e) { if (e.target === el) { closeLightbox(); } },
            }, [
                h('button', { class: 'mpt-lb-btn mpt-lb-close', type: 'button', 'aria-label': 'Close', text: '×', onclick: closeLightbox }),
                h('button', { class: 'mpt-lb-btn mpt-lb-prev', type: 'button', 'aria-label': 'Previous', text: '‹', onclick: function () { show(idx - 1); } }),
                h('button', { class: 'mpt-lb-btn mpt-lb-next', type: 'button', 'aria-label': 'Next', text: '›', onclick: function () { show(idx + 1); } }),
                stage,
                h('div', { class: 'mpt-lb-bar' }, [cap, open, openRaw, editBtn]),
            ]);
            state.lb = { el: el, onKey: onKey };
            document.addEventListener('keydown', onKey);
            document.body.append(el);
            show(start);
        }

        function toggleSelect(it) {
            if (state.selected[it.id]) { delete state.selected[it.id]; } else { state.selected[it.id] = it; }
            render();
        }
        function selectedIds() { return Object.keys(state.selected).map(Number); }

        /** Metadata editing is offered when the lens or the camera of the photo is unknown (or always, if set). */
        function needsMeta(it) {
            var ex = it.exif || {};
            return !ex.lens || !ex.camera;
        }

        function editMetaFor(items) {
            closeLightbox();
            var first = items[0] || {};
            var ex = first.exif || {};
            var single = items.length === 1;
            // values the file already holds are shown and kept; empty fields change nothing
            var fileFocal = single && first.focal_raw ? first.focal_raw : null;
            var fileAp = single && first.aperture_raw ? first.aperture_raw : null;
            state.meta = {
                ids: items.map(function (x) { return x.id; }),
                count: items.length,
                lens: single && ex.lens ? ex.lens : '',
                focalMin: fileFocal ? String(Math.round(fileFocal * 10) / 10) : '',
                focalMax: '',
                aperture: fileAp ? String(fileAp) : '',
                fileNote: [ex.lens ? 'lens ' + ex.lens : null, fileFocal ? Math.round(fileFocal * 10) / 10 + ' mm' : null, fileAp ? 'f/' + fileAp : null].filter(Boolean).join(' · '),
                error: null, saving: false, suggest: [],
            };
            render();
        }

        function lensfunSearch(q) {
            clearTimeout(state.meta && state.meta.timer);
            if (!state.meta) { return; }
            state.meta.timer = setTimeout(function () {
                request(urlLensfun + '?q=' + encodeURIComponent(q)).then(function (d) {
                    state.lensfunStatus = d.status || null;
                    if (state.meta) { state.meta.suggest = d.lenses || []; fillSuggest(); }
                }).catch(function () {});
            }, 250);
        }

        /** Refills only the suggestion list: a full re-render would replace the input and lose its focus. */
        function fillSuggest() {
            var m = state.meta;
            if (!m || !m.box) { return; }
            m.box.replaceChildren.apply(m.box, (m.suggest || []).map(function (s) {
                return h('button', { type: 'button', class: 'mpt-suggest-item', onclick: function () { pickSuggestion(s); } }, [
                    h('span', { text: s.name }),
                    h('span', { class: 'mpt-suggest-count', text: (s.fmin === s.fmax ? s.fmin + ' mm' : s.fmin + '–' + s.fmax + ' mm') + (s.amin ? ' · f/' + s.amin : '') }),
                ]);
            }));
        }

        function pickSuggestion(s) {
            var m = state.meta;
            m.lens = s.name;
            m.focalMin = s.fmin ? String(s.fmin) : '';
            m.focalMax = s.fmax ? String(s.fmax) : '';
            m.aperture = s.amin ? String(s.amin) : '';
            m.suggest = [];
            render();
        }

        function saveMeta() {
            var m = state.meta;
            var fmin = parseFloat(m.focalMin || '0') || 0, fmax = parseFloat(m.focalMax || m.focalMin || '0') || 0;
            var ap = parseFloat(m.aperture || '0') || 0;
            if (!m.lens.trim() && fmin === 0 && ap === 0) { m.error = 'Enter a lens name, a focal length or an aperture.'; render(); return; }
            m.saving = true; m.error = null; render();
            request(urlPhotoFix, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ ids: m.ids, lens: m.lens.trim(), focal_min: fmin, focal_max: fmax, aperture: ap }),
            }).then(function () {
                state.meta = null;
                state.selected = {};
                state.selecting = false;
                state.photos.key = null;
                load(false);
            }).catch(function (e) {
                m.saving = false; m.error = e.message || String(e); render();
            });
        }

        function removeMeta() {
            var m = state.meta;
            m.saving = true; render();
            request(urlPhotoFixRemove, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ ids: m.ids }),
            }).then(function () {
                state.meta = null; state.photos.key = null; load(false);
            }).catch(function (e) {
                m.saving = false; m.error = e.message || String(e); render();
            });
        }

        function metaDialog() {
            var m = state.meta;
            if (!m) { return null; }
            var lensIn = h('input', { type: 'text', class: 'mpt-input', spellcheck: 'false', placeholder: 'optional, e.g. Tamron 28-200',
                oninput: function (e) { m.lens = e.target.value; lensfunSearch(e.target.value); } });
            lensIn.value = m.lens;
            function num(key, label, placeholder) {
                var i = h('input', { type: 'text', class: 'mpt-input', inputmode: 'decimal', placeholder: placeholder,
                    oninput: function (e) { m[key] = e.target.value; } });
                i.value = m[key];
                return h('label', { class: 'mpt-field' }, [h('span', { text: label }), i]);
            }
            var sugg = h('div', { class: 'mpt-suggest mpt-suggest-box' });
            m.box = sugg;
            fillSuggest();
            var lfNote = state.lensfunStatus && !state.lensfunStatus.available
                ? 'Lensfun database not loaded yet: run occ memories_power_tools:lensfun:update to get name suggestions.' : null;
            return h('div', { class: 'mpt-lb mpt-meta-dialog', role: 'dialog', 'aria-modal': 'true',
                onclick: function (e) { if (e.target === this) { state.meta = null; render(); } } }, [
                h('div', { class: 'mpt-meta-box' }, [
                    h('h2', { text: m.count === 1 ? 'Edit metadata' : 'Edit metadata for ' + m.count + ' photos' }),
                    h('p', { class: 'mpt-meta', text: 'Only these photos change. Values are shown in statistics, filters and the viewer; the files are not modified.' }),
                    h('label', { class: 'mpt-field mpt-field-wide' }, [h('span', { text: 'Lens (name from Lensfun)' }), lensIn]),
                    sugg,
                    lfNote ? h('p', { class: 'mpt-meta', text: lfNote }) : null,
                    h('div', { class: 'mpt-filters' }, [
                        num('focalMin', 'Focal length from (mm)', 'e.g. 24'),
                        num('focalMax', 'to (mm, zoom only)', 'e.g. 200'),
                        num('aperture', 'Aperture (f)', 'e.g. 3.5'),
                    ]),
                    m.error ? h('p', { class: 'mpt-error-text', text: m.error }) : null,
                    h('div', { class: 'mpt-btn-row' }, [
                        h('button', { class: 'mpt-btn mpt-btn-primary', type: 'button', text: m.saving ? 'Saving…' : 'Save', onclick: saveMeta }),
                        h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Remove correction', onclick: removeMeta }),
                        h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Cancel', onclick: function () { state.meta = null; render(); } }),
                    ]),
                ]),
            ]);
        }

        function setSort(sort) {
            state.photoSort = sort;
            render();
            ensurePhotos();
        }

        function renderPhotos() {
            var ph = state.photos;
            var d = state.drill;
            var tools = h('div', { class: 'mpt-photo-tools' }, [
                d ? h('span', { class: 'mpt-chip mpt-chip-drill' }, [
                    d.label + ' ',
                    h('button', { type: 'button', class: 'mpt-chip-x', 'aria-label': 'Remove', text: '×', onclick: function () { state.drill = null; render(); ensurePhotos(); } }),
                ]) : null,
                h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: state.selecting ? 'Done selecting' : 'Select photos', onclick: function () {
                    state.selecting = !state.selecting; if (!state.selecting) { state.selected = {}; } render(); } }),
                state.selecting ? h('button', { class: 'mpt-btn mpt-btn-primary', type: 'button', text: 'Edit metadata (' + selectedIds().length + ')',
                    onclick: function () { var its = Object.keys(state.selected).map(function (k) { return state.selected[k]; }); if (its.length) { editMetaFor(its); } } }) : null,
                h('div', { class: 'mpt-seg' }, [
                    h('button', { type: 'button', class: state.photoSort === 'desc' ? 'active' : '', text: 'Newest first', onclick: function () { setSort('desc'); } }),
                    h('button', { type: 'button', class: state.photoSort === 'asc' ? 'active' : '', text: 'Oldest first', onclick: function () { setSort('asc'); } }),
                ]),
            ]);
            var status = h('p', { class: 'mpt-meta' });
            var grid = h('div', { class: 'mpt-photo-grid' });
            var more = h('button', { class: 'mpt-btn', type: 'button', text: 'Load more', onclick: function () { ph.error = null; loadPhotos(false); } });
            var sentinel = h('div', { class: 'mpt-sentinel' });
            state.statusEl = status; state.gridEl = grid; state.moreEl = more; state.sentinelEl = sentinel;

            ph.items.forEach(function (it, i) { grid.append(photoTile(it, i)); });

            if (typeof IntersectionObserver !== 'undefined') {
                if (state.io) { state.io.disconnect(); }
                state.io = new IntersectionObserver(function (entries) {
                    if (entries.some(function (en) { return en.isIntersecting; })) { loadPhotos(false); }
                }, { rootMargin: '800px' });
                state.io.observe(sentinel);
            }
            updatePhotoStatus();
            return h('div', { class: 'mpt-stack' }, [tools, status, grid, more, sentinel]);
        }

        // ---------- settings ----------

        function checkbox(label, hint, key) {
            var input = h('input', {
                type: 'checkbox', id: 'mpt-' + key,
                onchange: function (e) { state.draft[key] = e.target.checked; state.saved = false; },
            });
            input.checked = !!state.draft[key];
            return h('label', { class: 'mpt-setting', for: 'mpt-' + key }, [
                input,
                h('span', {}, [h('strong', { text: label }), hint ? h('small', { text: hint }) : null]),
            ]);
        }

        function renderDiagnostics() {
            if (state.diagLoading) { return h('p', { class: 'mpt-empty', text: 'Scanning EXIF fields…' }); }
            if (state.diagError) { return h('div', { class: 'mpt-notice mpt-notice-error' }, [h('p', { text: state.diagError })]); }
            if (!state.diag) { return null; }
            var d = state.diag;
            return h('div', { class: 'mpt-stack' }, [
                h('p', { class: 'mpt-meta', text: fmtInt(d.scanned) + ' photos scanned, ' + fmtInt(d.with_index || 0) + ' with EXIF index data' + (d.truncated ? ' (limit reached, partial)' : '') }),
            ].concat(d.makes.map(function (m) {
                var keyRows = m.lens_keys.length
                    ? h('table', { class: 'mpt-table' }, [
                        h('thead', {}, h('tr', {}, [h('th', { text: 'EXIF key' }), h('th', { text: 'Photos' }), h('th', { text: 'Sample values' })])),
                        h('tbody', {}, m.lens_keys.map(function (k) {
                            return h('tr', {}, [
                                h('td', { text: k.key }),
                                h('td', { text: fmtInt(k.count) }),
                                h('td', { text: k.samples.join('  |  ') }),
                            ]);
                        })),
                    ])
                    : h('p', { class: 'mpt-empty', text: 'No lens-related key at all in the stored EXIF of these photos.' });
                var examples = (m.examples && m.examples.length)
                    ? h('div', {}, [
                        h('p', { class: 'mpt-meta', text: 'Examples of photos without a recognised lens (what Memories and the EXIF index contain for them):' }),
                        h('table', { class: 'mpt-table' }, [
                            h('thead', {}, h('tr', {}, ['ID', 'Path', 'Memories LensModel', 'EXIF index data'].map(function (t) { return h('th', { text: t }); }))),
                            h('tbody', {}, m.examples.map(function (x) {
                                return h('tr', {}, [
                                    h('td', { text: String(x.id) }),
                                    h('td', { text: x.path }),
                                    h('td', { text: x.memories_lens || '–' }),
                                    h('td', { text: x.index || '–' }),
                                ]);
                            })),
                        ]),
                    ])
                    : null;
                return card(m.make, fmtInt(m.photos) + ' photos · lens found ' + fmtInt(m.recognized) + ' · missing ' + fmtInt(m.missing), h('div', {}, [
                    examples,
                    keyRows,
                    h('details', { class: 'mpt-details' }, [
                        h('summary', { text: 'All stored EXIF keys (top ' + m.top_keys.length + ')' }),
                        h('p', { class: 'mpt-keys', text: m.top_keys.map(function (k) { return k.key + ' (' + fmtInt(k.count) + ')'; }).join(', ') }),
                    ]),
                ]));
            })));
        }

        function draftSelect(label, key, options) {
            var sel = h('select', { 'aria-label': label, onchange: function (e) { state.draft[key] = e.target.value; state.saved = false; } },
                options.map(function (o) {
                    var opt = h('option', { value: o[0], text: o[1] });
                    if (o[0] === state.draft[key]) { opt.selected = true; }
                    return opt;
                }));
            return h('label', { class: 'mpt-field' }, [h('span', { text: label }), sel]);
        }

        function fieldCheckbox(label, field) {
            var input = h('input', {
                type: 'checkbox', id: 'mpt-info-' + field,
                onchange: function (e) {
                    var list = (state.draft.infoFields || []).filter(function (x) { return x !== field; });
                    if (e.target.checked) { list.push(field); }
                    state.draft.infoFields = list;
                    state.saved = false;
                },
            });
            input.checked = (state.draft.infoFields || []).indexOf(field) !== -1;
            return h('label', { class: 'mpt-setting mpt-setting-inline', for: 'mpt-info-' + field }, [input, h('span', { text: label })]);
        }

        function viewerCard() {
            var link = h('input', {
                type: 'text', class: 'mpt-input', spellcheck: 'false',
                oninput: function (e) { state.draft.memoriesLink = e.target.value; state.saved = false; },
            });
            link.value = state.draft.memoriesLink || '';
            var root = h('input', {
                type: 'text', class: 'mpt-input', spellcheck: 'false', placeholder: 'auto-detect',
                oninput: function (e) { state.draft.memoriesRoot = e.target.value; state.saved = false; },
            });
            root.value = state.draft.memoriesRoot || '';
            var detected = state.data && state.data.meta.scope.mode === 'timeline' && state.data.meta.scope.paths.length
                ? ' Currently detected from Memories: ' + state.data.meta.scope.paths.join(', ') + '.' : '';
            return card('Photo viewer', 'enlarged photo in the Photos tab', h('div', { class: 'mpt-stack' }, [
                h('div', { class: 'mpt-filters' }, [
                    draftSelect('EXIF line', 'lightboxInfo', [['below', 'Below the photo'], ['above', 'Above the photo'], ['off', 'Off']]),
                    draftSelect('Open photos in', 'openWith', [['files', 'Files (opens the photo)'], ['memories', 'Memories (opens the folder)']]),
                ]),
                h('div', { class: 'mpt-fields' }, [
                    fieldCheckbox('Camera', 'camera'), fieldCheckbox('Lens', 'lens'), fieldCheckbox('Focal length', 'focal'),
                    fieldCheckbox('Aperture', 'aperture'), fieldCheckbox('Shutter speed', 'shutter'), fieldCheckbox('ISO', 'iso'),
                    fieldCheckbox('Date taken', 'date'),
                ]),
                h('label', { class: 'mpt-setting mpt-setting-inline', for: 'mpt-metaAlways' }, [
                    (function () {
                        var c = h('input', { type: 'checkbox', id: 'mpt-metaAlways', onchange: function (e) { state.draft.metaButtonAlways = e.target.checked; state.saved = false; } });
                        c.checked = !!state.draft.metaButtonAlways;
                        return c;
                    })(),
                    h('span', { text: 'Show "Edit metadata" for every photo in the viewer (otherwise only when lens or camera is unknown)' }),
                ]),
                h('label', { class: 'mpt-field mpt-field-wide' }, [h('span', { text: 'Memories root folder' }), root]),
                h('p', { class: 'mpt-meta', text: 'Memories shows folders relative to its root folder (e.g. BILDER), so this part is cut from the path. Leave empty to use the root set in Memories; enter it here if the detection is wrong.' + detected }),
                h('label', { class: 'mpt-field mpt-field-wide' }, [h('span', { text: 'Memories link template' }), link]),
                h('p', { class: 'mpt-meta', text: 'Used for "Open folder in Memories" (a link to the single photo cannot be built reliably, so only the folder is opened; use Files to open the photo itself). Placeholders: {memories} = Memories app URL, {id} = file id, {folder} / {path} = folder / path of the photo relative to the Memories root, {fullfolder} / {fullpath} = including the root folder, {dayid} = the Memories day id of the photo (days since 1970-01-01 of the date taken, as stored in the Memories index; {dayid-10} / {dayid+3} shift it by that many days), {folderid} = id of the containing folder (oc_filecache.parent), {name} = file name. ' }),
            ]));
        }

        function libraryCard() {
            return card('Library', 'what is analysed', h('div', { class: 'mpt-settings' }, [
                checkbox('Include shared folders and external storage',
                    'Folders other people shared with you, external storage and group folders that appear in your files are analysed too, as long as they lie inside the Memories folder (or anywhere with the scope "All my files"). Only photos that Memories has indexed are counted.',
                    'includeShared'),
            ]));
        }

        function renderGrouping() {
            var g = state.group;
            if (g.loading) { return h('p', { class: 'mpt-empty', text: 'Checking…' }); }
            if (g.error) { return h('p', { class: 'mpt-error-text', text: g.error }); }
            if (!g.data) { return null; }
            var d = g.data;
            if (!d.files.length) {
                return h('p', { class: 'mpt-empty', text: 'No file with that name exists in the file cache of your storages.' });
            }
            return h('div', {}, [
                h('p', { class: 'mpt-meta', text: 'RAW & JPEG: ' + d.settings.rawMode + ' · edited exports: ' + d.settings.editedMode + ' · scope: ' + d.scope.mode + (d.scope.paths.length ? ' (' + d.scope.paths.join(', ') + ')' : '') + ' · ' + fmtInt(d.hidden_files) + ' files hidden in total' }),
                h('table', { class: 'mpt-table' }, [
                    h('thead', {}, h('tr', {}, ['ID', 'Path', 'Type', 'In index', 'What the app does'].map(function (t) { return h('th', { text: t }); }))),
                    h('tbody', {}, d.files.map(function (f) {
                        return h('tr', {}, [
                            h('td', { text: String(f.id) }),
                            h('td', { text: f.path }),
                            h('td', { text: f.kind }),
                            h('td', { text: f.indexed ? 'yes' : 'no' }),
                            h('td', { text: f.status }),
                        ]);
                    })),
                ]),
            ]);
        }

        function groupingTool() {
            var input = h('input', {
                type: 'text', class: 'mpt-input', spellcheck: 'false', placeholder: 'file name, e.g. SAM_9677',
                oninput: function (e) { state.group.q = e.target.value; },
                onkeydown: function (e) { if (e.key === 'Enter') { runGrouping(); } },
            });
            input.value = state.group.q || '';
            return h('div', { class: 'mpt-stack' }, [
                h('strong', { text: 'Check a file' }),
                h('p', { class: 'mpt-meta', text: 'Shows for every file with that name whether Memories has indexed it (and it lies inside the scope) and what the app does with it: shown, shown with badges, or hidden behind its RAW/JPEG partner.' }),
                h('div', { class: 'mpt-filters' }, [
                    h('label', { class: 'mpt-field mpt-field-wide' }, [h('span', { text: 'File name' }), input]),
                    h('button', { class: 'mpt-btn', type: 'button', text: 'Explain grouping', onclick: runGrouping }),
                ]),
                renderGrouping(),
            ]);
        }

        function exifIndexCard() {
            var e = state.exifIdx, d = e.data;
            var info = null;
            if (e.loading) {
                info = h('p', { class: 'mpt-empty', text: 'Checking…' });
            } else if (e.error) {
                info = h('p', { class: 'mpt-error-text', text: e.error });
            } else if (d) {
                info = h('div', {}, [
                    h('p', { class: 'mpt-meta', text: 'Table: ' + (d.table ? 'present' : 'missing (run occ upgrade)') }),
                    h('p', { class: 'mpt-meta', text: 'exiftool: ' + (d.exiftool ? d.exiftool + (d.exiftool_version ? ' (version ' + d.exiftool_version + ')' : '') : 'not found') }),
                    h('p', { class: 'mpt-meta', text: 'Index: ' + fmtInt(d.rows) + ' files read, ' + fmtInt(d.with_data) + ' with data' + (d.outdated ? ', ' + fmtInt(d.outdated) + ' outdated (run the command again)' : '') + (d.last_indexed ? ' · last run ' + new Date(d.last_indexed).toLocaleString() : '') }),
                ]);
            }
            return card('EXIF index', 'optional', h('div', { class: 'mpt-stack' }, [
                h('div', { class: 'mpt-settings' }, [
                    checkbox('Use the EXIF index',
                        'Adds lens names and 35mm values that Memories does not keep (for example older Olympus bodies) from fields read straight from the files. Has no effect until the index has been built.',
                        'useExifIndex'),
                ]),
                h('p', { class: 'mpt-meta', text: 'Build or update the index on the server, as the web server user (default: only photos where Memories has no lens name; local storage only):' }),
                h('code', { class: 'mpt-code', text: 'sudo -u www-data php occ memories_power_tools:index' }),
                h('p', { class: 'mpt-meta', text: 'Options: --mode=all (every photo, also fills the 35mm values), --scope=all (all files instead of the Memories folder), --limit=5000 (files per run), --dry-run (only count). Run it again for the next batch.' }),
                info,
                h('button', { class: 'mpt-btn mpt-btn-ghost', type: 'button', text: 'Refresh status', onclick: loadExifIndex }),
            ]));
        }

        function rawCard() {
            var edited = h('input', {
                type: 'checkbox', id: 'mpt-editedMode',
                onchange: function (e) { state.draft.editedMode = e.target.checked ? 'prefer' : 'off'; state.saved = false; },
            });
            edited.checked = state.draft.editedMode === 'prefer';
            var grouped = state.data && state.data.meta.grouped_files
                ? ' Currently ' + fmtInt(state.data.meta.grouped_files) + ' files are represented by a partner file.' : '';
            return card('RAW & JPEG', 'count and show a shot once', h('div', { class: 'mpt-stack' }, [
                h('div', { class: 'mpt-filters' }, [
                    draftSelect('RAW + JPEG of the same shot', 'rawMode', [
                        ['separate', 'Show as separate files'],
                        ['jpg', 'One item – JPEG'],
                        ['raw', 'One item – RAW'],
                        ['pair', 'One item – JPEG & RAW'],
                    ]),
                ]),
                h('label', { class: 'mpt-setting', for: 'mpt-editedMode' }, [
                    edited,
                    h('span', {}, [
                        h('strong', { text: 'Use edited exports instead of the camera JPEG' }),
                        h('small', { text: 'A JPEG in the same folder or any sub-folder whose name equals the RAW name or starts with it (IMG_1-Edit.jpg, export/IMG_1.jpg) replaces the camera JPEG. If there are several, the newest is used.' }),
                    ]),
                ]),
                h('p', { class: 'mpt-meta', text: 'A RAW and a JPEG belong together when they are in the same folder and have the same file name (IMG_1.ORF + IMG_1.JPG). Statistics and the photo list then count the pair once; RAW files without a JPEG stay as they are. "JPEG & RAW" shows the JPEG and adds a RAW link in the viewer; with "RAW" the thumbnail still comes from the JPEG.' + grouped }),
                groupingTool(),
            ]));
        }

        function renderSettings() {
            if (state.settingsError && !state.draft) {
                return h('div', { class: 'mpt-notice mpt-notice-error' }, [h('strong', { text: 'Could not load settings' }), h('p', { text: state.settingsError })]);
            }
            if (!state.draft) { return h('p', { class: 'mpt-empty', text: 'Loading settings…' }); }
            var dev = state.data && state.data.meta.devices;
            var devHint = function (n) { return dev ? fmtInt(n) + ' photos detected in your library' : null; };

            return h('div', { class: 'mpt-stack' }, [
                card('Equipment grouping', null, h('div', { class: 'mpt-settings' }, [
                    checkbox('Treat Olympus and OM System as one make', 'Make filter shows "Olympus / OM System"; individual bodies keep their own names.', 'mergeOlympusOm'),
                ])),
                card('Hide devices', 'excluded from all statistics and equipment lists', h('div', { class: 'mpt-settings' }, [
                    checkbox('Hide smartphones & tablets', dev ? devHint(dev.smartphone) : 'Detected by make/model (Apple, Google, Samsung SM-*, Xiaomi, Huawei, Sony Xperia, …) and "back/front camera" lens names.', 'excludeSmartphones'),
                    checkbox('Hide action cams & drones', dev ? devHint(dev.action) : 'GoPro, DJI, Insta360, Garmin, Akaso, SJCAM, Sony FDR-X/HDR-AS, …', 'excludeActionCams'),
                ])),
                libraryCard(),
                exifIndexCard(),
                lensFixCard(),
                rawCard(),
                viewerCard(),
                h('div', { class: 'mpt-actions' }, [
                    h('button', { class: 'mpt-btn mpt-btn-primary', type: 'button', text: state.savingSettings ? 'Saving…' : 'Save settings', onclick: saveSettings }),
                    state.saved ? h('span', { class: 'mpt-saved', text: 'Saved. Analytics were refreshed.' }) : null,
                    state.settingsError ? h('span', { class: 'mpt-error-text', text: state.settingsError }) : null,
                ]),
                card('Lens diagnostics', 'why is my lens not detected?', h('div', {}, [
                    h('p', { class: 'mpt-meta', text: 'Counts, per make, how many photos have a recognised lens (Memories data plus the EXIF index) and lists the lens-related fields with sample values. For photos that still have no lens it shows examples, so you can see why.' }),
                    h('button', { class: 'mpt-btn', type: 'button', text: 'Scan lens fields', onclick: runDiagnostics }),
                    renderDiagnostics(),
                ])),
            ]);
        }

        // ---------- main render ----------

        function render() {
            if (state.tab !== 'photos') {
                state.gridEl = null; state.statusEl = null; state.moreEl = null; state.sentinelEl = null;
                if (state.io) { state.io.disconnect(); state.io = null; }
            }
            var content;
            if (state.tab === 'settings') {
                content = renderSettings();
            } else if (state.error) {
                content = h('div', { class: 'mpt-notice mpt-notice-error' }, [h('strong', { text: 'Could not load analytics' }), h('p', { text: state.error })]);
            } else if (!state.data) {
                content = h('p', { class: 'mpt-empty', text: 'Analysing your library…' });
            } else if (!state.data.meta.analyzed) {
                content = h('div', { class: 'mpt-notice' }, [
                    h('strong', { text: 'No photos with EXIF data found' }),
                    h('p', { text: 'Make sure Memories has indexed your library. If your photos live outside the Memories timeline folder, switch the scope to "All my files".' }),
                ]);
            } else if (state.tab === 'photos') {
                content = renderPhotos();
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
                    onclick: function () {
                        state.tab = t[0];
                        render();
                        if (t[0] === 'photos' && state.data) { ensurePhotos(); }
                        if (t[0] === 'settings' && !state.exifIdx.data && !state.exifIdx.loading) { loadExifIndex(); }
                    },
                });
            }));

            var nodes = [
                h('h1', { text: 'Memories Power Tools' }),
                h('p', { class: 'subtitle', text: 'Equipment analytics & photography statistics' + (version ? ' · v' + version : '') }),
                state.tab === 'settings' ? null : renderFilters(),
                state.tab === 'settings' ? null : renderMeta(),
                tabs,
                state.loading && state.data ? h('div', { class: 'mpt-loading', text: 'Updating…' }) : null,
                h('div', { class: 'mpt-content' + (state.loading ? ' mpt-dim' : '') }, content),
            ].concat([metaDialog()]).filter(Boolean); // replaceChildren(null) would render the text "null"
            root.replaceChildren.apply(root, nodes);
        }

        // ---------- floating "back to top" button ----------

        function setupToTop() {
            var box = (typeof root.closest === 'function' && root.closest('.mpt-app-content')) || document.getElementById('app-content');
            var hasWindow = typeof window !== 'undefined';
            var btn = h('button', {
                type: 'button', class: 'mpt-to-top', 'aria-label': 'Back to top', title: 'Back to top', text: '↑',
                onclick: function () {
                    if (box) {
                        if (typeof box.scrollTo === 'function') { box.scrollTo({ top: 0, behavior: 'smooth' }); } else { box.scrollTop = 0; }
                    }
                    if (hasWindow && typeof window.scrollTo === 'function') { window.scrollTo({ top: 0, behavior: 'smooth' }); }
                },
            });
            var shown = false;
            function update() {
                var y = Math.max((box && box.scrollTop) || 0, hasWindow ? (window.pageYOffset || 0) : 0);
                var want = y > 400;
                if (want !== shown) {
                    shown = want;
                    btn.className = 'mpt-to-top' + (want ? ' visible' : '');
                }
            }
            if (box) { box.addEventListener('scroll', update, { passive: true }); }
            if (hasWindow) { window.addEventListener('scroll', update, { passive: true }); }
            document.body.append(btn);
        }

        setupToTop();
        render();
        loadSettings();
        loadLensFix();
        load(false);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

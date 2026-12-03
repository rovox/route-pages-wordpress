// Filter the travel cards already rendered by WordPress and preserve the view in the URL.
(function () {
    const config = window.trufiIndexConfig;
    if (!config) return;

    const lines = config.lines || [];
    const modeLabels = { BUS: 'Bus', TRAM: 'Tranvía', GONDOLA: 'Teleférico', RAIL: 'Tren' };

    const listEl = document.getElementById('trufi-index-list');
    const searchEl = document.getElementById('trufi-index-search');
    const modeEl = document.getElementById('trufi-index-mode-filter');
    const sindicatoEl = document.getElementById('trufi-index-sindicato-filter');
    const clearEl = document.getElementById('trufi-index-clear');
    const hintEl = document.getElementById('trufi-index-map-hint');
    const statusEl = document.getElementById('trufi-index-status');
    const geoBtn = document.getElementById('trufi-geo-btn');

    const map = L.map('trufi-index-map', { zoomControl: false }).setView([config.mapCenter.lat, config.mapCenter.lng], config.mapZoom);
    L.control.zoom({ position: 'bottomright' }).addTo(map);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://openstreetmap.org/copyright">OpenStreetMap</a> and <a href="https://trufi-association.org">Trufi Association</a> contributors',
    }).addTo(map);

    let hintTimer = null;

    // The hint is a polite live region: it is emptied (and so hidden by
    // `:empty` in CSS) when it expires, instead of leaving a blank dark pill.
    function hint(msg, hideAfterMs) {
        hintEl.textContent = msg;
        clearTimeout(hintTimer);
        if (hideAfterMs) {
            hintTimer = setTimeout(function () { hintEl.textContent = ''; }, hideAfterMs);
        }
    }

    hint(hintEl.textContent, 4000);

    Trufi.geo.attach(map, {
        button: geoBtn,
        onHint: function (msg) { hint(msg, 2500); },
    });

    // Populate the mode filter from whatever modes are actually present.
    const modes = [...new Set(lines.map(function (l) { return l.mode; }))];
    modes.forEach(function (mode) {
        const opt = document.createElement('option');
        opt.value = mode;
        opt.textContent = modeLabels[mode] || mode;
        modeEl.appendChild(opt);
    });

    // Sindicatos present in the data, with each one's total route count
    // (shown on its group header regardless of the active filters).
    const sindicatos = {};
    lines.forEach(function (line) {
        if (!line.sindicato) return;
        const s = sindicatos[line.sindicato.slug] || (sindicatos[line.sindicato.slug] = { name: line.sindicato.name, slug: line.sindicato.slug, total: 0 });
        s.total += line.patterns.length;
    });
    // Same order as the server-rendered list (accent/case-insensitive).
    function byName(a, b) {
        const x = Trufi.search.normalize(a.name);
        const y = Trufi.search.normalize(b.name);
        return x < y ? -1 : (x > y ? 1 : 0);
    }

    Object.values(sindicatos)
        .sort(byName)
        .forEach(function (s) {
            const opt = document.createElement('option');
            opt.value = s.slug;
            opt.textContent = s.name;
            sindicatoEl.appendChild(opt);
        });

    const params = new URLSearchParams(window.location.search);
    if (sindicatos[params.get('sindicato')]) sindicatoEl.value = params.get('sindicato');
    if (modes.indexOf(params.get('modo')) !== -1) modeEl.value = params.get('modo');
    if (params.get('q')) searchEl.value = params.get('q');

    function syncUrl() {
        const url = new URL(window.location.href);
        [['sindicato', sindicatoEl.value], ['modo', modeEl.value], ['q', searchEl.value.trim()]].forEach(function (pair) {
            if (pair[1]) {
                url.searchParams.set(pair[0], pair[1]);
            } else {
                url.searchParams.delete(pair[0]);
            }
        });
        window.history.replaceState(null, '', url.toString());
        try {
            // So a route page's back link can return to this filtered view.
            const opt = sindicatoEl.options[sindicatoEl.selectedIndex];
            window.sessionStorage.setItem('trufiIndexView', JSON.stringify({
                search: url.search,
                label: sindicatoEl.value && opt ? opt.textContent : '',
            }));
        } catch (e) { /* storage unavailable: back link just goes to the index */ }
    }

    function update() {
        syncUrl();
        render();
    }

    const cards = Array.from(listEl.querySelectorAll('[data-line-id]'));
    const groups = Array.from(listEl.querySelectorAll('.trufi-group'));

    function render() {
        const filtered = Trufi.search.filterLines(lines, {
            query: searchEl.value,
            mode: modeEl.value,
            sindicato: sindicatoEl.value,
        });
        const ranks = new Map(filtered.map(function (line, index) { return [String(line.id), index]; }));
        cards.forEach(function (card) { card.hidden = !ranks.has(card.dataset.lineId); });
        groups.forEach(function (group) {
            const visible = Array.from(group.querySelectorAll('[data-line-id]:not([hidden])'));
            visible.sort(function (a, b) { return ranks.get(a.dataset.lineId) - ranks.get(b.dataset.lineId); });
            visible.forEach(function (card) { group.appendChild(card); });
            group.hidden = !visible.length;
        });
        if (!groups.length) {
            cards.filter(function (card) { return !card.hidden; })
                .sort(function (a, b) { return ranks.get(a.dataset.lineId) - ranks.get(b.dataset.lineId); })
                .forEach(function (card) { listEl.appendChild(card); });
        } else {
            groups.filter(function (group) { return !group.hidden; })
                .sort(function (a, b) {
                    return ranks.get(a.querySelector('[data-line-id]:not([hidden])').dataset.lineId) -
                        ranks.get(b.querySelector('[data-line-id]:not([hidden])').dataset.lineId);
                }).forEach(function (group) { listEl.appendChild(group); });
        }
        const active = searchEl.value.trim() || modeEl.value || sindicatoEl.value;
        if (!active) {
            groups.forEach(function (group) { listEl.appendChild(group); });
            cards.forEach(function (card) { card.parentNode.appendChild(card); });
        }
        announce(filtered.length);
    }

    // Result count for screen readers (polite live region) and sighted users.
    // Only after the visitor filters: the initial page load stays quiet.
    function announce(count) {
        if (!statusEl) return;
        const active = searchEl.value.trim() || modeEl.value || sindicatoEl.value;
        statusEl.textContent = active
            ? (count === 0 ? 'No se encontraron líneas.' : count + (count === 1 ? ' línea encontrada.' : ' líneas encontradas.'))
            : '';
    }

    searchEl.addEventListener('input', update);
    modeEl.addEventListener('change', update);
    sindicatoEl.addEventListener('change', update);
    clearEl.addEventListener('click', function () {
        searchEl.value = '';
        modeEl.value = '';
        sindicatoEl.value = '';
        update();
    });

    // The server already rendered the unfiltered list; only rebuild it when
    // the page was opened with filters (shared sindicato link, Back button).
    if (searchEl.value || modeEl.value || sindicatoEl.value) {
        render();
    }
    // Remember the view even if the visitor never changes a filter (opened
    // from a shared ?sindicato= link), so a route page can link back to it.
    syncUrl();
})();

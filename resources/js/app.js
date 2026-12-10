import Alpine from 'alpinejs';
import './icons';

// Tema de color: automático (sistema), claro u oscuro. La preferencia queda en este navegador (localStorage).
Alpine.data('theme', () => ({
    mode: 'auto',

    init() {
        try {
            const saved = localStorage.getItem('tema');
            this.mode = saved === 'dark' || saved === 'light' ? saved : 'auto';
        } catch {
            this.mode = 'auto';
        }
    },

    set(mode) {
        this.mode = mode;
        const root = document.documentElement;
        try {
            if (mode === 'auto') {
                localStorage.removeItem('tema');
                delete root.dataset.theme;
            } else {
                localStorage.setItem('tema', mode);
                root.dataset.theme = mode;
            }
        } catch {
            // Sin almacenamiento (modo privado): el cambio vale solo para esta página.
            if (mode === 'auto') delete root.dataset.theme;
            else root.dataset.theme = mode;
        }
    },
}));

// Campana de notificaciones. La página ya trae el número y la lista (renderizados en el servidor), así que cargar una
// pantalla no hace ninguna petición extra; al abrir la campana se pide una copia fresca por si pasó tiempo desde la carga.
Alpine.data('notifications', (url, count = 0) => ({
    open: false,
    count,

    async toggle() {
        this.open = !this.open;
        if (this.open) await this.refresh();
    },

    async refresh() {
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const data = await response.json();
            this.count = data.count;
            this.$refs.list.innerHTML = data.html;
        } catch {
            // Sin red: se conserva lo que la página ya trajo.
        }
    },
}));

// Mapa de cohortes del panel. Filtros por tipo combinables (Y), búsqueda sin tildes, zoom (botones, Ctrl/⌘ + rueda, pellizco, doble clic y teclado),
// desplazamiento arrastrando, tarjeta con los datos de cada estudiante, resumen por cohorte, comparación con el periodo anterior, selección con
// recuadro (Mayús + arrastrar, o el botón «Recuadro» con el dedo), agrupación en burbujas cuando hay muchos puntos, vista de tabla ordenable,
// vistas guardadas y exportación a CSV.
// El zoom y el desplazamiento son tres variables CSS del marco (--k, --tx, --ty): cada punto, marca y burbuja se coloca con ellas, así que mover
// el mapa no obliga a tocar uno por uno. Toda la lógica (agrupar, seleccionar, ubicar, ordenar) sale de los datos de cada estudiante —porcentaje,
// fila y desplazamiento—, nunca de medir el DOM. Con una pantalla táctil el primer toque abre la tarjeta y el segundo entra a la ficha.
Alpine.data('cohortMap', (config) => {
    let active = null; // el punto con tarjeta abierta (un nodo del DOM: fuera del estado reactivo para no envolverlo)
    let hideTimer = null;
    let hintTimer = null;
    let findTimer = null;
    let frame = null;
    let suppressClick = false;
    const pointers = new Map();
    let drag = null;
    let pinch = null;
    let boxDrag = null;
    let replayTimer = null; // el reloj que pasa de un periodo al siguiente al reproducir
    let replayDone = null; // quita data-replay cuando termina de deslizarse de vuelta a hoy
    let printHandler = null;
    let bars = []; // las marcas del avance típico de cada fila, con su valor de hoy y el de cada periodo
    let items = []; // un registro por estudiante, leído una vez del DOM (los puntos traen sus datos en data-*)
    let found = null; // el estudiante ubicado con la búsqueda: nunca se esconde dentro de una burbuja
    let grouped = new Set(); // puntos escondidos por una burbuja
    let signature = '';
    const own = ['activo', 'en-riesgo', 'intercambio', 'egresado'];
    const CELL = 36; // lado, en píxeles de pantalla, de la rejilla que agrupa los puntos (algo más que una burbuja de 32 px: casi no se solapan)
    const DENSE = 60; // desde aquí los puntos dejan de recorrerse con Tab y se remite a la tabla
    const TABLE_MAX = 100;
    const STEP_MS = 900; // lo que se detiene el recorrido en cada periodo (se acorta si hay muchos); el deslizamiento dura 700 ms (CSS)

    // «Andrés» y «andres» son lo mismo para quien busca.
    const fold = (value) => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    // Una celda que empieza con = + - @ (o tabulación / retorno) la interpretaría Excel como fórmula: se antepone una comilla.
    const neutralize = (value) => {
        const text = String(value ?? '');
        return /^[=+\-@\t\r]/.test(text) ? `'${text}` : text;
    };
    const cell = (value) => `"${neutralize(value).replace(/"/g, '""')}"`;
    const decimal = (value) => value.toFixed(1).replace('.', ',');
    const dateKey = (text) => { const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(text || ''); return m ? Number(m[3] + m[2] + m[1]) : 0; };

    return {
        tipos: [...config.tipos],
        shown: config.shown,
        total: config.total,
        ready: false, // hasta restaurar la vista guardada no se guarda nada: el estado inicial pisaba lo que había que recordar
        k: 1,
        tx: 0,
        ty: 0,
        max: 8,
        tip: null,
        card: { x: 0, y: 0 },
        hint: false,
        mac: /Mac/.test(navigator.platform || ''),
        coarse: false,
        reduced: false,
        W: 0,
        H: 0,
        view: 'mapa',
        trails: false,
        periods: config.periods || [], // los periodos con datos, del más antiguo al de hoy; el recorrido los muestra uno a uno
        stage: Math.max(0, (config.periods || []).length - 1), // el periodo que se ve; el último es hoy, que es lo que pintó el servidor
        playing: false,
        selecting: false,
        box: null,
        selected: [],
        clusters: [],
        dense: false,
        row: null,
        summary: null,
        note: '',
        query: '',
        results: [],
        open: false,
        cursor: 0,
        saving: false,
        saveError: '',
        viewName: '',
        saved: [],
        sortKey: 'pct',
        sortDir: 1,
        tableRows: [],
        tableTotal: 0,

        init() {
            const vp = this.$refs.viewport;
            this.coarse = window.matchMedia('(hover: none)').matches;
            this.reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.readItems();
            this.loadViews();
            // Imprimir (o guardar como PDF) muestra el mapa de hoy, no un periodo a medio recorrer.
            printHandler = () => this.calm(true);
            window.addEventListener('beforeprint', printHandler);
            this.$watch('view', () => { if (this.view !== 'mapa') this.calm(true); });

            // La rueda solo acerca con Ctrl/⌘ (un pellizco en el trackpad también la trae): sin ellas la página sigue desplazándose.
            vp.addEventListener('wheel', (e) => {
                if (!(e.ctrlKey || e.metaKey)) return this.showHint();
                e.preventDefault();
                const r = this.$refs.plot.getBoundingClientRect();
                this.zoomAt(Math.exp(-e.deltaY * (e.deltaMode === 1 ? 0.05 : 0.0025)), e.clientX - r.left, e.clientY - r.top);
            }, { passive: false });

            vp.addEventListener('pointerdown', (e) => {
                if (e.pointerType === 'mouse' && e.button !== 0) return;
                pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
                if (pointers.size >= 2) { boxDrag = null; this.box = null; }
                // Mayús + arrastrar (o el botón «Recuadro», que es lo único que hay con el dedo) dibuja un recuadro en vez de mover el mapa.
                const r = this.$refs.plot.getBoundingClientRect();
                const inside = e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
                if (pointers.size === 1 && inside && (this.selecting || e.shiftKey)) {
                    this.calm(true);
                    boxDrag = { x: e.clientX - r.left, y: e.clientY - r.top, moved: false };
                    drag = null;
                    return;
                }
                drag = { x: e.clientX, y: e.clientY, tx: this.tx, ty: this.ty, moved: false };
                if (pointers.size < 2) pinch = null;
            });
            vp.addEventListener('pointermove', (e) => {
                if (!pointers.has(e.pointerId)) return;
                pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
                if (pointers.size === 2) return this.pinchMove();
                if (boxDrag) return this.dragBox(e, vp);
                if (!drag || this.k <= 1) return;
                const dx = e.clientX - drag.x;
                const dy = e.clientY - drag.y;
                if (!drag.moved && Math.hypot(dx, dy) < 4) return;
                if (!drag.moved) { drag.moved = true; this.hide(); vp.setPointerCapture(e.pointerId); }
                this.setView(this.k, drag.tx + dx, drag.ty + dy);
            });
            const up = (e) => {
                pointers.delete(e.pointerId);
                if (boxDrag) {
                    if (boxDrag.moved) { this.finishBox(); suppressClick = true; setTimeout(() => { suppressClick = false; }, 0); }
                    boxDrag = null;
                    this.box = null;
                }
                if (drag && drag.moved) { suppressClick = true; setTimeout(() => { suppressClick = false; }, 0); }
                if (pointers.size < 2) pinch = null;
                if (pointers.size === 0) drag = null;
            };
            vp.addEventListener('pointerup', up);
            vp.addEventListener('pointercancel', (e) => { boxDrag = null; this.box = null; up(e); });

            // Un arrastre no debe abrir la ficha del punto sobre el que terminó; en pantallas táctiles el primer toque solo abre la tarjeta.
            vp.addEventListener('click', (e) => {
                if (suppressClick) { e.preventDefault(); e.stopPropagation(); return; }
                const dot = e.target.closest('[data-dot]');
                if (dot && this.coarse && active !== dot) { e.preventDefault(); this.show(dot); }
            }, true);
            vp.addEventListener('dblclick', (e) => {
                if (e.target.closest('[data-dot], .cohort-cluster, .cohort-rowlabel')) return;
                const r = this.$refs.plot.getBoundingClientRect();
                if (this.k >= this.max - 0.001) return this.reset();
                this.zoomAt(2, e.clientX - r.left, e.clientY - r.top, true);
            });
            vp.addEventListener('keydown', (e) => this.onKey(e));

            // En una pantalla táctil el navegador dispara mouseover y foco antes del clic: se ignoran para que el primer toque solo abra la tarjeta.
            vp.addEventListener('mouseover', (e) => { const dot = e.target.closest('[data-dot]'); if (dot && !this.coarse) this.show(dot); });
            vp.addEventListener('mouseout', (e) => { if (e.target.closest('[data-dot]') && !this.coarse) this.hideSoon(); });
            vp.addEventListener('focusin', (e) => { const dot = e.target.closest('[data-dot]'); if (dot && (!this.coarse || dot.matches(':focus-visible'))) this.show(dot); });
            vp.addEventListener('focusout', (e) => { if (e.target.closest('[data-dot]')) this.hideSoon(); });
            document.addEventListener('click', (e) => { if (this.tip && !this.$root.contains(e.target)) this.hide(); });

            // Oculto (vista de tabla) el plano mide 0: no se toca la vista, o se perdería el desplazamiento.
            new ResizeObserver(() => {
                if (!this.$refs.plot.clientWidth) return;
                this.measure();
                this.setView(this.k, this.tx, this.ty);
            }).observe(this.$refs.plot);
            this.$watch('view', () => this.$nextTick(() => { if (this.view !== 'mapa') return; this.measure(); this.setView(this.k, this.tx, this.ty); }));
            this.measure();
            this.apply();
            this.paint();
            this.restore();
            this.ready = true;
        },

        // Un registro por punto, con lo que hace falta para filtrar, agrupar, ordenar y exportar sin volver a medir el DOM.
        readItems() {
            items = [...this.$root.querySelectorAll('[data-dot]')].map((el) => {
                const d = el.dataset;
                const before = el.previousElementSibling;
                const papaNum = Number(String(d.papa).replace(',', '.'));
                const item = {
                    el,
                    trail: before && before.classList.contains('cohort-trail') ? before : null,
                    id: d.id, name: d.name, code: d.code, cohort: d.cohort, url: el.getAttribute('href') || '',
                    pct: Number(d.pct), typical: d.typical === undefined ? null : Number(d.typical), below: el.hasAttribute('data-below'),
                    prev: d.prev === undefined ? null : Number(d.prev),
                    papa: d.papa, papaNum: Number.isNaN(papaNum) ? -1 : papaNum, papaLow: d.papaLow === '1',
                    state: d.state, alerts: Number(d.alerts || 0), note: d.note, last: d.last || '', lastKey: dateKey(d.last),
                    tags: (d.tags || '').split(' ').filter(Boolean), row: Number(d.row), shift: Number(d.shift), on: true,
                    // Su avance en cada periodo (null: todavía sin registro). Solo se usa para el recorrido; lo que dibuja el mapa sigue siendo pct.
                    hist: (d.hist || '').split(',').map((v) => (v === '' ? null : Number(v))),
                };
                if (item.hist.length !== this.periods.length) item.hist = [];
                item.first = item.hist.find((v) => v !== null) ?? item.pct;
                item.haystack = fold(`${item.name} ${item.code} ${item.cohort}`);
                return item;
            });
            // Una cohorte con pocos activos en un periodo viejo no tiene referencia ese periodo (valor vacío = null): la raya se desvanece.
            bars = [...this.$root.querySelectorAll('[data-typ-by]')].map((el) => ({
                el, now: el.style.getPropertyValue('--typ').trim(), by: el.dataset.typBy.split(',').map((v) => (v === '' ? null : Number(v))),
            }));
        },

        // Al volver de una ficha con «Atrás» o con el enlace del panel, el mapa vuelve a donde se dejó (solo durante esta visita).
        save() {
            if (!this.ready || !this.W || !this.H) return;
            try {
                window.sessionStorage.setItem('trz-mapa-vista', JSON.stringify({ k: this.k, fx: this.tx / this.W, fy: this.ty / this.H }));
            } catch { /* sin almacenamiento (modo privado): el zoom simplemente no se recuerda */ }
        },

        restore() {
            try {
                const saved = JSON.parse(window.sessionStorage.getItem('trz-mapa-vista') || 'null');
                if (saved && saved.k > 1) this.setView(this.clamp(Number(saved.k), 1, this.max), saved.fx * this.W, saved.fy * this.H);
            } catch { /* valor dañado: se ignora */ }
        },

        measure() {
            this.W = this.$refs.plot.clientWidth;
            this.H = this.$refs.plot.clientHeight;
        },

        clamp(value, low, high) {
            return Math.min(high, Math.max(low, value));
        },

        // Posición de un estudiante en el plano SIN zoom (píxeles): de ahí salen el recuadro, las burbujas y el ajuste.
        spot(item) {
            return { x: (item.pct / 100) * this.W, y: (item.row + 0.5) * (this.H / config.rows) + item.shift };
        },

        // Escribe el zoom y el desplazamiento en el marco: de ahí leen su posición todos los puntos, filas y marcas del eje.
        paint() {
            const style = this.$root.style;
            style.setProperty('--k', this.k);
            style.setProperty('--tx', this.tx);
            style.setProperty('--ty', this.ty);
            this.$refs.viewport.toggleAttribute('data-zoomed', this.k > 1.001);
            this.save();
        },

        // Al terminar de moverse: la tarjeta sigue a su punto y las burbujas se recalculan para el zoom nuevo.
        settle() {
            this.place();
            this.regroup();
        },

        // El mapa nunca queda fuera de su marco: la vista se mantiene dentro del plano (0 a −(zoom − 1) × tamaño).
        setView(k, tx, ty, animate = false) {
            const target = { k, tx: this.clamp(tx, this.W * (1 - k), 0), ty: this.clamp(ty, this.H * (1 - k), 0) };
            cancelAnimationFrame(frame);
            if (!animate || this.reduced) {
                Object.assign(this, target);
                this.paint();
                this.settle();
                return;
            }
            const from = { k: this.k, tx: this.tx, ty: this.ty };
            const start = performance.now();
            const step = (now) => {
                const p = Math.min(1, (now - start) / 180);
                const e = 1 - Math.pow(1 - p, 3);
                this.k = from.k + (target.k - from.k) * e;
                this.tx = from.tx + (target.tx - from.tx) * e;
                this.ty = from.ty + (target.ty - from.ty) * e;
                this.paint();
                if (p < 1) frame = requestAnimationFrame(step); else this.settle();
            };
            frame = requestAnimationFrame(step);
        },

        zoomAt(factor, cx = this.W / 2, cy = this.H / 2, animate = false) {
            const k = this.clamp(this.k * factor, 1, this.max);
            const ratio = k / this.k;
            this.hide();
            this.setView(k, cx - (cx - this.tx) * ratio, cy - (cy - this.ty) * ratio, animate);
        },

        pinchMove() {
            const [a, b] = [...pointers.values()];
            const distance = Math.hypot(a.x - b.x, a.y - b.y);
            const r = this.$refs.plot.getBoundingClientRect();
            if (!pinch) pinch = { distance, k: this.k };
            this.zoomAt((pinch.k * distance / pinch.distance) / this.k, (a.x + b.x) / 2 - r.left, (a.y + b.y) / 2 - r.top);
        },

        reset() {
            this.hide();
            this.setView(1, 0, 0, true);
        },

        // Acerca la vista a los estudiantes dados (por omisión, los que el filtro deja visibles).
        fit(list = items.filter((item) => item.on)) {
            if (!list.length) return;
            this.calm(true);
            const rowH = this.H / config.rows;
            const spots = list.map((item) => this.spot(item));
            const xs = spots.map((s) => s.x);
            const ys = spots.map((s) => s.y);
            const [x0, x1, y0, y1] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)];
            const pad = 28;
            const w = Math.max(x1 - x0, this.W * 0.12) + pad * 2;
            const h = Math.max(y1 - y0, rowH) + pad * 2;
            const k = this.clamp(Math.min(this.W / w, this.H / h), 1, this.max);
            this.hide();
            this.setView(k, this.W / 2 - ((x0 + x1) / 2) * k, this.H / 2 - ((y0 + y1) / 2) * k, true);
        },

        onKey(e) {
            const step = 48;
            const pan = (dx, dy) => this.k > 1.001 && this.setView(this.k, this.tx + dx, this.ty + dy);
            switch (e.key) {
                case '+': case '=': this.zoomAt(1.6, undefined, undefined, true); break;
                case '-': case '_': this.zoomAt(1 / 1.6, undefined, undefined, true); break;
                case '0': this.reset(); break;
                case 'ArrowLeft': pan(step, 0); break;
                case 'ArrowRight': pan(-step, 0); break;
                case 'ArrowUp': pan(0, step); break;
                case 'ArrowDown': pan(0, -step); break;
                case 'Escape': boxDrag = null; this.box = null; this.hide(); return;
                default: return;
            }
            // Las flechas solo se capturan con zoom: sin él siguen desplazando la página.
            if (e.key.startsWith('Arrow') && this.k <= 1.001) return;
            e.preventDefault();
        },

        // ---------- Filtros por tipo (se combinan: el estudiante debe cumplir todos) ----------
        isOn(key) {
            return key === 'todos' ? this.tipos.length === 0 : this.tipos.includes(key);
        },

        toggleTipo(key) {
            if (key === 'todos') return this.setTipos([]);
            this.setTipos(this.tipos.includes(key) ? this.tipos.filter((t) => t !== key) : [...this.tipos, key]);
        },

        setTipos(list) {
            this.tipos = list;
            this.$root.dataset.filter = list.length ? list.join(',') : 'todos';
            this.selected = [];
            this.apply();
            this.hide();
            const url = new URL(window.location.href);
            if (list.length) url.searchParams.set('tipo', list.join(',')); else url.searchParams.delete('tipo');
            window.history.replaceState(null, '', url);
            // La lista «Piden atención» del panel sigue al mapa.
            window.dispatchEvent(new CustomEvent('cohort-filter', { detail: { tipos: [...list] } }));
        },

        // Los estudiantes que no cumplen el filtro se atenúan (siguen dando contexto) y salen del orden de tabulación.
        apply() {
            this.calm(true);
            let count = 0;
            for (const item of items) {
                item.on = this.tipos.every((t) => item.tags.includes(t));
                if (item.on) count++;
            }
            this.shown = count;
            this.dense = count > DENSE;
            for (const item of items) {
                item.el.toggleAttribute('data-dim', !item.on);
                if (item.trail) item.trail.toggleAttribute('data-dim', !item.on);
                if (item.on) item.el.removeAttribute('aria-hidden'); else item.el.setAttribute('aria-hidden', 'true');
                // Con cientos de puntos, recorrerlos con Tab es inútil: para eso está la tabla.
                if (item.on && !this.dense) item.el.removeAttribute('tabindex'); else item.el.setAttribute('tabindex', '-1');
            }
            this.markSelected();
            this.regroup();
            this.refreshTable();
            this.buildSummary();
        },

        // ---------- Ubicar a un estudiante ----------
        search() {
            const q = fold(this.query).trim();
            if (!q) { this.results = []; this.open = false; this.unfind(); return; }
            const words = q.split(/\s+/);
            this.results = items.filter((item) => words.every((w) => item.haystack.includes(w))).slice(0, 6)
                .map((item) => ({ id: item.id, name: item.name, code: item.code, cohort: item.cohort }));
            this.cursor = 0;
            this.open = true;
        },

        onSearchKey(e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                if (!this.results.length) return;
                e.preventDefault();
                this.open = true;
                this.cursor = this.clamp(this.cursor + (e.key === 'ArrowDown' ? 1 : -1), 0, this.results.length - 1);
            } else if (e.key === 'Enter') {
                if (this.open && this.results[this.cursor]) { e.preventDefault(); this.locate(this.results[this.cursor]); }
            } else if (e.key === 'Escape') {
                if (this.open) { this.open = false; } else { this.query = ''; this.search(); }
            }
        },

        closeSoon() {
            clearTimeout(findTimer);
            findTimer = setTimeout(() => { this.open = false; }, 120);
        },

        unfind() {
            if (!found) return;
            found.el.removeAttribute('data-found');
            found = null;
            this.regroup();
        },

        // Acerca la vista a ese estudiante, lo resalta y abre su tarjeta. Si el filtro lo tenía atenuado, se quita para poder verlo.
        async locate(result) {
            const item = items.find((i) => i.id === result.id);
            if (!item) return;
            this.calm(true);
            this.query = item.name;
            this.open = false;
            this.unfind();
            if (!item.on) this.setTipos([]);
            if (this.view !== 'mapa') { this.view = 'mapa'; await this.$nextTick(); this.measure(); }
            found = item;
            item.el.setAttribute('data-found', '');
            this.regroup();
            const k = this.clamp(Math.max(this.k, 3), 1, this.max);
            const spot = this.spot(item);
            this.hide();
            this.setView(k, this.W / 2 - spot.x * k, this.H / 2 - spot.y * k, true);
            const finish = () => { this.show(item.el); this.note = `Ubicado: ${item.name}. Cohorte ${item.cohort}, ${item.pct} % del plan.`; };
            if (this.reduced) finish(); else setTimeout(finish, 200);
        },

        // ---------- Comparación con el periodo anterior ----------
        toggleTrails() {
            this.trails = !this.trails;
            this.$root.toggleAttribute('data-trails', this.trails);
            if (!this.trails) { this.note = 'Se ocultó el cambio frente al periodo anterior.'; return; }
            const moved = items.filter((i) => i.on && i.prev !== null && i.prev !== i.pct).length;
            this.note = moved
                ? `Se muestra el cambio de ${moved} ${moved === 1 ? 'estudiante' : 'estudiantes'} frente al periodo anterior: la flecha apunta al avance de hoy.`
                : 'Ningún estudiante visible tiene un periodo anterior con el cual compararse.';
        },

        // ---------- Recorrido por los periodos ----------
        // Solo mueve --px y --typ (el CSS las desliza con una transición) y esconde a quien aún no tenía registro. NO toca item.pct, data-pct ni las
        // etiquetas: la tabla, el CSV, la búsqueda, el resumen y las burbujas siguen viendo el avance de hoy. Al llegar al último periodo (hoy) o al
        // interrumpirse se restaura lo que pintó el servidor: el último valor de cada serie ES su avance de hoy.
        last() {
            return this.periods.length - 1;
        },

        stageText() {
            return this.periods.length ? `${this.periods[this.stage]}${this.stage === this.last() ? ', hoy' : ''}` : '';
        },

        // La frase del periodo: se calcula con los estudiantes que el filtro deja ver y con la misma regla de cima del servidor (≥ 100 % y antes por debajo).
        stageLine() {
            const at = this.stage;
            const here = items.filter((i) => i.on && i.hist[at] != null);
            if (!here.length) return 'Ningún estudiante visible tenía registro todavía';
            const mean = Math.round(here.reduce((sum, i) => sum + i.hist[at], 0) / here.length);
            const peaked = here.filter((i) => i.hist[at] >= 100 && at > 0 && i.hist[at - 1] != null && i.hist[at - 1] < 100).length;
            return `${mean} % de avance medio entre ${here.length} ${here.length === 1 ? 'estudiante' : 'estudiantes'}`
                + (peaked ? ` · ${peaked} ${peaked === 1 ? 'llegó' : 'llegaron'} a la cima` : '')
                + '. Las alertas y tutorías son de hoy y no se muestran';
        },

        showStage(index, instant = false) {
            const last = this.last();
            const at = this.clamp(index, 0, last);
            clearTimeout(replayDone);
            this.stage = at;
            this.hide();
            if (at < last) this.$root.setAttribute('data-replay', '');
            for (const item of items) {
                if (!item.hist.length) continue;
                const value = at === last ? item.pct : item.hist[at];
                // Sin registro todavía: se desvanece donde aparecerá (no cruza el mapa para llegar).
                const where = value ?? item.first;
                item.el.toggleAttribute('data-away', value === null);
                item.el.style.setProperty('--px', where);
                item.el.style.setProperty('--edge', where >= 100 ? 1 : (where <= 0 ? -1 : 0));
            }
            for (const bar of bars) {
                const value = at === last ? bar.now : bar.by[at];
                bar.el.toggleAttribute('data-away', value === null || value === undefined);
                if (value !== null && value !== undefined) bar.el.style.setProperty('--typ', value);
            }
            if (at === last) {
                const done = () => this.$root.removeAttribute('data-replay');
                if (instant) done(); else replayDone = setTimeout(done, 750);
            }
            this.regroup();
        },

        scrub(index) {
            this.pause();
            this.showStage(index);
        },

        pause() {
            clearInterval(replayTimer);
            replayTimer = null;
            this.playing = false;
        },

        togglePlay() {
            if (this.playing) {
                this.pause();
                this.note = `Recorrido en pausa en ${this.stageText()}.`;
                return;
            }
            if (this.stage >= this.last()) this.showStage(0);
            this.playing = true;
            this.note = 'Reproduciendo el avance del programa, periodo por periodo.';
            replayTimer = setInterval(() => {
                this.showStage(this.stage + 1);
                if (this.stage >= this.last()) {
                    this.pause();
                    this.note = `El recorrido terminó: el mapa muestra hoy, ${this.periods[this.last()]}.`;
                }
            }, Math.max(450, Math.min(STEP_MS, 12000 / this.periods.length)));
        },

        // Deja el mapa como lo pintó el servidor: algo (un filtro, la búsqueda, la selección, imprimir…) se apoya en el avance de hoy.
        calm(instant = false) {
            if (!this.periods.length) return;
            this.pause();
            if (this.stage < this.last()) this.showStage(this.last(), instant);
        },

        destroy() {
            this.pause();
            clearTimeout(replayDone);
            if (printHandler) window.removeEventListener('beforeprint', printHandler);
        },

        // ---------- Selección con recuadro ----------
        toggleSelecting() {
            this.calm(true);
            this.selecting = !this.selecting;
            this.$refs.viewport.toggleAttribute('data-selecting', this.selecting);
            this.note = this.selecting ? 'Selección con recuadro activada: arrastre sobre el mapa.' : 'Selección con recuadro desactivada.';
        },

        dragBox(e, vp) {
            const r = this.$refs.plot.getBoundingClientRect();
            const x = this.clamp(e.clientX - r.left, 0, r.width);
            const y = this.clamp(e.clientY - r.top, 0, r.height);
            if (!boxDrag.moved && Math.hypot(x - boxDrag.x, y - boxDrag.y) < 4) return;
            if (!boxDrag.moved) { boxDrag.moved = true; this.hide(); vp.setPointerCapture(e.pointerId); }
            this.box = { x: Math.min(boxDrag.x, x), y: Math.min(boxDrag.y, y), w: Math.abs(x - boxDrag.x), h: Math.abs(y - boxDrag.y) };
        },

        // Quién queda dentro del recuadro se calcula con la posición del modelo (también para los que una burbuja esconde).
        finishBox() {
            const b = this.box;
            if (!b || (b.w < 4 && b.h < 4)) return;
            this.selected = items.filter((item) => {
                if (!item.on) return false;
                const s = this.spot(item);
                const sx = this.tx + s.x * this.k;
                const sy = this.ty + s.y * this.k;
                return sx >= b.x && sx <= b.x + b.w && sy >= b.y && sy <= b.y + b.h;
            }).map((item) => item.id);
            this.markSelected();
            this.regroup();
            this.note = this.selected.length
                ? `${this.selected.length} ${this.selected.length === 1 ? 'estudiante seleccionado' : 'estudiantes seleccionados'}. Puede exportarlos a CSV.`
                : 'El recuadro no encerró a ningún estudiante.';
        },

        markSelected() {
            const ids = new Set(this.selected);
            for (const item of items) item.el.toggleAttribute('data-selected', ids.has(item.id));
        },

        selectedItems() {
            const ids = new Set(this.selected);
            return items.filter((item) => ids.has(item.id));
        },

        clearSelection() {
            this.selected = [];
            this.markSelected();
            this.regroup();
        },

        // ---------- Resumen por cohorte ----------
        selectRow(r) {
            if (this.row === r) return this.closeSummary();
            this.row = r;
            this.buildSummary();
            this.$nextTick(() => this.$refs.summary && this.$refs.summary.scrollIntoView({ block: 'nearest', behavior: this.reduced ? 'auto' : 'smooth' }));
            const here = items.filter((item) => item.row === r);
            const list = here.filter((item) => item.on);
            this.fit(list.length ? list : here);
        },

        closeSummary() {
            this.row = null;
            this.summary = null;
        },

        buildSummary() {
            if (this.row === null) return;
            const here = items.filter((item) => item.row === this.row);
            if (!here.length) { this.summary = null; return; }
            const papas = here.filter((item) => item.papaNum >= 0);
            const mean = (list, key) => list.reduce((sum, item) => sum + item[key], 0) / list.length;
            const count = (tag) => here.filter((item) => item.tags.includes(tag)).length;
            const typical = (config.typical || [])[this.row];
            this.summary = {
                label: config.labels[this.row],
                stats: [
                    { label: 'Estudiantes', value: String(here.length) },
                    { label: 'Avance medio', value: `${Math.round(mean(here, 'pct'))} %` },
                    { label: 'Avance típico', value: typical === null || typical === undefined ? '—' : `${typical} %` },
                    { label: 'PAPA medio', value: papas.length ? decimal(mean(papas, 'papaNum')) : '—' },
                    { label: 'En riesgo', value: String(count('en-riesgo')) },
                    { label: 'Por debajo de su cohorte', value: String(count('bajo-cohorte')) },
                    { label: 'Con alerta', value: String(count('con-alerta')) },
                ],
            };
        },

        // ---------- Burbujas cuando hay muchos puntos ----------
        // Agrupa en una rejilla del PLANO (la celda se encoge al acercar), así arrastrar el mapa no regrupa ni parpadea: solo el zoom lo hace.
        regroup() {
            const next = new Map();
            // Mientras se ve otro periodo no hay burbujas: se agrupan por el avance de hoy y los puntos están en otra parte.
            const crowded = this.W > 0 && this.shown > config.clusterOver && this.k < this.max - 0.001 && this.stage >= this.last();
            if (crowded) {
                const size = CELL / this.k;
                const ids = new Set(this.selected);
                for (const item of items) {
                    if (!item.on || item === found || item.el === active) continue;
                    const s = this.spot(item);
                    const key = `${Math.floor(s.x / size)}:${Math.floor(s.y / size)}`;
                    if (!next.has(key)) next.set(key, []);
                    next.get(key).push({ item, s });
                }
                for (const [key, list] of next) if (list.length < 2) next.delete(key);
                this.clusters = this.clusters.length || next.size ? this.buildClusters(next, ids) : this.clusters;
            } else if (this.clusters.length) {
                this.clusters = [];
                signature = '';
            }
            const hidden = new Set();
            for (const list of next.values()) for (const { item } of list) hidden.add(item.el);
            for (const el of grouped) if (!hidden.has(el)) el.removeAttribute('data-clustered');
            for (const el of hidden) if (!grouped.has(el)) el.setAttribute('data-clustered', '');
            grouped = hidden;
        },

        buildClusters(buckets, ids) {
            const rowH = this.H / config.rows;
            const built = [...buckets].map(([key, list]) => {
                const x = list.reduce((sum, m) => sum + m.s.x, 0) / list.length;
                const y = list.reduce((sum, m) => sum + m.s.y, 0) / list.length;
                return {
                    key, n: list.length, px: (x / this.W) * 100, r: y / rowH - 0.5, j: 0,
                    // Junto a los bordes del plano la burbuja se empuja hacia adentro lo justo para que no la recorte (su radio es 16 px).
                    nx: this.edgeNudge(x * this.k),
                    alert: list.some((m) => m.item.alerts > 0), selected: list.some((m) => ids.has(m.item.id)),
                    members: list.map((m) => m.item),
                };
            });
            const sig = built.map((c) => `${c.key}/${c.n}/${c.selected}/${c.nx}`).join('|');
            if (sig === signature) return this.clusters;
            signature = sig;
            return built;
        },

        // Cuánto mover una burbuja (px) para que quede entera dentro del plano; `x` es su distancia al borde izquierdo con el zoom aplicado.
        edgeNudge(x) {
            const r = 16;
            const width = this.W * this.k;
            if (x < r) return Math.round(r - x);
            if (x > width - r) return Math.round(width - r - x);
            return 0;
        },

        // Acerca la vista al centro de la burbuja hasta que se separe.
        zoomTo(cluster) {
            const k = this.clamp(this.k * 2.2, 1, this.max);
            const x = (cluster.px / 100) * this.W;
            const y = (cluster.r + 0.5) * (this.H / config.rows);
            this.hide();
            this.setView(k, this.W / 2 - x * k, this.H / 2 - y * k, true);
        },

        // ---------- Vista de tabla ----------
        sortBy(key) {
            this.sortDir = this.sortKey === key ? -this.sortDir : 1;
            this.sortKey = key;
            this.refreshTable();
        },

        refreshTable() {
            const key = this.sortKey;
            const text = (value) => String(value ?? '');
            const sorted = items.filter((item) => item.on).sort((a, b) => {
                // Sin referencia (null) va primero al ordenar de menor a mayor.
                const x = key === 'typical' ? (a.typical ?? -1) : a[key];
                const y = key === 'typical' ? (b.typical ?? -1) : b[key];
                const order = typeof x === 'number' && typeof y === 'number' ? x - y : text(x).localeCompare(text(y), 'es');
                return (order || a.name.localeCompare(b.name, 'es')) * (order ? this.sortDir : 1);
            });
            this.tableTotal = sorted.length;
            this.tableRows = sorted.slice(0, TABLE_MAX).map(({ id, name, code, cohort, pct, typical, papa, papaLow, state, alerts, last, url }) => ({ id, name, code, cohort, pct, typical, papa, papaLow, state, alerts, last, url }));
        },

        // ---------- Exportar ----------
        // Se genera en el navegador con lo que ya está en pantalla: no pasa por el servidor, así que no queda registro en la bitácora.
        exportCsv(list = items.filter((item) => item.on), name = 'estudiantes') {
            if (!list.length) { this.note = 'No hay estudiantes para exportar.'; return; }
            const head = ['Código', 'Nombre', 'Cohorte', 'Avance del plan (%)', 'Avance típico de la cohorte (%)', 'PAPA', 'Estado', 'Alertas abiertas', 'Última tutoría', 'Marcas'];
            const rows = list.map((i) => [
                i.code, i.name, i.cohort, i.pct, i.typical ?? '', i.papa, i.state, i.alerts, i.last || 'Sin tutorías',
                i.tags.map((t) => config.kinds[t]).filter(Boolean).join(', '),
            ]);
            // BOM y «;» para que Excel en español lo abra con tildes y en columnas.
            const csv = '\uFEFF' + [head, ...rows].map((line) => line.map(cell).join(';')).join('\r\n');
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
            link.download = `${name}-${new Date().toISOString().slice(0, 10)}.csv`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
            this.note = `Se exportaron ${list.length} ${list.length === 1 ? 'estudiante' : 'estudiantes'} a ${link.download}.`;
        },

        // ---------- Vistas guardadas (solo en este navegador) ----------
        loadViews() {
            try {
                const valid = Object.keys(config.kinds);
                const list = JSON.parse(window.localStorage.getItem('trz-mapa-vistas') || '[]');
                this.saved = Array.isArray(list)
                    ? list.filter((v) => v && typeof v.name === 'string' && Array.isArray(v.tipos)).map((v) => ({ name: v.name, tipos: v.tipos.filter((t) => valid.includes(t)) }))
                    : [];
            } catch { this.saved = []; /* almacenamiento bloqueado o dañado: sin vistas guardadas */ }
        },

        startSaving() {
            this.saving = true;
            this.saveError = '';
            this.viewName = '';
            // Un campo oculto no recibe foco y el formulario tarda un cuadro en mostrarse: se espera a que sea visible (máx. ~10 cuadros).
            let tries = 0;
            const focusIt = () => {
                const input = this.$refs.viewName;
                if (input && input.offsetParent !== null) input.focus();
                else if (++tries < 10) requestAnimationFrame(focusIt);
            };
            requestAnimationFrame(focusIt);
        },

        saveView() {
            const name = this.viewName.trim();
            if (!name) { this.saveError = 'Escriba un nombre para la vista.'; return; }
            if (!this.tipos.length) { this.saveError = 'Elija primero uno o más tipos de estudiante: la vista recuerda esa combinación.'; return; }
            const next = [...this.saved.filter((v) => v.name !== name), { name, tipos: [...this.tipos] }].slice(-12);
            try {
                window.localStorage.setItem('trz-mapa-vistas', JSON.stringify(next));
            } catch { this.saveError = 'Este navegador no deja guardar vistas (¿navegación privada?).'; return; }
            this.saved = next;
            this.saving = false;
            this.note = `Vista «${name}» guardada en este navegador.`;
        },

        applyView(view) {
            this.setTipos([...view.tipos]);
            this.note = `Vista «${view.name}» aplicada.`;
        },

        removeView(view) {
            const next = this.saved.filter((v) => v.name !== view.name);
            try { window.localStorage.setItem('trz-mapa-vistas', JSON.stringify(next)); } catch { /* se quita de la pantalla aunque no se pueda persistir */ }
            this.saved = next;
            this.note = `Vista «${view.name}» quitada.`;
        },

        // ---------- Tarjeta de cada punto ----------
        show(dot) {
            clearTimeout(hideTimer);
            // La tarjeta habla de hoy: mientras se ve otro periodo no se abre (diría un avance distinto del que se dibuja).
            if (dot.hasAttribute('data-dim') || this.stage < this.last()) return;
            active = dot;
            const d = dot.dataset;
            this.tip = {
                url: dot.getAttribute('href') || '#',
                name: d.name, code: d.code, cohort: d.cohort, pct: Number(d.pct), papa: d.papa, papaLow: d.papaLow === '1',
                state: d.state, alerts: Number(d.alerts), note: d.note,
                typical: d.typical === undefined ? null : Number(d.typical), below: dot.hasAttribute('data-below'),
                prev: d.prev === undefined ? null : Number(d.prev), last: d.last || '',
                extras: d.tags.split(' ').filter((t) => t && !own.includes(t) && t !== 'con-alerta').map((t) => config.kinds[t] || t),
            };
            this.$nextTick(() => this.place());
        },

        // La tarjeta va junto al punto y se voltea cuando no cabe a la derecha o abajo.
        place() {
            if (!this.tip || !active) return;
            const wrap = this.$refs.wrap.getBoundingClientRect();
            const dot = active.getBoundingClientRect();
            const card = this.$refs.card;
            const cw = card.offsetWidth || 260;
            const ch = card.offsetHeight || 190;
            const cx = dot.left - wrap.left + dot.width / 2;
            const cy = dot.top - wrap.top + dot.height / 2;
            let x = cx + 14;
            let y = cy + 14;
            if (x + cw > wrap.width) x = cx - cw - 14;
            if (y + ch > wrap.height + 24) y = cy - ch - 14;
            this.card = { x: Math.round(this.clamp(x, 0, Math.max(0, wrap.width - cw))), y: Math.round(Math.max(0, y)) };
        },

        hide() {
            clearTimeout(hideTimer);
            this.tip = null;
            active = null;
        },

        // Un respiro para llevar el mouse del punto a la tarjeta sin que se cierre.
        hideSoon() {
            clearTimeout(hideTimer);
            hideTimer = setTimeout(() => this.hide(), 160);
        },

        showHint() {
            this.hint = true;
            clearTimeout(hintTimer);
            hintTimer = setTimeout(() => { this.hint = false; }, 1400);
        },
    };
});

/*
 * La montaña del recorrido (x-mountain). El servidor ya dibuja el estado FINAL (la figura en su avance, la niebla donde corresponde);
 * aquí solo se recorre animado, periodo por periodo, y CADA PERIODO SE RECORRE DISTINTO según cuánto costó (`pace`, que viene del
 * servidor y se mide contra el ritmo que espera el plan): a pulso avanza a empujones con respiro y aliento agitado; a paso firme,
 * parejo; a buen ritmo, rápido y con líneas de velocidad; un gran salto se agacha, se lanza y estalla al llegar; sin avance se
 * queda respirando; si el avance bajó, resbala hacia atrás y tropieza. Al terminar se restauran tal cual los atributos que pintó el
 * servidor, de modo que no hay salto ni diferencia de un píxel con lo que se vería sin JavaScript. Con «reducir movimiento» no se
 * anima nada. La postura y la cadencia las pone el CSS a partir de data-pace; aquí solo se decide dónde está la figura y cuándo.
 */
Alpine.data('mountain', (config) => ({
    frame: null,
    observer: null,
    printCleanup: null,

    init() {
        const root = this.$el;
        const find = (selector) => root.querySelector(selector);
        const trail = find('[data-mtn-trail]');
        const climber = find('[data-mtn-climber]');
        const flip = find('[data-mtn-flip]');
        const fog = find('[data-mtn-fog]');
        const traveled = find('[data-mtn-traveled]');
        const burst = find('[data-mtn-burst]');
        const sun = find('[data-mtn-sun]');
        const pct = find('[data-mtn-pct]');
        const term = find('[data-mtn-term]');
        const note = find('[data-mtn-note]');
        const stops = config.stops || [];
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (reduced || !trail || !climber || !flip || !fog || !traveled || !pct || !term || stops.length === 0 || typeof trail.getTotalLength !== 'function') {
            root.setAttribute('data-ready', '');
            return;
        }

        const total = trail.getTotalLength();
        const span = config.base - config.top;
        const markers = [...root.querySelectorAll('[data-mtn-stop]')];
        const markerFor = (index) => markers.find((marker) => Number(marker.getAttribute('data-mtn-stop')) === index);
        // Los campamentos y los banderines de logro van encima de la niebla: se destapan cuando la figura llega a su altura (y nunca están más
        // arriba que la figura final).
        const camps = [...root.querySelectorAll('[data-mtn-camp], [data-mtn-flag]')].map((el) => ({ el, y: Number(el.getAttribute('data-y')) }));

        // Lo que pintó el servidor: al final se devuelve exactamente esto.
        const final = {
            climber: climber.getAttribute('transform'),
            flip: flip.getAttribute('transform'),
            fog: fog.getAttribute('transform'),
            dash: traveled.getAttribute('stroke-dasharray'),
            pct: pct.textContent,
            term: term.textContent,
            note: note ? note.textContent : '',
            pose: climber.getAttribute('data-pose'),
            sun: sun ? sun.getAttribute('transform') : null,
            sky: root.getAttribute('data-sky'),
        };
        // En la cima el servidor pinta a la figura de frente y con el gorro en alto (pose «cheer»): ese es el estado final.
        const summit = final.pose === 'cheer';

        // El sendero solo sube, así que cada altura tiene un único punto: se busca por bisección.
        const lengthFor = (percent) => {
            const target = config.base - span * percent / 100;
            let low = 0;
            let high = total;
            for (let i = 0; i < 24; i++) {
                const mid = (low + high) / 2;
                if (trail.getPointAtLength(mid).y > target) low = mid; else high = mid;
            }
            return (low + high) / 2;
        };

        // La luz del día: el sol sale entre las nubes y sube con el avance (mismas fórmulas que App\Support\Mountain::sun y ::sky); la franja
        // del cielo cambia al cruzar 25, 50 y 75 %.
        const skyFor = (percent) => config.sky.reduce((name, [from, key]) => (percent >= from ? key : name), config.sky[0][1]);
        const light = (share) => {
            if (!config.sun) return;
            const { x0, x1, y0, y1 } = config.sun;
            if (sun) sun.setAttribute('transform', `translate(${(x0 + (x1 - x0) * share).toFixed(1)} ${(y0 + (y1 - y0) * Math.sin(share * Math.PI / 2)).toFixed(1)})`);
            const band = skyFor(Math.round(share * 100));
            if (root.getAttribute('data-sky') !== band) root.setAttribute('data-sky', band);
        };

        const render = (length, direction) => {
            const point = trail.getPointAtLength(length);
            climber.setAttribute('transform', `translate(${point.x.toFixed(1)} ${point.y.toFixed(1)})`);
            flip.setAttribute('transform', `scale(${direction} 1)`);
            fog.setAttribute('transform', `translate(0 ${(point.y - config.lead).toFixed(1)})`);
            traveled.setAttribute('stroke-dasharray', `${(length / total * 100).toFixed(2)} 100`);
            pct.textContent = String(Math.max(0, Math.round((config.base - point.y) / span * 100)));
            light(Math.max(0, Math.min(1, (config.base - point.y) / span)));
            camps.forEach((camp) => { camp.el.style.opacity = point.y <= camp.y + 1 ? '' : '0'; });
        };

        // Curvas de velocidad: cada ritmo se mueve con la suya.
        const ease = {
            sine: (t) => -(Math.cos(Math.PI * t) - 1) / 2, // parejo: arranca y frena suave
            quad: (t) => (t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2), // ágil
            out: (t) => 1 - Math.pow(1 - t, 3),
            expo: (t) => (t >= 1 ? 1 : 1 - Math.pow(2, -9 * t)), // lanzado: casi todo el tramo en el arranque
            slip: (t) => t * t, // resbalón: se acelera cuesta abajo
        };
        // A pulso: empujones cortos con respiro entre ellos (paso… paso… paso).
        const labored = (t, surges) => {
            const part = Math.min(t * surges, surges - 1e-9);
            const index = Math.floor(part);
            const fraction = part - index;
            const push = 0.68;
            return { u: (index + ease.out(Math.min(1, fraction / push))) / surges, moving: fraction < push };
        };

        // Cuánto dura cada ritmo según los puntos del periodo `g`: lo que cuesta más, se ve más lento (menos distancia en más tiempo).
        const personalities = {
            slow: (g) => ({ move: 1250 + 90 * g, after: 300, surges: Math.max(2, Math.min(4, Math.round(g) + 1)) }),
            steady: (g) => ({ move: 560 + 24 * g, after: 110, curve: ease.sine }),
            travel: (g) => ({ move: Math.min(1300, 600 + 6 * g), after: 120, curve: ease.sine }),
            fast: (g) => ({ move: 380 + 11 * g, after: 70, curve: ease.quad }),
            leap: (g) => ({ lead: 190, move: 520 + 3 * g, after: 480, curve: ease.expo, burst: true }),
            setback: (g) => ({ move: 520 + 18 * Math.abs(g), after: 340, curve: ease.slip }),
            rest: () => ({ move: 0, after: 850 }),
        };

        // Línea de tiempo: por periodo, una preparación (si la hay), el tramo y una pausa al llegar.
        let from = 0;
        let clock = 0;
        const legs = stops.map((stop, index) => {
            const to = lengthFor(stop.p);
            const plan = (personalities[stop.pace] || personalities.steady)(stop.change);
            const last = index === stops.length - 1;
            const leg = {
                index, stop, from, to, start: clock, burst: Boolean(plan.burst), curve: plan.curve, surges: plan.surges,
                lead: plan.lead || 0, move: to === from ? 0 : plan.move, after: last ? (plan.burst ? 700 : 0) : plan.after,
            };
            clock += leg.lead + leg.move + leg.after;
            from = to;
            return leg;
        });
        // Si el historial es largo se comprime todo por igual: se conserva cuánto más lento o rápido fue cada periodo.
        const scale = Math.min(1, 6500 / clock);
        legs.forEach((leg) => { leg.start *= scale; leg.lead *= scale; leg.move *= scale; leg.after *= scale; });
        // La cima: una pausa para que se note que llegó y luego la fiesta (salto, gorro al aire, confeti). Se celebra completa la primera vez
        // que se entra en la sesión; las siguientes veces la figura llega y ya está de frente, sin confeti, para que no canse.
        const seen = (() => {
            try { return window.sessionStorage.getItem('trz-cima') === '1'; } catch (error) { return false; }
        })();
        const hold = summit ? 250 : 0;
        const party = summit && !seen ? 2900 : 0;
        const walk = clock * scale;
        const duration = walk + hold + party;

        // Dos anillos que se abren en un punto del sendero (un gran salto, o la llegada a la cima).
        const ring = (length) => {
            if (!burst) return;
            const point = trail.getPointAtLength(length);
            burst.setAttribute('transform', `translate(${point.x.toFixed(1)} ${point.y.toFixed(1)})`);
            burst.removeAttribute('data-on');
            burst.getBoundingClientRect(); // reinicia la animación si ya se había usado
            burst.setAttribute('data-on', '');
        };

        const arrive = (leg) => {
            term.textContent = leg.stop.label;
            if (note) note.textContent = leg.stop.note || '';
            const marker = markerFor(leg.index);
            if (marker) marker.style.opacity = '1';
            if (leg.burst) ring(leg.to);
        };

        let celebrating = false;
        const celebrate = () => {
            celebrating = true;
            flip.setAttribute('transform', 'scale(1 1)');
            climber.removeAttribute('data-walking');
            climber.removeAttribute('data-pace');
            climber.setAttribute('data-pose', 'cheer');
            if (note && config.summitNote) note.textContent = config.summitNote;
            root.setAttribute('data-celebrate', '');
            ring(legs[legs.length - 1].to);
            try { window.sessionStorage.setItem('trz-cima', '1'); } catch (error) { /* sin almacenamiento se celebra cada vez */ }
        };

        // Punto de partida: base, niebla completa y nada recorrido (y, si es la cima, caminando: la fiesta llega al final).
        climber.removeAttribute('data-pose');
        markers.forEach((marker) => { marker.style.opacity = '0'; });
        term.textContent = stops[0].label;
        if (note) note.textContent = '';
        render(0, 1);
        root.setAttribute('data-ready', '');

        const finish = () => {
            climber.setAttribute('transform', final.climber);
            flip.setAttribute('transform', final.flip);
            fog.setAttribute('transform', final.fog);
            traveled.setAttribute('stroke-dasharray', final.dash);
            pct.textContent = final.pct;
            term.textContent = final.term;
            if (note) note.textContent = final.note;
            markers.forEach((marker) => { marker.style.opacity = ''; });
            camps.forEach((camp) => { camp.el.style.opacity = ''; });
            climber.removeAttribute('data-walking');
            climber.removeAttribute('data-pace');
            if (burst) burst.removeAttribute('data-on');
            if (final.pose) climber.setAttribute('data-pose', final.pose); else climber.removeAttribute('data-pose');
            if (sun && final.sun) sun.setAttribute('transform', final.sun);
            if (final.sky) root.setAttribute('data-sky', final.sky);
            root.removeAttribute('data-celebrate');
            this.frame = null;
        };

        // Al imprimir (o guardar como PDF) se ve el estado final que dibujó el servidor, no el punto de partida ni una figura a medio camino:
        // se detiene todo lo que estuviera en marcha y se restauran los atributos del servidor. `beforeprint` no existe en todos los
        // navegadores; el cambio de `matchMedia('print')` cubre a los demás.
        const settle = () => {
            if (this.frame) cancelAnimationFrame(this.frame);
            if (this.observer) {
                this.observer.disconnect();
                this.observer = null;
            }
            finish();
        };
        const printing = window.matchMedia('print');
        const onPrintChange = (event) => { if (event.matches) settle(); };
        window.addEventListener('beforeprint', settle);
        if (typeof printing.addEventListener === 'function') printing.addEventListener('change', onPrintChange);
        this.printCleanup = () => {
            window.removeEventListener('beforeprint', settle);
            if (typeof printing.removeEventListener === 'function') printing.removeEventListener('change', onPrintChange);
        };

        const play = () => {
            const t0 = performance.now();
            const arrived = new Set();

            const tick = (now) => {
                const t = now - t0;
                if (t >= duration) return finish();

                if (summit && party > 0 && !celebrating && t >= walk + hold) celebrate();
                if (celebrating) {
                    this.frame = requestAnimationFrame(tick);
                    return;
                }

                const leg = [...legs].reverse().find((candidate) => t >= candidate.start) || legs[0];
                const local = t - leg.start;
                let length = leg.from;
                let moving = false;

                if (local >= leg.lead + leg.move) {
                    length = leg.to;
                } else if (local >= leg.lead) {
                    const progress = (local - leg.lead) / leg.move;
                    const step = leg.surges ? labored(progress, leg.surges) : { u: leg.curve(progress), moving: true };
                    length = leg.from + (leg.to - leg.from) * step.u;
                    moving = step.moving;
                }

                if (climber.getAttribute('data-pace') !== leg.stop.pace) climber.setAttribute('data-pace', leg.stop.pace);
                const ahead = Math.min(total, Math.max(0, length + (leg.to >= leg.from ? 3 : -3)));
                const direction = trail.getPointAtLength(ahead).x >= trail.getPointAtLength(length).x ? 1 : -1;
                render(length, direction);
                climber.toggleAttribute('data-walking', moving);

                if (local >= leg.lead + leg.move && !arrived.has(leg.index)) {
                    arrived.add(leg.index);
                    arrive(leg);
                }

                this.frame = requestAnimationFrame(tick);
            };

            this.frame = requestAnimationFrame(tick);
        };

        // Se anima cuando se ve, no al cargar la página: si está más abajo, el recorrido se perdería sin que nadie lo viera.
        if ('IntersectionObserver' in window) {
            this.observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    this.observer.disconnect();
                    this.observer = null;
                    play();
                }
            }, { threshold: 0.4 });
            this.observer.observe(root);
        } else {
            play();
        }
    },

    destroy() {
        if (this.frame) cancelAnimationFrame(this.frame);
        if (this.observer) this.observer.disconnect();
        if (this.printCleanup) this.printCleanup();
    },
}));

// La lista «Piden atención» del panel sigue al filtro del mapa: muestra hasta 6 de las situaciones recientes que cumplen todos los tipos elegidos.
Alpine.data('attentionList', (initial = []) => ({
    tipos: initial,
    empty: false,

    init() {
        this.refresh();
        window.addEventListener('cohort-filter', (e) => { this.tipos = e.detail.tipos; this.refresh(); });
    },

    refresh() {
        let shown = 0;
        let matches = 0;
        this.$root.querySelectorAll('[data-attention]').forEach((li) => {
            const tags = (li.dataset.tags || '').split(' ');
            const match = this.tipos.every((t) => tags.includes(t));
            if (match) matches++;
            const visible = match && shown < 6;
            if (visible) shown++;
            li.hidden = !visible;
        });
        this.empty = matches === 0 && this.$root.querySelector('[data-attention]') !== null;
    },
}));

// Pestañas accesibles (RNF-12): roles tab/tablist/tabpanel con navegación por teclado.
// `labels` (clave → etiqueta) alimenta el menú «Más» en móvil.
Alpine.data('tabs', (keys, labels = {}, initial = null) => ({
    keys,
    labels,
    active: initial ?? keys[0],

    activeLabel() {
        return this.labels[this.active] ?? '';
    },

    select(key) {
        this.active = key;
    },

    onKey(event, key) {
        const i = this.keys.indexOf(key);
        let next = null;

        if (event.key === 'ArrowRight' || event.key === 'ArrowDown') next = (i + 1) % this.keys.length;
        else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') next = (i - 1 + this.keys.length) % this.keys.length;
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = this.keys.length - 1;

        if (next === null) return;

        event.preventDefault();
        this.active = this.keys[next];
        this.$nextTick(() => this.$refs['tab-' + this.keys[next]]?.focus());
    },
}));

// Envío en curso: al enviar un formulario POST sus botones quedan deshabilitados con un giro (no hay doble envío y se ve que
// algo ocurre). Un botón puede traer `data-busy-label` para cambiar su texto mientras tanto («Ingresando…»).
document.addEventListener('submit', (event) => {
    const form = event.target;
    // Un envío cancelado (p. ej. por una confirmación) no debe dejar nada bloqueado.
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post') return;

    const buttons = [...form.elements].filter((el) => el instanceof HTMLButtonElement && el.type === 'submit');
    form.setAttribute('aria-busy', 'true');
    // Después de que el navegador arme los datos: un botón ya deshabilitado no aportaría su nombre y valor.
    setTimeout(() => buttons.forEach((button) => {
        const label = button.dataset.busyLabel;
        if (label) {
            button.dataset.idleLabel = button.textContent;
            button.textContent = label;
        }
        button.disabled = true;
        button.dataset.busy = '';
        button.setAttribute('aria-busy', 'true');
    }), 0);
});

// Al volver con «Atrás» el navegador restaura la página tal como se dejó, con los botones aún bloqueados.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('form[aria-busy]').forEach((form) => form.removeAttribute('aria-busy'));
    document.querySelectorAll('[data-busy]').forEach((button) => {
        if (button.dataset.idleLabel) button.textContent = button.dataset.idleLabel;
        button.disabled = false;
        button.removeAttribute('data-busy');
        button.removeAttribute('aria-busy');
    });
});

// Tras un envío fallido (el servidor devuelve la misma pantalla con errores), el foco va al primer campo con error: quien
// usa lector de pantalla oye el mensaje (aria-describedby) y quien está en el móvil no tiene que buscarlo.
// Se corre DESPUÉS de arrancar Alpine y se salta los campos que siguen ocultos (un bloque `x-show`/`x-cloak` con el campo con error): `.focus()`
// sobre un elemento oculto no hace nada y el foco no iba a ninguna parte.
const focusFirstError = () => [...document.querySelectorAll('[aria-invalid="true"]')].find((field) => field.getClientRects().length > 0)?.focus();

window.Alpine = Alpine;
Alpine.start();
Alpine.nextTick(focusFirstError);

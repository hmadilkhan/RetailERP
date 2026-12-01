{{-- AI Sales Assistant chat (CLAUDE.md AI.4). Only for users who may use it (AssistantAvailability::forSession).
     Plain JS on purpose: it must work where livewire.js / Alpine is blocked (see the 2026-11-10 sidebar fix). --}}
@php
    $aiWidget = null;
    try {
        $aiAvailability = app(\App\Services\AiAssistant\AssistantAvailability::class);
        if (auth()->check() && session('company_id') && $aiAvailability->forSession()) {
            $aiName = $aiAvailability->name();
            $aiPerson = trim((string) (auth()->user()->fullname ?? ''));
            $aiPerson = $aiPerson !== '' && !str_contains(strtolower($aiPerson), 'admin') ? ' ' . strtok($aiPerson, ' ') : '';
            $aiWidget = [
                'name' => $aiName,
                'csrf' => csrf_token(),
                'urls' => [
                    'show' => route('ai-assistant.show'),
                    'send' => route('ai-assistant.send'),
                    'destroy' => route('ai-assistant.destroy'),
                ],
                'basis' => $aiAvailability->dateBasis((int) session('company_id')),
                'greeting' => "Assalam o alaikum{$aiPerson}! Main {$aiName} hoon, aap ki sales assistant. Kisi bhi din ya mahine ki sales, muqabla, ya bikri badhane ke tareeqe — jo poochna ho poochein.",
                'starters' => ['Is mahine ka overview do', 'Pichle mahine se muqabla karo', 'Bikri kaise badhayein?', 'Kaun se ghante aur din slow hain?'],
                'maxChars' => (int) config('ai_assistant.max_message_chars', 2000),
            ];
        }
    } catch (\Throwable $e) {
        $aiWidget = null; // never break a page because of the assistant
    }
@endphp

@if ($aiWidget)
<style>
    #aia-root { --aia-green: #2E7D32; --aia-green-soft: #e8f5e9; --aia-ink: #0f172a; --aia-text: #334155; --aia-mute: #64748b; --aia-line: #d8e1ec; --aia-bg: #f8fafc;
        font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    #aia-root * { box-sizing: border-box; }
    .aia-launch { position: fixed; right: 20px; bottom: 20px; z-index: 1030; display: flex; align-items: center; gap: 8px; height: 48px; padding: 0 18px 0 14px;
        border: 0; border-radius: 999px; background: var(--aia-green); color: #fff; font-size: 14px; font-weight: 700; cursor: pointer;
        box-shadow: 0 12px 30px rgba(15, 23, 42, .25); }
    .aia-launch:hover { background: #256b29; }
    .aia-launch svg { width: 20px; height: 20px; }
    .aia-panel { position: fixed; right: 20px; bottom: 20px; z-index: 1031; width: 420px; height: min(680px, calc(100vh - 40px)); display: none; flex-direction: column;
        background: #fff; border: 1px solid var(--aia-line); border-radius: 16px; overflow: hidden; box-shadow: 0 24px 60px rgba(15, 23, 42, .28); }
    .aia-panel.is-open { display: flex; }
    @media (max-width: 640px) { .aia-panel { right: 0; bottom: 0; width: 100vw; height: 100dvh; border-radius: 0; } .aia-launch { right: 14px; bottom: 14px; } }
    .aia-head { display: flex; align-items: center; gap: 10px; padding: 12px 14px; background: var(--aia-ink); color: #fff; }
    .aia-avatar { flex: none; display: grid; place-items: center; width: 34px; height: 34px; border-radius: 50%; background: var(--aia-green); font-weight: 800; }
    .aia-title { flex: 1; min-width: 0; }
    .aia-title b { display: block; font-size: 14px; }
    .aia-title span { display: block; font-size: 11px; color: #cbd5e1; }
    .aia-icon { flex: none; display: grid; place-items: center; width: 32px; height: 32px; border: 0; border-radius: 8px; background: transparent; color: #e2e8f0; cursor: pointer; }
    .aia-icon:hover { background: rgba(255, 255, 255, .12); }
    .aia-icon svg { width: 18px; height: 18px; }
    .aia-bar { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 14px; border-bottom: 1px solid var(--aia-line); background: var(--aia-bg); font-size: 12px; color: var(--aia-mute); }
    .aia-seg { display: inline-flex; border: 1px solid var(--aia-line); border-radius: 8px; overflow: hidden; background: #fff; }
    .aia-seg button { border: 0; padding: 5px 10px; background: transparent; font-size: 12px; font-weight: 600; color: var(--aia-text); cursor: pointer; }
    .aia-seg button.is-on { background: var(--aia-green); color: #fff; }
    .aia-body { flex: 1; overflow-y: auto; padding: 14px; background: var(--aia-bg); display: flex; flex-direction: column; gap: 10px; }
    .aia-msg { max-width: 88%; padding: 10px 12px; border-radius: 12px; font-size: 13.5px; line-height: 1.55; white-space: pre-wrap; overflow-wrap: anywhere; color: var(--aia-text); }
    .aia-msg.is-user { align-self: flex-end; background: var(--aia-green); color: #fff; border-bottom-right-radius: 4px; }
    .aia-msg.is-bot { align-self: flex-start; background: #fff; border: 1px solid var(--aia-line); border-bottom-left-radius: 4px; }
    .aia-msg.is-wide { align-self: stretch; max-width: 100%; }
    .aia-status { display: flex; align-items: center; gap: 8px; font-size: 12px; color: var(--aia-mute); white-space: normal; }
    .aia-status:not(:first-child) { margin-top: 8px; }
    .aia-dots { display: inline-flex; gap: 3px; }
    .aia-dots i { width: 5px; height: 5px; border-radius: 50%; background: var(--aia-green); animation: aia-blink 1.2s infinite both; }
    .aia-dots i:nth-child(2) { animation-delay: .2s; } .aia-dots i:nth-child(3) { animation-delay: .4s; }
    @keyframes aia-blink { 0%, 80%, 100% { opacity: .25; } 40% { opacity: 1; } }
    .aia-error { margin-top: 6px; color: #b91c1c; font-size: 12.5px; white-space: normal; }
    .aia-error button { margin-left: 6px; border: 0; background: none; color: var(--aia-green); font-weight: 700; text-decoration: underline; cursor: pointer; }
    .aia-chips { display: flex; flex-wrap: wrap; gap: 6px; align-self: flex-start; max-width: 100%; }
    .aia-chip { border: 1px solid #a5d6a7; border-radius: 999px; padding: 6px 11px; background: #fff; color: var(--aia-green); font-size: 12.5px; font-weight: 600; cursor: pointer; text-align: left; }
    .aia-chip:hover { background: var(--aia-green-soft); }
    .aia-chart { margin-top: 8px; padding: 8px; border: 1px solid var(--aia-line); border-radius: 10px; background: #fff; white-space: normal; }
    .aia-chart b { display: block; margin-bottom: 4px; font-size: 12px; color: var(--aia-ink); }
    .aia-chart svg { display: block; width: 100%; height: auto; }
    .aia-table { margin-top: 8px; border: 1px solid var(--aia-line); border-radius: 10px; background: #fff; white-space: normal; overflow: hidden; overflow-wrap: normal; word-break: normal; }
    .aia-table b { display: block; padding: 8px 10px 6px; font-size: 12px; color: var(--aia-ink); }
    .aia-table-scroll { overflow-x: auto; }
    .aia-table table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .aia-table th { padding: 6px 8px; background: #f1f5f9; color: var(--aia-mute); font-size: 11px; font-weight: 700; text-align: left; }
    .aia-table td { padding: 6px 8px; border-top: 1px solid #eef2f7; color: var(--aia-ink); vertical-align: top; }
    .aia-table td:first-child { min-width: 88px; color: var(--aia-text); font-weight: 600; }
    .aia-table .is-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .aia-table .is-up { color: #15803d; font-weight: 700; }
    .aia-table .is-down { color: #b91c1c; font-weight: 700; }
    @media (max-width: 640px) {
        .aia-body { padding: 10px; }
        .aia-msg.is-wide { padding: 8px; }
        .aia-table table { font-size: 12px; }
        .aia-table th, .aia-table td { padding: 5px 6px; }
        .aia-table td:first-child { min-width: 70px; }
    }
    .aia-table small { display: block; padding: 6px 10px 8px; color: var(--aia-mute); font-size: 11px; }
    .aia-legend { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px; font-size: 11px; color: var(--aia-mute); }
    .aia-legend i { display: inline-block; width: 9px; height: 9px; margin-right: 4px; border-radius: 2px; vertical-align: -1px; }
    .aia-foot { display: flex; align-items: flex-end; gap: 8px; padding: 10px 12px; border-top: 1px solid var(--aia-line); background: #fff; }
    .aia-foot textarea { flex: 1; min-height: 40px; max-height: 140px; resize: none; padding: 9px 11px; border: 1px solid var(--aia-line); border-radius: 10px;
        font: inherit; font-size: 13.5px; color: var(--aia-ink); outline: none; }
    .aia-foot textarea:focus { border-color: var(--aia-green); box-shadow: 0 0 0 3px rgba(76, 175, 80, .15); }
    .aia-send { flex: none; display: grid; place-items: center; width: 40px; height: 40px; border: 0; border-radius: 10px; background: var(--aia-green); color: #fff; cursor: pointer; }
    .aia-send:disabled { background: #a5b4a8; cursor: not-allowed; }
    .aia-send svg { width: 18px; height: 18px; }
    .aia-note { padding: 0 12px 8px; font-size: 10.5px; color: var(--aia-mute); background: #fff; }
</style>

<div id="aia-root">
    <button type="button" class="aia-launch" aria-label="Open {{ $aiWidget['name'] }}, AI sales assistant">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/><path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15z"/></svg>
        {{ $aiWidget['name'] }} · AI
    </button>

    <section class="aia-panel" role="dialog" aria-label="{{ $aiWidget['name'] }}, AI sales assistant">
        <header class="aia-head">
            <div class="aia-avatar" aria-hidden="true">{{ mb_substr($aiWidget['name'], 0, 1) }}</div>
            <div class="aia-title"><b>{{ $aiWidget['name'] }} · AI Sales Assistant</b><span>Aap ke apne sales data se jawab</span></div>
            <button type="button" class="aia-icon" data-aia="new" title="New chat" aria-label="New chat">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
            </button>
            <button type="button" class="aia-icon" data-aia="close" title="Close" aria-label="Close">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
            </button>
        </header>
        <div class="aia-bar">
            <span>Sales ki tareekh</span>
            <div class="aia-seg" role="group" aria-label="Sales date basis">
                <button type="button" data-basis="receipt" title="Date on the sale receipt (accounting uses it)">Receipt date</button>
                <button type="button" data-basis="opening" title="Date of the shift (till opening), as the older sales reports">Shift date</button>
            </div>
        </div>
        <div class="aia-body" aria-live="polite"></div>
        <form class="aia-foot">
            <textarea rows="1" maxlength="{{ $aiWidget['maxChars'] }}" placeholder="Sawal likhein… (Enter = bhejein)" aria-label="Message"></textarea>
            <button type="submit" class="aia-send" aria-label="Send">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>
            </button>
        </form>
        <div class="aia-note">AI galti kar sakta hai — zaroori faisle se pehle report se number check kar lein.</div>
    </section>
</div>

<script>
(function () {
    var cfg = @json($aiWidget);
    var root = document.getElementById('aia-root');
    if (!root || root.dataset.ready) { return; }
    root.dataset.ready = '1';

    var launch = root.querySelector('.aia-launch');
    var panel = root.querySelector('.aia-panel');
    var body = root.querySelector('.aia-body');
    var form = root.querySelector('.aia-foot');
    var input = form.querySelector('textarea');
    var sendBtn = form.querySelector('.aia-send');
    var basisBtns = root.querySelectorAll('[data-basis]');

    var TOOL_LABELS = {
        sales_summary: 'Sales ka khulasa nikal rahi hoon',
        sales_trend: 'Din / mahine ka trend dekh rahi hoon',
        sales_breakdown: 'Sales ko hisson mein dekh rahi hoon',
        top_products: 'Products dekh rahi hoon',
        product_movers: 'Kya badha, kya gira — dekh rahi hoon',
        basket_pairs: 'Saath bikne wale items dhoond rahi hoon',
        customer_insight: 'Customers dekh rahi hoon',
        discount_analysis: 'Discount check kar rahi hoon',
        stock_signals: 'Stock dekh rahi hoon',
        forecast: 'Agle dinon ka andaza laga rahi hoon',
        margin: 'Profit dekh rahi hoon'
    };
    var COLORS = ['#2E7D32', '#0284c7', '#d97706'];

    var store = {
        get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* private mode */ } }
    };

    var state = { loaded: false, busy: false, basis: store.get('aia-basis') || cfg.basis, lastText: null };

    function el(tag, cls, text) {
        var node = document.createElement(tag);
        if (cls) { node.className = cls; }
        if (text !== undefined && text !== null) { node.textContent = text; }
        return node;
    }

    function scroll() { body.scrollTop = body.scrollHeight; }

    function setBasis(basis) {
        state.basis = basis === 'opening' ? 'opening' : 'receipt';
        store.set('aia-basis', state.basis);
        basisBtns.forEach(function (b) { b.classList.toggle('is-on', b.dataset.basis === state.basis); b.setAttribute('aria-pressed', b.dataset.basis === state.basis); });
    }

    function setBusy(busy) {
        state.busy = busy;
        sendBtn.disabled = busy;
        input.disabled = busy;
        if (!busy) { input.focus(); }
    }

    function clearChips() { body.querySelectorAll('.aia-chips').forEach(function (c) { c.remove(); }); }

    function chips(options) {
        clearChips();
        if (!options || !options.length) { return; }
        var wrap = el('div', 'aia-chips');
        options.forEach(function (text) {
            var b = el('button', 'aia-chip', text);
            b.type = 'button';
            b.addEventListener('click', function () { send(text); });
            wrap.appendChild(b);
        });
        body.appendChild(wrap);
        scroll();
    }

    function userBubble(text) { body.appendChild(el('div', 'aia-msg is-user', text)); scroll(); }

    function botBubble(text) {
        var bubble = el('div', 'aia-msg is-bot');
        var span = el('span', null, text || '');
        bubble.appendChild(span);
        body.appendChild(bubble);
        scroll();
        return { bubble: bubble, text: span };
    }

    function greet() {
        body.innerHTML = '';
        botBubble(cfg.greeting);
        chips(cfg.starters);
    }

    // ---- charts (small inline SVG, no library) ----
    function compact(n) {
        var a = Math.abs(n), s = n < 0 ? '-' : '';
        if (a >= 1e7) { return s + (a / 1e7).toFixed(a >= 1e8 ? 0 : 1) + ' Cr'; }
        if (a >= 1e5) { return s + (a / 1e5).toFixed(a >= 1e6 ? 0 : 1) + ' L'; }
        if (a >= 1e3) { return s + (a / 1e3).toFixed(a >= 1e4 ? 0 : 1) + 'k'; }
        return s + (Math.round(a * 10) / 10);
    }

    function svgEl(tag, attrs, text) {
        var node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    function chart(c) {
        var W = 380, H = 190, L = 44, R = 8, T = 10, B = 34;
        var n = c.labels.length, all = [];
        c.series.forEach(function (s) { all = all.concat(s.values); });
        var max = Math.max.apply(null, all.concat([0])), min = Math.min.apply(null, all.concat([0]));
        if (max === min) { max = min + 1; }
        var y = function (v) { return T + (H - T - B) * (1 - (v - min) / (max - min)); };
        var step = (W - L - R) / n;
        var svg = svgEl('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': c.title || 'Chart' });

        [0, 0.5, 1].forEach(function (f) {
            var v = min + (max - min) * f, yy = y(v);
            svg.appendChild(svgEl('line', { x1: L, x2: W - R, y1: yy, y2: yy, stroke: '#e2e8f0' }));
            svg.appendChild(svgEl('text', { x: L - 4, y: yy + 3, 'text-anchor': 'end', 'font-size': 9, fill: '#64748b' }, compact(v)));
        });

        var every = Math.ceil(n / 8);
        c.labels.forEach(function (label, i) {
            if (i % every !== 0) { return; }
            var short = label.length > 9 ? label.slice(0, 8) + '…' : label;
            svg.appendChild(svgEl('text', { x: L + step * i + step / 2, y: H - B + 13, 'text-anchor': 'middle', 'font-size': 9, fill: '#64748b' }, short));
        });

        c.series.forEach(function (s, si) {
            var color = COLORS[si % COLORS.length];
            if (c.type === 'line') {
                var pts = s.values.map(function (v, i) { return (L + step * i + step / 2) + ',' + y(v); }).join(' ');
                svg.appendChild(svgEl('polyline', { points: pts, fill: 'none', stroke: color, 'stroke-width': 2, 'stroke-linejoin': 'round' }));
            }
            s.values.forEach(function (v, i) {
                var tip = svgEl('title', {}, c.labels[i] + (c.series.length > 1 ? ' · ' + s.name : '') + ': ' + (c.unit === 'Rs' ? 'Rs ' : '') + Number(v).toLocaleString('en-US') + (c.unit === '%' ? '%' : ''));
                var shape;
                if (c.type === 'line') {
                    shape = svgEl('circle', { cx: L + step * i + step / 2, cy: y(v), r: n > 20 ? 2 : 3, fill: color });
                } else {
                    var bw = Math.max(2, (step * 0.7) / c.series.length);
                    var x = L + step * i + step * 0.15 + bw * si;
                    var top = Math.min(y(v), y(0)), h = Math.max(1, Math.abs(y(v) - y(0)));
                    shape = svgEl('rect', { x: x, y: top, width: bw, height: h, rx: 2, fill: color });
                }
                shape.appendChild(tip);
                svg.appendChild(shape);
            });
        });

        var box = el('div', 'aia-chart');
        if (c.title) { box.appendChild(el('b', null, c.title + (c.unit ? ' (' + c.unit + ')' : ''))); }
        box.appendChild(svg);
        if (c.series.length > 1) {
            var legend = el('div', 'aia-legend');
            c.series.forEach(function (s, si) {
                var item = el('span', null, s.name);
                var dot = el('i'); dot.style.background = COLORS[si % COLORS.length];
                item.insertBefore(dot, item.firstChild);
                legend.appendChild(item);
            });
            box.appendChild(legend);
        }
        return box;
    }

    // ---- tables ----
    function table(t) {
        var box = el('div', 'aia-table');
        if (t.title) { box.appendChild(el('b', null, t.title)); }
        var scrollBox = el('div', 'aia-table-scroll');
        var tbl = el('table'), head = el('tr');
        var numeric = function (v) { return /^[▲▼+\-−]?\s*(rs\.?\s*)?[\d.,]+\s*(%|lakh|crore|cr|l|k|million)?$/i.test(String(v).trim()); };
        t.columns.forEach(function (c, i) {
            var th = el('th', null, c);
            if (i > 0 && t.rows.every(function (r) { return !r[i] || numeric(r[i]); })) { th.className = 'is-num'; }
            head.appendChild(th);
        });
        var thead = el('thead'); thead.appendChild(head); tbl.appendChild(thead);
        var tbody = el('tbody');
        t.rows.forEach(function (r) {
            var tr = el('tr');
            r.forEach(function (v, i) {
                var td = el('td', null, v), cls = [];
                if (i > 0 && numeric(v)) { cls.push('is-num'); }
                if (/^\s*(▲|\+)/.test(v)) { cls.push('is-up'); }
                if (/^\s*(▼|−|-\s*\d)/.test(v)) { cls.push('is-down'); }
                td.className = cls.join(' ');
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        });
        tbl.appendChild(tbody);
        scrollBox.appendChild(tbl);
        box.appendChild(scrollBox);
        if (t.note) { box.appendChild(el('small', null, t.note)); }
        return box;
    }

    // ---- talking to the server ----
    function load() {
        state.loaded = true;
        greet();
        fetch(cfg.urls.show, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (json) {
                var data = json && json.data;
                if (!data || !data.messages || !data.messages.length) { return; }
                body.innerHTML = '';
                data.messages.forEach(function (m) {
                    if (m.role === 'user') { userBubble(m.text); return; }
                    var b = botBubble(m.text);
                    (m.tables || []).forEach(function (t) { b.bubble.appendChild(table(t)); });
                    (m.charts || []).forEach(function (c) { b.bubble.appendChild(chart(c)); });
                    if ((m.tables || []).length || (m.charts || []).length) { b.bubble.classList.add('is-wide'); }
                });
                if (data.replies && data.replies.options) { chips(data.replies.options); }
                if (data.continue) { send(null, true); }
                scroll();
            })
            .catch(function () { /* the greeting stays */ });
    }

    // carryOn: the last step stopped for time, ask for the next one. retry: the same text again, already on screen.
    function send(text, carryOn, retry) {
        if (state.busy) { return; }
        text = text === null || text === undefined ? null : String(text).trim();
        if (!carryOn && !text) { return; }

        clearChips();
        if (text && !retry) { userBubble(text); }
        if (text) { state.lastText = text; }
        setBusy(true);

        var bot = botBubble('');
        var status = el('div', 'aia-status');
        status.innerHTML = '<span class="aia-dots"><i></i><i></i><i></i></span><span></span>';
        status.lastChild.textContent = carryOn ? 'Jari hai' : 'Soch rahi hoon';
        bot.bubble.appendChild(status);
        var carry = false, finished = false;

        function fail(message, retry) {
            status.remove();
            var err = el('div', 'aia-error', message);
            if (retry && state.lastText) {
                var again = el('button', null, 'Dobara bhejein');
                again.type = 'button';
                again.addEventListener('click', function () { if (bot.text.textContent.trim()) { err.remove(); } else { bot.bubble.remove(); } send(state.lastText, false, true); });
                err.appendChild(again);
            }
            bot.bubble.appendChild(err);
            scroll();
        }

        function handle(event, data) {
            if (event === 'text') {
                bot.text.textContent += data.delta || '';
                if (status.parentNode && bot.text.textContent.trim()) { status.lastChild.textContent = 'Likh rahi hoon'; }
            } else if (event === 'reset') {
                bot.text.textContent = '';
            } else if (event === 'tool') {
                status.lastChild.textContent = (TOOL_LABELS[data.name] || 'Data dekh rahi hoon') + '…';
                bot.bubble.appendChild(status);
            } else if (event === 'table') {
                bot.bubble.classList.add('is-wide');
                bot.bubble.insertBefore(table(data), status.parentNode ? status : null);
            } else if (event === 'chart') {
                bot.bubble.classList.add('is-wide');
                bot.bubble.insertBefore(chart(data), status.parentNode ? status : null);
            } else if (event === 'replies') {
                state.pendingChips = data.options;
            } else if (event === 'continue') {
                carry = true;
            } else if (event === 'error') {
                finished = true;
                fail(data.message || 'Abhi jawab nahi mil saka.', true);
            } else if (event === 'done') {
                finished = true;
            }
            scroll();
        }

        var payload = carryOn ? { continue: true, date_basis: state.basis } : { text: text, date_basis: state.basis };

        fetch(cfg.urls.send, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'text/event-stream', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload)
        }).then(function (res) {
            var type = res.headers.get('content-type') || '';
            if (!res.ok || type.indexOf('text/event-stream') === -1) {
                return res.json().catch(function () { return {}; }).then(function (json) {
                    var msg = res.status === 419 ? 'Session khatam ho gaya — page refresh kar ke dobara likhein.'
                        : res.status === 401 ? 'Login dobara karein.'
                        : (json && json.message) || 'Abhi jawab nahi mil saka.';
                    finished = true;
                    fail(msg, res.status >= 500 || res.status === 409);
                });
            }
            var reader = res.body.getReader(), decoder = new TextDecoder(), buffer = '';
            function pump() {
                return reader.read().then(function (r) {
                    if (r.done) { return; }
                    buffer += decoder.decode(r.value, { stream: true });
                    var parts = buffer.split('\n\n');
                    buffer = parts.pop();
                    parts.forEach(function (part) {
                        var ev = 'message', data = '';
                        part.split('\n').forEach(function (line) {
                            if (line.indexOf('event: ') === 0) { ev = line.slice(7); }
                            else if (line.indexOf('data: ') === 0) { data += line.slice(6); }
                        });
                        try { handle(ev, JSON.parse(data || '{}')); } catch (e) { /* skip a broken event */ }
                    });
                    return pump();
                });
            }
            return pump();
        }).catch(function () {
            if (!finished) { finished = true; fail('Connection toot gaya.', true); }
        }).then(function () {
            if (!finished) { fail('Jawab poora nahi aaya.', true); }
            if (status.parentNode) { status.remove(); }
            if (!bot.text.textContent.trim() && !bot.bubble.querySelector('.aia-chart, .aia-table, .aia-error')) { bot.bubble.remove(); }
            setBusy(false);
            if (carry) { send(null, true); return; }
            if (state.pendingChips) { chips(state.pendingChips); state.pendingChips = null; }
        });
    }

    function newChat() {
        if (state.busy) { return; }
        fetch(cfg.urls.destroy, { method: 'DELETE', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' } })
            .finally(greet);
    }

    function open() {
        panel.classList.add('is-open');
        launch.style.display = 'none';
        store.set('aia-open', '1');
        if (!state.loaded) { load(); }
        setTimeout(function () { input.focus(); }, 50);
    }

    function close() {
        panel.classList.remove('is-open');
        launch.style.display = '';
        store.set('aia-open', '0');
    }

    launch.addEventListener('click', open);
    root.querySelector('[data-aia="close"]').addEventListener('click', close);
    root.querySelector('[data-aia="new"]').addEventListener('click', newChat);
    basisBtns.forEach(function (b) { b.addEventListener('click', function () { setBasis(b.dataset.basis); }); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel.classList.contains('is-open')) { close(); } });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var text = input.value;
        if (!text.trim()) { return; }
        input.value = '';
        input.style.height = '';
        send(text);
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }
    });
    input.addEventListener('input', function () { input.style.height = ''; input.style.height = Math.min(140, input.scrollHeight) + 'px'; });

    setBasis(state.basis);
    if (store.get('aia-open') === '1') { open(); }
})();
</script>
@endif

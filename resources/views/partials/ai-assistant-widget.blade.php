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
                // Page tools (AI.7): the app's folder, so a path like /orders-view opens under it.
                'base' => rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/'),
                'snapshotChars' => (int) config('ai_assistant.max_snapshot_chars', 7000),
                'greeting' => "Assalam o alaikum{$aiPerson}! Main {$aiName} hoon, aap ki sales assistant. Sales ka khulasa, koi order, customer ya product dhoondhna ho, ya kisi screen pe le chalna ho — jo poochna ho poochein.",
                'starters' => ['Is mahine ka overview do', 'Pichle mahine se muqabla karo', 'Bikri kaise badhayein?', 'Aaj kaunsi shifts khuli hain?'],
                'maxChars' => (int) config('ai_assistant.max_message_chars', 2000),
                'voice' => $aiAvailability->speech() ? [
                    'speak' => route('ai-assistant.speech'),
                    'listen' => route('ai-assistant.listen'),
                    'key' => $aiAvailability->voiceKey(),
                ] : null,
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
    .aia-panel.is-aside { right: auto; left: 20px; }
    .aia-spot { position: fixed; z-index: 2000; pointer-events: none; border: 3px solid #f59e0b; border-radius: 10px; transition: left .25s, top .25s, width .25s, height .25s;
        box-shadow: 0 0 0 4px rgba(245, 158, 11, .3), 0 8px 24px rgba(15, 23, 42, .25); animation: aia-spot 1.4s ease-in-out infinite; }
    @keyframes aia-spot { 0%, 100% { box-shadow: 0 0 0 4px rgba(245, 158, 11, .3), 0 8px 24px rgba(15, 23, 42, .25); } 50% { box-shadow: 0 0 0 10px rgba(245, 158, 11, .12), 0 8px 24px rgba(15, 23, 42, .25); } }
    .aia-spot-note { position: fixed; z-index: 2001; pointer-events: none; max-width: 260px; padding: 8px 11px; border-radius: 10px; background: #0f172a; color: #fff;
        font: 600 12.5px/1.45 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; box-shadow: 0 10px 30px rgba(15, 23, 42, .3); }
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
    .aia-mic { flex: none; display: grid; place-items: center; width: 40px; height: 40px; border: 1px solid var(--aia-line); border-radius: 10px; background: #fff; color: var(--aia-green); cursor: pointer; }
    .aia-mic svg { width: 18px; height: 18px; }
    .aia-mic.is-listening { border-color: #dc2626; background: #dc2626; color: #fff; animation: aia-pulse 1.2s infinite; }
    .aia-mic.is-speaking { border-color: var(--aia-green); background: var(--aia-green); color: #fff; }
    @keyframes aia-pulse { 0% { box-shadow: 0 0 0 0 rgba(220, 38, 38, .45); } 70% { box-shadow: 0 0 0 10px rgba(220, 38, 38, 0); } 100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0); } }
    .aia-voicebar { display: flex; align-items: center; gap: 8px; padding: 8px 12px; border-top: 1px solid var(--aia-line); background: var(--aia-green-soft); font-size: 12.5px; color: var(--aia-ink); }
    .aia-voicebar[hidden] { display: none; }
    .aia-voicebar .aia-vtext { flex: 1; min-width: 0; font-weight: 600; }
    .aia-voicebar button { border: 1px solid #a5d6a7; border-radius: 8px; padding: 4px 9px; background: #fff; color: var(--aia-green); font-size: 12px; font-weight: 700; cursor: pointer; }
    .aia-voicebar .aia-vstop { border-color: #fecaca; color: #b91c1c; }
    .aia-bars { display: inline-flex; align-items: flex-end; gap: 2px; height: 14px; }
    .aia-bars i { width: 3px; height: 4px; border-radius: 2px; background: var(--aia-green); }
    .aia-voicebar.is-listening .aia-bars i { background: #dc2626; }
    .aia-voicebar.is-listening .aia-bars i, .aia-voicebar.is-speaking .aia-bars i { animation: aia-bar .9s infinite ease-in-out; }
    .aia-bars i:nth-child(2) { animation-delay: .15s !important; } .aia-bars i:nth-child(3) { animation-delay: .3s !important; } .aia-bars i:nth-child(4) { animation-delay: .45s !important; }
    @keyframes aia-bar { 0%, 100% { height: 4px; } 50% { height: 14px; } }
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
        @if ($aiWidget['voice'])
            <div class="aia-voicebar" hidden>
                <span class="aia-bars" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                <span class="aia-vtext" aria-live="polite"></span>
                <button type="button" data-aia="lang" title="Awaaz ki zaban / Voice language">اردو</button>
                <button type="button" class="aia-vstop" data-aia="vstop">Band</button>
            </div>
        @endif
        <form class="aia-foot">
            @if ($aiWidget['voice'])
                <button type="button" class="aia-mic" data-aia="mic" title="Bol kar poochein" aria-label="Speak">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0014 0"/><path d="M12 18v4"/></svg>
                </button>
            @endif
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
        margin: 'Profit dekh rahi hoon',
        navigate: 'Page khol rahi hoon',
        highlight: 'Ishara kar rahi hoon',
        click: 'Button daba rahi hoon',
        read_page: 'Page padh rahi hoon',
        find_orders: 'Orders dhoond rahi hoon',
        order_detail: 'Order ki tafseel dekh rahi hoon',
        customer_lookup: 'Customer dhoond rahi hoon',
        product_lookup: 'Product aur stock dekh rahi hoon',
        shift_status: 'Shift aur terminal dekh rahi hoon'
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
        return fetch(cfg.urls.show, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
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
                if (data.continue && !pageTools.pending()) { send(null, true); }
                scroll();
            })
            .catch(function () { /* the greeting stays */ });
    }

    // carryOn: the last step stopped for time, ask for the next one. retry: the same text again, already on screen.
    // spoken: the person spoke this (or it carries on a spoken turn): the reply is read aloud.
    // results: what the page tools found (AI.7); they are the next step of the turn.
    function send(text, carryOn, retry, spoken, results) {
        if (state.busy) { return; }
        if (!spoken && voice) { voice.end(); }
        text = text === null || text === undefined ? null : String(text).trim();
        if (!carryOn && !text && !results) { return; }
        if (text) { pageTools.unspot(); }

        clearChips();
        if (text && !retry) { userBubble(text); }
        if (text) { state.lastText = text; }
        setBusy(true);

        var bot = botBubble('');
        var status = el('div', 'aia-status');
        status.innerHTML = '<span class="aia-dots"><i></i><i></i><i></i></span><span></span>';
        status.lastChild.textContent = results ? 'Page dekh rahi hoon' : carryOn ? 'Jari hai' : 'Soch rahi hoon';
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
                if (spoken && voice) { voice.feed(data.delta || ''); }
                if (status.parentNode && bot.text.textContent.trim()) { status.lastChild.textContent = 'Likh rahi hoon'; }
            } else if (event === 'reset') {
                bot.text.textContent = '';
                if (spoken && voice) { voice.hush(); }
            } else if (event === 'heard') {
                var mine = body.querySelectorAll('.aia-msg.is-user');
                if (mine.length && data.text) { mine[mine.length - 1].textContent = data.text; }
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
            } else if (event === 'tools') {
                state.pendingTools = data;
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

        var payload = results ? { tool_results: results, date_basis: state.basis }
            : carryOn ? { continue: true, date_basis: state.basis } : { text: text, date_basis: state.basis, page: pageTools.where() };
        if (spoken && voice) { payload.voice = voice.lang(); }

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
            if (carry) { send(null, true, false, spoken); return; }
            if (state.pendingChips) { chips(state.pendingChips); state.pendingChips = null; }
            var tools = state.pendingTools;
            state.pendingTools = null;
            if (tools && tools.tools && tools.tools.length && !bot.bubble.querySelector('.aia-error')) {
                // Pages open after the message has been said (a reload would cut the voice off).
                var go = function () { runPageTools(tools.tools, tools.deferred, spoken); };
                if (spoken && voice) { voice.finish().then(go); } else { go(); }
                return;
            }
            if (spoken && voice) { voice.answered(bot.bubble.querySelector('.aia-error') !== null); }
        });
    }

    // ---- page tools: running them, and what happens with their results ----
    var pageWait = null;
    function pageStatus(on) {
        if (pageWait) { pageWait.bubble.remove(); pageWait = null; }
        if (!on) { return; }
        pageWait = botBubble('');
        var st = el('div', 'aia-status');
        st.innerHTML = '<span class="aia-dots"><i></i><i></i><i></i></span><span></span>';
        st.lastChild.textContent = 'Page dekh rahi hoon…';
        pageWait.bubble.appendChild(st);
    }
    function runPageTools(tools, deferred, spoken) {
        // A turn waiting for its page tools holds the chat until they report back.
        if (!deferred) { setBusy(true); pageStatus(true); }
        pageTools.start(tools, deferred, spoken, pageToolsDone);
    }
    function pageToolsDone(run) {
        pageStatus(false);
        if (run.deferred) {
            // The turn already answered: the results are only recorded, for the next message.
            fetch(cfg.urls.send, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ tool_results: run.results })
            }).catch(function () { /* the next message says they did not come back */ });
            if (run.spoken && voice) { voice.answered(false); }
            return;
        }
        setBusy(false);
        send(null, false, false, run.spoken, run.results);
    }

    function newChat() {
        if (state.busy) { return; }
        if (voice) { voice.end(); }
        fetch(cfg.urls.destroy, { method: 'DELETE', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' } })
            .finally(greet);
    }

    function open() {
        panel.classList.add('is-open');
        launch.style.display = 'none';
        store.set('aia-open', '1');
        if (!state.loaded) { state.loading = load(); }
        setTimeout(function () { input.focus(); }, 50);
    }

    function close() {
        if (voice) { voice.end(); }
        panel.classList.remove('is-open');
        launch.style.display = '';
        store.set('aia-open', '0');
    }

    // ---- voice (AI.6; ported from the ssis demo guide's voice.ts) ----
    // Mic: record, stop on a pause, send the WAV for text. Reply: read aloud sentence by sentence
    // as it streams. A spoken turn keeps the conversation going: after the answer the mic listens
    // again, until the person is quiet or presses Band.
    var voice = cfg.voice ? (function () {
        var micBtn = root.querySelector('[data-aia="mic"]');
        var bar = root.querySelector('.aia-voicebar');
        var barText = bar.querySelector('.aia-vtext');
        var langBtn = bar.querySelector('[data-aia="lang"]');
        var RATE = 16000;
        var LABELS = {
            ur: { listen: 'Sun rahi hoon… bolein', think: 'Samajh rahi hoon…', speak: 'Bol rahi hoon', heardNothing: 'Kuch suna nahi — mic dabake dobara bolein', denied: 'Mic ki ijazat dein (address bar ke mic icon se)', noMic: 'Mic nahi mila', failed: 'Sun nahi saki — dobara bolein' },
            en: { listen: 'Listening… speak now', think: 'Thinking…', speak: 'Speaking', heardNothing: 'Did not hear anything — tap the mic to try again', denied: 'Allow the microphone (mic icon in the address bar)', noMic: 'No microphone found', failed: 'Could not hear that — try again' }
        };
        var lang = store.get('aia-voice-lang') === 'en' ? 'en' : 'ur';
        var active = false, quiet = false, phase = 'idle', cancelListen = null, context = null;
        var queue = [], current = null, pending = '', firstOfReply = true, generation = 0, onIdle = null;

        function label(key) { return LABELS[lang][key]; }

        function setPhase(next, text) {
            phase = next;
            bar.hidden = next === 'idle' && !text;
            bar.className = 'aia-voicebar' + (next === 'listening' ? ' is-listening' : next === 'speaking' ? ' is-speaking' : '');
            barText.textContent = text || (next === 'listening' ? label('listen') : next === 'thinking' ? label('think') : next === 'speaking' ? label('speak') : '');
            micBtn.classList.toggle('is-listening', next === 'listening');
            micBtn.classList.toggle('is-speaking', next === 'speaking');
            langBtn.textContent = lang === 'ur' ? 'اردو' : 'English';
        }

        // ---- listening ----
        function merge(chunks) {
            var total = chunks.reduce(function (n, c) { return n + c.length; }, 0), out = new Float32Array(total), offset = 0;
            chunks.forEach(function (c) { out.set(c, offset); offset += c.length; });
            return out;
        }
        function downsample(input, from, to) {
            if (from === to) { return input; }
            var ratio = from / to, out = new Float32Array(Math.floor(input.length / ratio));
            for (var i = 0; i < out.length; i++) {
                var start = Math.floor(i * ratio), end = Math.min(input.length, Math.floor((i + 1) * ratio)), sum = 0;
                for (var j = start; j < end; j++) { sum += input[j]; }
                out[i] = sum / Math.max(1, end - start);
            }
            return out;
        }
        function wav(samples, rate) {
            var buffer = new ArrayBuffer(44 + samples.length * 2), view = new DataView(buffer);
            var text = function (offset, value) { for (var i = 0; i < value.length; i++) { view.setUint8(offset + i, value.charCodeAt(i)); } };
            text(0, 'RIFF'); view.setUint32(4, 36 + samples.length * 2, true); text(8, 'WAVE'); text(12, 'fmt ');
            view.setUint32(16, 16, true); view.setUint16(20, 1, true); view.setUint16(22, 1, true); view.setUint32(24, rate, true);
            view.setUint32(28, rate * 2, true); view.setUint16(32, 2, true); view.setUint16(34, 16, true); text(36, 'data');
            view.setUint32(40, samples.length * 2, true);
            for (var i = 0; i < samples.length; i++) {
                var x = Math.max(-1, Math.min(1, samples[i]));
                view.setInt16(44 + i * 2, x < 0 ? x * 0x8000 : x * 0x7fff, true);
            }
            return new Blob([buffer], { type: 'audio/wav' });
        }

        // Records until a pause after speech; resolves with the text, null (nothing said) or an error code.
        function record() {
            var cancelled = false, finish = null, upload = window.AbortController ? new AbortController() : null;
            var promise = new Promise(function (resolve) {
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { resolve({ error: 'noMic' }); return; }
                navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } }).then(function (stream) {
                    if (cancelled) { stream.getTracks().forEach(function (t) { t.stop(); }); resolve({ cancelled: true }); return; }
                    context = context || new (window.AudioContext || window.webkitAudioContext)();
                    context.resume();
                    var source = context.createMediaStreamSource(stream);
                    // ScriptProcessor is old but works in every browser, with no worklet file to serve.
                    var processor = context.createScriptProcessor(4096, 1, 1);
                    var chunks = [], rate = context.sampleRate, samples = 0, floor = 0, floorFrames = 0, speechAt = -1, lastVoice = 0, voiced = 0;
                    var stop = function (heard) {
                        processor.onaudioprocess = null;
                        source.disconnect(); processor.disconnect();
                        stream.getTracks().forEach(function (t) { t.stop(); });
                        if (cancelled) { resolve({ cancelled: true }); return; }
                        if (!heard) { resolve({ text: null }); return; }
                        setPhase('thinking');
                        // From a little before the speech began, at 16 kHz.
                        var audio = merge(chunks).subarray(Math.max(0, Math.floor((speechAt - 0.3) * rate)));
                        fetch(cfg.voice.listen + '?lang=' + lang, {
                            method: 'POST', credentials: 'same-origin', signal: upload ? upload.signal : undefined,
                            headers: { 'Content-Type': 'audio/wav', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                            body: wav(downsample(audio, rate, RATE), RATE)
                        }).then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
                          .then(function (json) { resolve({ text: json && json.data ? json.data.text : null }); })
                          .catch(function () { resolve(cancelled ? { cancelled: true } : { error: 'failed' }); });
                    };
                    finish = function () { stop(false); };
                    processor.onaudioprocess = function (event) {
                        var input = event.inputBuffer.getChannelData(0), sum = 0;
                        chunks.push(new Float32Array(input));
                        samples += input.length;
                        for (var i = 0; i < input.length; i++) { sum += input[i] * input[i]; }
                        var level = Math.sqrt(sum / input.length), seconds = samples / rate;
                        // The first third of a second sets the room's noise level.
                        if (seconds < 0.35) { floor = (floor * floorFrames + level) / ++floorFrames; return; }
                        if (level > Math.max(0.015, floor * 2.5)) {
                            if (speechAt < 0) { speechAt = seconds; }
                            lastVoice = seconds;
                            voiced += input.length / rate;
                        }
                        // A pause of 1.1 s after speaking ends it (ssis: shorter pauses cut Urdu speakers off mid-sentence).
                        if (speechAt >= 0 && seconds - lastVoice > 1.1) {
                            if (voiced >= 0.25) { stop(true); return; }
                            speechAt = -1; voiced = 0; // a click or a cough
                        }
                        if ((speechAt < 0 && seconds > 7) || seconds > 25) { stop(speechAt >= 0); }
                    };
                    source.connect(processor);
                    processor.connect(context.destination);
                }).catch(function (e) {
                    resolve({ error: e && e.name === 'NotAllowedError' ? 'denied' : 'noMic' });
                });
            });
            return { promise: promise, cancel: function () { cancelled = true; if (upload) { upload.abort(); } if (finish) { finish(); } } };
        }

        function listen() {
            if (state.busy) { return; }
            hush();
            setPhase('listening');
            var rec = record();
            cancelListen = rec.cancel;
            rec.promise.then(function (result) {
                cancelListen = null;
                if (result.cancelled) { return; }
                if (result.error) { active = false; setPhase('idle', label(result.error)); return; }
                if (!result.text) { active = false; setPhase('idle', label('heardNothing')); return; }
                // No spoken filler ("Acha, ek lamha" sounded put on, user 2026-12-01): the bar says it is thinking.
                send(result.text, false, false, true);
            });
        }

        // ---- speaking ----
        function forSpeech(text) {
            return text.replace(/(\d)\.00(?!\d)/g, '$1').replace(/[▲▼▶►→←•*_#`|]/g, ' ').replace(/[()[\]{}"“”]/g, ' ').replace(/\s+/g, ' ').trim();
        }
        // Where the next piece ends (just past its mark), at or after `from`; -1 while still being written. Never inside a number.
        function breakIn(text, marks, from) {
            for (var i = from || 0; i < text.length; i++) {
                var ch = text[i];
                if (!marks.test(ch)) { continue; }
                if ((ch === '.' || ch === ',') && /\d/.test(text[i - 1] || '')) {
                    if (i + 1 === text.length) { return -1; }
                    if (/\d/.test(text[i + 1])) { continue; }
                }
                return i + 1;
            }
            return -1;
        }
        function audioFor(text) {
            var a = new Audio();
            a.preload = 'auto';
            a.src = cfg.voice.speak + '?' + new URLSearchParams({ text: text, lang: lang, v: cfg.voice.key }).toString();
            return a;
        }
        function release(item) {
            var a = item && item.audio;
            if (!a) { return; }
            a.onplaying = a.onended = a.onerror = null;
            a.pause();
            a.removeAttribute('src');
            try { a.load(); } catch (e) { /* ignore */ }
            item.audio = null;
        }
        // At most two sentences are being voiced at once (the one playing and the next): ElevenLabs
        // refuses more at a time (HTTP 429, seen live 2026-12-01) and the skipped sentences cut the answer.
        function prefetch() {
            if (queue[0] && !queue[0].audio) { queue[0].audio = audioFor(queue[0].text); }
        }
        function play(item) {
            var mine = generation, a = item.audio || (item.audio = audioFor(item.text));
            var done = function () { if (mine === generation && current === item) { next(); } };
            a.onended = done;
            // A sentence that could not be voiced is asked for once more, then skipped (not waited on).
            a.onerror = function () {
                if (mine !== generation || current !== item) { return; }
                if (item.retried) { done(); return; }
                item.retried = true;
                release(item);
                setTimeout(function () { if (mine === generation && current === item) { play(item); } }, 800);
            };
            var played = a.play();
            if (played && played.catch) { played.catch(function () { if (a.onerror) { a.onerror(); } }); }
        }
        function next() {
            release(current);
            current = queue.shift() || null;
            if (!current) {
                var idle = onIdle; onIdle = null;
                if (phase === 'speaking') { setPhase('idle'); }
                if (idle) { idle(); }
                return;
            }
            setPhase('speaking');
            play(current);
            prefetch();
        }
        function enqueue(written) {
            var spoken = forSpeech(written);
            while (spoken.length > 550) { // the server reads at most 600 characters at a time
                var cut = spoken.lastIndexOf(' ', 550);
                queue.push({ text: spoken.slice(0, cut > 0 ? cut : 550) });
                spoken = spoken.slice(cut > 0 ? cut + 1 : 550);
            }
            if (spoken !== '') { queue.push({ text: spoken }); }
            if (!queue.length) { return; }
            firstOfReply = false;
            if (!current) { next(); } else { prefetch(); }
        }
        function feed(delta) {
            if (!active) { return; }
            pending += delta;
            // The very first words are cut at a comma, so the voice starts sooner.
            if (firstOfReply && breakIn(pending, /[.!?؟۔\n]/) < 0 && pending.length > 30) {
                var cut = breakIn(pending, /[,،]/, 12);
                if (cut > 0) { enqueue(pending.slice(0, cut)); pending = pending.slice(cut); }
            }
            var end = breakIn(pending, /[.!?؟۔\n]/);
            while (end > 0) { enqueue(pending.slice(0, end)); pending = pending.slice(end); end = breakIn(pending, /[.!?؟۔\n]/); }
        }
        function hush() {
            generation++;
            queue.forEach(release); release(current);
            queue = []; current = null; pending = ''; onIdle = null; firstOfReply = true;
        }


        function end() {
            active = false; quiet = false;
            if (cancelListen) { cancelListen(); cancelListen = null; }
            hush();
            setPhase('idle');
        }

        micBtn.addEventListener('click', function () {
            if (phase === 'listening') { end(); return; }
            if (state.busy) { return; }
            active = true;
            listen();
        });
        bar.querySelector('[data-aia="vstop"]').addEventListener('click', end);
        langBtn.addEventListener('click', function () {
            lang = lang === 'ur' ? 'en' : 'ur';
            store.set('aia-voice-lang', lang);
            langBtn.textContent = lang === 'ur' ? 'اردو' : 'English';
            if (phase !== 'idle') { setPhase(phase); }
        });

        return {
            lang: function () { return lang; },
            feed: feed,
            hush: hush,
            end: end,
            // Says the rest of the reply; resolves once it has been said (or after 30 s), without listening again.
            finish: function () {
                return new Promise(function (resolve) {
                    if (!active) { resolve(); return; }
                    if (pending.trim() !== '') { enqueue(pending); }
                    pending = ''; firstOfReply = true;
                    var timer = setTimeout(resolve, 30000);
                    var go = function () { clearTimeout(timer); resolve(); };
                    if (current || queue.length) { onIdle = go; } else { go(); }
                });
            },
            // After a page reload in a spoken chat: the next reply is read aloud if the browser allows
            // sound without a click, and the mic does not open by itself (it needs a click again).
            speakOnly: function () { active = true; quiet = true; },
            // The reply is complete: say the rest, then listen again (the conversation goes on) unless it failed.
            answered: function (failed) {
                if (!active) { return; }
                if (failed) { hush(); active = false; setPhase('idle'); return; }
                if (quiet) {
                    if (pending.trim() !== '') { enqueue(pending); }
                    pending = ''; firstOfReply = true; quiet = false;
                    var stop = function () { active = false; setPhase('idle'); };
                    if (current || queue.length) { onIdle = stop; } else { stop(); }
                    return;
                }
                if (pending.trim() !== '') { enqueue(pending); }
                pending = ''; firstOfReply = true;
                var again = function () { if (active) { listen(); } };
                if (current || queue.length) { onIdle = again; } else { again(); }
            }
        };
    })() : null;

    // ---- page tools (AI.7; ported from the ssis demo guide's page-tools.ts / pointer.ts) ----
    // In the person's browser, with their own session: open a page, read it, point at one thing,
    // press what only shows or filters. A navigate (or a link) reloads the page: the run is kept in
    // sessionStorage before it leaves and carries on when the next page has loaded.
    var pageTools = (function () {
        var RUN = 'aia-run';
        var BASE = cfg.base || '';
        var SNAPSHOT = cfg.snapshotChars || 7000;
        var LOOKABLE = 'button, a[href], [role="tab"], [role="menuitem"], [role="button"], input[type="button"], input[type="submit"], th, label, legend, h1, h2, h3, h4, h5, .card-title, .card-header, .nav-link, .panel-title, .box-title, .select2-selection__rendered';
        var CLICKABLE = 'button, a[href], [role="tab"], [role="menuitem"], [role="button"], input[type="button"], input[type="submit"], .nav-link';
        // What only the person may press: anything that changes data, prints, downloads or leaves.
        var UNSAFE = /\b(save|update|delete|remove|destroy|approve|reject|void|cancel|submit|confirm|post|posting|issue|lock|unlock|close|closing|reopen|receive|adjust|transfer|create|add|new|edit|import|export|excel|csv|pdf|print|download|upload|send|email|sms|whatsapp|log ?out|sign ?out|reset|password|pay|payment|refund|return|merge|assign|change|status|mark|deliver|dispatch|block|unblock|activate|deactivate|enable|disable|generate|sync|apply|clear|empty|declare|impersonate|switch)\b/i;
        var UNSAFE_URL = /(^|[\/\-_.?=&])(delete|remove|destroy|change|status|update|edit|void|cancel|approve|reject|logout|export|excel|pdf|print|download|csv|store|save|create|post|insert|add|assign|impersonate|switch)([\/\-_.?=&]|$)/i;
        var leaving = false;
        window.addEventListener('beforeunload', function () { leaving = true; });
        window.addEventListener('pagehide', function () { leaving = true; });

        var sleep = function (ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); };
        function squash(text) { return String(text || '').replace(/\s+/g, ' ').trim(); }
        function save(run) { try { window.sessionStorage.setItem(RUN, JSON.stringify(run)); } catch (e) { /* private mode */ } }
        function forget() { try { window.sessionStorage.removeItem(RUN); } catch (e) { /* private mode */ } }
        function stored() { try { return JSON.parse(window.sessionStorage.getItem(RUN) || 'null'); } catch (e) { return null; } }

        // The path as the assistant knows it: without the app's folder.
        function here() {
            var path = window.location.pathname;
            if (BASE && path.indexOf(BASE + '/') === 0) { path = path.slice(BASE.length); }
            return path + window.location.search;
        }
        function bare(path) { return String(path || '').split('?')[0].replace(/\/+$/, '') || '/'; }

        function isVisible(node) {
            if (root.contains(node) || (node.closest && node.closest('.aia-spot, .aia-spot-note'))) { return false; }
            var rect = node.getBoundingClientRect();
            if (rect.width <= 0 || rect.height <= 0) { return false; }
            var style = window.getComputedStyle(node);
            return style.visibility !== 'hidden' && style.display !== 'none';
        }
        function labelOf(node) {
            var text = squash(node.innerText);
            if (!text && node.tagName === 'INPUT') { text = squash(node.value); }
            return text || squash(node.getAttribute('aria-label')) || squash(node.getAttribute('title'));
        }
        // An open dialog sits on top of the page, so it is what the person is looking at.
        function openDialog() {
            var open = [].slice.call(document.querySelectorAll('.modal.show, .modal.in, [role="dialog"], [role="alertdialog"], .swal2-popup'))
                .filter(function (d) { return !root.contains(d) && isVisible(d); });
            return open.length ? open[open.length - 1] : null;
        }
        function pageArea() {
            return document.querySelector('main') || document.querySelector('.content-wrapper') || document.querySelector('.pcoded-content') || document.body;
        }
        function candidates(scope) {
            return [].slice.call(scope.querySelectorAll(LOOKABLE)).filter(isVisible)
                .map(function (node) { return { node: node, label: labelOf(node) }; })
                .filter(function (c) { return c.label && c.label.length <= 60; });
        }
        function labels(scope, limit) {
            var seen = {}, out = [];
            candidates(scope).forEach(function (c) { if (!seen[c.label] && out.length < limit) { seen[c.label] = true; out.push(c.label); } });
            return out;
        }
        // Visible text, table rows one per line.
        function readable(node) {
            return String(node.innerText || '').split('\n')
                .map(function (line) { return line.split('\t').map(squash).filter(Boolean).join(' | '); })
                .filter(Boolean).join('\n');
        }
        function fieldName(field) {
            if (field.id) {
                var forIt = document.querySelector('label[for="' + (window.CSS && CSS.escape ? CSS.escape(field.id) : field.id) + '"]');
                if (forIt) { return squash(forIt.innerText).slice(0, 40); }
            }
            var group = field.closest('label, .form-group, [class*="col-"]');
            var label = group && (group.tagName === 'LABEL' ? group : group.querySelector('label'));
            if (label) { return squash(label.innerText).slice(0, 40); }
            return squash(field.getAttribute('placeholder') || field.getAttribute('aria-label') || field.name || '').slice(0, 40);
        }
        // Filters and fields as they are set now (dates, branch, status …).
        function fields(scope) {
            var out = [];
            [].slice.call(scope.querySelectorAll('input, select, textarea')).forEach(function (field) {
                var type = String(field.type || '').toLowerCase();
                if (out.length >= 20 || root.contains(field) || ['hidden', 'password', 'button', 'submit', 'reset', 'file', 'image'].indexOf(type) >= 0) { return; }
                // select2 hides the select: its box is what shows.
                var shown = field.tagName === 'SELECT' && field.nextElementSibling && /select2/.test(field.nextElementSibling.className) ? field.nextElementSibling : field;
                if (!isVisible(shown)) { return; }
                var value = field.tagName === 'SELECT'
                    ? [].slice.call(field.selectedOptions || []).map(function (o) { return squash(o.text); }).join(', ')
                    : (type === 'checkbox' || type === 'radio') ? (field.checked ? 'ticked' : 'not ticked') : squash(field.value);
                out.push((fieldName(field) || 'field') + ': ' + (value || '(empty)'));
            });
            return out;
        }

        // The page as text for the assistant: where the person is, what can be pointed at, the filters, then what it says.
        function describe(max) {
            max = max || SNAPSHOT;
            var dialog = openDialog(), scope = dialog || pageArea();
            var parts = ['PAGE ' + here() + ' — "' + document.title + '"'];
            if (dialog) { parts.push('A dialog is open on top of the page; this describes the dialog.'); }
            parts.push('Labels that can be highlighted: ' + (labels(scope, 80).join(' | ') || '(none)'));
            var set = fields(scope);
            if (set.length) { parts.push('Filters / fields: ' + set.join('; ')); }
            var head = parts.join('\n') + '\nOn screen:\n', text = readable(scope), room = Math.max(0, max - head.length);
            return head + (text.length > room ? text.slice(0, Math.max(0, room - 22)) + '\n… (page continues)' : (text || '(nothing shown)'));
        }

        // The element a label means: a dialog over the page, exact over partial, clickable over a heading, the page over the sidebar.
        function find(label) {
            var wanted = squash(label).toLowerCase();
            if (!wanted) { return null; }
            var best = null, bestScore = 0;
            candidates(openDialog() || document.body).forEach(function (c) {
                var text = c.label.toLowerCase();
                var match = text === wanted ? 100 : text.indexOf(wanted) === 0 ? 60 : (wanted.length >= 3 && text.indexOf(wanted) >= 0) ? 40 : 0;
                if (!match) { return; }
                var score = match + (c.node.matches(CLICKABLE) ? 10 : 0) + (c.node.closest('main, .content-wrapper, .pcoded-content, .modal, [role="dialog"]') ? 5 : 0);
                if (score > bestScore) { best = c.node; bestScore = score; }
            });
            return best;
        }
        function notFound(label) {
            return 'Nothing visible is labelled "' + label + '". Labels visible now: ' + (labels(openDialog() || document.body, 80).join(' | ') || '(none)');
        }

        // ---- the spotlight ----
        var spot = null;
        function unspot() {
            if (!spot) { return; }
            spot.ring.remove();
            if (spot.note) { spot.note.remove(); }
            window.removeEventListener('scroll', spot.place, true);
            window.removeEventListener('resize', spot.place);
            document.removeEventListener('pointerdown', unspot, true);
            clearTimeout(spot.timer);
            panel.classList.remove('is-aside');
            spot = null;
        }
        function point(node, note, hold) {
            unspot();
            node.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'smooth' });
            return sleep(450).then(function () {
                var ring = el('div', 'aia-spot'), tip = note ? el('div', 'aia-spot-note', note) : null;
                document.body.appendChild(ring);
                if (tip) { document.body.appendChild(tip); }
                var place = function () {
                    var r = node.getBoundingClientRect(), pad = 6;
                    ring.style.left = (r.left - pad) + 'px';
                    ring.style.top = (r.top - pad) + 'px';
                    ring.style.width = (r.width + pad * 2) + 'px';
                    ring.style.height = (r.height + pad * 2) + 'px';
                    if (tip) {
                        var below = r.bottom + 14 + tip.offsetHeight < window.innerHeight;
                        tip.style.left = Math.max(8, Math.min(window.innerWidth - 270, r.left)) + 'px';
                        tip.style.top = (below ? r.bottom + 12 : Math.max(8, r.top - 12 - tip.offsetHeight)) + 'px';
                    }
                    // The chat moves to the other side when it covers what is pointed at.
                    var p = panel.getBoundingClientRect();
                    if (panel.classList.contains('is-open') && window.innerWidth > 640 && r.right > p.left && r.left < p.right && r.bottom > p.top && r.top < p.bottom) {
                        panel.classList.add('is-aside');
                    }
                };
                spot = { ring: ring, note: tip, place: place, timer: setTimeout(unspot, hold || 10000) };
                place();
                window.addEventListener('scroll', place, true);
                window.addEventListener('resize', place);
                setTimeout(function () { if (spot && spot.ring === ring) { document.addEventListener('pointerdown', unspot, true); } }, 50);
                return sleep(250);
            });
        }

        // ---- the four tools ----
        function highlight(input) {
            var label = String(input.label || ''), node = find(label);
            if (!node) { throw new Error(notFound(label)); }
            // On a phone the chat covers the page: it steps aside.
            if (window.innerWidth <= 640 && panel.classList.contains('is-open')) { close(); }
            return point(node, squash(input.note).slice(0, 160), 10000).then(function () {
                return 'Highlighted "' + labelOf(node) + '" (' + node.tagName.toLowerCase() + '). It stays until the person clicks or about ten seconds pass.';
            });
        }

        function refusal(node, label) {
            if (UNSAFE.test(label)) { return '"' + label + '" changes data, prints, downloads or leaves, so only the person may press it. Point at it with highlight and ask them.'; }
            var handler = String(node.getAttribute('onclick') || '') + ' ' + String(node.getAttribute('wire:click') || '');
            if (UNSAFE.test(handler) || UNSAFE_URL.test(handler)) { return '"' + label + '" runs an action, so only the person may press it. Point at it and ask them.'; }
            var form = node.closest('form');
            var submits = node.matches('input[type="submit"], button[type="submit"]') || (form && node.tagName === 'BUTTON' && !node.getAttribute('type'));
            if (submits && (!form || String(form.getAttribute('method') || 'get').toLowerCase() !== 'get' || form.hasAttribute('wire:submit') || form.hasAttribute('wire:submit.prevent'))) {
                return '"' + label + '" submits a form, so only the person may press it. Point at it and ask them.';
            }
            var link = node.closest('a[href]');
            if (link) {
                var href = String(link.getAttribute('href') || '');
                if (link.target === '_blank' || link.hasAttribute('download')) { return '"' + label + '" opens a new tab or downloads a file.'; }
                if (!/^(#|javascript:)/i.test(href)) {
                    var url = new URL(href, window.location.href);
                    if (url.origin !== window.location.origin) { return '"' + label + '" leaves this system.'; }
                    if (UNSAFE_URL.test(url.pathname + url.search)) { return '"' + label + '" goes to ' + url.pathname + ', which may change data or download a file. Ask the person to press it.'; }
                }
            }
            return null;
        }

        function click(input, run) {
            var label = String(input.label || ''), node = find(label);
            if (!node) { throw new Error(notFound(label)); }
            var pressed = labelOf(node) || label, no = refusal(node, pressed);
            if (no) { throw new Error(no); }
            return point(node, '', 900).then(function () {
                unspot();
                save(run);
                (node.closest(CLICKABLE) || node).click();
                return sleep(900);
            }).then(function () {
                // The page is going: the next one carries on from the stored run.
                if (leaving) { return new Promise(function () {}); }
                return sleep(500).then(function () {
                    return 'Clicked "' + pressed + '"' + (bare(here()) !== bare(run.from) ? '; the browser moved to ' + here() : '') + '.\n' + describe(SNAPSHOT - 80);
                });
            });
        }

        function navigate(input, run) {
            var page = squash(input.page);
            if (page.charAt(0) !== '/' || page.charAt(1) === '/') { throw new Error('"' + page + '" is not a path like /orders-view.'); }
            unspot();
            if (here() === page) { return Promise.resolve('Already open.\n' + describe(SNAPSHOT - 40)); }
            save(run);
            window.location.assign(BASE + page);
            return new Promise(function () {});
        }

        // The tool that was running when the page reloaded: it is done, and this is the page it led to.
        function arrived(tool) {
            if (tool.name === 'navigate') {
                var asked = String((tool.input || {}).page || '');
                return bare(here()) === bare(asked)
                    ? 'Opened ' + here() + '.\n' + describe(SNAPSHOT - 60)
                    : asked + ' did not open; the browser is on ' + here() + ' (no permission, or the record was not found).\n' + describe(SNAPSHOT - 140);
            }
            if (tool.name === 'click') {
                return 'Clicked "' + squash((tool.input || {}).label) + '"; the browser moved to ' + here() + '.\n' + describe(SNAPSHOT - 80);
            }
            return 'The page reloaded while this ran; the browser is now on ' + here() + '.';
        }

        function exec(tool, run) {
            try {
                var input = tool.input || {};
                if (tool.name === 'navigate') { return navigate(input, run); }
                if (tool.name === 'highlight') { return highlight(input); }
                if (tool.name === 'click') { return click(input, run); }
                if (tool.name === 'read_page') { return Promise.resolve(describe()); }
                return Promise.reject(new Error('There is no tool called ' + tool.name + '.'));
            } catch (e) {
                return Promise.reject(e);
            }
        }

        // One tool at a time, in order; the run is stored before each, so a reload never runs one twice.
        function loop(run, done) {
            if (!run.tools.length) { forget(); done(run); return; }
            var tool = run.tools[0];
            var step;
            if (run.started === tool.id) {
                step = Promise.resolve(arrived(tool));
            } else {
                run.started = tool.id;
                run.from = here();
                run.at = Date.now();
                save(run);
                step = exec(tool, run);
            }
            step.then(function (content) { return { id: tool.id, content: String(content), is_error: false }; },
                function (e) { return { id: tool.id, content: e && e.message ? String(e.message) : 'The tool failed.', is_error: true }; })
                .then(function (result) {
                    run.results.push(result);
                    run.tools.shift();
                    run.started = null;
                    save(run);
                    loop(run, done);
                });
        }

        return {
            start: function (tools, deferred, spoken, done) {
                loop({ tools: tools.slice(), results: [], deferred: !!deferred, spoken: !!spoken, started: null, at: Date.now() }, done);
            },
            // A run the last page left behind (it reloaded part-way), if it is recent.
            pending: function () {
                var run = stored();
                if (run && run.tools && Date.now() - (run.at || 0) < 120000) { return run; }
                if (run) { forget(); }
                return null;
            },
            resume: function (run, done) { loop(run, done); },
            where: function () { return { path: here().slice(0, 480), title: String(document.title || '').slice(0, 280) }; },
            unspot: unspot
        };
    })();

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

    // A page tool run the last page left part-way (navigate / a link reloaded the page): carry on
    // once this page has settled, after the chat has been put back on screen.
    var leftOver = pageTools.pending();
    if (leftOver) {
        open();
        if (!leftOver.deferred) { setBusy(true); }
        var settled = new Promise(function (resolve) {
            if (document.readyState === 'complete') { resolve(); } else { window.addEventListener('load', function () { resolve(); }); }
        }).then(function () { return new Promise(function (resolve) { setTimeout(resolve, 700); }); });
        Promise.all([state.loading, settled]).then(function () {
            if (!leftOver.deferred) { pageStatus(true); }
            if (leftOver.spoken && voice) { voice.speakOnly(); }
            pageTools.resume(leftOver, pageToolsDone);
        });
    } else if (store.get('aia-open') === '1') { open(); }
})();
</script>
@endif

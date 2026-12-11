<div class="space-y-6">
    @php
        $input = 'h-9 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
        $btn = 'h-9 rounded-lg border border-erp-line bg-white px-3 text-sm font-bold text-erp-text transition hover:bg-slate-50';
        $btnPrimary = 'h-9 rounded-lg bg-erp px-4 text-sm font-bold text-white transition hover:opacity-90';
        $btnLink = 'h-9 px-1 text-sm font-semibold text-erp-mute underline-offset-2 hover:text-erp-ink hover:underline';
        // yaqeen: kitna pakka hai asli din
        $sure = [
            'Pakka' => ['Sure', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
            'Andaza' => ['Most likely', 'bg-amber-50 text-amber-700 border-amber-200'],
            'Confirm karo' => ['Not sure — ask the branch', 'bg-rose-50 text-rose-700 border-rose-200'],
        ];
        $fmtSafe = function ($d, $f) {
            if (!$d) return '—';
            try { return \Carbon\Carbon::parse($d)->format($f); } catch (\Throwable) { return (string) $d; }
        };
        $day = fn ($d) => $fmtSafe($d, 'd M Y');
        $dayTime = fn ($d) => $fmtSafe($d, 'd M Y, h:i A');
        $machineShown = function ($date, $time) {
            try {
                return \Carbon\Carbon::parse(trim($date . ' ' . $time))->format('d M Y, h:i A');
            } catch (\Throwable) {
                return trim($date . ' ' . substr((string) $time, 0, 5));
            }
        };
        $statusText = function ($b) {
            $st = (int) $b->order_status;
            if ($st === 4 && !(int) $b->void_receipt) return 'Delivered';
            if ($st === 12 || ($st === 4 && (int) $b->void_receipt)) return 'Void';
            return [5 => 'Cancelled', 7 => 'Hold', 8 => 'Hold', 14 => 'Return'][$st] ?? 'Booked';
        };
        $today = now()->toDateString();
    @endphp

    @if (session()->has('pdr_message'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-5 py-3 text-sm font-semibold text-emerald-800">{{ session('pdr_message') }}</div>
    @endif
    @if (session()->has('pdr_error'))
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-5 py-3 text-sm font-semibold text-rose-700">{{ session('pdr_error') }}</div>
    @endif

    <div class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="border-b border-erp-line px-5 py-4">
            <h2 class="text-base font-bold text-erp-ink">POS Date Review</h2>
            <p class="mt-1 text-sm text-erp-text">Some POS machines had a wrong clock, so their bills were saved on a wrong day (for example 2023 or 2010). Those sales are missing from the right day in your reports.</p>
            <ol class="mt-3 grid gap-2 text-sm text-erp-text md:grid-cols-3">
                <li class="flex gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-erp text-xs font-bold text-white">1</span>
                    <span>Each card shows the <b class="text-rose-700">wrong date</b> the machine saved.</span></li>
                <li class="flex gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-erp text-xs font-bold text-white">2</span>
                    <span>We work out the <b class="text-emerald-700">real day</b> from the bills made just before and after on the same machine.</span></li>
                <li class="flex gap-2"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-erp text-xs font-bold text-white">3</span>
                    <span>Press <b>Yes, fix it</b>. Nothing changes until you do, and you can undo it later.</span></li>
            </ol>
        </div>

        @if (!$ready)
            <div class="px-5 py-10 text-center text-sm text-erp-mute">POS Date Review is not set up on this server yet.</div>
        @else
            <div class="flex flex-wrap items-end gap-4 border-b border-erp-line px-5 py-4">
                <div class="flex rounded-lg border border-erp-line p-0.5">
                    @foreach (['pending' => 'To check', 'approved' => 'Fixed', 'ignored' => 'Left as it was'] as $k => $label)
                        <button type="button" wire:click="$set('status', '{{ $k }}')"
                                class="rounded-md px-3 py-1.5 text-sm font-bold {{ $status === $k ? 'bg-erp text-white' : 'text-erp-text hover:bg-slate-50' }}">
                            {{ $label }} <span class="ml-1 text-xs opacity-80">{{ number_format((int) ($counts[$k] ?? 0)) }} bills</span>
                        </button>
                    @endforeach
                </div>
                <label class="block"><span class="text-xs font-bold text-erp-mute">Branch</span>
                    <select wire:model.live="branchId" class="mt-1 block w-64 {{ $input }}">
                        <option value="">All branches</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->branch_id }}">{{ $br->branch_name }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($status === 'pending' && $total > 0)
                    <div class="ml-auto text-right">
                        <button type="button" wire:click="approveAllSure" wire:loading.attr="disabled" wire:target="approveAllSure"
                                wire:confirm="Fix every card marked 'Sure'{{ $branchId !== '' ? ' in this branch' : '' }} to its suggested day?"
                                class="{{ $btnPrimary }} disabled:opacity-50">
                            <span wire:loading.remove wire:target="approveAllSure">Fix all "Sure" cards</span>
                            <span wire:loading wire:target="approveAllSure">Fixing…</span>
                        </button>
                        <div class="mt-1 text-xs text-erp-mute">Cards that are not sure are left for you to check.</div>
                    </div>
                @endif
            </div>

            <div class="divide-y divide-erp-line">
                @forelse ($groups as $g)
                    @php
                        $s = $g->suggestion ?? null;
                        $first = collect($g->bills)->first();
                        $last = collect($g->bills)->last();
                        $n = count($g->bills);
                        $cert = $s ? $sure[$s->certainty] : null;
                        // na-pakka: ek-click "Yes" nahi — date ka khana khula, andaza bhara hua
                        $oneClick = $s && $s->date && !$s->mixed && $s->certainty !== 'Confirm karo';
                    @endphp
                    <div class="px-5 py-5" wire:key="grp-{{ $g->key }}" x-data="{ other: {{ $oneClick ? 'false' : 'true' }} }">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <div class="text-sm font-bold text-erp-ink">{{ $g->branch_name }} <span class="font-normal text-erp-mute">· machine {{ $g->terminal_name }}</span></div>
                            <div class="text-sm text-erp-mute">{{ $n }} {{ \Illuminate\Support\Str::plural('bill', $n) }} · <b class="text-erp-ink">Rs {{ number_format($g->amount) }}</b></div>
                        </div>

                        <div class="mt-3 grid gap-3 md:grid-cols-2">
                            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3">
                                <div class="text-xs font-bold text-rose-700">{{ $status === 'approved' ? 'Was saved on' : 'Saved on (wrong)' }}</div>
                                <div class="mt-0.5 text-lg font-bold text-rose-700">{{ $day($status === 'approved' ? ($first->old_date ?: $first->device_date) : $first->device_date) }}</div>
                                <div class="text-xs text-rose-700/80">
                                    machine time {{ \Illuminate\Support\Str::of($machineShown($first->device_date, $first->device_time))->after(', ') }}
                                    @if ($n > 1) to {{ \Illuminate\Support\Str::of($machineShown($last->device_date, $last->device_time))->after(', ') }} @endif
                                </div>
                            </div>

                            @if ($status === 'pending')
                                <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-xs font-bold text-emerald-700">Real day</span>
                                        @if ($cert) <span class="rounded-full border px-2 py-0.5 text-xs font-bold {{ $cert[1] }}">{{ $cert[0] }}</span> @endif
                                    </div>
                                    @if ($s && $s->date && $s->certainty === 'Confirm karo')
                                        <div class="mt-0.5 text-lg font-bold text-emerald-800">Best guess {{ $day($s->date) }}</div>
                                    @else
                                        <div class="mt-0.5 text-lg font-bold text-emerald-800">{{ $s && $s->date ? $day($s->date) : 'Unknown' }}</div>
                                    @endif
                                    <div class="text-xs text-emerald-800/80">
                                        @if ($s && $s->prev && $s->next)
                                            The bill before was made on {{ $dayTime($s->prev->at) }} and the bill after on {{ $dayTime($s->next->at) }}.
                                        @elseif ($s && $s->prev)
                                            The bill before was made on {{ $dayTime($s->prev->at) }}; these were uploaded on {{ $dayTime($g->received_from) }}.
                                        @else
                                            No correct bill was found close to these — please ask the branch which day they were made.
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div class="rounded-lg border {{ $status === 'approved' ? 'border-emerald-200 bg-emerald-50' : 'border-erp-line bg-slate-50' }} px-4 py-3">
                                    <div class="text-xs font-bold {{ $status === 'approved' ? 'text-emerald-700' : 'text-erp-mute' }}">{{ $status === 'approved' ? 'Changed to' : 'Kept as it was' }}</div>
                                    <div class="mt-0.5 text-lg font-bold {{ $status === 'approved' ? 'text-emerald-800' : 'text-erp-ink' }}">
                                        {{ $status === 'approved' ? implode(', ', array_map($day, $g->new_dates)) : $day($first->device_date) }}</div>
                                    <div class="text-xs text-erp-mute">on {{ $dayTime($g->action_at) }}</div>
                                </div>
                            @endif
                        </div>

                        @if ($status === 'pending')
                            @if ($s && $s->mixed)
                                <p class="mt-2 text-sm font-semibold text-amber-700">These bills were made on different days. Press "See bills" to set each one.</p>
                            @endif

                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                @if ($oneClick)
                                    <button type="button" x-show="!other" wire:click="approveSuggested('{{ $g->key }}')"
                                            wire:confirm="Move {{ $n }} {{ \Illuminate\Support\Str::plural('bill', $n) }} from {{ $day($first->device_date) }} to {{ $day($s->date) }}?"
                                            class="{{ $btnPrimary }}">Yes, fix it to {{ $day($s->date) }}</button>
                                @endif
                                @if ($oneClick)
                                    <button type="button" x-show="!other" x-on:click="other = true" class="{{ $btn }}">Choose another day</button>
                                @endif
                                <button type="button" wire:click="toggle('{{ $g->key }}')" class="{{ $btn }}">{{ $open === $g->key ? 'Hide bills' : 'See bills' }}</button>
                                <button type="button" wire:click="ignoreGroup('{{ $g->key }}')" wire:confirm="Keep {{ $day($first->device_date) }} on these bills? Use this only if that date is really right."
                                        class="{{ $btnLink }} ml-auto">The saved date is right</button>
                            </div>

                            <div x-show="other" @if ($oneClick) x-cloak @endif class="mt-3 flex flex-wrap items-end gap-3 rounded-lg bg-slate-50 px-4 py-3">
                                @unless ($oneClick)
                                    <p class="w-full text-sm text-erp-text">We are not sure of the day. Ask the branch which day these bills were made, then set it here.</p>
                                @endunless
                                <label class="block"><span class="text-xs font-bold text-erp-mute">Real day of these bills</span>
                                    <input type="date" max="{{ $today }}" wire:model="groupDate.{{ $g->key }}" class="mt-1 block {{ $input }}"></label>
                                <button type="button" wire:click="approveGroup('{{ $g->key }}')" wire:confirm="Move {{ $n }} {{ \Illuminate\Support\Str::plural('bill', $n) }} to the day you chose?" class="{{ $btnPrimary }}">Fix it</button>
                                @if ($oneClick)
                                    <button type="button" x-on:click="other = false" class="{{ $btnLink }}">Cancel</button>
                                @endif
                            </div>

                            @if ($g->opening_id && $g->shift_wrong)
                                <label class="mt-2 flex items-center gap-2 text-xs text-erp-mute">
                                    <input type="checkbox" wire:model="fixShift.{{ $g->key }}" class="rounded border-erp-line text-erp focus:ring-erp">
                                    The shift was also opened on {{ $day($g->shift_date) }} — fix the shift date too (recommended)
                                </label>
                            @endif
                        @else
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button type="button" wire:click="toggle('{{ $g->key }}')" class="{{ $btn }}">{{ $open === $g->key ? 'Hide bills' : 'See bills' }}</button>
                                <button type="button" wire:click="undoGroup('{{ $g->key }}')" wire:confirm="{{ $status === 'approved' ? 'Put the old machine date back on these bills?' : 'Move these bills back to To check?' }}" class="{{ $btnLink }}">Undo</button>
                            </div>
                        @endif

                        @if ($open === $g->key)
                            <div class="mt-3 overflow-x-auto rounded-lg border border-erp-line">
                                <table class="min-w-full text-sm">
                                    <thead><tr class="border-b border-erp-line bg-slate-50 text-left text-xs font-bold text-erp-mute">
                                        <th class="px-3 py-2">Bill</th>
                                        <th class="px-3 py-2">Customer</th>
                                        <th class="px-3 py-2 text-right">Amount</th>
                                        <th class="px-3 py-2">Saved on (machine)</th>
                                        <th class="px-3 py-2" title="Comes from the clock of the machine that delivered it">Delivered on</th>
                                        @if ($status === 'pending')
                                            <th class="px-3 py-2">Real day</th>
                                        @else
                                            <th class="px-3 py-2">Date now</th>
                                        @endif
                                    </tr></thead>
                                    <tbody>
                                        @foreach ($g->bills as $b)
                                            @php $sb = $s->bills[(int) $b->receipt_id] ?? null; @endphp
                                            <tr class="border-b border-erp-line last:border-0" wire:key="bill-{{ $b->receipt_id }}">
                                                <td class="px-3 py-2"><a href="{{ url('order-detail/' . $b->receipt_id) }}" target="_blank" class="font-semibold text-erp hover:underline">#{{ $b->receipt_id }}</a>
                                                    <div class="text-xs text-erp-mute">{{ $statusText($b) }}</div></td>
                                                <td class="px-3 py-2">{{ $b->customer ?: '—' }}</td>
                                                <td class="px-3 py-2 text-right tabular-nums">{{ number_format((float) $b->total_amount) }}</td>
                                                <td class="px-3 py-2 whitespace-nowrap text-rose-700">{{ $machineShown($b->device_date, $b->device_time) }}</td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    @if (!empty($b->delivered_at))
                                                        <span class="{{ $sb && $sb->delivered_bad ? 'text-erp-mute line-through' : '' }}">{{ $dayTime($b->delivered_at) }}</span>
                                                        @if ($sb && $sb->delivered_bad)
                                                            <div class="text-[11px] text-erp-mute">clock was wrong here too</div>
                                                        @endif
                                                    @else
                                                        <span class="text-erp-mute">not yet</span>
                                                    @endif
                                                </td>
                                                @if ($status === 'pending')
                                                    <td class="px-3 py-2">
                                                        <div class="flex items-center gap-2">
                                                            <input type="date" max="{{ $today }}" wire:model="billDate.{{ $b->receipt_id }}" class="{{ $input }}">
                                                            @if ($sb) <span class="rounded-full border px-1.5 py-0.5 text-[10px] font-bold {{ $sure[$sb->certainty][1] }}">{{ $sure[$sb->certainty][0] }}</span> @endif
                                                        </div>
                                                    </td>
                                                @else
                                                    <td class="px-3 py-2 whitespace-nowrap">{{ $day($b->current_date) }}</td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @if ($status === 'pending')
                                    <div class="border-t border-erp-line px-3 py-3 text-right">
                                        <button type="button" wire:click="approveEach('{{ $g->key }}')" wire:confirm="Move each bill to the day in its row?" class="{{ $btnPrimary }}">Fix each bill to its day</button>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="px-5 py-10 text-center text-sm text-erp-mute">
                        {{ $status === 'pending' ? 'All good — no POS bills with a wrong date.' : 'Nothing here yet.' }}
                    </div>
                @endforelse
            </div>

            @if ($pages > 1)
                <div class="flex items-center justify-between border-t border-erp-line px-5 py-3 text-sm">
                    <button type="button" wire:click="goToPage({{ $page - 1 }})" @disabled($page <= 1) class="{{ $btn }} disabled:opacity-40">Previous</button>
                    <span class="text-erp-mute">Page {{ $page }} of {{ $pages }}</span>
                    <button type="button" wire:click="goToPage({{ $page + 1 }})" @disabled($page >= $pages) class="{{ $btn }} disabled:opacity-40">Next</button>
                </div>
            @endif
        @endif
    </div>

    @if ($ready && $shifts->isNotEmpty())
        <div class="rounded-lg border border-erp-line bg-white shadow-sm">
            <div class="border-b border-erp-line px-5 py-4">
                <h3 class="text-sm font-bold text-erp-ink">Shifts opened on a wrong date</h3>
                <p class="mt-0.5 text-sm text-erp-mute">The bills in these shifts are fine; only the day the shift was opened is wrong. This matters for shift-wise reports.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead><tr class="border-b border-erp-line bg-slate-50 text-left text-xs font-bold text-erp-mute">
                        <th class="px-5 py-2">Branch · machine</th>
                        <th class="px-3 py-2">Shift opened on (wrong)</th>
                        <th class="px-3 py-2">Its bills were made on</th>
                        <th class="px-3 py-2">{{ $status === 'pending' ? 'Real day' : ($status === 'approved' ? 'Changed to' : '') }}</th>
                        <th class="px-5 py-2 text-right"></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($shifts as $sh)
                            <tr class="border-b border-erp-line" wire:key="sh-{{ $sh->id }}">
                                <td class="px-5 py-2">{{ trim((string) $sh->branch_name) }} <span class="text-erp-mute">· {{ $sh->terminal_name }} · shift #{{ $sh->opening_id }}</span></td>
                                <td class="px-3 py-2 whitespace-nowrap text-rose-700">{{ $machineShown($sh->device_date, $sh->device_time) }}</td>
                                <td class="px-3 py-2 whitespace-nowrap">
                                    @if ($sh->first_bill)
                                        {{ $day($sh->first_bill) }}@if ($sh->last_bill !== $sh->first_bill) to {{ $day($sh->last_bill) }}@endif
                                        <span class="text-erp-mute">({{ $sh->bill_count }} bills)</span>
                                    @else
                                        <span class="text-erp-mute">no bills{{ $sh->closed_on ? ' · closed ' . $day($sh->closed_on) : '' }}</span>
                                    @endif
                                </td>
                                @if ($status === 'pending')
                                    <td class="px-3 py-2"><input type="date" max="{{ $today }}" wire:model="shiftDate.{{ $sh->id }}" class="{{ $input }}"></td>
                                    <td class="px-5 py-2 text-right whitespace-nowrap space-x-2">
                                        <button type="button" wire:click="approveShift({{ $sh->id }})" class="{{ $btnPrimary }}">Fix it</button>
                                        <button type="button" wire:click="ignoreShift({{ $sh->id }})" class="{{ $btnLink }}">Date is right</button>
                                    </td>
                                @else
                                    <td class="px-3 py-2">{{ $day($sh->new_date) }}</td>
                                    <td class="px-5 py-2 text-right"><button type="button" wire:click="undoShift({{ $sh->id }})" class="{{ $btnLink }}">Undo</button></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

<div class="space-y-6">
    @php
        $labelClass = 'text-[11px] font-bold uppercase tracking-[0.16em] text-erp-mute';
        $input = 'h-9 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
        $btn = 'h-9 rounded-lg border border-erp-line bg-white px-3 text-sm font-bold text-erp-text transition hover:bg-slate-50';
        $btnPrimary = 'h-9 rounded-lg bg-erp px-4 text-sm font-bold text-white transition hover:opacity-90';
        $certClass = [
            'Pakka' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'Andaza' => 'bg-amber-50 text-amber-700 border-amber-200',
            'Confirm karo' => 'bg-rose-50 text-rose-700 border-rose-200',
        ];
        $certLabel = ['Pakka' => 'Sure', 'Andaza' => 'Estimate', 'Confirm karo' => 'Please confirm'];
        $ruleLabel = [
            'impossible' => 'Impossible date', 'future' => 'Date in the future', 'backwards' => 'Date went back',
            'history' => 'Found in old bills', 'with_bills' => 'Fixed with bills',
        ];
        $fmt = fn ($dt) => $dt ? \Carbon\Carbon::parse($dt)->format('d M Y, h:i A') : '—';
        $statusText = function ($b) {
            $st = (int) $b->order_status;
            if ($st === 4 && !(int) $b->void_receipt) return 'Delivered';
            if ($st === 12 || ($st === 4 && (int) $b->void_receipt)) return 'Void';
            return [5 => 'Cancelled', 7 => 'Hold', 8 => 'Hold', 14 => 'Return'][$st] ?? 'Booked / open';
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
            <p class="mt-0.5 text-sm text-erp-mute">
                POS bills whose date looks wrong because the machine's clock was wrong (for example 01 Jan 2010 after the battery ran out).
                The POS only reports them; nothing is changed until you approve a date here. The suggested date comes from the bills just before
                and after on the same machine that reached the server on their own day.
            </p>
        </div>

        @if (!$ready)
            <div class="px-5 py-10 text-center text-sm text-erp-mute">POS Date Review is not set up on this server yet.</div>
        @else
            <div class="flex flex-wrap items-end gap-4 border-b border-erp-line px-5 py-4">
                <div class="flex rounded-lg border border-erp-line p-0.5">
                    @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'ignored' => 'Marked correct'] as $k => $label)
                        <button type="button" wire:click="$set('status', '{{ $k }}')"
                                class="rounded-md px-3 py-1.5 text-sm font-bold {{ $status === $k ? 'bg-erp text-white' : 'text-erp-text hover:bg-slate-50' }}">
                            {{ $label }} <span class="ml-1 text-xs opacity-80">{{ number_format((int) ($counts[$k] ?? 0)) }}</span>
                        </button>
                    @endforeach
                </div>
                <label class="block"><span class="{{ $labelClass }}">Branch</span>
                    <select wire:model.live="branchId" class="no-select2 mt-1 block w-64 {{ $input }}">
                        <option value="">All branches</option>
                        @foreach ($branches as $br)
                            <option value="{{ $br->branch_id }}">{{ $br->branch_name }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="ml-auto text-sm text-erp-mute">{{ number_format($total) }} {{ \Illuminate\Support\Str::plural('group', $total) }} of bills</div>
            </div>

            <div class="divide-y divide-erp-line">
                @forelse ($groups as $g)
                    @php
                        $s = $g->suggestion ?? null;
                        $machineFrom = collect($g->bills)->first();
                        $machineTo = collect($g->bills)->last();
                        $counts_ = collect($g->bills)->pluck('machine_count')->filter();
                    @endphp
                    <div class="px-5 py-4" wire:key="grp-{{ $g->key }}">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="text-sm font-bold text-erp-ink">{{ $g->branch_name }} · {{ $g->terminal_name }}</div>
                                <div class="mt-0.5 text-sm text-erp-mute">
                                    {{ count($g->bills) }} {{ \Illuminate\Support\Str::plural('bill', count($g->bills)) }} ·
                                    Rs {{ number_format($g->amount) }} · {{ $g->delivered }} delivered
                                    @if ($g->opening_id) · Shift #{{ $g->opening_id }} @endif
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-1">
                                @foreach ($g->rules as $r)
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-bold text-erp-mute">{{ $ruleLabel[$r] ?? $r }}</span>
                                @endforeach
                            </div>
                        </div>

                        <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm md:grid-cols-2 xl:grid-cols-3">
                            <div><dt class="{{ $labelClass }}">Date on the machine</dt>
                                <dd class="font-semibold text-rose-700">{{ $machineFrom->device_date }} {{ substr((string) $machineFrom->device_time, 0, 5) }}
                                    @if (count($g->bills) > 1) → {{ substr((string) $machineTo->device_time, 0, 5) }} @endif
                                    @if ($counts_->isNotEmpty()) <span class="font-normal text-erp-mute">(counter {{ $counts_->min() }}@if ($counts_->max() != $counts_->min())–{{ $counts_->max() }}@endif)</span> @endif
                                </dd></div>
                            <div><dt class="{{ $labelClass }}">Reached the server</dt>
                                <dd>{{ $fmt($g->received_from) }}@if ($g->received_to && substr($g->received_to, 0, 16) !== substr((string) $g->received_from, 0, 16)) → {{ $fmt($g->received_to) }}@endif</dd></div>
                            @if ($status === 'pending' && $s)
                                <div><dt class="{{ $labelClass }}">Correct bill before / after</dt>
                                    <dd>
                                        @if ($s->prev) #{{ $s->prev->count }} · {{ $s->prev->at->format('d M Y, h:i A') }} @else <span class="text-erp-mute">none found</span> @endif
                                        <span class="text-erp-mute">/</span>
                                        @if ($s->next) #{{ $s->next->count }} · {{ $s->next->at->format('d M Y, h:i A') }} @else <span class="text-erp-mute">none found</span> @endif
                                    </dd></div>
                            @elseif ($status !== 'pending')
                                <div><dt class="{{ $labelClass }}">{{ $status === 'approved' ? 'Changed to' : 'Marked correct' }}</dt>
                                    <dd>{{ $status === 'approved' ? implode(', ', $g->new_dates) : '' }} <span class="text-erp-mute">on {{ $fmt($g->action_at) }}</span></dd></div>
                            @endif
                        </dl>

                        @if ($status === 'pending')
                            <div class="mt-3 flex flex-wrap items-end gap-3 rounded-lg bg-slate-50 px-4 py-3">
                                <div class="text-sm">
                                    <div class="{{ $labelClass }}">Suggested date</div>
                                    <div class="mt-1 flex items-center gap-2">
                                        <span class="font-bold text-erp-ink">{{ $s && $s->date ? \Carbon\Carbon::parse($s->date)->format('d M Y') : '—' }}</span>
                                        @if ($s)
                                            <span class="rounded-full border px-2 py-0.5 text-xs font-bold {{ $certClass[$s->certainty] }}">{{ $certLabel[$s->certainty] }}</span>
                                        @endif
                                        @if ($s && $s->mixed) <span class="text-xs font-semibold text-amber-700">bills fall on different days — use "Each bill"</span> @endif
                                    </div>
                                </div>
                                <label class="block"><span class="{{ $labelClass }}">Correct date</span>
                                    <input type="date" max="{{ $today }}" wire:model="groupDate.{{ $g->key }}" class="mt-1 block {{ $input }}"></label>
                                @if ($g->opening_id && $g->shift_wrong)
                                    <label class="flex items-center gap-2 pb-2 text-sm">
                                        <input type="checkbox" wire:model="fixShift.{{ $g->key }}" class="rounded border-erp-line text-erp focus:ring-erp">
                                        Also fix shift #{{ $g->opening_id }} (opened on {{ $g->shift_date }})
                                    </label>
                                @endif
                                <div class="ml-auto flex flex-wrap gap-2">
                                    <button type="button" wire:click="approveGroup('{{ $g->key }}')" wire:confirm="Change the date of {{ count($g->bills) }} bills to the selected date?" class="{{ $btnPrimary }}">Approve</button>
                                    <button type="button" wire:click="toggle('{{ $g->key }}')" class="{{ $btn }}">{{ $open === $g->key ? 'Hide bills' : 'Each bill' }}</button>
                                    <button type="button" wire:click="ignoreGroup('{{ $g->key }}')" wire:confirm="Keep the machine date for these bills?" class="{{ $btn }}">Date is correct</button>
                                </div>
                            </div>
                        @else
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button type="button" wire:click="toggle('{{ $g->key }}')" class="{{ $btn }}">{{ $open === $g->key ? 'Hide bills' : 'Show bills' }}</button>
                                <button type="button" wire:click="undoGroup('{{ $g->key }}')" wire:confirm="{{ $status === 'approved' ? 'Put the machine date back on these bills and move them to Pending?' : 'Move these bills back to Pending?' }}" class="{{ $btn }}">Undo</button>
                            </div>
                        @endif

                        @if ($open === $g->key)
                            <div class="mt-3 overflow-x-auto">
                                <table class="min-w-full text-sm">
                                    <thead><tr class="border-b border-erp-line text-left {{ $labelClass }}">
                                        <th class="px-2 py-2">Bill</th>
                                        <th class="px-2 py-2">Counter</th>
                                        <th class="px-2 py-2">Customer</th>
                                        <th class="px-2 py-2">Status</th>
                                        <th class="px-2 py-2 text-right">Amount</th>
                                        <th class="px-2 py-2">Machine date</th>
                                        <th class="px-2 py-2">Reached server</th>
                                        <th class="px-2 py-2" title="Delivered date comes from the clock of the machine that delivered it">Delivered</th>
                                        @if ($status === 'pending')
                                            <th class="px-2 py-2">Real time between</th>
                                            <th class="px-2 py-2">Suggested</th>
                                            <th class="px-2 py-2">Correct date</th>
                                        @else
                                            <th class="px-2 py-2">Date now</th>
                                        @endif
                                    </tr></thead>
                                    <tbody>
                                        @foreach ($g->bills as $b)
                                            @php $sb = $s->bills[(int) $b->receipt_id] ?? null; @endphp
                                            <tr class="border-b border-erp-line" wire:key="bill-{{ $b->receipt_id }}">
                                                <td class="px-2 py-2"><a href="{{ url('order-detail/' . $b->receipt_id) }}" target="_blank" class="font-semibold text-erp hover:underline">#{{ $b->receipt_id }}</a>
                                                    <div class="text-xs text-erp-mute">{{ $b->receipt_no }}</div></td>
                                                <td class="px-2 py-2 tabular-nums">{{ $b->machine_count }}</td>
                                                <td class="px-2 py-2">{{ $b->customer }}</td>
                                                <td class="px-2 py-2">{{ $statusText($b) }}</td>
                                                <td class="px-2 py-2 text-right tabular-nums">{{ number_format((float) $b->total_amount) }}</td>
                                                <td class="px-2 py-2 whitespace-nowrap">{{ $b->device_date }} {{ substr((string) $b->device_time, 0, 5) }}</td>
                                                <td class="px-2 py-2 whitespace-nowrap">{{ $fmt($b->received_at) }}</td>
                                                <td class="px-2 py-2 whitespace-nowrap">
                                                    @if (!empty($b->delivered_at))
                                                        <span class="{{ $sb && $sb->delivered_bad ? 'text-rose-700 line-through' : '' }}">{{ $fmt($b->delivered_at) }}</span>
                                                        @if ($sb && $sb->delivered_used)
                                                            <div class="text-[10px] font-semibold text-emerald-700">limits the real date</div>
                                                        @elseif ($sb && $sb->delivered_bad)
                                                            <div class="text-[10px] font-semibold text-rose-700">clock was wrong here too</div>
                                                        @endif
                                                    @else
                                                        <span class="text-erp-mute">—</span>
                                                    @endif
                                                </td>
                                                @if ($status === 'pending')
                                                    <td class="px-2 py-2 whitespace-nowrap text-xs">{{ $sb && $sb->from ? $sb->from->format('d M h:i A') : '?' }} – {{ $sb && $sb->to ? $sb->to->format('d M h:i A') : '?' }}</td>
                                                    <td class="px-2 py-2 whitespace-nowrap">
                                                        {{ $sb && $sb->date ? \Carbon\Carbon::parse($sb->date)->format('d M Y') : '—' }}{{ $sb && $sb->time ? ' ~' . $sb->time : '' }}
                                                        @if ($sb) <span class="ml-1 rounded-full border px-1.5 py-0.5 text-[10px] font-bold {{ $certClass[$sb->certainty] }}">{{ $certLabel[$sb->certainty] }}</span> @endif
                                                    </td>
                                                    <td class="px-2 py-2"><input type="date" max="{{ $today }}" wire:model="billDate.{{ $b->receipt_id }}" class="{{ $input }}"></td>
                                                @else
                                                    <td class="px-2 py-2 whitespace-nowrap">{{ $b->current_date }}</td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @if ($status === 'pending')
                                    <div class="mt-3 text-right">
                                        <button type="button" wire:click="approveEach('{{ $g->key }}')" wire:confirm="Change each bill to the date in its row?" class="{{ $btnPrimary }}">Approve each bill's date</button>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="px-5 py-10 text-center text-sm text-erp-mute">
                        {{ $status === 'pending' ? 'No POS bills with a wrong machine date.' : 'Nothing here yet.' }}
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
                <h3 class="text-sm font-bold text-erp-ink">Shifts opened with a wrong date</h3>
                <p class="mt-0.5 text-sm text-erp-mute">The bills in these shifts have a correct date; only the shift's opening date is wrong. Shift-wise reports use this date.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead><tr class="border-b border-erp-line text-left {{ $labelClass }}">
                        <th class="px-5 py-2">Shift</th>
                        <th class="px-2 py-2">Branch · Terminal</th>
                        <th class="px-2 py-2">Opened on (machine)</th>
                        <th class="px-2 py-2">Its bills</th>
                        <th class="px-2 py-2">Closed on (server)</th>
                        <th class="px-2 py-2">{{ $status === 'pending' ? 'Correct date' : ($status === 'approved' ? 'Changed to' : '') }}</th>
                        <th class="px-5 py-2 text-right"></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($shifts as $sh)
                            <tr class="border-b border-erp-line" wire:key="sh-{{ $sh->id }}">
                                <td class="px-5 py-2 font-semibold">#{{ $sh->opening_id }}</td>
                                <td class="px-2 py-2">{{ trim((string) $sh->branch_name) }} · {{ $sh->terminal_name }}</td>
                                <td class="px-2 py-2 whitespace-nowrap text-rose-700">{{ $sh->device_date }} {{ substr((string) $sh->device_time, 0, 5) }}</td>
                                <td class="px-2 py-2 whitespace-nowrap">{{ $sh->bill_count }} @if ($sh->first_bill) · {{ $sh->first_bill }}@if ($sh->last_bill !== $sh->first_bill) → {{ $sh->last_bill }}@endif @endif</td>
                                <td class="px-2 py-2 whitespace-nowrap">{{ $sh->closed_on ?? 'still open' }}</td>
                                @if ($status === 'pending')
                                    <td class="px-2 py-2"><input type="date" max="{{ $today }}" wire:model="shiftDate.{{ $sh->id }}" class="{{ $input }}"></td>
                                    <td class="px-5 py-2 text-right whitespace-nowrap space-x-2">
                                        <button type="button" wire:click="approveShift({{ $sh->id }})" class="{{ $btnPrimary }}">Approve</button>
                                        <button type="button" wire:click="ignoreShift({{ $sh->id }})" class="{{ $btn }}">Date is correct</button>
                                    </td>
                                @else
                                    <td class="px-2 py-2">{{ $sh->new_date }}</td>
                                    <td class="px-5 py-2 text-right"><button type="button" wire:click="undoShift({{ $sh->id }})" class="{{ $btn }}">Undo</button></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

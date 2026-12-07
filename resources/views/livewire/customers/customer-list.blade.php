@section('page_title', 'Customer List')
@section('page_subtitle', 'Search customers by branch, name, contact or membership, review balances and open ledgers.')

<div class="space-y-6">
    @php
        $inputClass = 'mt-2 h-10 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
        $labelClass = 'text-xs font-bold uppercase tracking-[0.14em] text-erp-mute';
        $svg = fn ($d) => '<svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
        $icons = [
            'discount' => $svg('<path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L3 13V3h10l7.59 7.59a2 2 0 0 1 0 2.82z"/><circle cx="7.5" cy="7.5" r="1.5"/>'),
            'ledger' => $svg('<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5v14z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/><path d="M9 7h7M9 11h5"/>'),
            'edit' => $svg('<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>'),
            'invoices' => $svg('<path d="M6 2h9l5 5v15H6z"/><path d="M14 2v6h6M9 13h7M9 17h7"/>'),
            'delete' => $svg('<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6"/>'),
            'activate' => $svg('<path d="M20 6 9 17l-5-5"/>'),
        ];
        $iconBtn = 'inline-flex h-8 w-8 items-center justify-center rounded-lg border border-erp-line bg-white text-erp-mute transition';
        $cardBtn = 'inline-flex items-center justify-center gap-1.5 rounded-lg border border-erp-line bg-white px-2 py-2 text-xs font-semibold text-erp-text transition';
    @endphp

    {{-- Import --}}
    <section class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-erp-line px-4 py-4 md:flex-row md:items-center md:justify-between sm:px-5">
            <div class="min-w-0">
                <h2 class="text-base font-bold text-erp-ink">Import Customers</h2>
                <p class="mt-1 text-sm text-erp-mute">Upload a customer CSV or download the sample template.</p>
            </div>
            <div class="grid grid-cols-2 gap-2 sm:flex sm:shrink-0 sm:flex-wrap sm:items-center sm:gap-3">
                <a href="https://sabsoft.com.pk/Retail/assets/samples/sample_customer.csv" download="sample_customer.csv"
                    class="rounded-lg border border-erp-line bg-white px-3 py-2 text-center text-sm font-bold text-erp-text transition hover:border-erp hover:text-erp-dark sm:px-4">Download Sample</a>
                <a href="{{ route('customer.create') }}"
                    class="rounded-lg border border-erp bg-erp px-3 py-2 text-center text-sm font-bold text-white transition hover:bg-erp-dark sm:px-4">+ Create Customer</a>
            </div>
        </div>
        <form method="POST" action="{{ url('uploadFile') }}" enctype="multipart/form-data"
            class="grid gap-4 px-4 py-5 sm:px-5 md:grid-cols-[1fr_auto] md:items-end">
            @csrf
            <label class="block min-w-0">
                <span class="{{ $labelClass }}">Select File</span>
                <input type="file" name="file"
                    class="mt-2 block w-full min-w-0 rounded-lg border border-erp-line bg-white p-2 text-sm text-erp-text file:mr-3 file:rounded-lg file:border-0 file:bg-erp file:px-3 file:py-2 file:text-sm file:font-bold file:text-white">
            </label>
            <button type="submit"
                class="w-full rounded-lg border border-erp bg-erp px-5 py-2.5 text-sm font-bold text-white transition hover:bg-erp-dark md:w-auto">Import</button>
        </form>
    </section>

    {{-- Filters --}}
    <section class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="border-b border-erp-line px-4 py-4 sm:px-5">
            <h2 class="text-base font-bold text-erp-ink">Filter Customers</h2>
        </div>
        <form wire:submit="applyFilter" class="p-4 sm:p-5">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <label class="block">
                    <span class="{{ $labelClass }}">Branch</span>
                    <select wire:model="branch" class="{{ $inputClass }}">
                        <option value="">{{ session('roleId') == 2 ? 'All Branches' : 'Select Branch' }}</option>
                        @foreach ($branches ?? [] as $b)
                            <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="{{ $labelClass }}">Name</span>
                    <input type="text" wire:model="name" placeholder="Search customer" class="{{ $inputClass }}">
                </label>
                <label class="block">
                    <span class="{{ $labelClass }}">Contact</span>
                    <input type="text" wire:model="contact" placeholder="Exact mobile number" class="{{ $inputClass }}">
                </label>
                <label class="block">
                    <span class="{{ $labelClass }}">Membership</span>
                    <input type="text" wire:model="membership" placeholder="Membership card no" class="{{ $inputClass }}">
                </label>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 sm:flex sm:justify-end sm:gap-3">
                <button type="button" wire:click="clearFilters"
                    class="rounded-lg border border-erp-line px-5 py-2 text-sm font-bold text-erp-text transition hover:border-erp hover:text-erp-dark">Clear</button>
                <button type="submit"
                    class="rounded-lg border border-erp bg-erp px-6 py-2 text-sm font-bold text-white transition hover:bg-erp-dark">Search</button>
            </div>
        </form>
    </section>

    {{-- List --}}
    <section class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-erp-line px-4 py-4 sm:px-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="grid grid-cols-2 rounded-lg border border-erp-line bg-erp-soft p-1 sm:inline-flex sm:self-start">
                <button type="button" wire:click="setStatus(1)"
                    class="rounded-md px-4 py-2 text-sm font-bold {{ $status == 1 ? 'bg-white text-erp-ink shadow-sm' : 'text-erp-mute' }}">Active</button>
                <button type="button" wire:click="setStatus(2)"
                    class="rounded-md px-4 py-2 text-sm font-bold {{ $status == 2 ? 'bg-white text-erp-ink shadow-sm' : 'text-erp-mute' }}">In-Active</button>
            </div>
            <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                <label class="flex items-center gap-2 text-sm text-erp-mute">
                    Show
                    <select wire:model.live="pageNo" class="no-select2 h-10 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                </label>
                <button type="button" onclick="customerListExport('customers-report-pdf')"
                    class="flex-1 rounded-lg border border-rose-200 bg-rose-50 px-4 py-2 text-sm font-bold text-rose-700 transition hover:bg-rose-100 sm:flex-none">PDF</button>
                <button type="button" onclick="customerListExport('export-customer-balance')"
                    class="flex-1 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-bold text-emerald-700 transition hover:bg-emerald-100 sm:flex-none">Excel</button>
                @if (session('company_id') == 74)
                    <a href="{{ url('export-customers-merged-by-mobile') }}" title="Merge duplicate mobiles and list order branches"
                        class="w-full rounded-lg border border-sky-200 bg-sky-50 px-4 py-2 text-center text-sm font-bold text-sky-700 transition hover:bg-sky-100 sm:w-auto">Download All Customers</a>
                @endif
            </div>
        </div>

        <div wire:loading.delay class="px-5 py-4 text-sm font-semibold text-erp-mute">Loading...</div>

        {{-- Mobile / tablet: cards --}}
        <div wire:loading.delay.class="opacity-50" class="grid md:grid-cols-2 xl:hidden">
            @forelse ($customers as $value)
                <div wire:key="customer-card-{{ $value->id }}" class="border-b border-erp-line px-4 py-4 sm:px-5 md:odd:border-r">
                    <div class="flex items-start gap-3">
                        <img class="h-11 w-11 shrink-0 overflow-hidden rounded-lg bg-erp-soft object-cover text-[0px] ring-1 ring-erp-line"
                            src="{{ asset('storage/images/customers/' . (!empty($value->image) ? $value->image : 'placeholder.jpg')) }}"
                            alt="{{ $value->name }}">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <div class="break-words font-bold text-erp-ink">{{ $value->name }}</div>
                                <div class="shrink-0 text-right text-sm font-semibold {{ $value->balance > 0 ? 'text-rose-700' : 'text-erp-text' }}">{{ number_format($value->balance, 2) }}</div>
                            </div>
                            <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                <div class="min-w-0"><dt class="text-erp-mute">Mobile</dt><dd class="break-all text-erp-text">{{ $value->mobile ?: '-' }}</dd></div>
                                <div class="min-w-0"><dt class="text-erp-mute">CNIC</dt><dd class="break-all text-erp-text">{{ $value->nic ?: '-' }}</dd></div>
                                <div class="min-w-0"><dt class="text-erp-mute">Membership</dt><dd class="break-all text-erp-text">{{ $value->membership_card_no ?: '-' }}</dd></div>
                                @if (session('roleId') == 2)
                                    <div class="min-w-0"><dt class="text-erp-mute">Branch</dt><dd class="break-words text-erp-text">{{ $value->userauthorization->branch->branch_name ?? '-' }}</dd></div>
                                @endif
                            </dl>
                        </div>
                    </div>
                    <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5 md:grid-cols-3">
                        @if ($status == 1)
                            <a href="{{ url('/ledgerDetails') }}/{{ $value->slug }}" class="{{ $cardBtn }} hover:border-sky-300 hover:text-sky-700">{!! $icons['ledger'] !!} Ledger</a>
                            <a href="{{ url('get-customer-receipts', $value->slug) }}" class="{{ $cardBtn }} hover:border-erp hover:text-erp-dark">{!! $icons['invoices'] !!} Invoices</a>
                            <a href="{{ url('/editcustomers') }}/{{ $value->slug }}" class="{{ $cardBtn }} hover:border-amber-300 hover:text-amber-700">{!! $icons['edit'] !!} Edit</a>
                            <a href="{{ url('/discount-panel') }}/{{ $value->slug }}" class="{{ $cardBtn }} hover:border-emerald-300 hover:text-emerald-700">{!! $icons['discount'] !!} Discount</a>
                            <button type="button" onclick="customerListRemove('{{ $value->id }}')" class="{{ $cardBtn }} !text-rose-600 hover:border-rose-300 hover:bg-rose-50">{!! $icons['delete'] !!} Delete</button>
                        @else
                            <button type="button" onclick="customerListActivate('{{ $value->id }}')" class="{{ $cardBtn }} col-span-3 !border-emerald-200 !text-emerald-700 hover:bg-emerald-50 sm:col-span-2 md:col-span-3">{!! $icons['activate'] !!} Activate</button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="px-4 py-8 text-center text-sm text-erp-mute md:col-span-2">No customers found.</div>
            @endforelse
        </div>

        {{-- Desktop: table --}}
        <div wire:loading.delay.class="opacity-50" class="hidden overflow-x-auto xl:block">
            <table class="min-w-full divide-y divide-erp-line text-sm">
                <thead class="bg-erp-soft">
                    <tr class="text-left text-xs font-bold uppercase tracking-[0.12em] text-erp-mute">
                        <th class="px-5 py-3">Customer</th>
                        @if (session('roleId') == 2)
                            <th class="px-5 py-3">Branch</th>
                        @endif
                        <th class="px-5 py-3">Balance</th>
                        <th class="px-5 py-3">Mobile</th>
                        <th class="px-5 py-3">CNIC</th>
                        <th class="px-5 py-3">Membership</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-erp-line">
                    @forelse ($customers as $value)
                        <tr wire:key="customer-{{ $value->id }}">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <img class="h-11 w-11 shrink-0 overflow-hidden rounded-lg bg-erp-soft object-cover text-[0px] ring-1 ring-erp-line"
                                        src="{{ asset('storage/images/customers/' . (!empty($value->image) ? $value->image : 'placeholder.jpg')) }}"
                                        alt="{{ $value->name }}">
                                    <div class="font-bold text-erp-ink">{{ $value->name }}</div>
                                </div>
                            </td>
                            @if (session('roleId') == 2)
                                <td class="px-5 py-3 text-erp-text">{{ $value->userauthorization->branch->branch_name ?? '' }}</td>
                            @endif
                            <td class="px-5 py-3 font-semibold {{ $value->balance > 0 ? 'text-rose-700' : 'text-erp-text' }}">{{ number_format($value->balance, 2) }}</td>
                            <td class="px-5 py-3 text-erp-text">{{ $value->mobile }}</td>
                            <td class="px-5 py-3 text-erp-text">{{ $value->nic ?: '-' }}</td>
                            <td class="px-5 py-3 text-erp-text">{{ $value->membership_card_no ?: '-' }}</td>
                            <td class="px-5 py-3 text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if ($status == 1)
                                        <a href="{{ url('/ledgerDetails') }}/{{ $value->slug }}" title="Ledger" aria-label="Ledger" class="{{ $iconBtn }} hover:border-sky-300 hover:bg-sky-50 hover:text-sky-700">{!! $icons['ledger'] !!}</a>
                                        <a href="{{ url('get-customer-receipts', $value->slug) }}" title="Invoices" aria-label="Invoices" class="{{ $iconBtn }} hover:border-erp hover:bg-erp-soft hover:text-erp-dark">{!! $icons['invoices'] !!}</a>
                                        <a href="{{ url('/editcustomers') }}/{{ $value->slug }}" title="Edit" aria-label="Edit" class="{{ $iconBtn }} hover:border-amber-300 hover:bg-amber-50 hover:text-amber-700">{!! $icons['edit'] !!}</a>
                                        <a href="{{ url('/discount-panel') }}/{{ $value->slug }}" title="Discount" aria-label="Discount" class="{{ $iconBtn }} hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700">{!! $icons['discount'] !!}</a>
                                        <button type="button" onclick="customerListRemove('{{ $value->id }}')" title="Delete" aria-label="Delete" class="{{ $iconBtn }} hover:border-rose-300 hover:bg-rose-50 hover:text-rose-600">{!! $icons['delete'] !!}</button>
                                    @else
                                        <button type="button" onclick="customerListActivate('{{ $value->id }}')" class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-50">{!! $icons['activate'] !!} Activate</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-8 text-center text-sm text-erp-mute">No customers found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($customers->total() > 0)
            @php
                $cur = $customers->currentPage();
                $last = $customers->lastPage();
                $pages = collect([1, $last, $cur - 1, $cur, $cur + 1])->filter(fn ($p) => $p >= 1 && $p <= $last)->unique()->sort()->values();
                $pgBtn = 'inline-flex h-9 min-w-[2.25rem] items-center justify-center rounded-lg border px-2 text-sm font-semibold transition';
                $prev = 0;
            @endphp
            <nav class="flex flex-col items-center gap-3 border-t border-erp-line px-4 py-4 sm:flex-row sm:justify-between sm:px-5" aria-label="Pagination">
                <p class="text-sm text-erp-mute">
                    Showing <span class="font-semibold text-erp-ink">{{ number_format($customers->firstItem()) }}</span>–<span class="font-semibold text-erp-ink">{{ number_format($customers->lastItem()) }}</span>
                    of <span class="font-semibold text-erp-ink">{{ number_format($customers->total()) }}</span> customers
                </p>
                @if ($last > 1)
                    <div class="flex flex-wrap items-center justify-center gap-1">
                        <button type="button" wire:click="previousPage" @disabled($cur <= 1) aria-label="Previous page"
                            class="{{ $pgBtn }} border-erp-line bg-white text-erp-text hover:border-erp hover:text-erp-dark disabled:cursor-not-allowed disabled:opacity-40">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                        </button>
                        @foreach ($pages as $p)
                            @if ($p - $prev > 1)
                                <span class="px-1 text-sm text-erp-mute">…</span>
                            @endif
                            @if ($p == $cur)
                                <span aria-current="page" class="{{ $pgBtn }} border-erp bg-erp text-white">{{ number_format($p) }}</span>
                            @else
                                <button type="button" wire:click="gotoPage({{ $p }})" class="{{ $pgBtn }} border-erp-line bg-white text-erp-text hover:border-erp hover:text-erp-dark">{{ number_format($p) }}</button>
                            @endif
                            @php $prev = $p; @endphp
                        @endforeach
                        <button type="button" wire:click="nextPage" @disabled($cur >= $last) aria-label="Next page"
                            class="{{ $pgBtn }} border-erp-line bg-white text-erp-text hover:border-erp hover:text-erp-dark disabled:cursor-not-allowed disabled:opacity-40">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    </div>
                @endif
            </nav>
        @endif
    </section>
</div>

@script
    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';

        window.customerListExport = function (path) {
            const params = new URLSearchParams({
                branch: $wire.branch || '',
                name: $wire.name || '',
                contact: $wire.contact || '',
                membership: $wire.membership || '',
            });
            window.open("{{ url('/') }}/" + path + "?" + params.toString());
        };

        window.customerListRemove = function (id) {
            if (!confirm('Do you want to remove this customer?')) return;
            fetch("{{ url('/inactivecustomer') }}", {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ id: id })
            }).then(res => res.text()).then(() => $wire.$refresh());
        };

        window.customerListActivate = function (id) {
            if (!confirm('Do you want to activate this customer?')) return;
            fetch("{{ url('active-customer') }}", {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ id: id })
            }).then(res => res.text()).then(() => $wire.$refresh());
        };
    </script>
@endscript

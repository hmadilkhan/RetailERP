@extends('layouts.master-tailwind')

@section('title', 'Import Inventory')
@section('page_title', 'Import Inventory')
@section('page_subtitle', 'Upload a CSV / Excel sheet, check it here first, then save.')

@section('content')
    @php
        $columns = \App\Services\Inventory\InventoryImportService::HEADERS;
        $badge = [
            'ready' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
            'skip' => 'border-amber-200 bg-amber-50 text-amber-700',
            'error' => 'border-red-200 bg-red-50 text-red-700',
        ];
        $label = ['ready' => 'Ready', 'skip' => 'Skipped', 'error' => 'Error'];
    @endphp

    <div class="space-y-6">
        @if (session('import_error'))
            <div class="rounded-lg border border-red-200 bg-red-50 px-5 py-4 text-sm font-bold text-red-700">{{ session('import_error') }}</div>
        @endif

        {{-- ================= Step 1: upload ================= --}}
        @if ($mode === 'upload')
            <section class="rounded-lg border border-erp-line bg-white shadow-sm">
                <div class="border-b border-erp-line px-5 py-4">
                    <h2 class="text-base font-bold text-erp-ink">1. Upload sheet</h2>
                    <p class="mt-1 text-sm text-erp-mute">Nothing is saved at this step. You will see exactly what will happen and confirm on the next screen.</p>
                </div>
                <form method="POST" action="{{ route('inventory.import.verify') }}" enctype="multipart/form-data" class="grid gap-3 px-5 py-5 lg:grid-cols-[minmax(0,1fr)_auto_auto] lg:items-end">
                    @csrf
                    <label class="block">
                        <span class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Inventory File (.csv or .xlsx, up to 5 MB)</span>
                        <input type="file" name="file" required accept=".csv,.txt,.xlsx,.xls" class="mt-2 block w-full rounded-lg border border-erp-line bg-white text-sm text-erp-text file:mr-4 file:border-0 file:bg-erp file:px-4 file:py-2 file:text-sm file:font-bold file:text-white focus:border-erp focus:ring-erp">
                    </label>
                    <a href="{{ url('get-sample-csv') }}" class="inline-flex h-10 items-center rounded-lg border border-erp-line px-4 text-sm font-bold text-erp-text transition hover:border-erp hover:text-erp-dark">Download Sample</a>
                    <button type="submit" class="h-10 rounded-lg border border-erp bg-erp px-5 text-sm font-bold text-white transition hover:bg-erp-dark">Check File</button>
                </form>
            </section>

            <section class="rounded-lg border border-erp-line bg-white shadow-sm">
                <div class="border-b border-erp-line px-5 py-4">
                    <h2 class="text-base font-bold text-erp-ink">Sheet format</h2>
                    <p class="mt-1 text-sm text-erp-mute">Row 1 is the heading row. Keep these 13 columns in this order.</p>
                </div>
                <div class="grid gap-6 px-5 py-5 lg:grid-cols-2">
                    <ol class="grid list-inside list-decimal gap-1 text-sm text-erp-text sm:grid-cols-2">
                        @foreach ($columns as $c)
                            <li>{{ $c }}</li>
                        @endforeach
                    </ol>
                    <ul class="list-inside list-disc space-y-1 text-sm text-erp-text">
                        <li>Product Code, Product Name, Retail Price, Department, Sub Department and Unit are required.</li>
                        <li>Other prices can stay empty (saved as 0).</li>
                        <li>Department / Sub Department / Unit that already exist (active) are reused. Missing ones are created.</li>
                        <li>An inactive department with the same name is <b>not</b> reused; a new active one is created.</li>
                        <li>A Product Code that already exists in this company is skipped, not changed.</li>
                        <li>Rows with problems are skipped and listed with the reason; the good rows can still be imported.</li>
                    </ul>
                </div>
            </section>
        @endif

        {{-- ================= Step 2: review ================= --}}
        @if ($mode === 'review')
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-lg border border-erp-line bg-white p-5 shadow-sm">
                    <div class="text-xs font-bold uppercase tracking-[0.16em] text-erp-mute">Rows in file</div>
                    <div class="mt-3 text-3xl font-black text-erp-ink">{{ number_format($summary['total']) }}</div>
                    <p class="mt-2 truncate text-sm text-erp-mute" title="{{ $fileName }}">{{ $fileName }}</p>
                </div>
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-5 shadow-sm">
                    <div class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-700">Ready to import</div>
                    <div class="mt-3 text-3xl font-black text-emerald-800">{{ number_format($summary['ready']) }}</div>
                    <p class="mt-2 text-sm text-emerald-700">New products</p>
                </div>
                <div class="rounded-lg border border-amber-200 bg-amber-50 p-5 shadow-sm">
                    <div class="text-xs font-bold uppercase tracking-[0.16em] text-amber-700">Skipped</div>
                    <div class="mt-3 text-3xl font-black text-amber-800">{{ number_format($summary['skip']) }}</div>
                    <p class="mt-2 text-sm text-amber-700">Product Code already exists</p>
                </div>
                <div class="rounded-lg border border-red-200 bg-red-50 p-5 shadow-sm">
                    <div class="text-xs font-bold uppercase tracking-[0.16em] text-red-700">Errors</div>
                    <div class="mt-3 text-3xl font-black text-red-800">{{ number_format($summary['error']) }}</div>
                    <p class="mt-2 text-sm text-red-700">Fix in the sheet and upload again</p>
                </div>
            </section>

            @foreach ($fileWarnings as $w)
                <div class="rounded-lg border border-amber-200 bg-amber-50 px-5 py-3 text-sm font-bold text-amber-800">{{ $w }}</div>
            @endforeach

            @if (count($new['departments']) || count($new['sub_departments']) || count($new['units']))
                <section class="rounded-lg border border-erp-line bg-white shadow-sm">
                    <div class="border-b border-erp-line px-5 py-4">
                        <h2 class="text-base font-bold text-erp-ink">Will be created</h2>
                        <p class="mt-1 text-sm text-erp-mute">These do not exist (as active) yet. Check the spelling here: a typo in the sheet creates a new entry.</p>
                    </div>
                    <div class="grid gap-6 px-5 py-5 lg:grid-cols-3">
                        <div>
                            <div class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Departments ({{ count($new['departments']) }})</div>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @forelse ($new['departments'] as $d)
                                    <span class="rounded-md border border-sky-200 bg-sky-50 px-2 py-1 text-xs font-bold text-sky-800">{{ $d }}</span>
                                @empty
                                    <span class="text-sm text-erp-mute">None</span>
                                @endforelse
                            </div>
                        </div>
                        <div>
                            <div class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Sub Departments ({{ count($new['sub_departments']) }})</div>
                            <div class="mt-2 flex max-h-40 flex-wrap gap-2 overflow-y-auto">
                                @forelse ($new['sub_departments'] as $s)
                                    <span class="rounded-md border border-sky-200 bg-sky-50 px-2 py-1 text-xs font-bold text-sky-800">{{ $s['department'] }} &rsaquo; {{ $s['name'] }}</span>
                                @empty
                                    <span class="text-sm text-erp-mute">None</span>
                                @endforelse
                            </div>
                        </div>
                        <div>
                            <div class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Units ({{ count($new['units']) }})</div>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @forelse ($new['units'] as $u)
                                    <span class="rounded-md border border-sky-200 bg-sky-50 px-2 py-1 text-xs font-bold text-sky-800">{{ $u }}</span>
                                @empty
                                    <span class="text-sm text-erp-mute">None</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </section>
            @endif

            <section class="rounded-lg border border-erp-line bg-white shadow-sm" x-data="{ tab: '{{ $summary['error'] ? 'error' : 'all' }}' }">
                <div class="flex flex-col gap-4 border-b border-erp-line px-5 py-4 xl:flex-row xl:items-center xl:justify-between">
                    <div class="flex flex-wrap gap-2">
                        @foreach ([['all', 'All'], ['ready', 'Ready'], ['skip', 'Skipped'], ['error', 'Errors'], ['warn', 'Warnings']] as [$k, $t])
                            <button type="button" @click="tab = '{{ $k }}'"
                                :class="tab === '{{ $k }}' ? 'border-erp bg-erp text-white' : 'border-erp-line text-erp-text hover:border-erp'"
                                class="h-9 rounded-lg border px-4 text-sm font-bold transition">{{ $t }}</button>
                        @endforeach
                    </div>
                    @if ($summary['error'] || $summary['skip'] || $summary['warning'])
                        <a href="{{ route('inventory.import.problems', $token) }}" class="inline-flex h-9 items-center rounded-lg border border-erp-line px-4 text-sm font-bold text-erp-text transition hover:border-erp hover:text-erp-dark">Download problems (CSV)</a>
                    @endif
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-[0.12em] text-erp-mute">
                            <tr>
                                <th class="px-4 py-3">Row</th>
                                <th class="px-4 py-3">Code</th>
                                <th class="px-4 py-3">Product</th>
                                <th class="px-4 py-3">Department</th>
                                <th class="px-4 py-3">Sub Department</th>
                                <th class="px-4 py-3">Unit</th>
                                <th class="px-4 py-3 text-right">Retail</th>
                                <th class="px-4 py-3">Result</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-erp-line">
                            @foreach ($rows as $r)
                                @php $hasWarn = $r['status'] !== 'error' && count($r['warnings']) > 0; @endphp
                                <tr x-show="tab === 'all' || tab === '{{ $r['status'] }}' {{ $hasWarn ? "|| tab === 'warn'" : '' }}" class="align-top">
                                    <td class="px-4 py-3 font-bold text-erp-mute">{{ $r['row'] }}</td>
                                    <td class="px-4 py-3 font-bold text-erp-ink">{{ $r['code'] }}</td>
                                    <td class="px-4 py-3 text-erp-text">{{ $r['name'] }}</td>
                                    <td class="px-4 py-3">
                                        {{ $r['department'] }}
                                        @if ($r['dept_state'] === 'new')<span class="ml-1 rounded border border-sky-200 bg-sky-50 px-1.5 py-0.5 text-[10px] font-bold uppercase text-sky-700">new</span>@endif
                                    </td>
                                    <td class="px-4 py-3">
                                        {{ $r['sub_department'] }}
                                        @if ($r['sub_state'] === 'new')<span class="ml-1 rounded border border-sky-200 bg-sky-50 px-1.5 py-0.5 text-[10px] font-bold uppercase text-sky-700">new</span>@endif
                                    </td>
                                    <td class="px-4 py-3">
                                        {{ $r['unit'] }}
                                        @if ($r['uom_state'] === 'new')<span class="ml-1 rounded border border-sky-200 bg-sky-50 px-1.5 py-0.5 text-[10px] font-bold uppercase text-sky-700">new</span>@endif
                                    </td>
                                    <td class="px-4 py-3 text-right">{{ number_format($r['prices']['retail_price'], 2) }}</td>
                                    <td class="px-4 py-3">
                                        <span class="inline-block rounded-md border px-2 py-0.5 text-xs font-bold {{ $badge[$r['status']] }}">{{ $label[$r['status']] }}</span>
                                        @foreach ($r['errors'] as $m)
                                            <div class="mt-1 text-xs font-bold text-red-700">{{ $m }}</div>
                                        @endforeach
                                        @foreach ($r['warnings'] as $m)
                                            <div class="mt-1 text-xs font-bold text-amber-700">{{ $m }}</div>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($truncated)
                    <div class="border-t border-erp-line px-5 py-3 text-sm text-erp-mute">{{ number_format($truncated) }} more ready rows without problems are not listed here, but they will be imported.</div>
                @endif
            </section>

            <section class="flex flex-col gap-3 rounded-lg border border-erp-line bg-white px-5 py-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-erp-text">
                    @if ($summary['ready'])
                        <b>{{ number_format($summary['ready']) }}</b> product(s) will be saved.
                        @if ($summary['error'] || $summary['skip'])
                            {{ number_format($summary['error'] + $summary['skip']) }} row(s) with errors / existing codes will be left out.
                        @endif
                        Everything is saved together, so if anything fails nothing is saved.
                    @else
                        Nothing can be imported from this file. Fix the sheet and upload it again.
                    @endif
                </p>
                <div class="flex gap-2">
                    <a href="{{ route('inventory.import.form') }}" class="inline-flex h-10 items-center rounded-lg border border-erp-line px-4 text-sm font-bold text-erp-text transition hover:border-erp hover:text-erp-dark">Upload another file</a>
                    <form method="POST" action="{{ route('inventory.import.commit', $token) }}" onsubmit="var b=this.querySelector('button');b.disabled=true;b.textContent='Importing...';">
                        @csrf
                        <button type="submit" @disabled(!$summary['ready']) class="h-10 rounded-lg border border-erp bg-erp px-5 text-sm font-bold text-white transition hover:bg-erp-dark disabled:cursor-not-allowed disabled:opacity-40">Import {{ number_format($summary['ready']) }} product(s)</button>
                    </form>
                </div>
            </section>
        @endif

        {{-- ================= Step 3: done ================= --}}
        @if ($mode === 'done')
            <section class="rounded-lg border border-emerald-200 bg-emerald-50 p-6 shadow-sm">
                <h2 class="text-lg font-black text-emerald-800">Import finished</h2>
                <p class="mt-1 text-sm text-emerald-700">{{ $fileName }}</p>
                <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-lg bg-white p-4"><div class="text-2xl font-black text-erp-ink">{{ number_format($result['products']) }}</div><div class="text-xs font-bold uppercase text-erp-mute">Products added</div></div>
                    <div class="rounded-lg bg-white p-4"><div class="text-2xl font-black text-erp-ink">{{ number_format($result['departments']) }}</div><div class="text-xs font-bold uppercase text-erp-mute">Departments created</div></div>
                    <div class="rounded-lg bg-white p-4"><div class="text-2xl font-black text-erp-ink">{{ number_format($result['sub_departments']) }}</div><div class="text-xs font-bold uppercase text-erp-mute">Sub departments created</div></div>
                    <div class="rounded-lg bg-white p-4"><div class="text-2xl font-black text-erp-ink">{{ number_format($result['units']) }}</div><div class="text-xs font-bold uppercase text-erp-mute">Units created</div></div>
                </div>
                @if ($result['skipped'] || $result['errors'])
                    <p class="mt-4 text-sm text-emerald-800">Left out: {{ number_format($result['skipped']) }} already existing, {{ number_format($result['errors']) }} with errors.</p>
                @endif
                <div class="mt-5 flex gap-2">
                    <a href="{{ route('invent-list') }}" class="inline-flex h-10 items-center rounded-lg border border-erp bg-erp px-5 text-sm font-bold text-white transition hover:bg-erp-dark">Go to Inventory</a>
                    <a href="{{ route('inventory.import.form') }}" class="inline-flex h-10 items-center rounded-lg border border-erp-line bg-white px-4 text-sm font-bold text-erp-text transition hover:border-erp">Import another file</a>
                </div>
            </section>
        @endif
    </div>
@endsection

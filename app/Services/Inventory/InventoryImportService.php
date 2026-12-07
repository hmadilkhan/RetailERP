<?php

namespace App\Services\Inventory;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Inventory CSV / Excel import in two steps: analyze() checks every row against
 * the live DB without writing anything, commit() re-checks and then saves.
 *
 * Department / sub-department matching uses ACTIVE rows only (an inactive
 * department with the same name is not reused — a new active one is created).
 */
class InventoryImportService
{
    public const MAX_ROWS = 5000;

    public const HEADERS = [
        'Product Code', 'Product Name', 'Product Description', 'Actual Price', 'Tax Rate', 'Tax Amount',
        'Retail Price', 'Wholesale Price', 'Online Price', 'Discount Price', 'Department', 'Sub Department', 'Unit',
    ];

    private const PRICE_FIELDS = [
        3 => ['actual_price', 'Actual Price', false],
        4 => ['tax_rate', 'Tax Rate', false],
        5 => ['tax_amount', 'Tax Amount', false],
        6 => ['retail_price', 'Retail Price', true],
        7 => ['wholesale_price', 'Wholesale Price', false],
        8 => ['online_price', 'Online Price', false],
        9 => ['discount_price', 'Discount Price', false],
    ];

    /**
     * @return array{header: array<int,string>, rows: array<int, array{row:int, cells: array<int,string>}>, warnings: array<int,string>}
     */
    public function readFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $table = in_array($ext, ['xlsx', 'xls'], true)
            ? $this->readSpreadsheet($file->getRealPath())
            : $this->readCsv($file->getRealPath());

        if (count($table) < 2) {
            throw new \RuntimeException('The file has no data rows. Row 1 must be the heading row and products start from row 2.');
        }

        $header = array_map(fn ($c) => $this->clean($c), array_shift($table));
        $width = count($header);
        while ($width > 0 && $header[$width - 1] === '') {
            $width--;
        }
        if ($width < count(self::HEADERS)) {
            throw new \RuntimeException('The file has ' . $width . ' columns but ' . count(self::HEADERS)
                . ' are needed (' . implode(', ', self::HEADERS) . '). Download the sample file and keep its column order.');
        }

        $warnings = [];
        foreach (self::HEADERS as $i => $expected) {
            if ($this->headerKey($header[$i] ?? '') !== $this->headerKey($expected)) {
                $warnings[] = 'Column ' . ($i + 1) . ' heading is "' . ($header[$i] ?? '') . '" but the sample has "' . $expected . '". Make sure the column order matches.';
            }
        }

        $rows = [];
        foreach ($table as $i => $cells) {
            $cells = array_map(fn ($c) => $this->clean($c), array_slice($cells, 0, count(self::HEADERS)));
            if (implode('', $cells) === '') {
                continue; // blank line
            }
            $rows[] = ['row' => $i + 2, 'cells' => array_pad($cells, count(self::HEADERS), '')];
        }
        if (!$rows) {
            throw new \RuntimeException('The file has no data rows.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new \RuntimeException('The file has ' . count($rows) . ' products. Please import at most ' . self::MAX_ROWS . ' at a time.');
        }

        return ['header' => $header, 'rows' => $rows, 'warnings' => $warnings];
    }

    /**
     * Read-only check of every row. Nothing is written.
     *
     * @param array<int, array{row:int, cells: array<int,string>}> $rows
     */
    public function analyze(int $companyId, array $rows): array
    {
        $ctx = $this->context($companyId, $rows);
        $out = [];
        $seenCodes = [];
        $newDepts = [];
        $newSubs = [];
        $newUoms = [];

        foreach ($rows as $r) {
            $c = $r['cells'];
            $errors = [];
            $warnings = [];
            $status = 'ready';

            $code = $c[0];
            $name = $c[1];
            $dept = $c[10];
            $sub = $c[11];
            $unit = $c[12];

            if ($code === '') {
                $errors[] = 'Product Code is empty';
            } elseif (mb_strlen($code) > 200) {
                $errors[] = 'Product Code is longer than 200 characters';
            } elseif (preg_match('/^\d+(\.\d+)?E[+-]?\d+$/i', $code)) {
                // Excel saves long barcodes in CSV as 8.96E+12: the real digits are lost
                $errors[] = 'Product Code "' . $code . '" is in Excel short form (E+). In Excel set the column format to Number with 0 decimals and save again (if the code is already wrong in the sheet, type it again), or upload the .xlsx file instead';
            }
            if ($name === '') {
                $errors[] = 'Product Name is empty';
            } elseif (mb_strlen($name) > 200) {
                $errors[] = 'Product Name is longer than 200 characters';
            }
            if (mb_strlen($c[2]) > 10000) {
                $errors[] = 'Description is too long';
            }
            foreach ([[$dept, 'Department'], [$sub, 'Sub Department'], [$unit, 'Unit']] as [$val, $label]) {
                if ($val === '') {
                    $errors[] = $label . ' is empty';
                } elseif (mb_strlen($val) > 200) {
                    $errors[] = $label . ' is longer than 200 characters';
                }
            }

            $prices = [];
            foreach (self::PRICE_FIELDS as $idx => [$field, $label, $required]) {
                $raw = $c[$idx];
                if ($raw === '') {
                    if ($required) {
                        $errors[] = $label . ' is empty';
                    }
                    $prices[$field] = 0;
                    continue;
                }
                $num = str_replace([',', ' '], '', $raw);
                if (!is_numeric($num)) {
                    $errors[] = $label . ' "' . $raw . '" is not a number';
                    $prices[$field] = 0;
                } elseif ((float) $num < 0) {
                    $errors[] = $label . ' cannot be negative';
                    $prices[$field] = 0;
                } elseif ((float) $num >= 100000000) {
                    $errors[] = $label . ' is too large';
                    $prices[$field] = 0;
                } else {
                    $prices[$field] = round((float) $num, 2);
                }
            }
            if ($prices['retail_price'] == 0 && $c[6] !== '' && !array_filter($errors, fn ($e) => str_starts_with($e, 'Retail Price'))) {
                $warnings[] = 'Retail Price is 0';
            }

            // Code checks (file duplicates, products already in DB)
            $existing = null;
            if ($code !== '' && !$errors) {
                $ck = $this->key($code);
                if (isset($seenCodes[$ck])) {
                    $errors[] = 'Product Code "' . $code . '" is repeated (first seen on row ' . $seenCodes[$ck] . ')';
                } else {
                    $seenCodes[$ck] = $r['row'];
                    $existing = $ctx['codes'][$ck] ?? null;
                }
            }

            $deptState = $subState = $uomState = null;
            if ($errors) {
                $status = 'error';
            } elseif ($existing) {
                $status = 'skip';
                $warnings[] = 'Product Code already exists as "' . $existing['name'] . '"' . ($existing['status'] == 1 ? '' : ' (inactive)') . ' — not changed';
            } else {
                $dk = $this->key($dept);
                if (isset($ctx['depts'][$dk])) {
                    $deptState = 'existing';
                } else {
                    $deptState = 'new';
                    $newDepts[$dk] ??= $dept;
                    if (isset($ctx['inactiveDepts'][$dk])) {
                        $warnings[] = 'Department "' . $dept . '" exists but is inactive — a new active one will be created';
                    }
                }
                $sk = $dk . '|' . $this->key($sub);
                if (isset($ctx['depts'][$dk]) && isset($ctx['subs'][$ctx['depts'][$dk] . '|' . $this->key($sub)])) {
                    $subState = 'existing';
                } else {
                    $subState = 'new';
                    $newSubs[$sk] ??= ['department' => $dept, 'name' => $sub];
                    if (isset($ctx['depts'][$dk]) && isset($ctx['inactiveSubs'][$ctx['depts'][$dk] . '|' . $this->key($sub)])) {
                        $warnings[] = 'Sub Department "' . $sub . '" exists but is inactive — a new active one will be created';
                    }
                }
                $uk = $this->key($unit);
                if (isset($ctx['uoms'][$uk])) {
                    $uomState = 'existing';
                } else {
                    $uomState = 'new';
                    $newUoms[$uk] ??= $unit;
                }
            }

            $out[] = [
                'row' => $r['row'],
                'code' => $code,
                'name' => $name,
                'description' => $c[2],
                'prices' => $prices,
                'department' => $dept,
                'sub_department' => $sub,
                'unit' => $unit,
                'status' => $status,
                'errors' => $errors,
                'warnings' => $warnings,
                'dept_state' => $deptState,
                'sub_state' => $subState,
                'uom_state' => $uomState,
            ];
        }

        $count = fn (string $s) => count(array_filter($out, fn ($x) => $x['status'] === $s));

        return [
            'rows' => $out,
            'summary' => [
                'total' => count($out),
                'ready' => $count('ready'),
                'skip' => $count('skip'),
                'error' => $count('error'),
                'warning' => count(array_filter($out, fn ($x) => $x['status'] !== 'error' && $x['warnings'])),
            ],
            'new' => [
                'departments' => array_values($newDepts),
                'sub_departments' => array_values($newSubs),
                'units' => array_values($newUoms),
            ],
        ];
    }

    /**
     * Re-checks against the current DB and saves every ready row in one transaction.
     */
    public function commit(int $companyId, array $rows): array
    {
        $analysis = $this->analyze($companyId, $rows);
        $made = ['products' => 0, 'departments' => 0, 'sub_departments' => 0, 'units' => 0,
            'skipped' => $analysis['summary']['skip'], 'errors' => $analysis['summary']['error']];

        DB::transaction(function () use ($companyId, $analysis, &$made) {
            $ctx = $this->context($companyId, array_map(fn ($r) => ['row' => $r['row'], 'cells' => [$r['code']]], $analysis['rows']));
            $depts = $ctx['depts'];
            $subs = $ctx['subs'];
            $uoms = $ctx['uoms'];
            $now = now();

            foreach ($analysis['rows'] as $r) {
                if ($r['status'] !== 'ready') {
                    continue;
                }

                $dk = $this->key($r['department']);
                if (!isset($depts[$dk])) {
                    $depts[$dk] = DB::table('inventory_department')->insertGetId([
                        'company_id' => $companyId,
                        'department_name' => $r['department'],
                        'date' => $now->format('Y-m-d'),
                        'time' => $now->format('H:i:s'),
                        'status' => 1,
                    ]);
                    $made['departments']++;
                }
                $deptId = $depts[$dk];

                $sk = $deptId . '|' . $this->key($r['sub_department']);
                if (!isset($subs[$sk])) {
                    $subs[$sk] = DB::table('inventory_sub_department')->insertGetId([
                        'department_id' => $deptId,
                        'sub_depart_name' => $r['sub_department'],
                        'status' => 1,
                    ]);
                    $made['sub_departments']++;
                }

                $uk = $this->key($r['unit']);
                if (!isset($uoms[$uk])) {
                    $uoms[$uk] = DB::table('inventory_uom')->insertGetId(['name' => $r['unit']]);
                    $made['units']++;
                }

                $productId = DB::table('inventory_general')->insertGetId([
                    'company_id' => $companyId,
                    'department_id' => $deptId,
                    'sub_department_id' => $subs[$sk],
                    'uom_id' => $uoms[$uk],
                    'product_mode' => 2,
                    'item_code' => $r['code'],
                    'product_name' => $r['name'],
                    'product_description' => $r['description'],
                    'image' => '',
                    'weight_qty' => 1,
                    'cuom' => 1,
                    'status' => 1,
                    'slug' => strtolower(str_replace(' ', '-', preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $r['name']))) . '-' . strtolower(Str::random(4)),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('inventory_qty_reminders')->insert(['inventory_id' => $productId, 'reminder_qty' => 0]);

                DB::table('inventory_price')->insert([
                    'actual_price' => $r['prices']['actual_price'],
                    'cost_price' => $r['prices']['actual_price'],
                    'tax_rate' => $r['prices']['tax_rate'],
                    'tax_amount' => $r['prices']['tax_amount'],
                    'retail_price' => $r['prices']['retail_price'],
                    'wholesale_price' => $r['prices']['wholesale_price'],
                    'online_price' => $r['prices']['online_price'],
                    'discount_price' => $r['prices']['discount_price'],
                    'product_id' => $productId,
                    'status_id' => 1,
                ]);
                $made['products']++;
            }
        });

        return $made;
    }

    // ---------------------------------------------------------------- internals

    /** Lookup maps for this company, limited to what the file mentions where it can be large. */
    private function context(int $companyId, array $rows): array
    {
        $depts = $inactiveDepts = [];
        foreach (DB::table('inventory_department')->where('company_id', $companyId)->orderBy('department_id')->get(['department_id', 'department_name', 'status']) as $d) {
            $k = $this->key($d->department_name);
            if ((int) $d->status === 1) {
                $depts[$k] ??= (int) $d->department_id;
            } else {
                $inactiveDepts[$k] = true;
            }
        }

        $subs = $inactiveSubs = [];
        $allDeptIds = DB::table('inventory_department')->where('company_id', $companyId)->pluck('department_id')->all();
        foreach (array_chunk($allDeptIds, 500) as $chunk) {
            foreach (DB::table('inventory_sub_department')->whereIn('department_id', $chunk)->orderBy('sub_department_id')->get(['sub_department_id', 'department_id', 'sub_depart_name', 'status']) as $s) {
                $k = $s->department_id . '|' . $this->key($s->sub_depart_name);
                if ((int) $s->status === 1) {
                    $subs[$k] ??= (int) $s->sub_department_id;
                } else {
                    $inactiveSubs[$k] = true;
                }
            }
        }

        $uoms = [];
        foreach (DB::table('inventory_uom')->orderBy('uom_id')->get(['uom_id', 'name']) as $u) {
            $uoms[$this->key($u->name)] ??= (int) $u->uom_id;
        }

        $codes = [];
        $fileCodes = array_values(array_unique(array_filter(array_map(fn ($r) => trim($r['cells'][0] ?? ''), $rows), fn ($c) => $c !== '')));
        foreach (array_chunk($fileCodes, 1000) as $chunk) {
            foreach (DB::table('inventory_general')->where('company_id', $companyId)->whereIn('item_code', $chunk)->get(['item_code', 'product_name', 'status']) as $p) {
                $codes[$this->key($p->item_code)] ??= ['name' => $p->product_name, 'status' => (int) $p->status];
            }
        }

        return compact('depts', 'inactiveDepts', 'subs', 'inactiveSubs', 'uoms', 'codes');
    }

    private function key(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    private function headerKey(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($value));
    }

    private function clean($value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_float($value) || is_int($value)) {
            $value = (is_float($value) && floor($value) == $value && abs($value) < 1e15)
                ? (string) (int) $value
                : rtrim(rtrim(number_format((float) $value, 10, '.', ''), '0'), '.');
        }
        $value = (string) $value;
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FEFF}\x{00A0}]/u', ' ', $value);

        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    private function readCsv(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false || $content === '') {
            throw new \RuntimeException('The file is empty.');
        }
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252'); // Excel "CSV" saved in ANSI
        }

        $firstLine = strtok($content, "\n") ?: '';
        $delim = ',';
        $best = substr_count($firstLine, ',');
        foreach ([';', "\t"] as $d) {
            if (substr_count($firstLine, $d) > $best) {
                $delim = $d;
                $best = substr_count($firstLine, $d);
            }
        }

        $h = fopen('php://temp', 'r+');
        fwrite($h, $content);
        rewind($h);
        $table = [];
        while (($row = fgetcsv($h, 0, $delim)) !== false) {
            $table[] = $row;
        }
        fclose($h);

        return $table;
    }

    private function readSpreadsheet(string $path): array
    {
        try {
            $sheet = IOFactory::load($path)->getActiveSheet();

            return $sheet->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            throw new \RuntimeException('The Excel file could not be read. Save it again as .xlsx or .csv and retry.');
        }
    }
}

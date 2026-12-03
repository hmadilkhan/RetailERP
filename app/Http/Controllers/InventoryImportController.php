<?php

namespace App\Http\Controllers;

use App\Services\Inventory\InventoryImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Inventory import wizard: upload -> verify (nothing saved) -> confirm.
 * The parsed rows wait in storage/app/inventory-imports/{token}.json between steps.
 */
class InventoryImportController extends Controller
{
    private const MAX_FILE_BYTES = 5000000;
    private const SHOW_LIMIT = 1000;

    public function __construct(private InventoryImportService $import)
    {
    }

    public function form()
    {
        return view('v2.inventory.import', ['mode' => 'upload']);
    }

    public function verify(Request $request)
    {
        $file = $request->file('file');
        if (!$file || !$file->isValid()) {
            return $this->back('Please choose a CSV or Excel file to upload.');
        }
        if (!in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt', 'xlsx', 'xls'], true)) {
            return $this->back('Only .csv or .xlsx files can be imported.');
        }
        if ($file->getSize() > self::MAX_FILE_BYTES) {
            return $this->back('The file is larger than 5 MB. Please split it into smaller files.');
        }

        try {
            set_time_limit(300);
            $parsed = $this->import->readFile($file);
        } catch (\RuntimeException $e) {
            return $this->back($e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Inventory import read failed', ['error' => $e->getMessage()]);

            return $this->back('The file could not be read. Please check that it is a valid CSV / Excel file.');
        }

        $token = Str::random(40);
        $dir = storage_path('app/inventory-imports');
        File::ensureDirectoryExists($dir);
        foreach (File::files($dir) as $old) {
            if ($old->getMTime() < now()->subDay()->getTimestamp()) {
                @unlink($old->getPathname());
            }
        }
        file_put_contents("$dir/$token.json", json_encode([
            'company_id' => (int) session('company_id'),
            'user_id' => auth()->id(),
            'file_name' => $file->getClientOriginalName(),
            'warnings' => $parsed['warnings'],
            'rows' => $parsed['rows'],
        ], JSON_UNESCAPED_UNICODE));

        return redirect()->route('inventory.import.show', $token);
    }

    public function show(string $token)
    {
        $data = $this->load($token);
        if (!$data) {
            return $this->back('This import has expired. Please upload the file again.');
        }

        return view('v2.inventory.import', $this->viewData($token, $data) + ['mode' => 'review']);
    }

    public function commit(string $token)
    {
        $data = $this->load($token);
        if (!$data) {
            return $this->back('This import has expired. Please upload the file again.');
        }

        try {
            set_time_limit(300);
            $result = $this->import->commit((int) session('company_id'), $data['rows']);
        } catch (\Throwable $e) {
            Log::error('Inventory import commit failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return redirect()->route('inventory.import.show', $token)
                ->with('import_error', 'The import was stopped and nothing was saved. Please try again; if it keeps failing, send this file to support.');
        }

        @unlink($this->path($token));

        return view('v2.inventory.import', ['mode' => 'done', 'result' => $result, 'fileName' => $data['file_name']]);
    }

    public function errors(string $token)
    {
        $data = $this->load($token);
        if (!$data) {
            return $this->back('This import has expired. Please upload the file again.');
        }
        $analysis = $this->import->analyze((int) session('company_id'), $data['rows']);

        return response()->streamDownload(function () use ($analysis) {
            $h = fopen('php://output', 'w');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, ['Row', 'Product Code', 'Product Name', 'Status', 'Problem']);
            foreach ($analysis['rows'] as $r) {
                if ($r['status'] === 'error' || $r['status'] === 'skip' || $r['warnings']) {
                    fputcsv($h, [$r['row'], $r['code'], $r['name'], $r['status'], implode('; ', array_merge($r['errors'], $r['warnings']))]);
                }
            }
            fclose($h);
        }, 'inventory-import-problems.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ------------------------------------------------------------------

    private function viewData(string $token, array $data): array
    {
        $analysis = $this->import->analyze((int) session('company_id'), $data['rows']);
        $rows = $analysis['rows'];
        $truncated = 0;
        if (count($rows) > self::SHOW_LIMIT) {
            $plain = 0;
            $rows = array_values(array_filter($rows, function ($r) use (&$plain) {
                if ($r['status'] !== 'ready' || $r['warnings']) {
                    return true;
                }

                return ++$plain <= self::SHOW_LIMIT;
            }));
            $truncated = count($analysis['rows']) - count($rows);
        }

        return [
            'token' => $token,
            'fileName' => $data['file_name'],
            'fileWarnings' => $data['warnings'],
            'summary' => $analysis['summary'],
            'new' => $analysis['new'],
            'rows' => $rows,
            'truncated' => $truncated,
        ];
    }

    private function load(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{40}$/', $token) || !is_file($this->path($token))) {
            return null;
        }
        $data = json_decode(file_get_contents($this->path($token)), true);
        if (!$data || (int) $data['company_id'] !== (int) session('company_id')) {
            return null;
        }

        return $data;
    }

    private function path(string $token): string
    {
        return storage_path("app/inventory-imports/$token.json");
    }

    private function back(string $message)
    {
        return redirect()->route('inventory.import.form')->with('import_error', $message);
    }
}

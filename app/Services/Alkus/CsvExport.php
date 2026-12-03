<?php

namespace App\Services\Alkus;

use Illuminate\Http\Request;

class CsvExport
{
    public function respond(Request $request, string $filename, array $headings, iterable $rows)
    {
        if ($request->query('format') === 'json') {
            return response()->json([
                'columns' => $headings,
                'rows' => collect($rows)->values(),
            ])->header('Cache-Control', 'private, no-store');
        }

        return $this->download($filename, $headings, $rows);
    }

    public function download(string $filename, array $headings, iterable $rows)
    {
        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings, ';', '"', '');
            foreach ($rows as $row) {
                $safe = array_map(fn ($cell) => is_string($cell) && !is_numeric($cell) && preg_match('/^[\s\p{Cf}]*[=+@-]/u', $cell) ? "'".$cell : $cell, $row);
                fputcsv($out, $safe, ';', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}

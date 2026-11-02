<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared CSV export helpers for the list views (Contacts, Data Source, Sales
 * Pipeline). The client collects the ids of the currently-filtered DataTable
 * rows and posts them here, so the export always matches exactly what the user
 * sees on screen. CSV (UTF-8 with BOM) opens directly in Excel.
 */
trait ExportsListCsv
{
    /**
     * Normalise the posted `ids` (array or comma string) to a de-duplicated list
     * of positive integers, preserving the given order.
     *
     * @return int[]
     */
    protected function parseExportIds($raw): array
    {
        $ids = is_array($raw) ? $raw : explode(',', (string) $raw);

        $ids = array_map('intval', array_filter(array_map('trim', $ids), fn ($v) => $v !== '' && is_numeric($v)));

        return array_values(array_unique($ids));
    }

    /**
     * Reorder a fetched collection to match the order the ids were posted in
     * (i.e. the order shown on screen).
     */
    protected function orderByIds(Collection $rows, array $ids): Collection
    {
        if (empty($ids)) {
            return $rows->values();
        }
        $pos = array_flip($ids);

        return $rows->sortBy(fn ($r) => $pos[$r->id] ?? PHP_INT_MAX)->values();
    }

    /**
     * Stream a Contacts CSV (used by both the Contacts list and Data Source list).
     */
    protected function streamContactsCsv(Collection $contacts, string $basename): StreamedResponse
    {
        $headers = [
            'Name', 'Email', 'Phone', 'Contact Type', 'Source',
            'City', 'Taluka', 'District', 'State', 'Country', 'Zip Code',
            'Transport', 'Destination', 'Branding',
            'PAN No', 'Aadhaar No', 'Address', 'Created By', 'Created At',
        ];

        return $this->streamCsv($basename, $headers, function ($out) use ($contacts) {
            foreach ($contacts as $c) {
                fputcsv($out, [
                    $c->name,
                    optional($c->emails->first())->email,
                    optional($c->phones->first())->phone,
                    optional($c->contactType)->name,
                    optional($c->source)->name,
                    $c->city,
                    $c->taluka,
                    $c->district,
                    $c->state,
                    $c->country,
                    $c->zip_code,
                    optional($c->transport)->name,
                    $c->destination,
                    $c->brandings->pluck('name')->implode(', '),
                    $c->pan_no,
                    $c->adhaar_no,
                    $c->address,
                    optional($c->creator)->name,
                    optional($c->created_at)->format('Y-m-d H:i'),
                ]);
            }
        });
    }

    /**
     * Stream a Leads CSV for the Sales Pipeline list (lead + its contact).
     */
    protected function streamLeadsCsv(Collection $leads, string $basename): StreamedResponse
    {
        $headers = [
            'Lead Title', 'Pipeline', 'Stage', 'Priority', 'Status', 'Assigned To', 'Value',
            'Contact Name', 'Email', 'Phone', 'Contact Type', 'Source',
            'City', 'Taluka', 'District', 'State', 'Country', 'Zip Code',
            'Transport', 'Destination', 'Branding', 'Created At',
        ];

        return $this->streamCsv($basename, $headers, function ($out) use ($leads) {
            foreach ($leads as $lead) {
                $c = $lead->contact;
                fputcsv($out, [
                    $lead->title,
                    optional($lead->pipeline)->name,
                    optional($lead->stage)->name,
                    $lead->priority,
                    $lead->status,
                    optional($lead->assignee)->name,
                    $lead->value,
                    optional($c)->name,
                    $c ? optional($c->emails->first())->email : null,
                    $c ? optional($c->phones->first())->phone : null,
                    $c ? optional($c->contactType)->name : null,
                    optional($lead->source)->name ?: ($c ? optional($c->source)->name : null),
                    optional($c)->city,
                    optional($c)->taluka,
                    optional($c)->district,
                    optional($c)->state,
                    optional($c)->country,
                    optional($c)->zip_code,
                    $c ? optional($c->transport)->name : null,
                    optional($c)->destination,
                    $c ? $c->brandings->pluck('name')->implode(', ') : null,
                    optional($lead->created_at)->format('Y-m-d H:i'),
                ]);
            }
        });
    }

    /**
     * Low-level CSV streamer: UTF-8 BOM (so Excel reads accents correctly),
     * a header row, then the caller-provided body writer.
     */
    private function streamCsv(string $basename, array $headers, callable $writeRows): StreamedResponse
    {
        $filename = $basename . '_' . now()->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($headers, $writeRows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, $headers);
            $writeRows($out);
            fclose($out);
        }, $filename, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Cache-Control'       => 'no-store, no-cache',
        ]);
    }
}

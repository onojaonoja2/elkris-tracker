<?php

namespace App\Services;

use App\Models\SalesTarget;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesCommandExportService
{
    /**
     * @param  array<int, string>  $meta
     * @param  array<int, array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}>  $sections
     */
    public static function csv(string $filename, array $meta, array $sections): StreamedResponse
    {
        return response()->streamDownload(function () use ($meta, $sections): void {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            foreach ($meta as $line) {
                fputcsv($handle, [$line]);
            }

            foreach ($sections as $index => $section) {
                if ($index > 0 || $meta !== []) {
                    fputcsv($handle, []);
                }

                fputcsv($handle, [$section['title']]);
                fputcsv($handle, $section['headers']);

                foreach ($section['rows'] as $row) {
                    fputcsv($handle, $row);
                }
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array<int, string>  $meta
     * @param  array<int, array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}>  $sections
     */
    public static function xlsx(string $filename, array $meta, array $sections): StreamedResponse
    {
        return response()->streamDownload(function () use ($meta, $sections): void {
            $path = tempnam(sys_get_temp_dir(), 'sales_command_').'.xlsx';
            $writer = new Writer;
            $writer->openToFile($path);

            foreach ($meta as $line) {
                $writer->addRow(Row::fromValues([$line]));
            }

            foreach ($sections as $index => $section) {
                if ($index > 0 || $meta !== []) {
                    $writer->addRow(Row::fromValues([]));
                }

                $writer->addRow(Row::fromValues([$section['title']]));
                $writer->addRow(Row::fromValues($section['headers']));

                foreach ($section['rows'] as $row) {
                    $writer->addRow(Row::fromValues($row));
                }
            }

            $writer->close();

            readfile($path);
            unlink($path);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function asmSection(Collection $rows): array
    {
        return [
            'title' => 'ASM Performance',
            'headers' => [
                'ASM', 'Reports To', 'States', 'CSRs', 'Actual (NGN)', 'Target (NGN)',
                'Attainment', 'Records', ...self::progressHeaders(),
            ],
            'rows' => $rows->map(fn (object $row): array => [
                $row->name,
                $row->region,
                $row->states,
                $row->csrs,
                self::money($row->actual),
                self::nullableMoney($row->target),
                self::percent($row->attainment),
                $row->records,
                ...self::progressValues($row),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function csrSection(Collection $rows, bool $compliance = false): array
    {
        return [
            'title' => $compliance ? 'Reporting Compliance' : 'CSR Performance',
            'headers' => [
                'CSR', 'ASM', 'State', 'Cities', 'Region', 'Status', 'Performance',
                'Records', 'Reporting', 'Weeks Reported', 'Weeks Expected',
                'Actual (NGN)', 'Target (NGN)', 'Attainment', ...self::progressHeaders(),
            ],
            'rows' => $rows->map(fn (object $row): array => [
                $row->name,
                $row->asm,
                $row->state,
                $row->cities,
                $row->region,
                $row->status,
                self::performanceLabel($row),
                $row->records,
                $row->reporting,
                $row->weeks_reported,
                $row->weeks_expected,
                self::money($row->actual),
                self::nullableMoney($row->target),
                self::percent($row->attainment),
                ...self::progressValues($row),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function merchandiserSection(Collection $rows): array
    {
        return [
            'title' => 'Merchandiser Performance',
            'headers' => [
                'Merchandiser', 'Phone', 'State', 'LGA', 'Cities', 'Assignment',
                'Assigned To', 'Status', 'Customers', 'Sales (approved)', 'Sales Value (approved, NGN)',
                ...self::progressHeaders(),
            ],
            'rows' => $rows->map(fn (object $row): array => [
                $row->name,
                $row->phone,
                $row->state,
                $row->lga,
                $row->cities,
                $row->assignment_type,
                $row->assigned_to,
                $row->status,
                $row->customers,
                $row->sales,
                self::money($row->sales_value),
                ...self::progressValues($row),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function stockSection(Collection $rows): array
    {
        return [
            'title' => 'Stock & Activity',
            'headers' => [
                'CSR', 'State', 'Stock Units', 'Account Status', 'Performance', ...self::progressHeaders(),
            ],
            'rows' => $rows->map(fn (object $row): array => [
                $row->name,
                $row->state,
                $row->stock_units,
                $row->status,
                self::performanceLabel($row),
                ...self::progressValues($row),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function regionSection(Collection $rows): array
    {
        return [
            'title' => 'Sales Performance by Region',
            'headers' => [
                'Region', 'Actual (NGN)', 'Target (NGN)', 'Attainment', 'CSRs', 'Reporting',
                'ASMs', 'Compliance', ...self::progressHeaders(),
            ],
            'rows' => $rows->map(fn (object $row): array => [
                $row->name,
                self::money($row->actual),
                self::nullableMoney($row->target),
                self::percent($row->attainment),
                $row->csrs,
                $row->reporting_csrs,
                $row->asms,
                self::percent($row->compliance),
                ...self::progressValues($row),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function stateSection(Collection $rows): array
    {
        return [
            'title' => 'State Performance',
            'headers' => [
                'State', 'Region', 'Actual (NGN)', 'Target (NGN)', 'Attainment', 'CSRs',
                'Reporting', 'ASMs', 'Compliance', ...self::progressHeaders(),
            ],
            'rows' => $rows->map(fn (object $row): array => [
                $row->name,
                $row->region,
                self::money($row->actual),
                self::nullableMoney($row->target),
                self::percent($row->attainment),
                $row->csrs,
                $row->reporting_csrs,
                $row->asms,
                self::percent($row->compliance),
                ...self::progressValues($row),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function targetSection(Collection $rows): array
    {
        return [
            'title' => 'Targets',
            'headers' => [
                'Scope', 'Target', 'Period', 'Amount (NGN)', 'Status', 'Created By', ...self::progressHeaders(),
            ],
            'rows' => $rows->map(function (object $row): array {
                /** @var SalesTarget $target */
                $target = $row->target;

                return [
                    $target->scope_type->getLabel(),
                    self::targetHolderName($target),
                    $target->period_start->format('d/m/Y').' - '.$target->period_end->format('d/m/Y'),
                    self::money($target->target_amount),
                    $target->status->getLabel(),
                    $target->creator?->name ?? '-',
                    ...self::targetProgressValues($row),
                ];
            })->all(),
        ];
    }

    /**
     * @param  Collection<int, SalesTarget>  $targets
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function pendingTargetSection(Collection $targets): array
    {
        return [
            'title' => 'Pending Master Approval',
            'headers' => ['Scope', 'Target', 'Period', 'Amount (NGN)', 'Created By'],
            'rows' => $targets->map(fn (SalesTarget $target): array => [
                $target->scope_type->getLabel(),
                self::targetHolderName($target),
                $target->period_start->format('d/m/Y').' - '.$target->period_end->format('d/m/Y'),
                self::money($target->target_amount),
                $target->creator?->name ?? '-',
            ])->all(),
        ];
    }

    /**
     * @param  array{daily: Collection<int, object>, weekly: Collection<int, object>, monthly: Collection<int, object>}  $breakdown
     * @return array<int, array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}>
     */
    public static function breakdownSections(array $breakdown): array
    {
        $labels = [
            'daily' => 'Daily Breakdown',
            'weekly' => 'Weekly Breakdown',
            'monthly' => 'Monthly Breakdown',
        ];

        $sections = [];

        foreach ($labels as $period => $title) {
            $sections[] = [
                'title' => $title,
                'headers' => ['Period', 'Target (NGN)', 'Actual (NGN)', 'Attainment'],
                'rows' => $breakdown[$period]
                    ->map(fn (object $row): array => [
                        $row->label,
                        self::nullableMoney($row->target),
                        self::money($row->actual),
                        self::percent($row->attainment),
                    ])
                    ->all(),
            ];
        }

        return $sections;
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function trendSection(Collection $rows): array
    {
        return [
            'title' => 'Sales Trend (6 Months)',
            'headers' => ['Month', 'Booked Sales (NGN)'],
            'rows' => $rows->map(fn (object $row): array => [
                $row->month,
                self::money($row->value),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function summarySection(array $summary): array
    {
        return [
            'title' => 'Summary',
            'headers' => ['Metric', 'Value'],
            'rows' => [
                ['Booked Sales (NGN)', self::money($summary['booked_sales'])],
                ['Collected Revenue (NGN)', self::money($summary['collected_revenue'])],
                ['Sales Records', $summary['sales_records']],
                ['Pending Sales Approvals', $summary['pending_sales']],
                ['Active CSRs', $summary['active_csrs']],
                ['Reporting CSRs', $summary['reporting_csrs']],
                ['Active Merchandisers', $summary['active_merchandisers']],
                ['Active ASMs', $summary['active_asms']],
                ['Current Target (NGN)', $summary['target'] !== null ? self::money($summary['target']) : '-'],
                ['Attainment', self::percent($summary['attainment'])],
                ['CSR Stock on Hand', $summary['stock_units']],
                ['Pending Target Approvals', $summary['pending_targets']],
                ['Weekly Reporting Compliance', self::percent($summary['compliance'])],
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function progressHeaders(): array
    {
        return [
            'Daily Target (NGN)', 'Daily Actual (NGN)', 'Daily %',
            'Weekly Target (NGN)', 'Weekly Actual (NGN)', 'Weekly %',
            'Monthly Target (NGN)', 'Monthly Actual (NGN)', 'Monthly %',
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private static function progressValues(object $row): array
    {
        $values = [];

        foreach (['daily', 'weekly', 'monthly'] as $period) {
            $bucket = $row->progress[$period] ?? null;

            $values[] = $bucket && $bucket->target !== null ? self::money($bucket->target) : '-';
            $values[] = self::money($bucket->actual ?? 0);
            $values[] = self::percent($bucket->percentage ?? null);
        }

        return $values;
    }

    /**
     * @return array<int, mixed>
     */
    private static function targetProgressValues(object $row): array
    {
        return self::progressValues($row);
    }

    private static function performanceLabel(object $row): string
    {
        if ($row->is_non_performing) {
            return 'Below Target';
        }

        if (($row->progress['monthly']->target ?? null) === null) {
            return 'No Target';
        }

        return 'On Track';
    }

    private static function targetHolderName(SalesTarget $target): string
    {
        return $target->user?->name
            ?? $target->state?->name
            ?? $target->salesRegion?->name
            ?? 'National';
    }

    private static function money(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private static function nullableMoney(float|int|string|null $value): string
    {
        return $value === null ? '-' : self::money($value);
    }

    private static function percent(float|int|string|null $value): string
    {
        return $value === null ? '-' : number_format((float) $value, 1).'%';
    }
}

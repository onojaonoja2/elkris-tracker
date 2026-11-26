<x-filament-panels::page>
    <?php $summary = $this->summary(); ?>

    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-semibold text-gray-900">Payroll workspace</h2>
            <p class="mt-1 text-sm text-gray-600">
                Prepare employees and payroll here. Finance reviews, approves, posts, and pays the payroll run.
            </p>
        </div>

        <div class="grid gap-4 md:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Active Employees</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($summary['active_employees']) }}</p>
                <p class="text-xs text-gray-500">Currently on payroll</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Payroll Runs This Month</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($summary['payroll_runs']) }}</p>
                <p class="text-xs text-gray-500">{{ $summary['draft_runs'] }} draft · {{ $summary['calculated_runs'] }} calculated</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Gross Payroll</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['gross_total'], 2) }}</p>
                <p class="text-xs text-gray-500">Approved and paid runs</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Net Pay</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['net_total'], 2) }}</p>
                <p class="text-xs text-gray-500">After employee deductions</p>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">PAYE This Month</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['paye_total'], 2) }}</p>
                <p class="text-xs text-gray-500">Employee income tax withheld</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Employer Statutory Contributions</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['employer_statutory_total'], 2) }}</p>
                <p class="text-xs text-gray-500">Pension, NSITF, and ITF</p>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Current Period Payroll Runs</div>
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Run</th>
                        <th class="px-4 py-3">Period</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Employees</th>
                        <th class="px-4 py-3 text-right">Gross</th>
                        <th class="px-4 py-3 text-right">PAYE</th>
                        <th class="px-4 py-3 text-right">Net Pay</th>
                        <th class="px-4 py-3">Prepared By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($this->payrollRuns() as $run)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $run->reference }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $run->period_start?->format('d/m/Y') }} - {{ $run->period_end?->format('d/m/Y') }}</td>
                            <td class="px-4 py-3">{{ $run->status->getLabel() }}</td>
                            <td class="px-4 py-3 text-right">{{ $run->items_count }}</td>
                            <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->gross_total, 2) }}</td>
                            <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->paye_total, 2) }}</td>
                            <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $run->net_total, 2) }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $run->creator?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center text-gray-500">No payroll runs for this month yet. Use “Run Payroll” to start one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-5 text-sm text-gray-600">
            <strong class="text-gray-800">Approval workflow:</strong>
            HR creates and calculates the run. Finance approves, posts the ledger entries, pays salaries, and remits statutory liabilities.
        </div>
    </div>
</x-filament-panels::page>

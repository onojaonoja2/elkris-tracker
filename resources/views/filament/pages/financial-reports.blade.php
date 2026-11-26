<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-4 md:grid-cols-3">
                <label class="block text-sm font-medium text-gray-700">
                    From
                    <input type="date" wire:model.live="from" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                </label>
                <label class="block text-sm font-medium text-gray-700">
                    To
                    <input type="date" wire:model.live="to" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                </label>
                <div class="flex items-end text-sm text-gray-500">
                    Figures are based on posted journal entries only.
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ([
                'trial_balance' => 'Trial Balance',
                'profit_and_loss' => 'Profit & Loss',
                'balance_sheet' => 'Balance Sheet',
                'cash_flow' => 'Cash Flow',
                'general_ledger' => 'General Ledger',
            ] as $key => $label)
                <button
                    type="button"
                    wire:click="setTab('{{ $key }}')"
                    class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if ($tab === 'trial_balance')
            @php($rows = $this->trialBalance())
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Code</th>
                            <th class="px-4 py-3">Account</th>
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3 text-right">Debit</th>
                            <th class="px-4 py-3 text-right">Credit</th>
                            <th class="px-4 py-3 text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($rows as $row)
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">{{ $row['account']->code }}</td>
                                <td class="px-4 py-3 text-gray-800">{{ $row['account']->name }}</td>
                                <td class="px-4 py-3 text-gray-500">{{ $row['account']->type->getLabel() }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format($row['debit'], 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format($row['credit'], 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format($row['balance'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No posted transactions in this period.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50 font-semibold">
                        <tr>
                            <td colspan="3" class="px-4 py-3 text-right">Totals</td>
                            <td class="px-4 py-3 text-right">₦{{ number_format((float) $rows->sum('debit'), 2) }}</td>
                            <td class="px-4 py-3 text-right">₦{{ number_format((float) $rows->sum('credit'), 2) }}</td>
                            <td class="px-4 py-3"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif

        @if ($tab === 'profit_and_loss')
            @php($report = $this->profitAndLoss())
            <div class="grid gap-4 md:grid-cols-3">
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Total Income</p>
                    <p class="mt-1 text-2xl font-bold text-success-600">₦{{ number_format($report['total_income'], 2) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Total Expenses</p>
                    <p class="mt-1 text-2xl font-bold text-danger-600">₦{{ number_format($report['total_expenses'], 2) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Net Profit</p>
                    <p class="mt-1 text-2xl font-bold {{ $report['net_profit'] >= 0 ? 'text-success-600' : 'text-danger-600' }}">₦{{ number_format($report['net_profit'], 2) }}</p>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Income</div>
                    <table class="w-full text-left text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($report['income'] as $row)
                                <tr>
                                    <td class="px-4 py-3 text-gray-700">{{ $row['account']->name }}</td>
                                    <td class="px-4 py-3 text-right">₦{{ number_format($row['amount'], 2) }}</td>
                                </tr>
                            @empty
                                <tr><td class="px-4 py-6 text-center text-gray-500">No income posted.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Expenses</div>
                    <table class="w-full text-left text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($report['expenses'] as $row)
                                <tr>
                                    <td class="px-4 py-3 text-gray-700">{{ $row['account']->name }}</td>
                                    <td class="px-4 py-3 text-right">₦{{ number_format($row['amount'], 2) }}</td>
                                </tr>
                            @empty
                                <tr><td class="px-4 py-6 text-center text-gray-500">No expenses posted.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($tab === 'balance_sheet')
            @php($report = $this->balanceSheet())
            <div class="grid gap-6 lg:grid-cols-2">
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Assets</div>
                    <table class="w-full text-left text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($report['assets'] as $row)
                                <tr>
                                    <td class="px-4 py-3 text-gray-700">{{ $row['code'] }} - {{ $row['name'] }}</td>
                                    <td class="px-4 py-3 text-right">₦{{ number_format($row['amount'], 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-gray-50 font-semibold">
                            <tr><td class="px-4 py-3">Total Assets</td><td class="px-4 py-3 text-right">₦{{ number_format($report['total_assets'], 2) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
                <div class="space-y-6">
                    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Liabilities</div>
                        <table class="w-full text-left text-sm">
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($report['liabilities'] as $row)
                                    <tr>
                                        <td class="px-4 py-3 text-gray-700">{{ $row['code'] }} - {{ $row['name'] }}</td>
                                        <td class="px-4 py-3 text-right">₦{{ number_format($row['amount'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-gray-50 font-semibold">
                                <tr><td class="px-4 py-3">Total Liabilities</td><td class="px-4 py-3 text-right">₦{{ number_format($report['total_liabilities'], 2) }}</td></tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Equity</div>
                        <table class="w-full text-left text-sm">
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($report['equity'] as $row)
                                    <tr>
                                        <td class="px-4 py-3 text-gray-700">{{ $row['code'] }} - {{ $row['name'] }}</td>
                                        <td class="px-4 py-3 text-right">₦{{ number_format($row['amount'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-gray-50 font-semibold">
                                <tr><td class="px-4 py-3">Total Equity</td><td class="px-4 py-3 text-right">₦{{ number_format($report['total_equity'], 2) }}</td></tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="rounded-xl border border-primary-200 bg-primary-50 p-4 text-sm font-semibold text-primary-700">
                        Total Liabilities & Equity: ₦{{ number_format($report['total_liabilities_and_equity'], 2) }}
                    </div>
                </div>
            </div>
        @endif

        @if ($tab === 'cash_flow')
            @php($report = $this->cashFlow())
            <div class="grid gap-4 md:grid-cols-3">
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Opening Cash</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($report['opening_cash'], 2) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Net Change</p>
                    <p class="mt-1 text-2xl font-bold {{ $report['net_change'] >= 0 ? 'text-success-600' : 'text-danger-600' }}">₦{{ number_format($report['net_change'], 2) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Closing Cash</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($report['closing_cash'], 2) }}</p>
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <tbody class="divide-y divide-gray-100">
                        <tr class="bg-gray-50 font-semibold"><td class="px-4 py-3" colspan="2">Operating Activities</td></tr>
                        <tr><td class="px-4 py-3 text-gray-700">Net profit</td><td class="px-4 py-3 text-right">₦{{ number_format($report['net_profit'], 2) }}</td></tr>
                        @foreach ($report['sections']['operating'] as $line)
                            <tr><td class="px-4 py-3 text-gray-700">{{ $line['name'] }}</td><td class="px-4 py-3 text-right">₦{{ number_format($line['amount'], 2) }}</td></tr>
                        @endforeach
                        <tr class="font-semibold"><td class="px-4 py-3">Net cash from operating activities</td><td class="px-4 py-3 text-right">₦{{ number_format($report['section_totals']['operating'] + $report['net_profit'], 2) }}</td></tr>

                        <tr class="bg-gray-50 font-semibold"><td class="px-4 py-3" colspan="2">Investing Activities</td></tr>
                        @forelse ($report['sections']['investing'] as $line)
                            <tr><td class="px-4 py-3 text-gray-700">{{ $line['name'] }}</td><td class="px-4 py-3 text-right">₦{{ number_format($line['amount'], 2) }}</td></tr>
                        @empty
                            <tr><td class="px-4 py-3 text-gray-500" colspan="2">No investing movements.</td></tr>
                        @endforelse
                        <tr class="font-semibold"><td class="px-4 py-3">Net cash from investing activities</td><td class="px-4 py-3 text-right">₦{{ number_format($report['section_totals']['investing'], 2) }}</td></tr>

                        <tr class="bg-gray-50 font-semibold"><td class="px-4 py-3" colspan="2">Financing Activities</td></tr>
                        @forelse ($report['sections']['financing'] as $line)
                            <tr><td class="px-4 py-3 text-gray-700">{{ $line['name'] }}</td><td class="px-4 py-3 text-right">₦{{ number_format($line['amount'], 2) }}</td></tr>
                        @empty
                            <tr><td class="px-4 py-3 text-gray-500" colspan="2">No financing movements.</td></tr>
                        @endforelse
                        <tr class="font-semibold"><td class="px-4 py-3">Net cash from financing activities</td><td class="px-4 py-3 text-right">₦{{ number_format($report['section_totals']['financing'], 2) }}</td></tr>
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'general_ledger')
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <label class="block text-sm font-medium text-gray-700">
                    Account
                    <select wire:model.live="accountId" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                        @foreach ($this->accounts() as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            @php($ledger = $this->generalLedger())
            @if ($ledger)
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">
                        {{ $ledger['account']->code }} - {{ $ledger['account']->name }}
                    </div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Date</th>
                                <th class="px-4 py-3">Reference</th>
                                <th class="px-4 py-3">Description</th>
                                <th class="px-4 py-3 text-right">Debit</th>
                                <th class="px-4 py-3 text-right">Credit</th>
                                <th class="px-4 py-3 text-right">Balance</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr class="bg-gray-50">
                                <td colspan="5" class="px-4 py-3 text-right font-semibold">Opening Balance</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format($ledger['opening_balance'], 2) }}</td>
                            </tr>
                            @forelse ($ledger['lines'] as $line)
                                <tr>
                                    <td class="px-4 py-3 text-gray-600">{{ $line['date']?->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3 font-mono text-xs">{{ $line['reference'] }}</td>
                                    <td class="px-4 py-3 text-gray-700">{{ $line['description'] }}</td>
                                    <td class="px-4 py-3 text-right">₦{{ number_format($line['debit'], 2) }}</td>
                                    <td class="px-4 py-3 text-right">₦{{ number_format($line['credit'], 2) }}</td>
                                    <td class="px-4 py-3 text-right font-semibold">₦{{ number_format($line['balance'], 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No ledger activity in this period.</td></tr>
                            @endforelse
                            <tr class="bg-gray-50 font-semibold">
                                <td colspan="5" class="px-4 py-3 text-right">Closing Balance</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format($ledger['closing_balance'], 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>

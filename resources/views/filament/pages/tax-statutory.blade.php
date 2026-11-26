<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-4 md:grid-cols-3">
                <label class="block text-sm font-medium text-gray-700">From
                    <input type="date" wire:model.live="from" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                </label>
                <label class="block text-sm font-medium text-gray-700">To
                    <input type="date" wire:model.live="to" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                </label>
                <div class="flex items-end text-sm text-gray-500">VAT is based on posted invoices. WHT is based on posted payments and posted purchase invoices.</div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach (['vat' => 'VAT Return', 'wht' => 'WHT Schedule', 'payroll' => 'Payroll Statutory'] as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}">{{ $label }}</button>
            @endforeach
        </div>

        @if ($tab === 'vat')
            @php($vat = $this->vat())
            <div class="grid gap-4 md:grid-cols-3">
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Output VAT</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($vat['output_vat'], 2) }}</p>
                    <p class="text-xs text-gray-500">₦{{ number_format($vat['sales_taxable'], 2) }} taxable sales</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Input VAT</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($vat['input_vat'], 2) }}</p>
                    <p class="text-xs text-gray-500">₦{{ number_format($vat['purchases_taxable'], 2) }} taxable purchases</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Net VAT {{ $vat['net_vat'] >= 0 ? 'Payable' : 'Credit' }}</p>
                    <p class="mt-1 text-2xl font-bold {{ $vat['net_vat'] >= 0 ? 'text-danger-600' : 'text-success-600' }}">₦{{ number_format(abs($vat['net_vat']), 2) }}</p>
                    <p class="text-xs text-gray-500">Output less input VAT</p>
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Sales Invoices</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Date</th><th class="px-4 py-3 text-right">Subtotal</th><th class="px-4 py-3 text-right">VAT</th><th class="px-4 py-3 text-right">Total</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($vat['sales'] as $invoice)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $invoice->number }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $invoice->customer?->customer_name ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $invoice->invoice_date?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $invoice->subtotal, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $invoice->tax_total, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $invoice->total, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No posted sales invoices in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Purchase Invoices</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Supplier</th><th class="px-4 py-3">Date</th><th class="px-4 py-3 text-right">Subtotal</th><th class="px-4 py-3 text-right">VAT</th><th class="px-4 py-3 text-right">Total</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($vat['purchases'] as $invoice)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $invoice->number }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $invoice->supplier?->name ?? $invoice->vendor_name ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $invoice->invoice_date?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $invoice->subtotal, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $invoice->tax_total, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $invoice->total, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No posted purchase invoices in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'wht')
            @php($wht = $this->wht())
            <div class="grid gap-4 md:grid-cols-4">
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Expected WHT</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($wht['expected_wht'], 2) }}</p>
                    <p class="text-xs text-gray-500">On purchase invoices</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Withheld</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($wht['withheld_wht'], 2) }}</p>
                    <p class="text-xs text-gray-500">On posted payment vouchers</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Remitted</p>
                    <p class="mt-1 text-2xl font-bold text-success-600">₦{{ number_format($wht['remitted_wht'], 2) }}</p>
                    <p class="text-xs text-gray-500">In this period</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">Outstanding Liability</p>
                    <p class="mt-1 text-2xl font-bold text-danger-600">₦{{ number_format($wht['outstanding_wht'], 2) }}</p>
                    <p class="text-xs text-gray-500">WHT payable balance</p>
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Purchase Invoices With WHT</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Supplier</th><th class="px-4 py-3">Date</th><th class="px-4 py-3 text-right">Base</th><th class="px-4 py-3 text-right">Rate</th><th class="px-4 py-3 text-right">WHT</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($wht['purchase_invoices'] as $invoice)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $invoice->number }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $invoice->supplier?->name ?? $invoice->vendor_name ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $invoice->invoice_date?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $invoice->subtotal, 2) }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format((float) $invoice->wht_rate, 2) }}%</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $invoice->wht_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No purchase invoices carry WHT in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Withheld On Payments</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Voucher</th><th class="px-4 py-3">Payee</th><th class="px-4 py-3">Date</th><th class="px-4 py-3 text-right">Gross</th><th class="px-4 py-3 text-right">Rate</th><th class="px-4 py-3 text-right">WHT</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($wht['vouchers'] as $voucher)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $voucher->number }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $voucher->party_name ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $voucher->voucher_date?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $voucher->amount, 2) }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format((float) $voucher->wht_rate, 2) }}%</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $voucher->wht_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No WHT was withheld on payments in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">WHT Remittances</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Period</th><th class="px-4 py-3">Bank</th><th class="px-4 py-3">Reference</th><th class="px-4 py-3 text-right">Amount</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($wht['remittances'] as $remittance)
                            <tr>
                                <td class="px-4 py-3 text-gray-600">{{ $remittance->remittance_date?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">{{ $remittance->period_start?->format('d/m/Y') }} - {{ $remittance->period_end?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $remittance->bankAccount?->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $remittance->reference ?? '—' }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $remittance->amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">No WHT remittances in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'payroll')
            @php($payroll = $this->payroll())
            <div class="grid gap-4 md:grid-cols-4">
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">Gross Payroll</p><p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($payroll['gross'], 2) }}</p></div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">PAYE</p><p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($payroll['paye'], 2) }}</p></div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">Pension (Employee + Employer)</p><p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($payroll['pension_employee'] + $payroll['pension_employer'], 2) }}</p></div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">Net Pay</p><p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($payroll['net_pay'], 2) }}</p></div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">NHF</p><p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($payroll['nhf'], 2) }}</p></div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">NSITF</p><p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($payroll['nsitf'], 2) }}</p></div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">ITF</p><p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($payroll['itf'], 2) }}</p></div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">Payroll Runs</p><p class="mt-1 text-2xl font-bold text-gray-900">{{ $payroll['runs']->count() }}</p></div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h3 class="font-semibold text-gray-900">Outstanding Statutory Liabilities</h3>
                <div class="mt-4 grid gap-4 md:grid-cols-3 lg:grid-cols-6">
                    @foreach (['paye' => 'PAYE', 'pension' => 'Pension', 'nhf' => 'NHF', 'nsitf' => 'NSITF', 'itf' => 'ITF', 'wht' => 'WHT'] as $key => $label)
                        <div class="rounded-lg border border-gray-200 p-4">
                            <p class="text-xs uppercase tracking-wide text-gray-500">{{ $label }}</p>
                            <p class="mt-1 text-lg font-bold text-gray-900">₦{{ number_format($payroll['outstanding'][$key] ?? 0, 2) }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Approved Payroll Runs</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Run</th><th class="px-4 py-3">Period</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Gross</th><th class="px-4 py-3 text-right">PAYE</th><th class="px-4 py-3 text-right">Pension</th><th class="px-4 py-3 text-right">NHF</th><th class="px-4 py-3 text-right">Net Pay</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($payroll['runs'] as $run)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $run->reference }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $run->period_start?->format('d/m/Y') }} - {{ $run->period_end?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">{{ $run->status->getLabel() }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->gross_total, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->paye_total, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->pension_employee_total + (float) $run->pension_employer_total, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->nhf_total, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $run->net_total, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">No approved payroll runs in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Remittance History</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Liability</th><th class="px-4 py-3">Period</th><th class="px-4 py-3">Bank</th><th class="px-4 py-3">Reference</th><th class="px-4 py-3 text-right">Amount</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->remittances() as $remittance)
                            <tr>
                                <td class="px-4 py-3 text-gray-600">{{ $remittance->remittance_date?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 font-medium">{{ $remittance->type->getLabel() }}</td>
                                <td class="px-4 py-3">{{ $remittance->period_start?->format('d/m/Y') }} - {{ $remittance->period_end?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $remittance->bankAccount?->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $remittance->reference ?? '—' }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $remittance->amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No remittances recorded in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>

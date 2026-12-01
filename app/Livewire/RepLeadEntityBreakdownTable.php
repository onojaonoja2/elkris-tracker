<?php

namespace App\Livewire;

use App\Models\Order;
use App\Models\User;
use App\Support\DashboardDateScope;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RepLeadEntityBreakdownTable extends Component
{
    use WithPagination;

    private const array ALLOWED_ROLES = [
        'accountant',
        'general_accountant',
        'auditor',
    ];

    private const array COUNTED_ORDER_STATUSES = [
        'delivered',
        'confirmed',
        'completed',
    ];

    public string $search = '';

    public function mount(): void
    {
        if (! auth()->user()?->hasAnyRole(self::ALLOWED_ROLES)) {
            abort(403);
        }
    }

    public function updatedSearch(): void
    {
        $this->search = trim($this->search);
        $this->resetPage();
    }

    /**
     * @return Collection<int, array{id: int, name: string, role: string, lead_name: ?string, order_count: int, total_sales: float}>
     */
    private function filteredRows(): Collection
    {
        [$from, $to] = DashboardDateScope::fromSession();

        return User::whereIn('role', ['rep', 'lead'])
            ->with('lead')
            ->orderBy('role')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user): bool => $this->search === ''
                || str_contains(strtolower($user->name), strtolower($this->search)))
            ->map(fn (User $user): array => $this->aggregateFor($user, $from, $to))
            ->sortByDesc('total_sales')
            ->values();
    }

    /**
     * @return LengthAwarePaginator<int, array{id: int, name: string, role: string, lead_name: ?string, order_count: int, total_sales: float}>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        return $this->filteredRows()->pipe(function (Collection $rows): LengthAwarePaginator {
            $page = $this->getPage();

            return new LengthAwarePaginator(
                $rows->forPage($page, 10)->values(),
                $rows->count(),
                10,
                $page,
                ['path' => LengthAwarePaginator::resolveCurrentPath()],
            );
        });
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = $this->filteredRows();

        $filename = 'rep_lead_sales_breakdown_'.date('Y_m_d_H_i_s').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['Name', 'Role', 'Team Lead', 'Orders', 'Total Sales (NGN)']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['name'],
                    $row['role'] === 'lead' ? 'Team Lead' : 'Rep',
                    $row['lead_name'] ?? '-',
                    $row['order_count'],
                    number_format($row['total_sales'], 2),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{id: int, name: string, role: string, lead_name: ?string, order_count: int, total_sales: float}
     */
    private function aggregateFor(User $user, Carbon $from, Carbon $to): array
    {
        $relation = $user->role === 'lead' ? 'leadCustomers' : 'repCustomers';

        $customerIds = $user->{$relation}()->pluck('customers.id');

        $orders = Order::whereIn('customer_id', $customerIds)
            ->whereIn('status', self::COUNTED_ORDER_STATUSES)
            ->whereBetween('created_at', [$from, $to])
            ->get(['total_price']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role,
            'lead_name' => $user->lead?->name,
            'order_count' => $orders->count(),
            'total_sales' => (float) $orders->sum('total_price'),
        ];
    }

    public function render()
    {
        return view('livewire.rep-lead-entity-breakdown-table');
    }
}

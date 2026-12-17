<?php

namespace App\Livewire;

use App\Enum\NavigationGroup;
use App\Support\AnalyticsObservationScope;
use App\Support\ObservationAnalyticsCache;
use Filament\Facades\Filament;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class AnalyticsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = '60s';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::AuditManagement;

    protected function getHeading(): ?string
    {
        return 'Audit Findings Overview';
    }

    protected function getDescription(): ?string
    {
        return 'A quick snapshot of open, pending, and overdue items.';
    }

    protected function getStats(): array
    {
        $counts = $this->getObservationCounts();

        return [
            Stat::make(
                'Open Findings',
                $counts['open']
            )
                ->description('All unresolved items')
                ->color('primary')
                ->icon('heroicon-m-flag'),
            Stat::make(
                'Pending Review',
                $counts['pending']
            )
                ->description('Awaiting triage or action')
                ->color('warning')
                ->icon('heroicon-m-clock'),
            Stat::make(
                'Resolved',
                $counts['resolved']
            )
                ->description('Closed and verified')
                ->color('success')
                ->icon('heroicon-m-check-circle'),
            Stat::make(
                'Overdue Targets',
                $counts['overdue']
            )
                ->description('Past target date')
                ->color('danger')
                ->icon('heroicon-m-exclamation-triangle'),
        ];
    }

    public function getObservationCounts(): array
    {
        $startDate = $this->pageFilters['startDate'] ?? null;
        $endDate = $this->pageFilters['endDate'] ?? null;
        $dealerId = $this->pageFilters['dealerId'] ?? null;
        $dealerIds = AnalyticsObservationScope::visibleDealerIds();

        return ObservationAnalyticsCache::remember(
            'finding-overview-counts',
            [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'dealerId' => $dealerId,
                'today' => now()->toDateString(),
                'userId' => auth()->id(),
                'dealerIds' => $dealerIds->all(),
                'tenantId' => Filament::getTenant()?->getKey(),
            ],
            now()->addMinutes(10),
            function (): array {
                $counts = $this->getObservationQueue()
                    ->selectRaw("
                        SUM(CASE WHEN status != 'resolved' THEN 1 ELSE 0 END) as open_count,
                        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                        SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved_count,
                        SUM(CASE WHEN target_date IS NOT NULL AND DATE(target_date) < ? AND status != 'resolved' THEN 1 ELSE 0 END) as overdue_count
                    ", [now()->toDateString()])
                    ->first();

                return [
                    'open' => (int) ($counts->open_count ?? 0),
                    'pending' => (int) ($counts->pending_count ?? 0),
                    'resolved' => (int) ($counts->resolved_count ?? 0),
                    'overdue' => (int) ($counts->overdue_count ?? 0),
                ];
            }
        );
    }

    public function getObservationQueue()
    {
        $startDate = $this->pageFilters['startDate'] ?? null;
        $endDate = $this->pageFilters['endDate'] ?? null;
        $dealerId = $this->pageFilters['dealerId'] ?? null;

        return AnalyticsObservationScope::query($dealerId)
            ->when($startDate, fn (Builder $query) => $query->whereDate('created_at', '>=', $startDate))
            ->when($endDate, fn (Builder $query) => $query->whereDate('created_at', '<=', $endDate));
    }
}

<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Observations\ObservationResource;
use App\Support\ObservationAnalyticsCache;
use CodeWithDennis\FilamentLucideIcons\Enums\LucideIcon;
use Filament\Facades\Filament;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class StatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Audit statistics';

    protected ?string $pollingInterval = '60s';

    public function persistsFiltersInSession(): bool
    {
        return false;
    }

    protected function getStats(): array
    {
        $counts = $this->getStatusCounts();

        return [
            Stat::make('Pending', $counts['pending'])
                ->color('gray')
                ->icon(LucideIcon::ClipboardList)
                ->url($this->getTabUrl('pending')),
            Stat::make('Ongoing', $counts['ongoing'])
                ->color('warning')
                ->icon(LucideIcon::ClipboardClock)
                ->url($this->getTabUrl('ongoing')),
            Stat::make('For Further Discussion', $counts['for further discussion'])
                ->color('info')
                ->icon(LucideIcon::ClipboardPenLine)
                ->url($this->getTabUrl('for_further_discussion')),
            Stat::make('Resolved', $counts['resolved'])
                ->color('success')
                ->icon(LucideIcon::ClipboardCheck)
                ->url($this->getTabUrl('resolved')),

        ];
    }

    public function getStatusCounts(): array
    {
        $startDate = Carbon::parse($this->pageFilters['startDate'] ?? now()->startOfMonth())->startOfDay();
        $endDate = Carbon::parse($this->pageFilters['endDate'] ?? now()->endOfMonth())->endOfDay();
        $dealerIds = $this->getVisibleDealerIds();

        return ObservationAnalyticsCache::remember(
            'dashboard-status-counts',
            [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'userId' => auth()->id(),
                'dealerIds' => $dealerIds->all(),
                'isRemediator' => auth()->user()?->hasRole('remediator') ?? false,
                'isRepresentative' => auth()->user()?->hasRole('representative') ?? false,
                'isContributor' => auth()->user()?->hasRole('contributor') ?? false,
                'departmentId' => auth()->user()?->department_id,
                'tenantId' => Filament::getTenant()?->getKey(),
            ],
            now()->addMinutes(10),
            function () use ($startDate, $endDate, $dealerIds): array {
                $counts = $this->getWidgetScopedObservationQuery($dealerIds)
                    ->whereBetween('created_at', [$startDate, $endDate])
                    ->selectRaw('status, count(*) as total')
                    ->groupBy('status')
                    ->pluck('total', 'status');

                return [
                    'pending' => (int) ($counts['pending'] ?? 0),
                    'ongoing' => (int) ($counts['ongoing'] ?? 0),
                    'for further discussion' => (int) ($counts['for further discussion'] ?? 0),
                    'resolved' => (int) ($counts['resolved'] ?? 0),
                ];
            }
        );
    }

    protected function getWidgetScopedObservationQuery(?Collection $dealerIds = null): Builder
    {
        $query = ObservationResource::getScopedObservationQuery();
        $user = auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasRole('developer')) {
            return $query;
        }

        return ObservationResource::applyObservationVisibility($query, $user);
    }

    protected function getVisibleDealerIds(): Collection
    {
        return auth()->user()?->dealers()->pluck('dealers.id') ?? collect();
    }

    protected function getTabUrl(string $tab): string
    {
        if (! Filament::getTenant()) {
            return '#';
        }

        return ObservationResource::getUrl('index', [
            'filters' => [
                $tab => [
                    'isActive' => true,
                ],
            ],
        ]);
    }

    protected function getHeading(): string
    {
        $startDate = $this->pageFilters['startDate'] ?? now()->startOfMonth();
        $endDate = $this->pageFilters['endDate'] ?? now()->endOfMonth();

        return 'Audit statistics ('.Carbon::parse($startDate)->toFormattedDateString()
            .' – '.Carbon::parse($endDate)->toFormattedDateString().')';
    }

    protected function getDescription(): ?string
    {
        return 'Snapshot of audit performance by status.';
    }
}

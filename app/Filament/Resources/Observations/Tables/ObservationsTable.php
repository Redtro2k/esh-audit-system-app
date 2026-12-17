<?php

namespace App\Filament\Resources\Observations\Tables;

use App\Filament\Exports\ObservationExporter;
use App\Filament\Resources\Observations\ObservationResource;
use App\Filament\Tables\Columns\HoverImageColumn;
use App\Mail\ForFutherDiscussion;
use App\Mail\SendObservation;
use App\Models\Observation;
use CodeWithDennis\FilamentLucideIcons\Enums\LucideIcon;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;

class ObservationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->groups([
                Group::make('pic.name')
                    ->label('PIC'),
            ])
            ->recordClasses(fn (Observation $record): ?string => ObservationResource::isMentionOnlyObservation($record)
                ? 'bg-sky-50/80 dark:bg-sky-950/30 border-l-4 border-sky-500'
                : null)
            ->deferLoading()
            ->columns([
                TextColumn::make('mention_indicator')
                    ->label('Tag')
                    ->state(fn (Observation $record): ?string => ObservationResource::isMentionOnlyObservation($record) ? 'Tagged' : null)
                    ->badge()
                    ->icon(LucideIcon::AtSign)
                    ->color('info')
                    ->placeholder('-')
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucwords(strtolower($state)))
                    ->icon(fn (string $state) => match (strtolower($state)) {
                        'pending' => LucideIcon::ClipboardClock,
                        'ongoing' => LucideIcon::ClipboardPenLine,
                        'for further discussion' => LucideIcon::MessageSquareMore,
                        'resolved' => LucideIcon::ClipboardCheck,
                        default => LucideIcon::CircleHelp,
                    })
                    ->color(fn (string $state) => match (strtolower($state)) {
                        'pending' => 'gray',
                        'ongoing' => 'warning',
                        'for further discussion' => 'info',
                        'resolved' => 'success',
                        default => 'secondary',
                    })
                    ->sortable(),
                TextColumn::make('pic.department.name')
                    ->label('Department')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('dealer.name')
                    ->label('Dealer')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('pic.name')
                    ->label('PIC')
                    ->html()
                    ->formatStateUsing(function (?string $state, Observation $record): HtmlString {
                        $pic = $record->pic;

                        if (! $pic) {
                            return new HtmlString('<span class="text-gray-400 dark:text-gray-500">No PIC</span>');
                        }

                        $name = e($state ?: $pic->name ?: $pic->username ?: 'Unknown PIC');
                        $avatarUrl = e($pic->getFilamentAvatarUrl());

                        return new HtmlString(<<<HTML
                            <div class="flex items-center gap-1.5 min-w-0 text-xs">
                                <img loading="lazy" decoding="async" src="{$avatarUrl}" alt="{$name}" class="shrink-0 rounded-full object-cover ring-1 ring-gray-200 dark:ring-gray-700" style="width: 24px; height: 24px; max-width: 24px; max-height: 24px;">
                                <span class="truncate leading-5">{$name}</span>
                            </div>
                        HTML);
                    })
                    ->searchable()
                    ->sortable()
                    ->tooltip(fn (?string $state) => $state)
                    ->toggleable(),
                TextColumn::make('area')
                    ->label('Audit Area')
                    ->searchable()
                    ->sortable()
                    ->limit(28)
                    ->tooltip(fn (?string $state) => $state)
                    ->toggleable(),
                TextColumn::make('auditor.name')
                    ->label('Auditor')
                    ->html()
                    ->formatStateUsing(function (?string $state, Observation $record): HtmlString {
                        $auditor = $record->auditor;

                        if (! $auditor) {
                            return new HtmlString('<span class="text-gray-400 dark:text-gray-500">No auditor</span>');
                        }

                        $name = e($state ?: $auditor->name ?: $auditor->username ?: 'Unknown auditor');
                        $avatarUrl = e($auditor->getFilamentAvatarUrl());

                        return new HtmlString(<<<HTML
                            <div class="flex items-center gap-1.5 min-w-0 text-xs">
                                <img loading="lazy" decoding="async" src="{$avatarUrl}" alt="{$name}" class="shrink-0 rounded-full object-cover ring-1 ring-gray-200 dark:ring-gray-700" style="width: 24px; height: 24px; max-width: 24px; max-height: 24px;">
                                <span class="truncate leading-5">{$name}</span>
                            </div>
                        HTML);
                    })
                    ->sortable()
                    ->tooltip(fn (?string $state) => $state)
                    ->toggleable(),
                HoverImageColumn::make('capture_concern')
                    ->label('Concern Proof')
                    ->stacked()
                    ->limit(3)
                    ->ring(2)
                    ->circular()
                    ->size(52)
                    ->previewSize(420)
                    ->defaultImageUrl(asset('favicon.svg'))
                    ->extraImgAttributes(['class' => 'object-cover rounded-lg border border-gray-200 dark:border-gray-700'])
                    ->toggleable(),
                TextColumn::make('target_date')
                    ->label('Target Date')
                    ->date('M j, Y')
                    ->placeholder('No target date')
                    ->color(function ($record) {
                        if (! $record->target_date) {
                            return 'gray';
                        }
                        $isOverdue = Carbon::parse($record->target_date)->isPast()
                            && strtolower((string) $record->status) !== 'resolved';

                        return $isOverdue ? 'danger' : 'secondary';
                    })
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('date_captured')
                    ->label('Date Captured')
                    ->dateTime('M j, Y g:i A')
                    ->placeholder('No date captured')
                    ->color('secondary')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('date_pending')
                    ->label('Date Pending')
                    ->dateTime('M j, Y g:i A')
                    ->placeholder('No pending date')
                    ->color('secondary')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('date_ongoing')
                    ->label('Date Ongoing')
                    ->dateTime('M j, Y g:i A')
                    ->placeholder('No ongoing date')
                    ->color('secondary')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('date_for_further_discussion')
                    ->label('Date For Further Discussion')
                    ->dateTime('M j, Y g:i A')
                    ->placeholder('No discussion date')
                    ->color('secondary')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                self::leadTimeColumn('pending_lead_time', 'Pending Lead Time', 'date_pending'),
                self::leadTimeColumn('ongoing_lead_time', 'Ongoing Lead Time', 'date_ongoing'),
                self::leadTimeColumn('discussion_lead_time', 'Discussion Lead Time', 'date_for_further_discussion'),
                TextColumn::make('counter_measure_date')
                    ->label('Counter Measure Date')
                    ->dateTime('M j, Y g:i A')
                    ->placeholder('No counter measure date')
                    ->color('secondary')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                self::leadTimeColumn('counter_measure_lead_time', 'Counter Measure Lead Time', 'counter_measure_date'),
                TextColumn::make('date_resolved')
                    ->label('Date Resolved')
                    ->dateTime('M j, Y g:i A')
                    ->placeholder('No resolved date')
                    ->color('secondary')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                self::leadTimeColumn('resolved_lead_time', 'Resolved Lead Time', 'date_resolved'),
                //                SelectColumn::make('status')
                //                    ->hidden(!auth()->user()->hasRole('auditor'))
                //                    ->label('Status')
                //                    ->options([
                //                        'pending' => 'Pending',
                //                        'ongoing' => 'Ongoing',
                //                        'for further discussion' => 'For Further Discussion',
                //                        'resolved' => 'Resolved',
                //                    ])
                //                ->native(false)
            ])
            ->filters([
                Filter::make('pending')
                    ->label('Pending')
                    ->query(fn ($query) => $query->where('status', 'pending')),
                Filter::make('ongoing')
                    ->label('Ongoing')
                    ->query(fn ($query) => $query->where('status', 'ongoing')),
                Filter::make('for_further_discussion')
                    ->label('For Further Discussion')
                    ->query(fn ($query) => $query->where('status', 'for further discussion')),
                Filter::make('resolved')
                    ->label('Resolved')
                    ->query(fn ($query) => $query->where('status', 'resolved')),
                SelectFilter::make('department')
                    ->label('Department')
                    ->relationship('department', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('dealer_id')
                    ->label('Dealer')
                    ->relationship(
                        'dealer',
                        'name',
                        modifyQueryUsing: fn ($query) => $query->visibleTo(auth()->user())->orderBy('name')
                    )
                    ->searchable()
                    ->preload(),
                Filter::make('created_at')
                    ->label('Created Date')
                    ->default(fn (): array => [
                        'from' => now()->startOfMonth()->toDateString(),
                        'until' => now()->endOfMonth()->toDateString(),
                    ])
                    ->form([
                        DatePicker::make('from')
                            ->default(now()->startOfMonth())
                            ->native(false),
                        DatePicker::make('until')
                            ->default(now()->endOfMonth())
                            ->native(false),
                    ])
                    ->query(fn ($query, $data) => $query
                        ->when($data['from'], fn ($q) => $q->whereDate('created_at', '>=', $data['from']))
                        ->when($data['until'], fn ($q) => $q->whereDate('created_at', '<=', $data['until']))
                    )
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if (! empty($data['from'])) {
                            $indicators[] = 'From '.Carbon::parse($data['from'])->toFormattedDateString();
                        }
                        if (! empty($data['until'])) {
                            $indicators[] = 'Until '.Carbon::parse($data['until'])->toFormattedDateString();
                        }

                        return $indicators;
                    }),
                Filter::make('overdue')
                    ->label('Overdue')
                    ->query(function ($query) {
                        $query->whereDate('target_date', '<', now())
                            ->where('status', '!=', 'resolved');
                    }),
            ])
            ->recordActions([
                Action::make('Nudge')
                    ->icon(LucideIcon::BellRing)
                    ->label('Nudge')
                    ->iconButton()
                    ->tooltip('Send reminder to PIC')
                    ->requiresConfirmation()
                    ->hidden(fn (Observation $record): bool => ! ObservationResource::canManageAuditFields($record)
                        || strtolower($record->status) === 'resolved')
                    ->modalHeading('Send reminder?')
                    ->modalDescription('This will email the PIC with the observation details.')
                    ->action(function ($record) {
                        $observation = Observation::with('pic', 'auditor', 'pic.department')->find($record->id);
                        switch (strtolower($record->status)) {
                            case 'for further discussion':
                                Mail::to($observation->pic->email)->send(new ForFutherDiscussion($observation));
                                break;
                            case 'pending':
                                Mail::to($observation->pic->email)->send(new SendObservation($observation));
                                break;
                        }
                    }),
                Action::make('addPromiseDate')
                    ->label('Target Date')
                    ->icon(LucideIcon::ClipboardPen)
                    ->iconButton()
                    ->tooltip('Set or update target date')
                    ->authorize(fn (Observation $record): bool => ObservationResource::canManageAuditFields($record))
                    ->hidden(fn (Observation $record): bool => ! ObservationResource::canManageAuditFields($record)
                        || strtolower((string) $record->status) === 'resolved')
                    ->modalHeading('Manage target date')
                    ->modalDescription('Target date is optional. Set it now, update it later, or clear it.')
                    ->form([
                        DateTimePicker::make('target_date')
                            ->label('Target Date')
                            ->placeholder('Select target date and time')
                            ->native(false)
                            ->nullable(),
                    ])
                    ->fillForm(fn (Observation $record): array => [
                        'target_date' => $record->target_date,
                    ])
                    ->action(function (array $data, Observation $record): void {
                        $record->update([
                            'target_date' => $data['target_date'] ?? null,
                        ]);

                        Notification::make()
                            ->title('Target date updated')
                            ->success()
                            ->send();
                    }),
                ViewAction::make()
                    ->iconButton()
                    ->tooltip('View details'),
                EditAction::make()
                    ->iconButton()
                    ->tooltip('Edit observation')
                    ->hidden(fn (Observation $record): bool => ! ObservationResource::canUpdateObservation($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorize(fn (): bool => ObservationResource::canDeleteAny())
                        ->hidden(fn (): bool => ! ObservationResource::canDeleteAny()),
                    ExportBulkAction::make()
                        ->label('Export')
                        ->icon(LucideIcon::FileSpreadsheet)
                        ->columnMapping(false)
                        ->exporter(ObservationExporter::class),
                ]),
            ]);
    }

    protected static function leadTimeColumn(string $name, string $label, string $attribute): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->state(fn (Observation $record): ?string => $record->formatLeadTime($attribute))
            ->placeholder('No lead time')
            ->badge()
            ->color('gray')
            ->toggleable(isToggledHiddenByDefault: true);
    }
}

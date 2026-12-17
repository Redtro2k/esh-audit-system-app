<?php

namespace App\Filament\Resources\Observations\Pages;

use App\Filament\Resources\Observations\ObservationResource;
use App\Mail\SendObservation;
use App\Models\Dealer;
use App\Models\Observation;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Mail;
use YousefAman\FilamentAutosave\HasAutosaveForCreate;

class CreateObservation extends CreateRecord
{
    use HasAutosaveForCreate;

    protected static string $resource = ObservationResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['auditor_id'] = auth()->id();
        $data['status'] = 'pending';

        $tenant = Filament::getTenant();

        if ($tenant instanceof Dealer) {
            $data['dealer_id'] = $tenant->getKey();
        } elseif (auth()->user()->hasAnyRole(['auditor', 'admin', 'contributor']) && blank($data['dealer_id'] ?? null)) {
            $data['dealer_id'] = auth()->user()?->dealers()->orderBy('dealers.name')->value('dealers.id');
        }

        if (! auth()->user()->hasAnyRole(['auditor', 'admin', 'contributor'])) {
            $data['target_date'] = null;
        }

        if (
            ! auth()->user()->hasAnyRole(['auditor', 'contributor'])
            && auth()->user()->hasAnyRole(['remediator', 'representative'])
        ) {
            $data['date_captured'] = now();
            $data['status'] = 'ongoing';
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $observation = Observation::with('pic', 'auditor', 'pic.department')->find($this->record->id);
        Mail::to($observation->pic->email)->send(new SendObservation($observation));
    }
}

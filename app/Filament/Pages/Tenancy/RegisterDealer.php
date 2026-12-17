<?php

namespace App\Filament\Pages\Tenancy;

use App\Models\Dealer;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;

class RegisterDealer extends RegisterTenant
{
    public static function getLabel(): string
    {
        return 'Register dealer';
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasRole('developer') ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('acronym')
                    ->label('Dealer acronym')
                    ->required()
                    ->unique(Dealer::class, 'acronym')
                    ->maxLength(255),
                TextInput::make('name')
                    ->label('Dealer name')
                    ->required()
                    ->unique(Dealer::class, 'name')
                    ->maxLength(255),
            ]);
    }

    protected function handleRegistration(array $data): Dealer
    {
        $dealer = Dealer::query()->create($data);

        $dealer->users()->syncWithoutDetaching([auth()->id()]);

        return $dealer;
    }
}

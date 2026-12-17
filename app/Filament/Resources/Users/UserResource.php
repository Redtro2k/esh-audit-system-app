<?php

namespace App\Filament\Resources\Users;

use App\Enum\NavigationGroup;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Schemas\UsersInfolist;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\Dealer;
use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $tenantOwnershipRelationshipName = 'dealers';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string | UnitEnum | null $navigationGroup = NavigationGroup::Administration;

    protected static ?string $navigationLabel = 'User Management';

    protected static ?string $modelLabel = 'User';

    protected static ?string $pluralModelLabel = 'Users';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = true;

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewUsers();
    }

    public static function canAccess(): bool
    {
        return static::canViewUsers();
    }

    public static function canViewAny(): bool
    {
        return static::canViewUsers();
    }

    public static function canCreate(): bool
    {
        return static::canManageTenantUsers();
    }

    public static function canEdit($record): bool
    {
        return static::canManageTenantUsers($record)
            || (static::canAssignTeams() && $record->hasRole('contributor'));
    }

    public static function canView($record): bool
    {
        return static::canManageTenantUsers($record)
            || (static::canAssignTeams() && $record->hasRole('contributor'));
    }

    public static function canDelete($record): bool
    {
        return static::canManageTenantUsers($record) && auth()->id() !== $record->getKey();
    }

    public static function canDeleteAny(): bool
    {
        return static::canManageTenantUsers();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['department', 'dealers', 'team', 'roles'])
            ->when(! static::canManageUsers() && auth()->user()?->hasRole('admin'), function (Builder $query): void {
                $query->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', 'developer'));
            })
            ->when(static::canAssignTeams() && ! static::canManageTenantUsers(), function (Builder $query): void {
                $query->role('contributor');
            });
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return UsersInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'username', 'email'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            '__avatar_url' => $record->getFilamentAvatarUrl(),
            'Email' => $record->email,
            'Department' => $record->department?->name ?? 'No department',
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    public static function canManageUsers(): bool
    {
        return auth()->user()?->hasRole('developer') ?? false;
    }

    public static function canManageTenantUsers(?User $record = null): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->hasRole('developer')) {
            return true;
        }

        $tenant = Filament::getTenant();

        if (! $user->hasRole('admin') || ! $tenant instanceof Dealer) {
            return false;
        }

        if (! $user->dealers()->whereKey($tenant)->exists() || $record?->hasRole('developer')) {
            return false;
        }

        return ! $record || $record->dealers()->whereKey($tenant)->exists();
    }

    public static function canViewUsers(): bool
    {
        return static::canManageTenantUsers() || static::canAssignTeams();
    }

    public static function canAssignTeams(): bool
    {
        return auth()->user()?->hasRole('auditor') ?? false;
    }

    public static function includesDeveloperRole(array $roles): bool
    {
        $normalizedRoles = collect($roles)
            ->filter(fn ($role) => filled($role))
            ->map(fn ($role) => is_string($role) ? strtolower(trim($role)) : $role)
            ->values();

        if ($normalizedRoles->contains('developer')) {
            return true;
        }

        return Role::query()
            ->where('name', 'developer')
            ->whereIn('id', $normalizedRoles->map(fn ($role) => (int) $role)->all())
            ->exists();
    }
}

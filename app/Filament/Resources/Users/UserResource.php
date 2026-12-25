<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\RelationManagers\SavedDesignsRelationManager;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'user';

    protected static ?string $pluralModelLabel = 'user';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    private const ROLES = ['customer' => 'Pelanggan', 'admin' => 'Admin', 'artisan' => 'Artisan'];

    /** Everything else is refused, bulk deletes included. Admins, and so one's own account, cannot be deleted. */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $allowed = match ($action) {
            'viewAny', 'view', 'update' => true,
            'delete' => $record instanceof User && $record->role !== UserRole::Admin,
            default => false,
        };

        return $allowed ? parent::getAuthorizationResponse($action, $record) : Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(100)
                ->validationMessages(['required' => 'Nama wajib diisi.', 'max' => 'Nama maksimal 100 karakter.']),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Akun')->columns(2)->columnSpanFull()->components([
                TextEntry::make('name')->label('Nama'),
                TextEntry::make('email')->label('Email'),
                TextEntry::make('role')->badge()->formatStateUsing(self::roleLabel(...))->color(self::roleColor(...)),
                TextEntry::make('google')->label('Terhubung ke Google')
                    ->state(fn (User $record) => $record->google_id === null ? 'Tidak' : 'Ya'),
                TextEntry::make('designs')->label('Jumlah desain')->state(fn (User $record) => $record->savedDesigns()->count()),
                TextEntry::make('last_design')->label('Terakhir menyimpan desain')->dateTime('d M Y H:i')->timezone('Asia/Jakarta')
                    ->state(fn (User $record) => $record->savedDesigns()->max('last_saved_at'))->placeholder('Belum pernah'),
                TextEntry::make('created_at')->label('Tanggal daftar')->dateTime('d M Y H:i')->timezone('Asia/Jakarta'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->badge()->formatStateUsing(self::roleLabel(...))->color(self::roleColor(...)),
                TextColumn::make('saved_designs_count')->label('Jumlah desain')->counts('savedDesigns')->sortable(),
                TextColumn::make('saved_designs_max_last_saved_at')->label('Terakhir menyimpan desain')->max('savedDesigns', 'last_saved_at')
                    ->dateTime('d M Y H:i')->timezone('Asia/Jakarta')->placeholder('Belum pernah'),
                TextColumn::make('created_at')->label('Tanggal daftar')->dateTime('d M Y H:i')->timezone('Asia/Jakarta')->sortable(),
            ])
            ->filters([SelectFilter::make('role')->options(self::ROLES)])
            ->recordActions([ViewAction::make()]);
    }

    public static function getRelations(): array
    {
        return [SavedDesignsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'view' => ViewUser::route('/{record}'),
        ];
    }

    private static function roleLabel(UserRole $state): string
    {
        return self::ROLES[$state->value];
    }

    private static function roleColor(UserRole $state): string
    {
        return match ($state) {
            UserRole::Customer => 'gray', UserRole::Admin => 'danger', UserRole::Artisan => 'info',
        };
    }
}

<?php

namespace App\Filament\Resources\Users\Pages;

use App\Auth\AccountRemover;
use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Password;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // By default Filament sends every attribute that is not hidden to the browser, google_id included.
            EditAction::make()->label('Ubah nama')->mutateRecordDataUsing(fn (array $data) => Arr::only($data, 'name')),
            Action::make('setPassword')->label('Atur password baru')->color('gray')
                // Checked again on the server when the form is submitted.
                ->authorize(fn (User $record) => $record->role === UserRole::Admin && ! $record->is(auth()->user()))
                ->modalSubmitActionLabel('Simpan')
                ->schema([
                    // Same rules as user:make-admin.
                    TextInput::make('password')->label('Password baru')->password()->autocomplete('new-password')
                        ->required()->confirmed()->rule(Password::min(12))->helperText('Minimal 12 karakter.')
                        ->validationMessages([
                            'required' => 'Password wajib diisi.', 'min' => 'Password minimal 12 karakter.', 'confirmed' => 'Kedua password tidak sama.',
                        ]),
                    TextInput::make('password_confirmation')->label('Ulangi password baru')->password()->autocomplete('new-password')
                        ->required()->dehydrated(false)->validationMessages(['required' => 'Ulangi password barunya.']),
                ])
                ->action(fn (User $record, array $data) => $record->update(['password' => $data['password']]))
                ->successNotificationTitle('Password diganti'),
            DeleteAction::make()->label('Hapus user')->modalSubmitActionLabel('Hapus permanen')
                ->modalDescription(fn (User $record) => "Akun ini dan {$record->savedDesigns()->count()} desainnya dihapus permanen, dan tautan yang pernah dibagikan berhenti berfungsi. Tidak bisa dibatalkan.")
                ->schema([
                    TextInput::make('email')->label('Ketik email user ini untuk melanjutkan')->placeholder(fn (User $record) => $record->email)
                        ->autocomplete(false)->required()->validationMessages(['required' => 'Email wajib diisi.'])
                        ->rule(fn (User $record) => function (string $attribute, mixed $value, callable $fail) use ($record): void {
                            if (! is_string($value) || mb_strtolower(trim($value)) !== $record->email) {
                                $fail('Email tidak cocok dengan user ini.');
                            }
                        }),
                ])
                ->using(function (User $record): bool {
                    app(AccountRemover::class)->remove($record);

                    return true;
                })
                ->successNotificationTitle('User dihapus')
                ->successRedirectUrl(UserResource::getUrl()),
        ];
    }
}

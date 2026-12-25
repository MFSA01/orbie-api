<?php

namespace App\Filament\Support;

use App\Catalog\CatalogEditor;
use App\Catalog\CatalogRuleViolation;
use App\Enums\CatalogStatus;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;

/**
 * Shared by the catalog resources. There is no delete action on purpose: rows are only archived (PM-R12).
 */
final class CatalogActions
{
    /**
     * Shows a refused change to the admin and stops the action.
     *
     * @template T
     *
     * @param  Closure(CatalogEditor): T  $change
     * @return T
     */
    public static function attempt(Closure $change): mixed
    {
        try {
            return $change(app(CatalogEditor::class));
        } catch (CatalogRuleViolation $e) {
            Notification::make()->danger()->title('Tidak bisa disimpan')->body($e->getMessage())->persistent()->send();

            throw new Halt;
        }
    }

    /**
     * @return list<Action>
     */
    public static function archiving(): array
    {
        return [
            self::statusAction('archive', 'Arsipkan', CatalogStatus::Active, CatalogStatus::Archived)
                ->color('danger')->modalDescription('Tidak dijual lagi, tetapi desain lama tetap bisa dibuka.'),
            self::statusAction('activate', 'Aktifkan', CatalogStatus::Archived, CatalogStatus::Active),
        ];
    }

    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')->badge()
            ->formatStateUsing(fn (CatalogStatus $state) => match ($state) {
                CatalogStatus::Draft => 'Draf', CatalogStatus::Active => 'Aktif', CatalogStatus::Archived => 'Arsip',
            })
            ->color(fn (CatalogStatus $state) => match ($state) {
                CatalogStatus::Draft => 'warning', CatalogStatus::Active => 'success', CatalogStatus::Archived => 'gray',
            });
    }

    /**
     * @return list<ColorPicker|TextInput>
     */
    public static function lookFields(string $prefix = ''): array
    {
        $share = fn (string $name, string $label) => TextInput::make($prefix.$name)->label($label)
            ->numeric()->minValue(0)->maxValue(1)->step(0.01)->required();

        return [
            ColorPicker::make('hex')->label('Warna')->regex('/^#[0-9A-Fa-f]{6}$/')->required(),
            $share('metalness', 'Metalness'),
            $share('roughness', 'Roughness'),
        ];
    }

    private static function statusAction(string $name, string $label, CatalogStatus $from, CatalogStatus $to): Action
    {
        return Action::make($name)->label($label)->requiresConfirmation()
            ->visible(fn (CatalogProduct|CatalogColor|CatalogProductColor $record) => $record->status === $from)
            ->action(fn (CatalogProduct|CatalogColor|CatalogProductColor $record) => self::attempt(
                fn (CatalogEditor $editor) => $editor->update($record, ['status' => $to]),
            ));
    }
}

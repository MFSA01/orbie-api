<?php

namespace Tests\Feature\Catalog;

use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class NoHardDeleteTest extends CatalogTestCase
{
    private const TABLES = ['catalog_releases', 'catalog_colors', 'catalog_products', 'catalog_product_colors'];

    #[DataProvider('statements')]
    public function test_the_database_refuses_to_remove_rows(string $statement): void
    {
        $counts = $this->counts();

        try {
            DB::transaction(fn () => DB::statement($statement));
            $this->fail('Rows were removed.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('must be archived', $e->getMessage());
        }

        $this->assertSame($counts, $this->counts());
        $this->assertNotContains(0, $counts);
    }

    public static function statements(): iterable
    {
        foreach (self::TABLES as $table) {
            yield "delete from $table" => ["DELETE FROM $table"];
            yield "truncate $table" => ["TRUNCATE $table CASCADE"];
        }
    }

    public function test_models_are_only_ever_soft_deleted(): void
    {
        foreach ([CatalogProduct::class, CatalogColor::class] as $model) {
            $row = $model::query()->firstOrFail();
            $row->delete();
            $this->assertSoftDeleted($row);

            try {
                DB::transaction(fn () => $row->forceDelete());
                $this->fail('The row was removed.');
            } catch (QueryException) {
                $this->assertTrue($model::withTrashed()->whereKey($row->getKey())->exists());
            }
        }
    }

    private function counts(): array
    {
        return array_map(fn (string $table) => DB::table($table)->count(), self::TABLES);
    }
}

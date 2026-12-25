<?php

namespace Tests\Feature\Catalog;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class CatalogSchemaTest extends CatalogTestCase
{
    #[DataProvider('columnTypes')]
    public function test_column_types(string $table, string $column, string $type): void
    {
        $this->assertSame($type, DB::table('information_schema.columns')
            ->where(['table_schema' => 'public', 'table_name' => $table, 'column_name' => $column])->value('data_type'));
    }

    public static function columnTypes(): array
    {
        return [
            ['catalog_releases', 'id', 'uuid'],
            ['catalog_releases', 'starter_payload_v3', 'jsonb'],
            ['catalog_releases', 'published_at', 'timestamp with time zone'],
            ['catalog_products', 'id', 'uuid'],
            ['catalog_products', 'anchors', 'jsonb'],
            ['catalog_products', 'metadata', 'jsonb'],
            ['catalog_products', 'glb_byte_size', 'bigint'],
            ['catalog_products', 'po_lead_time_days', 'smallint'],
            ['catalog_product_colors', 'metalness', 'double precision'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_the_database_rejects_invalid_values(string $table, array $values): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('check constraint');

        DB::table($table)->update($values);
    }

    public static function invalidValues(): array
    {
        return [
            'role' => ['catalog_products', ['role' => 'gem']],
            'product status' => ['catalog_products', ['status' => 'deleted']],
            'fulfillment' => ['catalog_products', ['fulfillment_type' => 'later']],
            'negative price' => ['catalog_products', ['unit_price_idr' => -1]],
            'negative stock' => ['catalog_products', ['stock_qty' => -1]],
            'glb hash' => ['catalog_products', ['glb_sha256' => str_repeat('Z', 64)]],
            'color status' => ['catalog_colors', ['status' => 'draft']],
            'color hex' => ['catalog_colors', ['hex' => 'red']],
            'variant hex' => ['catalog_product_colors', ['hex' => '#12345']],
            'metalness' => ['catalog_product_colors', ['metalness' => 1.1]],
            'roughness' => ['catalog_product_colors', ['roughness' => -0.1]],
        ];
    }

    public function test_only_one_release_can_be_active(): void
    {
        $release = (array) DB::table('catalog_releases')->first();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('uidx_catalog_releases_active');

        DB::table('catalog_releases')->insert([...$release, 'id' => (string) Str::uuid()]);
    }
}

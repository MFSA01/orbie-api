<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('columnTypes')]
    public function test_column_types(string $table, string $column, string $type): void
    {
        $this->assertSame($type, DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('table_name', $table)
            ->where('column_name', $column)
            ->value('data_type'));
    }

    public static function columnTypes(): array
    {
        return [
            ['users', 'id', 'uuid'],
            ['sessions', 'user_id', 'uuid'],
            ['personal_access_tokens', 'tokenable_id', 'uuid'],
            ['saved_designs', 'id', 'uuid'],
            ['saved_designs', 'user_id', 'uuid'],
            ['saved_designs', 'revision_token', 'uuid'],
            ['saved_designs', 'payload_v3', 'jsonb'],
            ['saved_designs', 'slot_number', 'smallint'],
        ];
    }

    public function test_no_column_uses_a_timestamp_without_time_zone(): void
    {
        $this->assertSame([], DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('data_type', 'timestamp without time zone')
            ->pluck('column_name')->all());
        $this->assertSame('UTC', DB::scalar('show timezone'));
    }

    public function test_partial_indexes_match_the_spec(): void
    {
        $indexes = DB::table('pg_indexes')->where('tablename', 'saved_designs')->pluck('indexdef', 'indexname');

        $this->assertStringContainsString('(user_id, updated_at DESC) WHERE (deleted_at IS NULL)', $indexes['idx_saved_designs_user_updated']);
        $this->assertStringContainsString('UNIQUE', $indexes['uidx_saved_designs_share_code']);
        $this->assertStringContainsString('(share_code) WHERE (share_code IS NOT NULL)', $indexes['uidx_saved_designs_share_code']);
        $this->assertStringContainsString('UNIQUE', $indexes['uidx_saved_designs_import_key']);
    }
}

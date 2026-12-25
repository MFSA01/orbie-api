<?php

namespace Tests\Feature;

use App\Models\SavedDesign;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Uses a second database connection, so rows are really committed and removed again by hand.
 */
class ParallelSaveTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, string>
     */
    protected function connectionsToTransact(): array
    {
        return [];
    }

    protected function tearDown(): void
    {
        DB::purge('rival');
        User::query()->delete();

        parent::tearDown();
    }

    public function test_a_save_never_answers_with_the_token_of_a_later_save(): void
    {
        $design = SavedDesign::factory()->for(User::factory())->create();
        $rivalToken = (string) Str::uuid();
        config(['database.connections.rival' => config('database.connections.pgsql')]);
        DB::connection('rival')->statement("set lock_timeout = '200ms'");

        $attempts = 0;
        DB::listen(function (QueryExecuted $query) use ($design, $rivalToken, &$attempts): void {
            if ($query->connectionName === 'rival' || $attempts > 0 || ! str_starts_with($query->sql, 'update "saved_designs"')) {
                return;
            }
            $attempts++;
            try {
                DB::connection('rival')->table('saved_designs')->where('id', $design->id)
                    ->update(['revision_token' => $rivalToken, 'display_name' => 'Tab B']);
            } catch (QueryException) {
                // Blocked until the first save has committed, which is what should happen.
            }
        });

        $saved = $this->actingAs($design->user)->putJson("/api/v1/designs/$design->id", [
            'displayName' => 'Tab A', 'payloadV3' => $this->starterDesign(), 'revisionToken' => $design->revision_token,
        ])->assertOk()->json('data');

        $this->assertSame(1, $attempts);
        $this->assertSame('Tab A', $saved['displayName']);
        $this->assertNotSame($rivalToken, $saved['revisionToken']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\SavedDesign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DesignCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_guests_are_rejected(): void
    {
        $this->app['auth']->forgetGuards();
        $id = Str::uuid();

        foreach ([['GET', 'designs'], ['POST', 'designs'], ['PUT', "designs/$id"], ['DELETE', "designs/$id"]] as [$method, $path]) {
            $this->json($method, "/api/v1/$path")->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHENTICATED');
        }
    }

    public function test_create_returns_the_stored_design(): void
    {
        $response = $this->postJson('/api/v1/designs', ['displayName' => 'Gantungan Emas', 'payloadV3' => $this->starterDesign()])
            ->assertStatus(201)
            ->assertJsonPath('data.displayName', 'Gantungan Emas')
            ->assertJsonPath('data.catalogVersionSnapshot', '1.5.0')
            ->assertJsonPath('data.thumbnailUrl', null)
            ->assertJsonPath('data.isPublicShare', false);

        $this->assertEqualsCanonicalizing(
            ['id', 'slotNumber', 'displayName', 'catalogVersionSnapshot', 'payloadV3', 'thumbnailUrl', 'revisionToken', 'shareCode', 'isPublicShare', 'lastSavedAt'],
            array_keys($response->json('data')),
        );
        $this->assertEquals($this->starterDesign(), json_decode($response->getContent())->data->payloadV3);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/', $response->json('data.lastSavedAt'));
        $this->assertSame($this->user->id, SavedDesign::sole()->user_id);
    }

    public function test_list_shows_only_own_live_designs_newest_first(): void
    {
        $old = SavedDesign::factory()->for($this->user)->create(['updated_at' => now()->subDay()]);
        $new = SavedDesign::factory()->for($this->user)->create();
        SavedDesign::factory()->for($this->user)->create()->delete();
        SavedDesign::factory()->create();

        $this->assertSame([$new->id, $old->id], $this->getJson('/api/v1/designs')->assertOk()->json('data.*.id'));
    }

    public function test_update_replaces_the_design_and_rotates_the_token(): void
    {
        $design = SavedDesign::factory()->for($this->user)->create();
        $payload = $this->starterDesign();
        $payload->instances[0]->colorId = 'silver';

        $response = $this->putJson("/api/v1/designs/$design->id", [
            'displayName' => 'Baru', 'payloadV3' => $payload, 'revisionToken' => $design->revision_token,
        ])->assertOk()->assertJsonPath('data.displayName', 'Baru')->assertJsonPath('data.payloadV3.instances.0.colorId', 'silver');

        $this->assertNotSame($design->revision_token, $response->json('data.revisionToken'));
        $this->assertSame($design->fresh()->revision_token, $response->json('data.revisionToken'));
    }

    public function test_delete_soft_deletes_and_stops_sharing(): void
    {
        $design = SavedDesign::factory()->for($this->user)->shared()->create();

        $this->deleteJson("/api/v1/designs/$design->id")->assertNoContent();

        $this->assertSoftDeleted($design);
        $this->assertFalse(SavedDesign::withTrashed()->sole()->is_public_share);
        $this->deleteJson("/api/v1/designs/$design->id")->assertStatus(404);
    }

    public function test_other_peoples_designs_look_missing(): void
    {
        $design = SavedDesign::factory()->create(['display_name' => 'Rahasia']);
        $body = ['displayName' => 'x', 'payloadV3' => $this->starterDesign(), 'revisionToken' => $design->revision_token];

        $this->putJson("/api/v1/designs/$design->id", $body)->assertStatus(404)->assertJsonPath('error.code', 'NOT_FOUND');
        $this->deleteJson("/api/v1/designs/$design->id")->assertStatus(404);
        $this->putJson('/api/v1/designs/not-a-uuid', $body)->assertStatus(404);
        $this->assertSame('Rahasia', $design->fresh()->display_name);
        $this->assertNotSoftDeleted($design);
    }

    #[DataProvider('names')]
    public function test_display_names(mixed $name, ?string $stored): void
    {
        $response = $this->postJson('/api/v1/designs', ['displayName' => $name, 'payloadV3' => $this->starterDesign()]);

        if ($stored === null) {
            $response->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => ['displayName']]]]);
        } else {
            $response->assertStatus(201)->assertJsonPath('data.displayName', $stored);
        }
    }

    public static function names(): array
    {
        return [
            'trimmed' => ["\u{00A0} Tas \t", 'Tas'],
            '60 emoji' => [str_repeat('🎀', 60), str_repeat('🎀', 60)],
            '61 emoji' => [str_repeat('🎀', 61), null],
            'blank' => ["  \u{3000}", null],
            'null byte' => ["a\0b", null],
            'number' => [5, null],
            'missing' => [null, null],
        ];
    }

    public function test_invalid_designs_report_every_violation_and_store_nothing(): void
    {
        $payload = $this->starterDesign();
        $payload->instances[5]->colorId = 'gold';
        $payload->attachments[0]->rotationOffset = [0, 1, 0, 0];

        $this->postJson('/api/v1/designs', ['displayName' => 'x', 'payloadV3' => $payload])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'COLOR_NOT_ALLOWED')
            ->assertJsonPath('error.details.violations.0.path', '$.instances[5].colorId')
            ->assertJsonPath('error.details.violations.1.code', 'ROTATION_NOT_ALLOWED');
        $this->assertDatabaseCount('saved_designs', 0);
    }
}

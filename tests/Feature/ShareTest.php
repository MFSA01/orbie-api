<?php

namespace Tests\Feature;

use App\Models\SavedDesign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShareTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private SavedDesign $design;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        $this->user = User::factory()->create(['name' => 'Pemilik Rahasia', 'email' => 'pemilik@example.com']);
        $this->user->forceFill(['phone_wa' => '6281234567890'])->save();
        $this->design = SavedDesign::factory()->for($this->user)->create([
            'thumbnail_r2_key' => 'user-thumbnails/abc.png', 'updated_at' => now()->subDay(),
        ]);
        $this->actingAs($this->user);
    }

    public function test_share_open_revoke_cycle(): void
    {
        $share = $this->postJson("/api/v1/designs/{$this->design->id}/share")->assertOk();
        $code = $share->json('shareCode');
        $this->assertMatchesRegularExpression('/^orb-[2-9a-z]{12}$/', $code);
        $share->assertJsonPath('shareUrl', "http://localhost:5173/design/$code");

        $this->app['auth']->forgetGuards();
        $public = $this->getJson("/api/v1/shared/$code")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertEqualsCanonicalizing(
            ['shareCode', 'displayName', 'payloadV3', 'thumbnailUrl', 'catalogVersionSnapshot', 'lastSavedAt'],
            array_keys($public->json('data')),
        );
        foreach ([$this->user->id, $this->user->name, $this->user->email, $this->user->phone_wa, $this->design->id, $this->design->revision_token] as $private) {
            $this->assertStringNotContainsString($private, $public->getContent());
        }

        $this->actingAs($this->user)->deleteJson("/api/v1/designs/{$this->design->id}/share")->assertNoContent();
        $this->getJson("/api/v1/shared/$code")->assertStatus(404)->assertJsonPath('error.code', 'NOT_FOUND');

        $this->postJson("/api/v1/designs/{$this->design->id}/share")->assertJsonPath('shareCode', $code);
    }

    public function test_sharing_is_not_an_edit(): void
    {
        $this->postJson("/api/v1/designs/{$this->design->id}/share")->assertOk();
        $fresh = $this->design->fresh();

        $this->assertSame($this->design->revision_token, $fresh->revision_token);
        $this->assertTrue($this->design->updated_at->equalTo($fresh->updated_at));
    }

    public function test_deleted_designs_are_not_public(): void
    {
        $code = $this->postJson("/api/v1/designs/{$this->design->id}/share")->json('shareCode');
        $this->deleteJson("/api/v1/designs/{$this->design->id}")->assertNoContent();

        $this->getJson("/api/v1/shared/$code")->assertStatus(404);
    }

    public function test_only_the_owner_can_share_or_revoke(): void
    {
        $other = SavedDesign::factory()->shared()->create();

        $this->postJson("/api/v1/designs/{$this->design->id}/share")->assertOk();
        $this->postJson("/api/v1/designs/$other->id/share")->assertStatus(404);
        $this->deleteJson("/api/v1/designs/$other->id/share")->assertStatus(404);
        $this->assertTrue($other->fresh()->is_public_share);
    }

    public function test_unknown_codes(): void
    {
        $this->getJson('/api/v1/shared/orb-unknown')->assertStatus(404);
        $this->getJson('/api/v1/shared/ORB_UNKNOWN')->assertStatus(404);
        $this->getJson('/api/v1/shared/%FF%00')->assertStatus(400)->assertJsonPath('error.code', 'BAD_REQUEST');
    }
}

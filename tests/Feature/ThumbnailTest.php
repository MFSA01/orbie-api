<?php

namespace Tests\Feature;

use App\Models\SavedDesign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Images;
use Tests\TestCase;

class ThumbnailTest extends TestCase
{
    use Images, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function save(mixed $thumbnail): TestResponse
    {
        return $this->postJson('/api/v1/designs', ['displayName' => 'x', 'payloadV3' => $this->starterDesign(), 'thumbnailBase64' => $thumbnail]);
    }

    private function update(SavedDesign $design, array $extra): TestResponse
    {
        return $this->putJson("/api/v1/designs/$design->id", [
            'displayName' => 'x', 'payloadV3' => $this->starterDesign(), 'revisionToken' => $design->revision_token, ...$extra,
        ]);
    }

    public function test_images_up_to_256_kib_are_stored(): void
    {
        $bytes = self::pngOfSize(262_144);
        $url = $this->save('data:image/png;base64,'.base64_encode($bytes))->assertStatus(201)->json('data.thumbnailUrl');

        $key = SavedDesign::sole()->thumbnail_r2_key;
        $this->assertMatchesRegularExpression('#^user-thumbnails/[0-9a-f-]{36}\.png$#', $key);
        $this->assertSame($bytes, Storage::disk('r2')->get($key));
        $this->assertStringContainsString($key, $url);
        $this->assertStringNotContainsString($this->user->id, $url);
    }

    public function test_webp_gets_a_webp_key(): void
    {
        $this->save('data:image/png;base64,'.base64_encode(self::webp()))->assertStatus(201);
        $this->assertStringEndsWith('.webp', SavedDesign::sole()->thumbnail_r2_key);
    }

    public function test_oversized_or_fake_images_are_rejected(): void
    {
        $this->save(base64_encode(self::pngOfSize(262_145)))->assertStatus(422)->assertJsonPath('error.code', 'THUMBNAIL_TOO_LARGE');
        $this->save('data:image/png;base64,'.base64_encode('not an image'))->assertStatus(422)->assertJsonPath('error.code', 'THUMBNAIL_INVALID');
        $this->save('')->assertStatus(422);
        $this->assertDatabaseCount('saved_designs', 0);
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_updates_keep_replace_or_remove_the_file(): void
    {
        $this->save(base64_encode(self::png()));
        $design = SavedDesign::sole();
        $first = $design->thumbnail_r2_key;

        $this->update($design, [])->assertOk();
        $this->assertSame($first, $design->refresh()->thumbnail_r2_key);

        $this->update($design, ['thumbnailBase64' => base64_encode(self::webp())])->assertOk();
        $this->assertSame([$design->refresh()->thumbnail_r2_key], Storage::disk('r2')->allFiles());
        $this->assertNotSame($first, $design->thumbnail_r2_key);

        $this->update($design, ['thumbnailBase64' => null])->assertOk()->assertJsonPath('data.thumbnailUrl', null);
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_a_failed_insert_leaves_no_orphan(): void
    {
        SavedDesign::creating(fn () => throw new RuntimeException('database down'));

        $this->save(base64_encode(self::png()))->assertStatus(500)->assertJsonPath('error.code', 'SERVER_ERROR');
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }
}

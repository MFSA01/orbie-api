<?php

namespace Tests\Feature;

use App\Models\SavedDesign;
use App\Models\User;
use App\Thumbnails\Thumbnail;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Images;
use Tests\TestCase;

class RevisionConflictTest extends TestCase
{
    use Images, RefreshDatabase;

    private SavedDesign $design;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        $this->design = SavedDesign::factory()->for(User::factory())->create(['display_name' => 'Asli']);
        $this->actingAs($this->design->user);
    }

    private function saveWith(array $body = [], array $headers = []): TestResponse
    {
        return $this->putJson("/api/v1/designs/{$this->design->id}", ['displayName' => 'Baru', 'payloadV3' => $this->starterDesign(), ...$body], $headers);
    }

    public function test_a_stale_token_gets_409_and_changes_nothing(): void
    {
        $token = $this->design->revision_token;
        $latest = $this->saveWith(['revisionToken' => $token, 'displayName' => 'Tab A'])->assertOk()->json('data');

        $this->saveWith(['revisionToken' => $token, 'displayName' => 'Tab B'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REVISION_CONFLICT')
            ->assertJsonPath('error.details.latestRevisionToken', $latest['revisionToken'])
            ->assertJsonPath('error.details.lastSavedAt', $latest['lastSavedAt']);
        $this->assertSame('Tab A', $this->design->fresh()->display_name);
    }

    public function test_a_save_that_lands_between_check_and_update_wins(): void
    {
        $this->interruptUploadWith(fn () => SavedDesign::whereKey($this->design->id)
            ->update(['revision_token' => (string) Str::uuid(), 'display_name' => 'Lebih cepat']));

        $this->saveWith(['revisionToken' => $this->design->revision_token, 'thumbnailBase64' => base64_encode(self::png())])
            ->assertStatus(409)->assertJsonPath('error.code', 'REVISION_CONFLICT');

        $this->assertSame('Lebih cepat', $this->design->fresh()->display_name);
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_a_delete_that_lands_between_check_and_update_gives_404(): void
    {
        $this->interruptUploadWith(fn () => SavedDesign::whereKey($this->design->id)->delete());

        $this->saveWith(['revisionToken' => $this->design->revision_token, 'thumbnailBase64' => base64_encode(self::png())])->assertStatus(404);
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_the_token_is_mandatory(): void
    {
        $this->saveWith()->assertStatus(428)->assertJsonPath('error.code', 'REVISION_REQUIRED');
        $this->saveWith(['revisionToken' => 'abc'])->assertStatus(422);
    }

    public function test_if_match_is_accepted_and_must_agree_with_the_body(): void
    {
        $token = $this->design->revision_token;

        $this->saveWith(['revisionToken' => (string) Str::uuid()], ['If-Match' => "\"$token\""])->assertStatus(422);
        $this->saveWith([], ['If-Match' => "\"$token\""])->assertOk();
    }

    public function test_conflicts_are_reported_before_validation_errors(): void
    {
        $this->saveWith(['revisionToken' => (string) Str::uuid(), 'displayName' => ''])->assertStatus(409);
    }

    public function test_delete_checks_the_token_when_given(): void
    {
        $url = "/api/v1/designs/{$this->design->id}";

        $this->deleteJson($url, ['revisionToken' => (string) Str::uuid()])->assertStatus(409);
        $this->assertNotSoftDeleted($this->design);
        $this->deleteJson($url, ['revisionToken' => $this->design->revision_token])->assertNoContent();
    }

    private function interruptUploadWith(callable $interruption): void
    {
        $this->app->instance(ThumbnailStore::class, new class($interruption) extends ThumbnailStore
        {
            public function __construct(private $interruption) {}

            public function put(Thumbnail $thumbnail): string
            {
                ($this->interruption)();

                return parent::put($thumbnail);
            }
        });
    }
}

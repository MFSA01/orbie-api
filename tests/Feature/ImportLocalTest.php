<?php

namespace Tests\Feature;

use App\Designs\DesignDraft;
use App\Designs\DesignWriter;
use App\Models\SavedDesign;
use App\Models\User;
use App\Thumbnails\ThumbnailStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Images;
use Tests\TestCase;

class ImportLocalTest extends TestCase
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

    private function item(int $slot, array $extra = []): array
    {
        return [
            'localSlotId' => $slot,
            'localRevisionToken' => str_repeat((string) $slot, 32),
            'displayName' => "Slot $slot",
            'payloadV3' => $this->starterDesign(),
            'lastSavedAt' => '2026-12-01T10:00:00.000Z',
            ...$extra,
        ];
    }

    private function import(array ...$items): TestResponse
    {
        return $this->postJson('/api/v1/designs/import-local', ['items' => $items]);
    }

    public function test_good_items_commit_even_when_others_are_rejected(): void
    {
        $legacy = $this->starterDesign();
        $legacy->designSchemaVersion = 2;

        $response = $this->import(
            $this->item(1, ['thumbnailBase64' => 'data:image/png;base64,'.base64_encode(self::png())]),
            $this->item(2, ['payloadV3' => $legacy]),
            $this->item(3, ['thumbnailBase64' => 'nope']),
            $this->item(4),
        )->assertOk();

        $this->assertSame([1, 4], $response->json('imported.*.localSlotId'));
        $this->assertSame([2, 3], $response->json('rejected.*.localSlotId'));
        $this->assertSame(['LEGACY_SCHEMA_NOT_SUPPORTED', 'THUMBNAIL_INVALID'], $response->json('rejected.*.error.code'));
        $this->assertSame([1, 4], SavedDesign::orderBy('slot_number')->pluck('slot_number')->all());
        $this->assertCount(1, Storage::disk('r2')->allFiles());
        $this->assertNotNull($response->json('imported.0.design.revisionToken'));
        $this->assertNotSame('2026-12-01T10:00:00.000Z', $response->json('imported.0.design.lastSavedAt'));
    }

    public function test_resending_the_same_slots_creates_no_duplicates(): void
    {
        $first = $this->import($this->item(1), $this->item(2))->json('imported.*.design.id');
        $retry = $this->import($this->item(1), $this->item(2))->assertOk();

        $this->assertSame($first, $retry->json('imported.*.design.id'));
        $this->assertSame([true, true], $retry->json('imported.*.alreadyImported'));
        $this->assertDatabaseCount('saved_designs', 2);
    }

    public function test_a_parallel_import_of_the_same_slot_is_detected(): void
    {
        $this->app->bind(DesignWriter::class, fn ($app) => new class($app->make(ThumbnailStore::class)) extends DesignWriter
        {
            public function create(User $user, DesignDraft $draft, ?int $slotNumber = null, ?string $importKey = null): SavedDesign
            {
                SavedDesign::factory()->for($user)->create(['import_key' => $importKey]);

                return parent::create($user, $draft, $slotNumber, $importKey);
            }
        });

        $this->import($this->item(1))->assertOk()->assertJsonPath('imported.0.alreadyImported', true);
        $this->assertDatabaseCount('saved_designs', 1);
    }

    public function test_a_changed_slot_a_deleted_design_and_another_user_import_again(): void
    {
        $this->import($this->item(1));
        $this->import($this->item(1, ['localRevisionToken' => str_repeat('a', 32)]))->assertJsonPath('imported.0.alreadyImported', false);
        SavedDesign::query()->delete();
        $this->import($this->item(1))->assertJsonPath('imported.0.alreadyImported', false);
        $this->actingAs(User::factory()->create());
        $this->import($this->item(1))->assertJsonPath('imported.0.alreadyImported', false);
    }

    public function test_an_unexpected_failure_is_reported_per_item(): void
    {
        SavedDesign::creating(fn (SavedDesign $d) => $d->slot_number === 2 ? throw new RuntimeException('secret detail') : null);

        $response = $this->import($this->item(1), $this->item(2))->assertOk()->assertJsonPath('rejected.0.error.code', 'SERVER_ERROR');
        $this->assertCount(1, $response->json('imported'));
        $this->assertStringNotContainsString('secret detail', $response->getContent());
    }

    public function test_batch_and_item_fields_are_validated(): void
    {
        $this->import(...array_map(fn ($i) => $this->item(1, ['localRevisionToken' => str_repeat((string) $i, 32)]), range(1, 6)))->assertStatus(422);
        $this->import()->assertStatus(422);

        $response = $this->import(
            $this->item(1, ['localSlotId' => 6]),
            $this->item(2, ['localRevisionToken' => null]),
            $this->item(3, ['lastSavedAt' => 'kemarin']),
        )->assertOk();
        $this->assertCount(3, $response->json('rejected'));
        $this->assertDatabaseCount('saved_designs', 0);
    }

    public function test_guests_are_rejected(): void
    {
        $this->app['auth']->forgetGuards();
        $this->import($this->item(1))->assertStatus(401);
    }
}

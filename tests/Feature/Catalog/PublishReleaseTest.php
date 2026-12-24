<?php

namespace Tests\Feature\Catalog;

use App\Catalog\CatalogEditor;
use App\Catalog\CatalogRuleViolation;
use App\Models\CatalogRelease;

class PublishReleaseTest extends CatalogTestCase
{
    public function test_a_new_version_can_be_drafted_but_not_published(): void
    {
        $active = CatalogRelease::sole();
        foreach ([['1.5.0', '2.4.0'], ['1.4.0', '2.5.0']] as [$version, $fixtureVersion]) {
            $draft = $this->editor()->draftRelease($active, $version, $fixtureVersion);
            $this->assertFalse($draft->is_active);
            $this->assertNull($draft->published_at);

            try {
                $this->editor()->publish($draft);
                $this->fail('The release was published.');
            } catch (CatalogRuleViolation $e) {
                $this->assertStringContainsString('1.4.0', $e->getMessage());
            }
        }

        $this->assertSame([$active->id], CatalogRelease::where('is_active', true)->pluck('id')->all());
        $this->assertSame('1.4.0', $this->getJson('/api/v1/catalog/active')->json('data.manifest.fixtureIdentity.catalogVersion'));
    }

    public function test_publishing_the_supported_version_switches_the_active_release(): void
    {
        $old = CatalogRelease::sole();
        $copy = $this->editor()->draftRelease($old, '1.4.0', '2.4.0');

        $this->editor()->publish($copy);

        $this->assertSame([$copy->id], CatalogRelease::where('is_active', true)->pluck('id')->all());
        $this->assertNotNull($copy->refresh()->published_at);
        $this->getJson('/api/v1/catalog/active')->assertOk();
    }

    public function test_a_release_with_other_rules_is_refused(): void
    {
        $draft = $this->editor()->draftRelease(CatalogRelease::sole(), '1.4.0', '2.4.0');
        $draft->update(['compatibility_rules' => array_slice($draft->compatibility_rules, 1)]);

        $this->expectException(CatalogRuleViolation::class);
        $this->expectExceptionMessage('digitalCompatibilityRules');

        $this->editor()->publish($draft);
    }

    private function editor(): CatalogEditor
    {
        return $this->app->make(CatalogEditor::class);
    }
}

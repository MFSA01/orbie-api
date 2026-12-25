<?php

namespace Tests\Unit;

use App\Catalog\CatalogProvider;
use App\Designs\DesignViolation;
use App\Designs\SavedDesignV3Validator;
use App\Enums\ErrorCode;
use Tests\TestCase;

/**
 * Replays designs judged by the real frontend validator (see tests/Fixtures/parity/generate.mjs).
 */
class ValidatorParityTest extends TestCase
{
    public function test_verdicts_and_reasons_match_the_frontend(): void
    {
        $identities = $this->app->make(CatalogProvider::class)->active()->identities;
        $validator = $this->app->make(SavedDesignV3Validator::class);
        $corpus = json_decode(file_get_contents(base_path('tests/Fixtures/parity/corpus.json')), flags: JSON_THROW_ON_ERROR);
        $valid = 0;
        $mismatches = [];

        foreach ($corpus as $index => $case) {
            $payload = (object) [
                ...$identities,
                'instances' => array_map(fn (array $i) => (object) array_combine(['id', 'productId', 'colorId'], $i), $case->i),
                'attachments' => array_map(fn (array $a) => (object) [
                    'parentInstance' => $a[0], 'parentAnchor' => $a[1], 'childInstance' => $a[2], 'childAnchor' => $a[3],
                    'rotationOffset' => $a[4] ?? [0, 0, 0, 1],
                ], $case->a),
            ];

            $codes = array_values(array_unique(array_map(
                fn (DesignViolation $v) => $this->frontendCode($v->code),
                $validator->validate($payload),
            )));
            sort($codes);

            if ($codes !== $case->codes) {
                $mismatches[$index] = ['frontend' => $case->codes, 'server' => $codes];
            }
            $valid += $case->codes === [] ? 1 : 0;
        }

        $this->assertSame([], array_slice($mismatches, 0, 5, true));
        $this->assertGreaterThan(300, $valid);
        $this->assertGreaterThan(300, count($corpus) - $valid);
    }

    private function frontendCode(ErrorCode $code): string
    {
        return match ($code) {
            ErrorCode::InstanceLimitExceeded => 'WP2-INSTANCE-LIMIT',
            ErrorCode::DepthLimitExceeded => 'WP2-DEPTH-LIMIT',
            ErrorCode::InstanceIdDuplicate => 'WP2-DUPLICATE-INSTANCE-ID',
            ErrorCode::InstanceIdInvalid => 'WP2-INVALID-INSTANCE-ID',
            ErrorCode::InstanceNotFound => 'WP2-INSTANCE-NOT-FOUND',
            ErrorCode::ProductNotFound => 'WP2-PRODUCT-NOT-FOUND',
            ErrorCode::ColorNotAllowed => 'WP2-COLOR-NOT-ALLOWED',
            ErrorCode::AnchorNotFound => 'WP2-ANCHOR-NOT-FOUND',
            ErrorCode::AnchorOccupied => 'WP2-ANCHOR-OCCUPIED',
            ErrorCode::GraphNotATree => 'WP2-ORPHAN-OR-CYCLE',
            ErrorCode::BaseInvalid, ErrorCode::PortDirectionInvalid, ErrorCode::RotationNotAllowed => 'WP2-STRUCTURAL-INTEGRITY',
            ErrorCode::ResinSiblingLimit, ErrorCode::LargeBridgeRequired, ErrorCode::ChildNotPermitted,
            ErrorCode::BridgeRequired, ErrorCode::ConnectionNotAllowed => 'WP2-RULE-NOT-ALLOWED',
            default => $code->value,
        };
    }
}

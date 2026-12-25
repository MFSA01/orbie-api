<?php

namespace App\Designs;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\SavedDesign;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use stdClass;
use Throwable;

/**
 * Moves browser slots to the cloud. Every item commits on its own, and its slot revision token
 * makes a retry return the design that was already imported.
 */
class LocalDesignImporter
{
    public const MAX_ITEMS = 5;

    public function __construct(
        private readonly DesignDraftParser $parser,
        private readonly DesignWriter $writer,
    ) {}

    /**
     * @param  list<mixed>  $items
     * @return array{imported: list<array{index: int, localSlotId: int, alreadyImported: bool, design: SavedDesign}>, rejected: list<array{index: int, localSlotId: mixed, error: array<string, mixed>}>}
     */
    public function import(User $user, array $items): array
    {
        $report = ['imported' => [], 'rejected' => []];

        foreach ($items as $index => $item) {
            $slot = $item instanceof stdClass ? ($item->localSlotId ?? null) : null;

            try {
                [$design, $existed] = $this->importItem($user, $item);
                $report['imported'][] = ['index' => $index, 'localSlotId' => $slot, 'alreadyImported' => $existed, 'design' => $design];
            } catch (Throwable $e) {
                // Items before this one are committed, so even an outage must not hide them behind a 500.
                if (! $e instanceof ApiException) {
                    report($e);
                    $e = new ApiException(ErrorCode::ServerError);
                }
                $report['rejected'][] = ['index' => $index, 'localSlotId' => is_int($slot) ? $slot : null, 'error' => $e->toArray()];
            }
        }

        return $report;
    }

    /**
     * @return array{SavedDesign, bool} the design and whether an earlier request imported it
     *
     * @throws ApiException
     */
    private function importItem(User $user, mixed $item): array
    {
        if (! $item instanceof stdClass) {
            throw ApiException::invalidField('item', 'Item harus berupa objek JSON.');
        }

        $slot = $item->localSlotId ?? null;
        $token = $item->localRevisionToken ?? null;
        $savedAt = $item->lastSavedAt ?? null;

        if (! is_int($slot) || $slot < 1 || $slot > 5) {
            throw ApiException::invalidField('localSlotId', 'localSlotId harus angka 1 sampai 5.');
        }
        if (! is_string($token) || preg_match('/^[\w-]{8,64}$/D', $token) !== 1) {
            throw ApiException::invalidField('localRevisionToken', 'localRevisionToken wajib diisi dengan token slot.');
        }
        if ($savedAt !== null && (! is_string($savedAt) || preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?Z$/D', $savedAt) !== 1)) {
            throw ApiException::invalidField('lastSavedAt', 'lastSavedAt harus berformat ISO 8601 UTC.');
        }

        if ($existing = $this->alreadyImported($user, $token)) {
            return [$existing, true];
        }

        try {
            return [$this->writer->create($user, $this->parser->parse($item), $slot, $token), false];
        } catch (UniqueConstraintViolationException $e) {
            // A parallel request imported the same slot first.
            return [$this->alreadyImported($user, $token) ?? throw $e, true];
        }
    }

    private function alreadyImported(User $user, string $token): ?SavedDesign
    {
        return $user->savedDesigns()->firstWhere('import_key', $token);
    }
}

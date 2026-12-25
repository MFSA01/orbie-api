<?php

namespace App\Catalog;

use App\Enums\CatalogStatus;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use App\Models\CatalogRelease;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The only way admins change the catalog. A change the frontend would reject is rolled back.
 */
class CatalogEditor
{
    public function __construct(
        private readonly FrontendContractGuard $guard,
        private readonly ActiveCatalog $active,
        private readonly GlbInspector $inspector,
        private readonly GlbStore $glbs,
    ) {}

    /**
     * @param  array<string, mixed>  $changes
     */
    public function update(CatalogProduct|CatalogColor|CatalogProductColor $row, array $changes): void
    {
        $this->apply(fn () => $row->newQueryWithoutScopes()->findOrFail($row->getKey())->update($changes));
        $row->refresh();
    }

    /**
     * @template T of CatalogColor|CatalogProductColor
     *
     * @param  T  $row
     * @return T
     */
    public function create(CatalogColor|CatalogProductColor $row): CatalogColor|CatalogProductColor
    {
        $this->apply(fn () => $row->save());

        return $row;
    }

    /**
     * Adds a product that stays hidden from the public until the frontend supports it.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createDraft(array $attributes, string $glb): CatalogProduct
    {
        $path = "assets/glb/{$attributes['product_id']}.glb";
        $file = $this->store($path, $glb);

        return $this->apply(fn () => CatalogProduct::create([
            'anchors' => [],
            'sort_order' => CatalogProduct::withTrashed()->max('sort_order') + 1,
            ...$attributes,
            ...$this->columns($file),
            'glb_path' => $path,
            'status' => CatalogStatus::Draft,
        ]));
    }

    /**
     * Swaps the model behind a path, for every product and variant that uses the path.
     */
    public function replaceGlb(string $path, string $glb): void
    {
        $file = $this->store($path, $glb);

        $this->apply(function () use ($path, $file): void {
            foreach (CatalogProduct::withTrashed()->get() as $product) {
                if ($product->glb_path === $path) {
                    $product->fill($this->columns($file));
                }
                if ($product->variant_paths !== null) {
                    $product->variant_paths = array_map(fn (array $v) => $v['glb_path'] === $path ? $file : $v, $product->variant_paths);
                }
                $product->save();
            }
        });
    }

    public function draftRelease(CatalogRelease $source, string $catalogVersion, string $fixtureVersion): CatalogRelease
    {
        $draft = $source->replicate(['published_at'])->fill([
            'catalog_version' => $catalogVersion,
            'fixture_version' => $fixtureVersion,
            'is_active' => false,
        ]);
        $draft->save();

        return $draft;
    }

    public function publish(CatalogRelease $release): void
    {
        $this->apply(function () use ($release): void {
            CatalogRelease::where('is_active', true)->update(['is_active' => false]);
            CatalogRelease::whereKey($release->id)->update(['is_active' => true, 'published_at' => now()]);
        });
        $release->refresh();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function apply(Closure $change): mixed
    {
        return DB::transaction(function () use ($change) {
            // One change at a time: two valid changes can be invalid together.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['catalog']);

            $result = $change();
            $this->guard->check();
            DB::afterCommit($this->active->flush(...));

            return $result;
        });
    }

    /**
     * @return array{glb_path: string, glb_r2_key: string, byte_size: int, sha256: string}
     */
    private function store(string $path, string $bytes): array
    {
        $file = $this->inspector->inspect($bytes);
        $key = GlbStore::key($this->active->all()['manifest']['fixtureIdentity']['catalogVersion'], $file['sha256']);

        if (! $this->glbs->exists($key)) {
            $this->glbs->put($key, $bytes);
        }

        return ['glb_path' => $path, 'glb_r2_key' => $key, ...$file];
    }

    /**
     * @param  array{glb_r2_key: string, byte_size: int, sha256: string}  $file
     * @return array<string, mixed>
     */
    private function columns(array $file): array
    {
        return ['glb_r2_key' => $file['glb_r2_key'], 'glb_byte_size' => $file['byte_size'], 'glb_sha256' => $file['sha256']];
    }
}

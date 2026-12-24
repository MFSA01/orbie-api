<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['catalog_releases', 'catalog_colors', 'catalog_products', 'catalog_product_colors'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('catalog_releases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('catalog_id', 60)->default('real-assets-v1');
            $table->string('catalog_version', 30);
            $table->string('starter_id', 60);
            $table->string('fixture_version', 30);
            $table->jsonb('starter_payload_v3');
            $table->jsonb('placement_policy');
            $table->jsonb('compatibility_rules');
            // Manifest blocks the frontend validator needs back unchanged.
            $table->jsonb('fixture_identity');
            $table->jsonb('coordinate_system');
            $table->jsonb('asset_integrity');
            $table->jsonb('expected_initial_counts');
            $table->boolean('is_active')->default(false);
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('catalog_colors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('color_id', 60)->unique();
            $table->string('label_id', 60);
            $table->string('label_en', 60);
            // Starting values for new product colors; the values in use are in catalog_product_colors.
            $table->string('hex', 7);
            $table->jsonb('material_profile');
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        Schema::create('catalog_products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('product_id', 80)->unique();
            $table->string('role', 20);
            $table->jsonb('additional_roles')->nullable();
            $table->string('collection', 60)->nullable();
            $table->string('name_id', 120);
            $table->string('name_en', 120);
            $table->boolean('selectable')->default(true);
            $table->string('material', 80);
            $table->jsonb('dimensions_mm');
            $table->integer('unit_price_idr');
            $table->integer('stock_qty')->nullable();
            $table->string('fulfillment_type', 20)->default('ready');
            $table->smallInteger('po_lead_time_days')->nullable();
            $table->string('default_color_id', 60);
            // Path the frontend knows the model by; the stored file is glb_r2_key.
            $table->string('glb_path');
            $table->string('glb_r2_key');
            $table->bigInteger('glb_byte_size');
            $table->char('glb_sha256', 64);
            $table->jsonb('variant_paths')->nullable();
            $table->jsonb('chain_links')->nullable();
            $table->jsonb('anchors');
            $table->jsonb('metadata')->nullable();
            $table->string('status', 20)->default('active');
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('default_color_id')->references('color_id')->on('catalog_colors');
            $table->index(['status', 'sort_order']);
        });

        Schema::create('catalog_product_colors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('catalog_product_id')->constrained();
            $table->foreignUuid('catalog_color_id')->constrained();
            $table->string('hex', 7);
            $table->double('metalness');
            $table->double('roughness');
            $table->string('status', 20)->default('active');
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();

            $table->unique(['catalog_product_id', 'catalog_color_id']);
        });

        DB::statement('CREATE UNIQUE INDEX uidx_catalog_releases_active ON catalog_releases (is_active) WHERE is_active');

        foreach ([
            'catalog_colors' => ["status IN ('active', 'archived')", "hex ~ '^#[0-9A-Fa-f]{6}$'"],
            'catalog_products' => [
                "status IN ('draft', 'active', 'archived')",
                "role IN ('base', 'connector', 'chain', 'charm')",
                "fulfillment_type IN ('ready', 'preorder_resin')",
                'unit_price_idr >= 0', 'stock_qty >= 0', 'po_lead_time_days >= 0', 'glb_byte_size > 0',
                "glb_sha256 ~ '^[0-9a-f]{64}$'",
            ],
            'catalog_product_colors' => [
                "status IN ('active', 'archived')", "hex ~ '^#[0-9A-Fa-f]{6}$'",
                'metalness BETWEEN 0 AND 1', 'roughness BETWEEN 0 AND 1',
            ],
        ] as $table => $checks) {
            foreach ($checks as $check) {
                DB::statement("ALTER TABLE $table ADD CHECK ($check)");
            }
        }

        // PM-R12: saved designs keep pointing at catalog rows, so rows may be archived but never removed.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION catalog_forbid_removal() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Rows of % must be archived, not removed (PM-R12)', TG_TABLE_NAME;
            END $$
        SQL);

        foreach (self::TABLES as $table) {
            DB::statement("CREATE TRIGGER {$table}_no_removal BEFORE DELETE OR TRUNCATE ON $table FOR EACH STATEMENT EXECUTE FUNCTION catalog_forbid_removal()");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('DROP FUNCTION IF EXISTS catalog_forbid_removal()');
    }
};

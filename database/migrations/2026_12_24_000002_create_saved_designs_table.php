<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('saved_designs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('slot_number')->nullable();
            $table->string('display_name', 60);
            $table->smallInteger('design_schema_version')->default(3);
            $table->string('catalog_version_snapshot', 30);
            $table->jsonb('payload_v3');
            $table->string('thumbnail_r2_key')->nullable();
            $table->uuid('revision_token');
            // Revision token of the imported browser slot; makes import-local safe to retry.
            $table->string('import_key', 64)->nullable();
            $table->string('share_code', 32)->nullable();
            $table->boolean('is_public_share')->default(false);
            $table->timestampTz('last_saved_at');
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        // Blueprint cannot express partial indexes with a sort direction.
        DB::statement('CREATE INDEX idx_saved_designs_user_updated ON saved_designs (user_id, updated_at DESC) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX uidx_saved_designs_share_code ON saved_designs (share_code) WHERE share_code IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX uidx_saved_designs_import_key ON saved_designs (user_id, import_key) WHERE import_key IS NOT NULL AND deleted_at IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saved_designs');
    }
};

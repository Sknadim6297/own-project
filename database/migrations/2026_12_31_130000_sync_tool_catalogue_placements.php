<?php

use App\Services\Catalogue\ToolCataloguePlacementSync;
use Illuminate\Database\Migrations\Migration;

/**
 * Issue #10 — align category_tool with canonical 9-hub tools catalogue (idempotent).
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ToolCataloguePlacementSync::class)->apply();
    }

    public function down(): void
    {
        // Pivot data is product content; no automatic rollback.
    }
};
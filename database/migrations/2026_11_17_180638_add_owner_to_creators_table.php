<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The staff member who looks after a KOC (separate from who first typed the KOC in).
     */
    public function up(): void
    {
        Schema::table('creators', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('creators', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
        });
    }
};

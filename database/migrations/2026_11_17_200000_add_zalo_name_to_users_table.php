<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The name a staff member uses on Zalo with KOC (often not their real name).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('zalo_name')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('zalo_name');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Screenshots of the bank transfer, kept on the private disk: the paths are listed here in upload order.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $t) {
            $t->json('proof_images')->nullable()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $t) {
            $t->dropColumn('proof_images');
        });
    }
};

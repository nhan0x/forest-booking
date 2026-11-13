<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('stage')->default('new')->index();
            $table->boolean('awaiting_demo')->default(false);
            $table->date('air_deadline')->nullable()->index();
        });
        Schema::table('creators', function (Blueprint $table) {
            $table->string('rating')->default('normal')->index();
            $table->text('rating_note')->nullable();
        });
        DB::table('bookings')->whereIn('id', DB::table('booking_source_rows')->whereNotNull('booking_id')->where('source_status', 'like', '%DEMO%')->select('booking_id'))->update(['awaiting_demo' => true]);
        Artisan::call('bookings:refresh-stages');
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['stage', 'awaiting_demo', 'air_deadline']);
        });
        Schema::table('creators', function (Blueprint $table) {
            $table->dropColumn(['rating', 'rating_note']);
        });
    }
};

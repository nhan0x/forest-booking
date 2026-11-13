<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedInteger('promised_clips')->nullable()->change();
            $table->string('source_payment')->nullable();
        });
        Schema::table('videos', function (Blueprint $table) {
            $table->date('published_at')->nullable()->change();
        });
    }
};

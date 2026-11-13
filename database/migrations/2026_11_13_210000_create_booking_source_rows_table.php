<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_source_rows', function (Blueprint $t) {
            $t->id();
            $t->string('source_key')->unique();
            $t->string('sheet');
            $t->unsignedInteger('source_row');
            $t->date('cooperation_month');
            $t->foreignId('owner_id')->constrained('users');
            $t->foreignId('booking_id')->nullable()->constrained();
            $t->foreignId('video_id')->nullable()->constrained();
            $t->string('koc')->nullable();
            $t->text('source_fee')->nullable();
            $t->text('source_date')->nullable();
            $t->text('source_status')->nullable();
            $t->text('source_url')->nullable();
            $t->json('payload');
            $t->json('issues');
            $t->string('snapshot_hash');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_source_rows');
    }
};

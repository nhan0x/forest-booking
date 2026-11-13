<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('staff')->index();
        });
        Schema::create('creators', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('tiktok_id')->unique();
            $t->text('contact')->nullable();
            $t->timestamps();
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->foreignId('creator_id')->constrained()->restrictOnDelete();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->date('cooperation_month')->index();
            $t->unsignedBigInteger('fee')->nullable();
            $t->string('fee_type')->default('batch');
            $t->unsignedInteger('promised_clips');
            $t->json('sample_products');
            $t->string('sample_status')->default('pending');
            $t->date('sent_at')->nullable();
            $t->string('status')->default('active');
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('videos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained()->restrictOnDelete();
            $t->string('video_key')->unique();
            $t->text('url');
            $t->string('product');
            $t->date('published_at')->index();
            $t->text('ads_code')->nullable();
            $t->unsignedBigInteger('clip_fee')->nullable();
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained()->restrictOnDelete();
            $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('amount');
            $t->date('paid_at')->index();
            $t->string('reference')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('entity_type');
            $t->unsignedBigInteger('entity_id');
            $t->string('event');
            $t->json('changes');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'payments', 'videos', 'bookings', 'creators'] as $table) {
            Schema::dropIfExists($table);
        }Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};

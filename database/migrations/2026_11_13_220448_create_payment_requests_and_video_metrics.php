<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained()->restrictOnDelete();
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('amount');
            $t->text('payee')->nullable();
            $t->text('notes')->nullable();
            $t->string('status')->default('pending')->index();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->text('decision_note')->nullable();
            $t->timestamps();
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->string('kind')->default('payment')->index();
            $t->foreignId('payment_request_id')->nullable()->unique()->constrained()->nullOnDelete();
        });
        Schema::create('metric_imports', function (Blueprint $t) {
            $t->id();
            $t->date('period_start');
            $t->date('period_end');
            $t->string('file_name');
            $t->string('file_sha256')->index();
            $t->unsignedInteger('rows')->default(0);
            $t->unsignedInteger('matched')->default(0);
            $t->unsignedBigInteger('gmv')->default(0);
            $t->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('video_metrics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('metric_import_id')->constrained()->cascadeOnDelete();
            $t->string('video_key')->index();
            $t->foreignId('video_id')->nullable()->constrained()->nullOnDelete();
            $t->string('creator_handle')->nullable()->index();
            $t->text('title')->nullable();
            $t->text('url');
            $t->unsignedBigInteger('gmv')->default(0);
            $t->unsignedInteger('items_sold')->default(0);
            $t->timestamps();
            $t->unique(['metric_import_id', 'video_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_metrics');
        Schema::dropIfExists('metric_imports');
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('payment_request_id');
            $t->dropColumn('kind');
        });
        Schema::dropIfExists('payment_requests');
    }
};

<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $t) {
            $t->text('payee')->nullable()->after('clip_fee');
            $t->timestamp('ads_code_added_at')->nullable()->after('payee');
            $t->date('payment_due_at')->nullable()->index()->after('ads_code_added_at');
        });

        Schema::table('payments', function (Blueprint $t) {
            $t->foreignId('video_id')->nullable()->unique()->after('payment_request_id')->constrained('videos')->nullOnDelete();
        });

        DB::table('videos')
            ->whereNotNull('ads_code')
            ->where('ads_code', '!=', '')
            ->whereNull('payment_due_at')
            ->select(['id', 'published_at', 'created_at'])
            ->orderBy('id')
            ->chunkById(500, function ($videos): void {
                foreach ($videos as $video) {
                    $base = $video->published_at
                        ? Carbon::parse($video->published_at)
                        : ($video->created_at ? Carbon::parse($video->created_at) : today());

                    DB::table('videos')
                        ->where('id', $video->id)
                        ->update([
                            'ads_code_added_at' => $video->created_at ?? $base,
                            'payment_due_at' => $base->copy()->addDays(7)->toDateString(),
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('video_id');
        });

        Schema::table('videos', function (Blueprint $t) {
            $t->dropColumn(['payee', 'ads_code_added_at', 'payment_due_at']);
        });
    }
};

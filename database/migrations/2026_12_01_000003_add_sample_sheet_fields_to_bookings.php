<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('sample_followers', 40)->nullable()->after('notes');
            $table->string('sample_revenue_30d', 60)->nullable()->after('sample_followers');
            $table->string('sample_product_code', 60)->nullable()->after('sample_revenue_30d');
            $table->string('sample_requested_item', 160)->nullable()->after('sample_product_code');
            $table->string('sample_order_status', 80)->nullable()->after('sample_requested_item');
            $table->string('sample_tracking_status', 80)->nullable()->after('sample_order_status');
            $table->unsignedSmallInteger('sample_live_count')->default(0)->after('sample_tracking_status');
        });

        $this->backfillFromSyncedSampleBookings();
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'sample_followers',
                'sample_revenue_30d',
                'sample_product_code',
                'sample_requested_item',
                'sample_order_status',
                'sample_tracking_status',
                'sample_live_count',
            ]);
        });
    }

    private function backfillFromSyncedSampleBookings(): void
    {
        $rows = DB::table('bookings')
            ->where('external_key', 'like', 'sample:%')
            ->get(['id', 'external_key', 'notes']);

        foreach ($rows as $row) {
            $updates = [];
            $notes = (string) ($row->notes ?? '');

            foreach (explode('·', $notes) as $segment) {
                $part = trim($segment);
                if (str_starts_with($part, 'Follower:')) {
                    $val = trim(substr($part, strlen('Follower:')));
                    if ($val !== '') {
                        $updates['sample_followers'] = mb_substr($val, 0, 40);
                    }
                } elseif (str_starts_with($part, 'GMV 30d:')) {
                    $val = trim(substr($part, strlen('GMV 30d:')));
                    if ($val !== '') {
                        $updates['sample_revenue_30d'] = mb_substr($val, 0, 60);
                    }
                } elseif (str_starts_with($part, 'Mẫu:')) {
                    $val = trim(substr($part, strlen('Mẫu:')));
                    if ($val !== '') {
                        $updates['sample_requested_item'] = mb_substr($val, 0, 160);
                    }
                }
            }

            $parts = explode(':', (string) $row->external_key);
            $last = end($parts);
            if (is_string($last) && preg_match('/^\d{15,22}$/', $last)) {
                $updates['sample_product_code'] = $last;
            }

            if ($updates !== []) {
                DB::table('bookings')->where('id', $row->id)->update($updates);
            }
        }
    }
};

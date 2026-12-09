<?php

use App\Modules\Reporting\Application\DashboardCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Moves any sample-sheet bookings (external_key like "sample:%"), sample-only KOCs
 * created during the initial sync under "Thu Thảo", and sync run logs cleanly over
 * to "Bé Dâu" (dau@forest.local) without touching any of Thu Thảo's pre-existing data.
 */
return new class extends Migration
{
    public function up(): void
    {
        $beDau = DB::table('users')
            ->where('role', 'staff')
            ->where(function ($q): void {
                $q->where('email', 'dau@forest.local')
                    ->orWhere('name', 'Bé Dâu');
            })
            ->first();

        if (! $beDau) {
            return;
        }

        $wrongOwnerIds = DB::table('bookings')
            ->where('external_key', 'like', 'sample:%')
            ->where('owner_id', '!=', $beDau->id)
            ->distinct()
            ->pluck('owner_id')
            ->all();

        $sampleCreatorIds = DB::table('bookings')
            ->where('external_key', 'like', 'sample:%')
            ->where('owner_id', '!=', $beDau->id)
            ->distinct()
            ->pluck('creator_id')
            ->all();

        DB::transaction(function () use ($beDau, $wrongOwnerIds, $sampleCreatorIds): void {
            // 1. Move all sample-sheet bookings to Bé Dâu (videos follow via booking_id).
            DB::table('bookings')
                ->where('external_key', 'like', 'sample:%')
                ->where('owner_id', '!=', $beDau->id)
                ->update(['owner_id' => $beDau->id, 'updated_at' => now()]);

            // 2. Move only KOCs that were created/owned by the previous owner solely for sample bookings.
            if ($wrongOwnerIds !== [] && $sampleCreatorIds !== []) {
                $creatorsWithNonSampleBookings = DB::table('bookings')
                    ->whereIn('creator_id', $sampleCreatorIds)
                    ->whereIn('owner_id', $wrongOwnerIds)
                    ->where(function ($q): void {
                        $q->whereNull('external_key')
                            ->orWhere('external_key', 'not like', 'sample:%');
                    })
                    ->distinct()
                    ->pluck('creator_id')
                    ->all();

                $creatorsToMove = array_values(array_diff($sampleCreatorIds, $creatorsWithNonSampleBookings));
                if ($creatorsToMove !== []) {
                    DB::table('creators')
                        ->whereIn('id', $creatorsToMove)
                        ->whereIn('owner_id', $wrongOwnerIds)
                        ->update([
                            'owner_id' => $beDau->id,
                            'created_by' => $beDau->id,
                            'updated_at' => now(),
                        ]);
                }
            }

            // 3. Reassign sync run history to Bé Dâu.
            DB::table('sample_sheet_sync_runs')
                ->where('owner_id', '!=', $beDau->id)
                ->update(['owner_id' => $beDau->id, 'updated_at' => now()]);
        });

        DashboardCache::flush();
    }

    public function down(): void
    {
        // One-way data correction; no rollback needed.
    }
};

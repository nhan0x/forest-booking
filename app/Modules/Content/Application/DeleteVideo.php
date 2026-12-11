<?php

namespace App\Modules\Content\Application;

use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Removes a video added by mistake (wrong KOC, wrong link). A video already paid for stays, so the payment ledger
 * never points at nothing. The audit log keeps a copy of the deleted row.
 */
final class DeleteVideo
{
    /**
     * @throws ValidationException when money was already sent for this video
     */
    public function handle(Video $video): void
    {
        Gate::authorize('update', $video);
        if ($video->payment()->exists()) {
            throw ValidationException::withMessages(['video' => 'Video '.$video->url.' đã ghi nhận chuyển khoản, không xoá được.']);
        }

        DB::transaction(function () use ($video): void {
            // A Sheet row imported with this clip keeps its own copy of the link for the review queue.
            BookingSourceRow::where('video_id', $video->id)->update(['video_id' => null]);
            $video->delete();
        });
    }
}

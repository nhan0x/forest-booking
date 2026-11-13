<?php

namespace App\Modules\Content\Application;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveVideo
{
    public function handle(array $data, ?Video $video = null): Video
    {
        $video ? Gate::authorize('update', $video) : Gate::authorize('create', Video::class);
        $data = Validator::make($data, [
            'booking_id' => ['required', 'integer', 'exists:bookings,id'], 'url' => ['required', 'url:https', 'max:2000'],
            'product' => ['required', 'in:Dầu ủ,Xịt,Cặp gội xả,Combo ủ xịt'], 'published_at' => ['required', 'date'],
            'ads_code' => ['nullable', 'string', 'max:2000'], 'clip_fee' => ['nullable', 'integer', 'min:0'],
        ])->validate();

        return DB::transaction(function () use ($data, $video) {
            $booking = Booking::query()->visibleTo(auth()->user())->lockForUpdate()->findOrFail($data['booking_id']);
            Gate::authorize('update', $booking);
            if ($video && $video->booking_id !== $booking->id) {
                throw ValidationException::withMessages(['data.booking_id' => 'Không chuyển video sang đợt khác.']);
            }
            if ($booking->status !== 'active') {
                throw ValidationException::withMessages(['data.booking_id' => 'Đợt đã hủy không thể nhận video.']);
            }
            $url = trim($data['url']);
            if (! preg_match('~^https://(?:www\.)?tiktok\.com/@[^/]+/video/(\d+)~i', $url, $matches)) {
                if (! ($video && str_starts_with($video->video_key, 'DEMO-') && $url === $video->url)) {
                    throw ValidationException::withMessages(['data.url' => 'Dùng link TikTok đầy đủ có /video/ID; link rút gọn cần mở và lấy link đầy đủ.']);
                }
                $key = $video->video_key;
            } else {
                $key = $matches[1];
            }
            if (Video::where('video_key', $key)->when($video, fn ($q) => $q->whereKeyNot($video->id))->exists()) {
                throw ValidationException::withMessages(['data.url' => 'Video đã tồn tại trong hệ thống.']);
            }
            $data['video_key'] = $key;
            $data['url'] = $url;
            $data['clip_fee'] = $booking->fee_type === 'clip' ? ($data['clip_fee'] ?? $booking->fee) : null;
            $video ??= new Video;
            $video->fill($data)->save();

            return $video;
        });
    }
}

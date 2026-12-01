<?php

namespace App\Modules\Content\Application;

use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveVideo
{
    public function __construct(private ResolveTikTokLink $resolver) {}

    public function handle(array $data, ?Video $video = null): Video
    {
        $video ? Gate::authorize('update', $video) : Gate::authorize('create', Video::class);
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());
        $data = Validator::make($data, [
            'booking_id' => ['required', 'integer', 'exists:bookings,id'], 'url' => ['required', 'url:https', 'max:2000'],
            'product_id' => ['required', 'integer', 'exists:products,id'], 'published_at' => [$isSampleOwner ? 'nullable' : 'required', 'date'],
            'ads_code' => ['nullable', 'string', 'max:2000'], 'clip_fee' => ['nullable', 'integer', 'min:0'],
        ])->validate();
        $url = trim($data['url']);
        if (! ResolveTikTokLink::parseFull($url) && ResolveTikTokLink::isShort($url)) {
            $resolved = $this->resolver->resolve($url);
            if (! $resolved) {
                throw ValidationException::withMessages(['data.url' => 'Không mở được link rút gọn. Mở link trong trình duyệt rồi dán link đầy đủ có /video/ID.']);
            }
            $url = $resolved['url'];
        }

        return DB::transaction(function () use ($data, $video, $url) {
            $booking = Booking::query()->visibleTo(auth()->user())->lockForUpdate()->findOrFail($data['booking_id']);
            Gate::authorize('update', $booking);
            if ($video && $video->booking_id !== $booking->id) {
                throw ValidationException::withMessages(['data.booking_id' => 'Không chuyển video sang đợt khác.']);
            }
            if ($booking->status !== 'active') {
                throw ValidationException::withMessages(['data.booking_id' => 'Đợt đã hủy không thể nhận video.']);
            }
            $full = ResolveTikTokLink::parseFull($url);
            if (! $full) {
                if (! ($video && str_starts_with($video->video_key, 'DEMO-') && $url === $video->url)) {
                    throw ValidationException::withMessages(['data.url' => 'Dùng link TikTok có /video/ID hoặc link rút gọn vt.tiktok.com.']);
                }
                $key = $video->video_key;
            } else {
                $key = $full['video_id'];
                $url = ResolveTikTokLink::canonical($full['handle'] ?: $booking->creator->tiktok_id, $key);
            }
            $existing = Video::with('booking.owner')->where('video_key', $key)->when($video, fn ($q) => $q->whereKeyNot($video->id))->first();
            if ($existing) {
                throw ValidationException::withMessages(['data.url' => 'Video đã có trong đợt '.$existing->booking->code.' ('.$existing->booking->owner->name.').']);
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

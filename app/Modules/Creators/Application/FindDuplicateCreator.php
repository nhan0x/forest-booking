<?php

namespace App\Modules\Creators\Application;

use App\Models\User;
use App\Modules\Creators\Infrastructure\Persistence\Creator;

/**
 * Finds a KOC already in the directory under the same TikTok ID and says who looks after it,
 * so the person adding it knows straight away whom to talk to.
 */
final class FindDuplicateCreator
{
    /**
     * TikTok IDs are case-insensitive and are often pasted with a leading "@".
     */
    public static function normalize(?string $tiktokId): string
    {
        return strtolower(ltrim(trim((string) $tiktokId), '@'));
    }

    public function find(?string $tiktokId, ?int $exceptCreatorId = null): ?Creator
    {
        $handle = self::normalize($tiktokId);
        if ($handle === '') {
            return null;
        }

        return Creator::with('owner')->whereRaw('lower(tiktok_id) = ?', [$handle])
            ->when($exceptCreatorId, fn ($query) => $query->whereKeyNot($exceptCreatorId))
            ->first();
    }

    /**
     * @return string|null Why the KOC cannot be added again, naming who looks after it; null when the ID is free.
     */
    public function message(?string $tiktokId, ?User $viewer, ?int $exceptCreatorId = null): ?string
    {
        $existing = $this->find($tiktokId, $exceptCreatorId);
        if (! $existing) {
            return null;
        }

        $name = trim((string) $existing->name);
        $koc = 'KOC @'.$existing->tiktok_id.($name !== '' && mb_strtolower($name) !== mb_strtolower($existing->tiktok_id) ? ' ('.$name.')' : '');

        if (! $existing->owner) {
            return $koc.' đã có trong danh bạ nhưng chưa có ai phụ trách. Báo quản lý để giao KOC này cho bạn.';
        }
        if ($viewer && $existing->owner_id === $viewer->id) {
            return $koc.' đã có trong danh bạ của bạn rồi.';
        }

        return $koc.' đã có trong danh bạ, do '.$existing->owner->display_name.' phụ trách.';
    }
}

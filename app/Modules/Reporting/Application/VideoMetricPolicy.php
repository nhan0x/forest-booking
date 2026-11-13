<?php

namespace App\Modules\Reporting\Application;

use App\Models\User;
use App\Modules\Reporting\Infrastructure\Persistence\VideoMetric;

class VideoMetricPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, VideoMetric $record): bool
    {
        return $user->role !== 'staff' || $record->video?->booking?->owner_id === $user->id;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, VideoMetric $record): bool
    {
        return false;
    }

    public function delete(User $user, VideoMetric $record): bool
    {
        return false;
    }
}

<?php

namespace App\Modules\Reporting\Infrastructure\Persistence;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MetricImport extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'gmv' => 'integer'];
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(VideoMetric::class);
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function getLabelAttribute(): string
    {
        return $this->period_start->format('d/m/Y').' – '.$this->period_end->format('d/m/Y');
    }
}

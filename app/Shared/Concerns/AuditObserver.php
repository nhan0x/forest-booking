<?php

namespace App\Shared\Concerns;

use App\Modules\Reporting\Application\DashboardCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AuditObserver
{
    public function created(Model $model): void
    {
        $this->record($model, 'created', $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        $this->record($model, 'updated', ['before' => array_intersect_key($model->getOriginal(), $model->getChanges()), 'after' => $model->getChanges()]);
    }

    public function deleted(Model $model): void
    {
        $this->record($model, 'deleted', $model->getAttributes());
    }

    private function record(Model $model, string $event, array $changes): void
    {
        DB::table('audit_logs')->insert(['actor_id' => auth()->id(), 'entity_type' => $model->getMorphClass(), 'entity_id' => $model->getKey(), 'event' => $event, 'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
        DashboardCache::flush();
    }
}

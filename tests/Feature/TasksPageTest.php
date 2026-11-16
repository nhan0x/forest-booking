<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Reporting\Application\TaskList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TasksPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /**
     * @return array<string, int>
     */
    private function totals(User $viewer, ?int $owner = null): array
    {
        return collect(app(TaskList::class)->for($viewer, $owner)['groups'])->pluck('total', 'key')->all();
    }

    public function test_overdue_remind_and_due_soon_come_from_dates_and_disappear_when_done(): void
    {
        $thao = User::where('email', 'thao@forest.test')->firstOrFail();
        [$late, $quiet, $soon] = Booking::where('owner_id', $thao->id)->where('status', 'active')->take(3)->get();
        foreach ([$late, $quiet, $soon] as $b) {
            $b->videos()->delete();
        }
        $late->update(['sample_status' => 'sent', 'sent_at' => today()->subDays(12), 'air_deadline' => today()->subDays(2)]);
        $quiet->update(['sample_status' => 'sent', 'sent_at' => today()->subDays(4), 'air_deadline' => today()->addDays(5)]);
        $soon->update(['sample_status' => 'sent', 'sent_at' => today()->subDay(), 'air_deadline' => today()->addDay()]);
        $before = $this->totals($thao);
        $this->assertGreaterThanOrEqual(1, $before['overdue']);
        $this->assertGreaterThanOrEqual(1, $before['remind']);
        $this->assertGreaterThanOrEqual(1, $before['due_soon']);

        $late->update(['status' => 'cancelled']);
        $this->assertSame($before['overdue'] - 1, $this->totals($thao)['overdue']);
    }

    public function test_staff_only_see_their_own_tasks_and_accounting_has_no_task_page(): void
    {
        $thao = User::where('email', 'thao@forest.test')->firstOrFail();
        $other = Booking::where('owner_id', '!=', $thao->id)->where('status', 'active')->firstOrFail();
        $other->videos()->delete();
        $other->update(['sample_status' => 'sent', 'sent_at' => today()->subDays(12), 'air_deadline' => today()->subDays(2)]);
        $manager = User::where('role', 'manager')->firstOrFail();
        $this->assertSame($this->totals($manager, $other->owner_id)['overdue'], Booking::where('owner_id', $other->owner_id)->overdue()->count());
        $this->assertSame(Booking::where('owner_id', $thao->id)->overdue()->count(), $this->totals($thao)['overdue']);

        foreach (['manager', 'staff'] as $role) {
            $this->flushSession();
            $this->actingAs(User::where('role', $role)->firstOrFail())->get('/admin/tasks')->assertOk()->assertSee('Quá hạn air');
        }
        $this->flushSession();
        $this->actingAs(User::where('role', 'finance')->firstOrFail())->get('/admin/tasks')->assertForbidden();
    }
}

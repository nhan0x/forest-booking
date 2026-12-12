<?php

namespace App\Modules\Reporting\Presentation\Filament\Pages;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Reporting\Application\CostReport;
use App\Shared\Export\XlsxWriter;
use Filament\Actions\Action;
use Filament\Pages\Page;

class CostReportPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    /** Hidden while the project is scoped down to bookings, videos and payments. */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Chi phí & hiệu quả';

    protected static ?int $navigationSort = 1;

    protected static string|\UnitEnum|null $navigationGroup = 'Báo cáo';

    protected static ?string $slug = 'cost-report';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->role === 'manager';
    }

    protected string $view = 'filament.pages.cost-report';

    public string $from = '';

    public string $to = '';

    public string $owner = '';

    public string $groupBy = 'koc';

    public function mount(): void
    {
        $latest = substr((string) (Booking::visibleTo(auth()->user())->max('cooperation_month') ?? today()->toDateString()), 0, 7);
        $this->to = $latest;
        $this->from = substr((string) Booking::visibleTo(auth()->user())->min('cooperation_month') ?: $latest, 0, 7);
    }

    public function getTitle(): string
    {
        return 'Chi phí & hiệu quả';
    }

    public function getSubheading(): ?string
    {
        return 'Phí booking so với GMV clip mang về. ROAS = GMV ÷ phí. Đợt chưa rõ phí được đếm riêng, không cộng vào chi phí.';
    }

    /**
     * @return array<string, mixed>
     */
    private function report(): array
    {
        $this->validate(['from' => ['required', 'date_format:Y-m'], 'to' => ['required', 'date_format:Y-m', 'after_or_equal:from'], 'owner' => ['nullable', 'integer'], 'groupBy' => ['required', 'in:'.implode(',', array_keys(CostReport::GROUPS))]]);

        return app(CostReport::class)->build(auth()->user(), $this->from, $this->to, $this->owner ? (int) $this->owner : null, $this->groupBy);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Xuất Excel')->icon('heroicon-o-arrow-down-tray')->color('gray')->action(function () {
                $report = $this->report();
                $rows = $report['rows']->push($report['total'])->map(fn (array $r) => [$r['label'], $r['bookings'], $r['clips'], $r['cost'], $r['unknown'], $r['paid'], $r['balance'], $r['gmv'], $r['items'], $r['roas'], $r['cost_per_item']]);

                return XlsxWriter::download('chi-phi-hieu-qua-'.$this->from.'-'.$this->to.'.xlsx', 'Chi phí hiệu quả', [CostReport::GROUPS[$this->groupBy], 'Số đợt', 'Số clip', 'Phí (đ)', 'Đợt chưa rõ phí', 'Đã trả (đ)', 'Còn nợ (đ)', 'GMV (đ)', 'Số món', 'ROAS', 'Phí / món (đ)'], $rows);
            }),
        ];
    }

    protected function getViewData(): array
    {
        return ['report' => $this->report(), 'employees' => User::bookingOwners()->get(), 'groups' => CostReport::GROUPS];
    }
}

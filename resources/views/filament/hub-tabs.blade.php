@php
    $user = auth()->user();
    $tabs = [];

    if ($user) {
        if ($user->role === 'manager' && request()->is('admin/overview*', 'admin/tasks*')) {
            $overdue = \App\Modules\Reporting\Presentation\Filament\Pages\Tasks::getNavigationBadge();
            $tabs = [
                ['label' => 'Tổng quan', 'url' => \App\Modules\Reporting\Presentation\Filament\Pages\Overview::getUrl(), 'active' => request()->is('admin/overview*'), 'badge' => null, 'tone' => null],
                ['label' => 'Việc cần làm', 'url' => \App\Modules\Reporting\Presentation\Filament\Pages\Tasks::getUrl(), 'active' => request()->is('admin/tasks*'), 'badge' => $overdue, 'tone' => 'danger'],
            ];
        } elseif (in_array($user->role, ['manager', 'staff'], true) && request()->is('admin/bookings*', 'admin/videos*', 'admin/creators*')) {
            $pendingPay = \App\Modules\Content\Presentation\Filament\Resources\VideoResource::getNavigationBadge();
            $tabs = [
                ['label' => 'Hợp tác', 'url' => \App\Modules\Booking\Presentation\Filament\Resources\BookingResource::getUrl(), 'active' => request()->is('admin/bookings*'), 'badge' => null, 'tone' => null],
                ['label' => 'Video', 'url' => \App\Modules\Content\Presentation\Filament\Resources\VideoResource::getUrl(), 'active' => request()->is('admin/videos*'), 'badge' => $pendingPay, 'tone' => 'warning'],
                ['label' => 'Danh bạ KOC', 'url' => \App\Modules\Creators\Presentation\Filament\Resources\CreatorResource::getUrl(), 'active' => request()->is('admin/creators*'), 'badge' => null, 'tone' => null],
            ];
        } elseif ($user->role === 'manager' && request()->is('admin/cost-report*', 'admin/video-sales*', 'admin/payments*')) {
            $tabs = [
                ['label' => 'Chi phí & ROAS', 'url' => \App\Modules\Reporting\Presentation\Filament\Pages\CostReportPage::getUrl(), 'active' => request()->is('admin/cost-report*'), 'badge' => null, 'tone' => null],
                ['label' => 'Doanh thu video', 'url' => \App\Modules\Reporting\Presentation\Filament\Resources\VideoMetricResource::getUrl(), 'active' => request()->is('admin/video-sales*'), 'badge' => null, 'tone' => null],
                ['label' => 'Sổ đã chuyển', 'url' => \App\Modules\Payments\Presentation\Filament\Resources\PaymentResource::getUrl(), 'active' => request()->is('admin/payments*'), 'badge' => null, 'tone' => null],
            ];
        } elseif ($user->role === 'manager' && request()->is('admin/products*', 'admin/users*', 'admin/audit-logs*')) {
            $tabs = [
                ['label' => 'Sản phẩm', 'url' => \App\Modules\Catalog\Presentation\Filament\Resources\ProductResource::getUrl(), 'active' => request()->is('admin/products*'), 'badge' => null, 'tone' => null],
                ['label' => 'Tài khoản', 'url' => \App\Modules\Identity\Presentation\Filament\Resources\UserResource::getUrl(), 'active' => request()->is('admin/users*'), 'badge' => null, 'tone' => null],
                ['label' => 'Nhật ký', 'url' => \App\Modules\Reporting\Presentation\Filament\Resources\AuditLogResource::getUrl(), 'active' => request()->is('admin/audit-logs*'), 'badge' => null, 'tone' => null],
            ];
        }
    }
@endphp
@if($tabs !== [])
<nav class="v-hub-nav" aria-label="Điều hướng mục con">
    @foreach($tabs as $tab)
        <a href="{{ $tab['url'] }}" class="v-hub-tab {{ $tab['active'] ? 'is-active' : '' }}">
            <span>{{ $tab['label'] }}</span>
            @if($tab['badge'])
                <span class="v-hub-badge is-{{ $tab['tone'] ?? 'gray' }}">{{ $tab['badge'] }}</span>
            @endif
        </a>
    @endforeach
</nav>
@endif

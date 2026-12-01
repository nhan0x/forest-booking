<?php

namespace App\Providers\Filament;

use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Presentation\Filament\Pages\SampleBrandWorkspacePage;
use App\Modules\Booking\Presentation\Filament\Pages\SampleSheetSyncPage;
use App\Modules\Booking\Presentation\Filament\Pages\SheetImportPage;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource;
use App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource;
use App\Modules\Catalog\Presentation\Filament\Resources\ProductResource;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Modules\Creators\Presentation\Filament\Resources\CreatorResource;
use App\Modules\Identity\Presentation\Filament\Resources\UserResource;
use App\Modules\Payments\Presentation\Filament\Resources\PaymentRequestResource;
use App\Modules\Payments\Presentation\Filament\Resources\PaymentResource;
use App\Modules\Reporting\Presentation\Filament\Pages\CostReportPage;
use App\Modules\Reporting\Presentation\Filament\Pages\Overview;
use App\Modules\Reporting\Presentation\Filament\Pages\Tasks;
use App\Modules\Reporting\Presentation\Filament\Resources\AuditLogResource;
use App\Modules\Reporting\Presentation\Filament\Resources\VideoMetricResource;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(isSimple: false)
            ->brandName('Forest Booking')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('42px')
            ->darkMode(false)
            ->sidebarWidth('235px')
            ->homeUrl(fn () => match (auth()->user()?->role) {
                'staff' => SampleBrandWorkspace::isOwner(auth()->user()) ? SampleBrandWorkspacePage::getUrl() : Tasks::getUrl(),
                'finance' => PaymentRequestResource::getUrl(),
                default => Overview::getUrl(),
            })
            ->renderHook('panels::head.end', fn () => new HtmlString('<link rel="stylesheet" href="/css/forest.css?v=18">'))
            ->renderHook('panels::head.end', fn () => new HtmlString('<script>try{if(matchMedia("(min-width:1024px)").matches){localStorage.setItem("filament:sidebar:open","false");localStorage.setItem("filament:sidebar:desktop_open","false")}}catch(e){}</script>'))
            ->renderHook('panels::auth.login.form.after', fn () => view('filament.demo-notice'))
            ->renderHook('panels::body.start', fn () => app()->environment('staging') ? new HtmlString('<div class="forest-staging-bar">BẢN THỬ NGHIỆM (STAGING) · Dữ liệu giả lập · Mọi thay đổi ở đây không ảnh hưởng web thật</div>') : '')
            ->colors([
                'primary' => Color::Emerald,
            ])
            ->navigationGroups([
                NavigationGroup::make('Hợp tác KOC'),
                NavigationGroup::make('Thanh toán'),
                NavigationGroup::make('Báo cáo'),
                NavigationGroup::make('Quản trị')->collapsed(),
            ])
            ->sidebarCollapsibleOnDesktop()
            ->resources([
                BookingResource::class,
                BookingSourceRowResource::class,
                BookingReviewResource::class,
                VideoResource::class,
                PaymentRequestResource::class,
                PaymentResource::class,
                CreatorResource::class,
                ProductResource::class,
                UserResource::class,
                VideoMetricResource::class,
                AuditLogResource::class,
            ])
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Overview::class,
                Tasks::class,
                CostReportPage::class,
                SheetImportPage::class,
                SampleBrandWorkspacePage::class,
                SampleSheetSyncPage::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([

            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

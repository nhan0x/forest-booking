<?php

namespace App\Providers\Filament;

use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Presentation\Filament\Pages\SampleSheetSyncPage;
use App\Modules\Booking\Presentation\Filament\Pages\SheetImportPage;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource;
use App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource;
use App\Modules\Catalog\Presentation\Filament\Resources\ProductResource;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Modules\Creators\Presentation\Filament\Resources\CreatorResource;
use App\Modules\Identity\Presentation\Filament\Resources\UserResource;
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
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationItem;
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
            ->brandName('Forest')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('28px')
            ->darkMode(false)
            ->topNavigation()
            ->homeUrl(fn () => match (auth()->user()?->role) {
                'staff' => SampleBrandWorkspace::isOwner(auth()->user()) ? BookingResource::getUrl() : Tasks::getUrl(),
                'finance' => VideoResource::getUrl(),
                default => Overview::getUrl(),
            })
            ->renderHook('panels::head.end', fn () => new HtmlString('<link rel="stylesheet" href="/css/forest.css?v=22">'))
            ->renderHook('panels::content.start', fn () => view('filament.hub-tabs'))
            ->renderHook('panels::auth.login.form.after', fn () => view('filament.demo-notice'))
            ->renderHook('panels::body.start', fn () => app()->environment('staging') ? new HtmlString('<div class="forest-staging-bar">STAGING · Bản thử nghiệm giao diện</div>') : '')
            ->colors([
                'primary' => Color::Zinc,
            ])
            ->navigation(function (NavigationBuilder $builder): NavigationBuilder {
                $user = auth()->user();
                if (! $user) {
                    return $builder;
                }

                $items = [];

                if ($user->role === 'manager') {
                    $items[] = NavigationItem::make('Trang chủ')
                        ->url(Overview::getUrl())
                        ->isActiveWhen(fn (): bool => request()->is('admin/overview*', 'admin/tasks*'))
                        ->badge(fn (): ?string => Tasks::getNavigationBadge(), color: 'danger');

                    $items[] = NavigationItem::make('Booking')
                        ->url(BookingResource::getUrl())
                        ->isActiveWhen(fn (): bool => request()->is('admin/bookings*', 'admin/videos*', 'admin/creators*'))
                        ->badge(fn (): ?string => VideoResource::getNavigationBadge(), color: 'warning');

                    $items[] = NavigationItem::make('Tài chính')
                        ->url(CostReportPage::getUrl())
                        ->isActiveWhen(fn (): bool => request()->is('admin/cost-report*', 'admin/video-sales*', 'admin/payments*'));

                    $items[] = NavigationItem::make('Cài đặt')
                        ->url(ProductResource::getUrl())
                        ->isActiveWhen(fn (): bool => request()->is('admin/products*', 'admin/users*', 'admin/audit-logs*'));
                } elseif ($user->role === 'staff') {
                    if (! SampleBrandWorkspace::isOwner($user)) {
                        $items[] = NavigationItem::make('Trang chủ')
                            ->url(Tasks::getUrl())
                            ->isActiveWhen(fn (): bool => request()->is('admin/tasks*'))
                            ->badge(fn (): ?string => Tasks::getNavigationBadge(), color: 'danger');
                    }

                    $items[] = NavigationItem::make('Booking')
                        ->url(BookingResource::getUrl())
                        ->isActiveWhen(fn (): bool => request()->is('admin/bookings*', 'admin/videos*', 'admin/creators*'));
                } elseif ($user->role === 'finance') {
                    $items[] = NavigationItem::make('Video & CK')
                        ->url(VideoResource::getUrl())
                        ->isActiveWhen(fn (): bool => request()->is('admin/videos*', 'admin/bookings*', 'admin/creators*'))
                        ->badge(fn (): ?string => VideoResource::getNavigationBadge(), color: 'warning');

                    $items[] = NavigationItem::make('Tài chính')
                        ->url(PaymentResource::getUrl())
                        ->isActiveWhen(fn (): bool => request()->is('admin/payments*', 'admin/video-sales*', 'admin/audit-logs*'));
                }

                return $builder->items($items);
            })
            ->resources([
                BookingResource::class,
                BookingSourceRowResource::class,
                BookingReviewResource::class,
                VideoResource::class,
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

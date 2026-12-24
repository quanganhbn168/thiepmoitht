<?php

namespace App\Providers\Filament;

use App\Filament\Customer\Auth\EditProfile;
use App\Filament\Customer\Auth\Login;
use App\Filament\Customer\Auth\Register;
use App\Filament\Customer\Pages\CustomerDashboard;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class CustomerPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('customer')
            ->path('tai-khoan')
            ->spa()
            ->topNavigation()
            // Các trang này tự viết màu cho nền sáng.
            ->darkMode(false)
            ->maxContentWidth('6xl')
            ->login(Login::class)
            ->registration(Register::class)
            ->passwordReset()
            // Giữ thanh menu trên trang hồ sơ để khách quay lại được.
            ->profile(EditProfile::class, isSimple: false)
            ->homeUrl(fn (): string => CustomerDashboard::getUrl(panel: 'customer'))
            ->brandName('Thiệp Mời')
            ->favicon(asset('images/favicon.png'))
            ->colors([
                'primary' => Color::Amber,
            ])
            // Filament mặc định mở menu và nhớ trong localStorage: trên điện thoại menu che kín trang
            // ngay lần đầu vào. Màn hình nhỏ thì luôn đóng sẵn (chạy trước khi Alpine đọc giá trị).
            ->renderHook(
                PanelsRenderHook::SCRIPTS_BEFORE,
                fn (): HtmlString => new HtmlString("<script>if (window.innerWidth < 1024) localStorage.setItem('isOpen', 'false')</script>"),
            )
            ->discoverResources(in: app_path('Filament/Customer/Resources'), for: 'App\Filament\Customer\Resources')
            ->pages([
                CustomerDashboard::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

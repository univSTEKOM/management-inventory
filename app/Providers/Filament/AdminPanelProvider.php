<?php

namespace App\Providers\Filament;

use App\Filament\Inventory\Pages\ReclassifyItems;
use App\Filament\Inventory\Widgets\AssetStatusChart;
use App\Filament\Inventory\Widgets\BarangPerGedungChart;
use App\Filament\Inventory\Widgets\LatestAssetMovements;
use App\Filament\Pages\Auth\CustomRequestPasswordReset;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Support\Pages\InventoryDashboard;
use App\Filament\Support\Widgets\InventoryOverview;
use App\Filament\Widgets\QuickAccessWidget;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->passwordReset(CustomRequestPasswordReset::class)
            ->profile(EditProfile::class)
            ->userMenuItems([
                'profile' => MenuItem::make()
                    ->label(fn () => auth()->user()?->name ?? 'Profile')
                    ->url(fn (): string => EditProfile::getUrl())
                    ->icon('heroicon-o-user-circle')
                    ->sort(-100),
            ])
            ->brandLogo(fn () => view('filament.components.brand-logo'))
            ->brandLogoHeight('5rem')
            ->font('Outfit')
            ->favicon(asset('favicon.png'))
            ->colors([
                'primary' => Color::Blue,
            ])
            ->databaseNotifications()
            ->sidebarWidth('17rem')
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                'Asset Management',
                'Pengelolaan Barang',
                'Master Data',
                'Transaksi',
                'Reports',
                'System Administration',
                'User & Access',
            ])
            ->maxContentWidth(Width::Full)
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn () => view('filament.components.brand-fonts')
            )
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_AFTER,
                fn () => view('filament.components.header-tools')
            )
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn () => view('filament.components.custom-stats-css')
            )
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn () => view('filament.components.sticky-table-filters-css')
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_START,
                fn () => view('filament.components.sidebar-header-subtitle')
            )
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                InventoryDashboard::class,
                ReclassifyItems::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            // Menyatukan menu inventaris ke dalam panel admin
            ->discoverResources(in: app_path('Filament/Inventory/Resources'), for: 'App\Filament\Inventory\Resources')
            ->discoverPages(in: app_path('Filament/Inventory/Pages'), for: 'App\Filament\Inventory\Pages')
            ->widgets([
                InventoryOverview::class,
                QuickAccessWidget::class,
                AssetStatusChart::class,
                BarangPerGedungChart::class,
                LatestAssetMovements::class,
            ])
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn () => view('filament.components.floating-collapse-btn')
            )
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

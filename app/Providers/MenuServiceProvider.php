<?php

namespace App\Providers;

use App\Support\AiTokenNavbarCounter;
use App\Support\CustomRoles;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Auth;

class MenuServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        // get all data from menu.json file
        $verticalMenuJson = file_get_contents(base_path('resources/data/menu-data/mainMenu.json'));
        $verticalMenuData = json_decode($verticalMenuJson);
        $horizontalMenuJson = file_get_contents(base_path('resources/data/menu-data/horizontalMenu.json'));
        $horizontalMenuData = json_decode($horizontalMenuJson);

        // Pre-translate menu items
        $verticalMenuData = $this->translateMenuItems($verticalMenuData);
        $horizontalMenuData = $this->translateMenuItems($horizontalMenuData);

        $self = $this;
        \View::composer('*', function ($view) use ($verticalMenuData, $horizontalMenuData, $self) {
            static $aiTokenNavbarCountCache = [];

            $verticalMenuCopy = json_decode(json_encode($verticalMenuData));
            if (Auth::check() && Auth::user()->getRole() === \App\Models\User::ROLE_SUPPLIER) {
                $verticalMenuCopy->menu = [
                    (object) ['navheader' => 'Nabavka', 'slug' => 'supplier-navheader'],
                    (object) ['name' => 'Moje narudžbenice', 'slug' => 'supplier.index', 'url' => 'supplier/procurement', 'icon' => 'shopping-cart'],
                    (object) ['name' => 'Neisporučene narudžbenice', 'slug' => 'supplier-open', 'url' => 'supplier/procurement?open=1', 'icon' => 'truck'],
                ];
            }
            $customRole = Auth::check() ? app(CustomRoles::class)->find((string) Auth::user()->role) : null;
            if ($customRole !== null) {
                $allowed = $customRole['slugs'] ?? [];
                $selectedMenu = [];
                $header = null;
                foreach ($verticalMenuCopy->menu as $item) {
                    if (isset($item->navheader)) {
                        $header = $item;
                        continue;
                    }
                    $key = CustomRoles::menuItemKey($item);
                    if (in_array($key, $allowed, true)) {
                        if ($header !== null) {
                            $selectedMenu[] = $header;
                            $header = null;
                        }
                        $selectedMenu[] = $item;
                    }
                }
                $verticalMenuCopy->menu = $selectedMenu;
            } else {
                $verticalMenuCopy = $self->filterAdminOnlyMenuItems($verticalMenuCopy);
                $verticalMenuCopy = $self->filterQlaDevOnlyMenuItems($verticalMenuCopy);
                $verticalMenuCopy = $self->filterAiOrderModuleMenuItems($verticalMenuCopy);
            }
            $canAccessAiOrderModule = $self->canAccessAiOrderModule(Auth::user());
            $userCacheKey = Auth::check() ? (string) (Auth::id() ?? 'auth') : 'guest';

            if (!array_key_exists($userCacheKey, $aiTokenNavbarCountCache)) {
                $aiTokenNavbarCountCache[$userCacheKey] = $canAccessAiOrderModule
                    ? $self->resolveAiTokenNavbarCount()
                    : 0;
            }

            $aiTokenNavbarCount = (int) $aiTokenNavbarCountCache[$userCacheKey];

            if ($customRole === null && Auth::check() && $self->hasRegularUserJurisdiction(Auth::user())) {
                $verticalMenuCopy = $self->filterMenuForUserRole($verticalMenuCopy);
            }

            if ($customRole === null && Auth::check() && Auth::user()->hasRole(\App\Models\User::ROLE_PROIZVODNJA)) {
                $verticalMenuCopy->menu = array_values(array_filter($verticalMenuCopy->menu,
                    fn ($menu) => ($menu->slug ?? '') === 'app-production-plan'));
            }

            foreach ($verticalMenuCopy->menu as $index => $item) {
                if (!Auth::user()?->can('vedo-preview') || ($item->slug ?? '') !== 'app-production-plan') {
                    continue;
                }
                $onPlan = request()->routeIs('app-production-plan');
                $onExport = $onPlan && request()->query('view') === 'export';
                $item->active = $onPlan && !$onExport;
                array_splice($verticalMenuCopy->menu, $index + 1, 0, [(object) [
                    'name' => 'Plan izvoza',
                    'slug' => 'app-export-plan-view',
                    'url' => 'app/production/plan?view=export',
                    'icon' => 'truck',
                    'active' => $onExport,
                ]]);
                break;
            }

            if (Auth::check() && Auth::user()->canManageRoles()) {
                $visibleSlugs = array_map(fn ($item) => $item->slug ?? '', $verticalMenuCopy->menu);
                $administrationItems = array_values(array_filter($verticalMenuData->menu,
                    fn ($item) => in_array($item->slug ?? '', ['app-user-list', 'app-role-list'], true)
                        && !in_array($item->slug, $visibleSlugs, true)));
                if ($administrationItems !== []) {
                    $verticalMenuCopy->menu[] = (object) ['navheader' => 'Administracija', 'slug' => ''];
                    array_push($verticalMenuCopy->menu, ...$administrationItems);
                }
            } else {
                $verticalMenuCopy->menu = array_values(array_filter($verticalMenuCopy->menu,
                    fn ($item) => ($item->slug ?? '') !== 'app-role-list'));
            }

            $account = Auth::user();
            $hasCnc = $account && $account->canAccessApplication('enalog') && !$account->hasRole(\App\Models\User::ROLE_SUPPLIER)
                && $account->availableCncProfile()?->aktivan;
            $cncSlug = 'app-cnc-ponude';
            if (!$hasCnc) {
                $verticalMenuCopy->menu = array_values(array_filter($verticalMenuCopy->menu, fn ($item) => ($item->slug ?? '') !== $cncSlug));
            } elseif (!in_array($cncSlug, array_column($verticalMenuCopy->menu, 'slug'), true)) {
                foreach ($verticalMenuData->menu as $item) {
                    if (($item->slug ?? '') === $cncSlug) {
                        array_unshift($verticalMenuCopy->menu, clone $item);
                        break;
                    }
                }
            }
            $basePath = request()->getBasePath();
            if ($hasCnc && $basePath !== '') {
                foreach ($verticalMenuCopy->menu as $item) {
                    if (($item->slug ?? '') === $cncSlug) {
                        $item->rawUrl = $basePath.'/cnc-ulaz';
                        break;
                    }
                }
            }

            $view->with([
                'menuData' => [$verticalMenuCopy, Auth::check() && Auth::user()->getRole() === \App\Models\User::ROLE_SUPPLIER ? $verticalMenuCopy : $horizontalMenuData],
                'aiTokenNavbarCount' => $aiTokenNavbarCount,
                'aiTokenNavbarCountDisplay' => number_format($aiTokenNavbarCount, 0, ',', '.'),
            ]);
        });
    }

    /**
     * Recursively translate menu items
     */
    private function translateMenuItems($menuData)
    {
        if (isset($menuData->menu)) {
            foreach ($menuData->menu as $menu) {
                if (isset($menu->name)) {
                    $translationKey = 'locale.' . $menu->name;
                    $translatedName = __($translationKey);
                    $menu->name = $translatedName === $translationKey ? $menu->name : $translatedName;
                }
                if (isset($menu->navheader)) {
                    $translationKey = 'locale.' . $menu->navheader;
                    $translatedHeader = __($translationKey);
                    $menu->navheader = $translatedHeader === $translationKey ? $menu->navheader : $translatedHeader;
                }
                if (isset($menu->submenu)) {
                    $this->translateMenuItems((object)['menu' => $menu->submenu]);
                }
            }
        }
        return $menuData;
    }

    private function filterMenuForUserRole($menuData)
    {
        if (!isset($menuData->menu) || empty($menuData->menu)) {
            return $menuData;
        }

        $canAccessAiOrderModule = $this->canAccessAiOrderModule(Auth::user());
        $allowedSlugs = ['app-invoice-preview'];

        if ($canAccessAiOrderModule) {
            $allowedSlugs = array_merge($allowedSlugs, [
                'app-orders-navheader',
                'app-order-ai-scan',
                'app-order-ai-inbox',
                'app-ai-tokens-navheader',
                'app-ai-token-history',
                'app-ai-whitelist',
            ]);
        }

        $filteredMenu = [];
        $filteredMenu[] = (object)[
            'navheader' => 'RADNI NALOZI',
            'slug' => ''
        ];

        foreach ($menuData->menu as $menu) {
            if (isset($menu->slug) && in_array($menu->slug, $allowedSlugs, true)) {
                $filteredMenu[] = $menu;
            }
        }

        $menuData->menu = $filteredMenu;
        return $menuData;
    }

    private function filterAdminOnlyMenuItems($menuData)
    {
        if (!isset($menuData->menu) || empty($menuData->menu)) {
            return $menuData;
        }

        $isAdmin = Auth::check()
            && (
                method_exists(Auth::user(), 'isAdmin')
                    ? Auth::user()->isAdmin()
                    : (Auth::user()->role ?? null) === 'admin'
            );

        if ($isAdmin) {
            return $menuData;
        }

        $adminOnlySlugs = [
            'app-operator-work',
            'app-procurement-navheader',
            'app-procurement-materials',
            'app-procurement',
            'app-procurement-receive',
            'app-procurement-manage',
            'app-barcode-generator',
            'app-orders',
            'app-documents-navheader',
            'app-released-material-documents',
            'app-released-operation-documents',
            'app-finished-goods-receipt-documents',
            'app-scrap-receipt-documents',
            'app-nfc-card',
        ];

        $menuData->menu = array_values(array_filter($menuData->menu, function ($menu) use ($adminOnlySlugs) {
            return !isset($menu->slug) || !in_array($menu->slug, $adminOnlySlugs, true);
        }));

        return $menuData;
    }

    private function filterQlaDevOnlyMenuItems($menuData)
    {
        if (!isset($menuData->menu) || empty($menuData->menu)) {
            return $menuData;
        }

        $isQlaDev = Auth::check()
            && method_exists(Auth::user(), 'isQlaDevUser')
            && Auth::user()->isQlaDevUser();

        if ($isQlaDev) {
            return $menuData;
        }

        $qlaDevOnlySlugs = [];
        // FAZA 3 probni rad: Rad operatera vidi samo qla.dev (i lokalni test korisnici).
        if (!(Auth::check() && method_exists(Auth::user(), 'canSeeFaza3Preview') && Auth::user()->canSeeFaza3Preview())) {
            $qlaDevOnlySlugs[] = 'app-operator-work';
        }

        $menuData->menu = array_values(array_filter($menuData->menu, function ($menu) use ($qlaDevOnlySlugs) {
            return !isset($menu->slug) || !in_array($menu->slug, $qlaDevOnlySlugs, true);
        }));

        return $menuData;
    }

    private function filterAiOrderModuleMenuItems($menuData)
    {
        if (!isset($menuData->menu) || empty($menuData->menu)) {
            return $menuData;
        }

        if ($this->canAccessAiOrderModule(Auth::user())) {
            return $menuData;
        }

        $menuData->menu = array_values(array_filter($menuData->menu, function ($menu) {
            return !isset($menu->slug) || !in_array($menu->slug, [
                'app-order-ai-scan',
                'app-order-ai-inbox',
                'app-ai-tokens-navheader',
                'app-ai-token-history',
                'app-ai-whitelist',
            ], true);
        }));

        return $menuData;
    }

    private function canAccessAiOrderModule($user): bool
    {
        if ($user === null) {
            return false;
        }

        return method_exists($user, 'canAccessAiOrderModule')
            ? (bool) $user->canAccessAiOrderModule()
            : false;
    }

    private function hasRegularUserJurisdiction($user): bool
    {
        return $user !== null
            && method_exists($user, 'hasRegularUserJurisdiction')
            && (bool) $user->hasRegularUserJurisdiction();
    }

    private function resolveAiTokenNavbarCount(): int
    {
        return app(AiTokenNavbarCounter::class)->currentMonthTotal(user: Auth::user());
    }
}

<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;
use App\Office\MenuRegistry;
use Closure;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Throwable;

/**
 * How the back office looks for the person signed in (interface stage 1a):
 *   - classic: today's layout (side menu);
 *   - top: the new look — the menu as tabs across the top, each opening a panel of its sections, like a desktop
 *     program; denser lists and forms;
 *   - side: the new look with the side menu kept.
 * The person's own choice (profile) wins; otherwise the company's (Setup → Settings → Appearance), the tabs by default
 * (owner 2026-11-02). Phones always get the side menu (the tabs do not fit).
 */
final class Look
{
    public const DEFAULT = 'top';

    public const LOOKS = [
        'classic' => 'Classic (side menu)',
        'top' => 'New look: tabs across the top',
        'side' => 'New look: side menu',
    ];

    /** The top tabs and the menu sections each one holds, in order. A section not listed goes under "More". */
    public const TABS = [
        'Insights' => ['Insights', 'Reports'],
        'Sales' => ['Sales', 'CRM', 'Projects', 'Service desk', 'Cash', 'Online'],
        'Purchasing' => ['Purchasing'],
        'Stock' => ['Stock', 'Catalog', 'Pricing & tax', 'Maintenance', 'Sensors'],
        'Finance' => ['Finance'],
        'People' => ['HR & payroll', 'People & access'],
        'Industries' => ['Grocery', 'Restaurant', 'Pharmacy', 'Electronics', 'Fashion'],
        'Setup' => ['Company', 'Messages', 'System'],
    ];

    /**
     * Related pages together, under small headings, inside a menu section (owner 2026-11-09: the till pages were
     * scattered between the other Sales pages). By the label shown in the menu; a page not listed keeps its place at the
     * end of its section, under "Other" when the section has headings, so nothing ever drops out of the menu.
     */
    public const SUBGROUPS = [
        'Sales' => [
            'Till' => ['Till sales', 'Till shifts', 'Till drawer', 'Review queue'],
            'Orders & invoices' => ['Quotes & orders', 'Invoices', 'Payments received'],
            'Returns' => ['Returns', 'Back-office returns'],
            'Customers' => ['Customers', 'Aged receivables', 'Gift cards & credit'],
        ],
        'Purchasing' => [
            'Ordering' => ['Purchase requests', 'Requests for quotation', 'Purchase orders', 'Direct purchases', 'Contracts and blanket orders'],
            'Receiving' => ['Goods received', 'Landed costs', 'Invoices from suppliers'],
            'Reordering' => ['What to order', 'Reorder levels', 'Suggested levels'],
            'Suppliers' => ['Suppliers', 'Consignment to pay', 'Spend analytics'],
        ],
        'Stock' => [
            'On hand' => ['My day', 'Stock on hand', 'Stock ledger', 'Bins'],
            'Moving stock' => ['Transfers', 'Stock requests', 'Waybills', 'Returns to suppliers'],
            'Counting' => ['Stock counts', 'Stock adjustments', 'Shrink'],
            'Expiry' => ['Batches & expiry', 'Expiry & returns', 'Slow & dead stock'],
            'Costs' => ['Cost runs', 'Estimated costs'],
        ],
        'Pricing & tax' => [
            'Prices' => ['Price Lists', 'Price list', 'Prices to review', 'Pricing rules', 'Promotions'],
            'Tax' => ['Tax groups', 'Tax Rates'],
        ],
        'Finance' => [
            'Books' => ['Journals', 'Chart of accounts', 'Reports', 'Month-end', 'Budgets'],
            'Bank & cash' => ['Bank & cash', 'Money moved'],
            'Suppliers' => ['Supplier bills', 'Supplier payments', 'Aged payables', 'Withholding tax'],
            'Spending & assets' => ['Expense claims', 'Fixed assets'],
            'Tax & exports' => ['GRA E-VAT', 'Export to QuickBooks / Xero / Sage'],
        ],
        'System' => [
            'Getting started' => ['Go-live', 'Modules', 'Settings', 'Import data (CSV / Excel)', 'Licence'],
            'Devices' => ['Devices', 'Computers'],
            'Connections' => ['Messaging', 'Mobile money', 'Integrations', 'API clients', 'Sync Center'],
            'Safety & support' => ['Backups', 'Health', 'Audit log', 'Problem reports', 'Support access'],
        ],
    ];

    /**
     * A section's pages in their headed groups. @param list<array{label: string}> $items
     *
     * @return list<array{label: ?string, items: list<array<string, mixed>>}>
     */
    public static function subgroups(string $section, array $items): array
    {
        $plan = self::SUBGROUPS[$section] ?? null;
        if ($plan === null) {
            return [['label' => null, 'items' => $items]];
        }
        $groups = [];
        $placed = [];
        foreach ($plan as $heading => $labels) {
            $in = array_values(array_filter($items, fn ($i) => in_array($i['label'], $labels, true)));
            usort($in, fn ($a, $b) => array_search($a['label'], $labels, true) <=> array_search($b['label'], $labels, true));
            if ($in !== []) {
                $groups[] = ['label' => $heading, 'items' => $in];
                foreach ($in as $i) {
                    $placed[$i['url']] = true;
                }
            }
        }
        $rest = array_values(array_filter($items, fn ($i) => ! isset($placed[$i['url']])));
        if ($rest !== []) {
            $groups[] = ['label' => $groups === [] ? null : 'Other', 'items' => $rest];
        }

        return count($groups) === 1 ? [['label' => null, 'items' => $groups[0]['items']]] : $groups;
    }

    /** Words people type for pages named otherwise (the menu search and the page finder). */
    public const MENU_WORDS = ['shared' => ['shared products'], 'industry' => ['shared products'], 'company-wide' => ['company-wide access'], 'access' => ['company-wide access'], 'po' => ['purchase order'], 'grn' => ['goods received'], 'momo' => ['mobile money', 'till shifts'],
        'adjust' => ['stock adjustment'], 'expiry' => ['batches & expiry', 'expiry & returns'], 'staff' => ['users'],
        'password' => ['users'], 'pin' => ['users'], 'vat' => ['tax', 'e-vat'], 'reorder' => ['what to order', 'reorder levels'],
        'count' => ['stock count'], 'transfer' => ['stock transfer'], 'receipt' => ['sales'], 'rfq' => ['requests for quotation'],
        'quote' => ['requests for quotation'], 'contract' => ['contracts and blanket orders'], 'photo' => ['profile'],
        'avatar' => ['profile'], 'dark' => ['profile'], 'theme' => ['profile'],
        'blood' => ['health checks'], 'bp' => ['health checks'], 'pressure' => ['health checks'], 'sugar' => ['health checks'],
        'refund' => ['returns', 'back-office returns'], 'return' => ['returns', 'back-office returns'], 'quarantine' => ['returns'],
        'price list' => ['price list'], 'prices' => ['price list'],
        'invoice' => ['direct purchases'], 'direct' => ['direct purchases'], 'consignment' => ['direct purchases', 'consignment to pay'],
        'cost' => ['cost runs', 'estimated costs'], 'revalue' => ['cost runs'], 'margin' => ['cost runs'],
        'lead' => ['leads'], 'deal' => ['deals', 'pipeline'], 'prospect' => ['leads'], 'follow' => ['follow-ups'], 'campaign' => ['campaigns'], 'crm' => ['pipeline'],
        'job' => ['projects'], 'timesheet' => ['my time'], 'hours' => ['my time'], 'timer' => ['my time'],
        'ticket' => ['tickets'], 'complaint' => ['tickets'], 'helpdesk' => ['tickets'], 'warranty' => ['tickets'], 'repair' => ['work orders'],
        'generator' => ['equipment'], 'asset' => ['equipment'], 'breakdown' => ['work orders'], 'servicing' => ['work orders'],
        'fridge' => ['sensors'], 'temperature' => ['sensors', 'temperature log'], 'cold chain' => ['sensors'], 'alarm' => ['sensor alarms']];

    public static function for(?User $user): string
    {
        $own = $user?->ui_look;
        if ($own !== null && isset(self::LOOKS[$own])) {
            return $own;
        }
        try {
            $company = (string) app(Settings::class)->get('ui.look', $user?->tenant_id);
        } catch (Throwable) {
            $company = self::DEFAULT;
        }

        return isset(self::LOOKS[$company]) ? $company : self::DEFAULT;
    }

    public static function current(): string
    {
        $user = auth()->user();

        return self::for($user instanceof User ? $user : null);
    }

    public static function isNew(): bool
    {
        return self::current() !== 'classic';
    }

    public static function hasTopTabs(): bool
    {
        return self::current() === 'top';
    }

    /** Classes for the page's root element, so the look is right from the first paint (no flash of the old one). */
    public static function htmlClasses(): string
    {
        return match (self::current()) {
            'top' => 'zx-new zx-top',
            'side' => 'zx-new zx-side',
            default => 'zx-classic',
        };
    }

    /**
     * The tabs with their sections and pages, from the menu the person may see (so access rules apply as in the side
     * menu). Pages without a section (the home page) come first, as "Home".
     *
     * @return list<array{label: string, active: bool, sections: list<array{label: string, items: list<array{label: string, url: string, active: bool, icon: mixed, badge: mixed}>}>}>
     */
    public static function tabs(): array
    {
        // Built once per page: the tab band and the page finder both use it.
        return app(RequestMemo::class)->remember('look.tabs.'.auth()->id(), fn () => self::buildTabs());
    }

    /** The icon of each top-level group in the side menu (the tabs' names; an industry tab takes the shop icon). */
    public const TAB_ICONS = ['Home' => 'heroicon-o-home', 'Business Portal' => 'heroicon-o-home', 'Insights' => 'heroicon-o-chart-bar', 'Sales' => 'heroicon-o-shopping-bag',
        'Purchasing' => 'heroicon-o-shopping-cart', 'Stock' => 'heroicon-o-archive-box', 'Finance' => 'heroicon-o-banknotes',
        'People' => 'heroicon-o-user-group', 'Setup' => 'heroicon-o-cog-6-tooth', 'More' => 'heroicon-o-squares-2x2'];

    public static function tabIcon(string $tab): string
    {
        return self::TAB_ICONS[$tab] ?? 'heroicon-o-building-storefront';
    }

    /** The icon of the page being shown (from the menu), for the page's banner; null when the page is not in the menu. */
    public static function pageIcon(): mixed
    {
        foreach (self::classicTabs() as $tab) {
            foreach ($tab['sections'] as $section) {
                foreach ($section['items'] as $item) {
                    if ($item['active'] && $item['icon']) {
                        return $item['icon'];
                    }
                }
            }
        }

        return null;
    }

    /** The company's own menu colour (Setup → Branding), or null for a dark shade of its brand colour. */
    public static function menuColor(): ?string
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return null;
        }
        $color = app(RequestMemo::class)->remember('look.menu.'.$user->tenant_id, fn () => Tenant::whereKey($user->tenant_id)->value('brand_menu_color'));

        return is_string($color) && preg_match('/^#[0-9A-F]{6}$/i', $color) ? $color : null;
    }

    /** The home page (the house icon on the band). */
    public static function homeUrl(): string
    {
        return '/office/';
    }

    /** The person's favourite pages (the star on the band). @return list<array{url: string, label: string}> */
    public static function favourites(): array
    {
        $user = auth()->user();

        return $user instanceof User ? array_values($user->ui_favourites ?? []) : [];
    }

    /** "Owner", "Cashier +1": the person's role, shown under their name at the top right. */
    public static function roleLine(): string
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return '';
        }
        $roles = $user->roleAssignments()->active()->with('role')->get()->pluck('role.name')->filter()->unique()->values();

        return $roles->isEmpty() ? '' : $roles[0].($roles->count() > 1 ? ' +'.($roles->count() - 1) : '');
    }

    /**
     * The menu sections the person may see, from the new back office's own list of pages (App\Office\MenuRegistry,
     * classic removal part 1): in each section by the page's order number, then as listed; sections in the order of
     * Setup's menu. A page whose rule cannot answer for this person is left out, never the whole menu.
     *
     * @return array{0: list<array<string, mixed>>, 1: array<string, list<array<string, mixed>>>} [pages without a section, pages by section]
     */
    private static function menuItems(): array
    {
        $rows = [];
        foreach (MenuRegistry::items() as $row) {
            $class = $row['class'];
            try {
                if (! $class::shouldRegisterNavigation() || ! $class::canAccess()) {
                    continue;
                }
                $label = $row['label'] instanceof Closure ? ($row['label'])() : $row['label'];
                $rows[] = $row + ['shown' => ['label' => (string) $label, 'url' => $row['path'], 'active' => false, 'icon' => $row['icon'],
                    'badge' => $row['badge'] ? $class::getNavigationBadge() : null]];
            } catch (Throwable) {
                continue;
            }
        }
        usort($rows, fn ($a, $b) => ($a['sort'] ?? -1) <=> ($b['sort'] ?? -1) ?: $a['order'] <=> $b['order']);
        $home = [];
        $groups = array_fill_keys(self::SECTION_ORDER, []);
        foreach ($rows as $row) {
            if ($row['group'] === '') {
                $home[] = $row['shown'] + ['admin' => $row['admin']];
            } else {
                $groups[$row['group']][] = $row['shown'];
            }
        }

        return [$home, array_filter($groups)];
    }

    /** The order of the menu sections (as the classic panel registered them; sections not listed follow). */
    private const SECTION_ORDER = ['Insights', 'Reports', 'Sales', 'Cash', 'Online', 'Purchasing', 'Finance', 'HR & payroll', 'Stock', 'Grocery',
        'Restaurant', 'Pharmacy', 'Electronics', 'Fashion', 'Catalog', 'Pricing & tax', 'Company', 'People & access', 'Messages', 'System'];

    private static function buildTabs(): array
    {
        [$homeItems, $byGroup] = self::menuItems();
        $sectionsByGroup = [];
        foreach ($byGroup as $label => $items) {
            $groups = self::subgroups($label, $items);
            $sectionsByGroup[$label] = ['label' => $label, 'items' => array_merge(...array_column($groups, 'items')), 'groups' => $groups];
        }
        // The home page itself is the house icon on the band.
        $home = array_values(array_map(fn ($i) => array_diff_key($i, ['admin' => true]), array_filter($homeItems, fn ($i) => $i['admin'] !== '/admin')));

        return self::arrange($sectionsByGroup, $home);
    }

    /**
     * The classic panel's own menu, arranged the same way: kept only so a test can prove the new back office's menu
     * shows exactly what it did, until the classic panel is removed (part 6).
     */
    public static function classicTabs(): array
    {
        return app(RequestMemo::class)->remember('look.classic-tabs.'.auth()->id(), fn () => self::buildClassicTabs());
    }

    private static function buildClassicTabs(): array
    {
        $sectionsByGroup = [];
        $home = [];
        /** @var NavigationGroup $group */
        foreach (Filament::getNavigation() as $group) {
            $items = array_values(array_map(fn (NavigationItem $i) => ['label' => (string) $i->getLabel(), 'url' => (string) $i->getUrl(),
                'active' => $i->isActive(), 'icon' => $i->getIcon(), 'badge' => $i->getBadge()], collect($group->getItems())->all()));
            if ($items === []) {
                continue;
            }
            $label = (string) $group->getLabel();
            if ($label === '') {
                $home = array_merge($home, $items);
            } else {
                $groups = self::subgroups($label, $items);
                $sectionsByGroup[$label] = ['label' => $label, 'items' => array_merge(...array_column($groups, 'items')), 'groups' => $groups];
            }
        }

        // The home page has its own house icon on the band; other pages without a section (e.g. Today) go first in the
        // first tab as "Overview", or in a Home tab of their own when the person has no other tab to hold them.
        $home = array_values(array_filter($home, fn ($i) => $i['url'] !== (string) Filament::getCurrentPanel()?->getUrl()));

        return self::arrange($sectionsByGroup, $home);
    }

    /** Sections into tabs (Look::TABS); pages without a section go first in the first tab, as "Overview". */
    private static function arrange(array $sectionsByGroup, array $home): array
    {
        $overview = $home === [] ? [] : ['label' => 'Overview', 'items' => $home, 'groups' => [['label' => null, 'items' => $home]]];

        $tabs = [];
        $placed = [];
        foreach (self::TABS as $tab => $groups) {
            $sections = [];
            foreach ($groups as $g) {
                if (isset($sectionsByGroup[$g])) {
                    $sections[] = $sectionsByGroup[$g];
                    $placed[$g] = true;
                }
            }
            // A tab holding one section with headed groups (Purchasing, Finance): each group becomes a column.
            if (count($sections) === 1 && $sections[0]['label'] === $tab && count($sections[0]['groups']) > 1) {
                $sections = array_map(fn ($g) => ['label' => $g['label'], 'items' => $g['items'], 'groups' => [['label' => null, 'items' => $g['items']]]], $sections[0]['groups']);
            }
            if ($sections !== []) {
                // A tab holding a single section takes its name (e.g. a pharmacy sees "Pharmacy", not "Industries").
                $tabs[] = ['label' => count($sections) === 1 && $tab === 'Industries' ? $sections[0]['label'] : $tab, 'sections' => $sections];
            }
        }
        $rest = array_values(array_diff_key($sectionsByGroup, $placed));
        if ($rest !== []) {
            $tabs[] = ['label' => 'More', 'sections' => $rest];
        }
        if ($overview !== [] && $tabs === []) {
            $tabs[] = ['label' => 'Business Portal', 'sections' => [$overview]];
        } elseif ($overview !== []) {
            array_unshift($tabs[0]['sections'], $overview);
        }

        return array_map(fn ($t) => $t + ['active' => collect($t['sections'])->flatMap(fn ($s) => $s['items'])->contains('active', true)], $tabs);
    }

    /**
     * "+ New": every record the person may create from the menu they see (a product, an order, a customer…), by the
     * menu section it belongs to.
     *
     * @return array<string, list<array{label: string, url: string}>>
     */
    public static function quickCreate(): array
    {
        $out = [];
        foreach (MenuRegistry::items() as $row) {
            if (! $row['create']) {
                continue;
            }
            $class = $row['class'];
            try {
                if (! $class::shouldRegisterNavigation() || ! $class::canAccess() || ! $class::canCreate()) {
                    continue;
                }
                $out[$row['group'] === '' ? 'Home' : $row['group']][] = ['label' => ucfirst((string) $row['model']), 'url' => (string) OfficeUrl::from($row['admin'].'/create')];
            } catch (Throwable) {
                continue; // a page that cannot answer for this person is simply not offered
            }
        }

        return self::sortCreate($out);
    }

    /** The classic panel's "+ New" list, for the same test as classicTabs() (removed in part 6). */
    public static function classicQuickCreate(): array
    {
        $out = [];
        foreach (Filament::getCurrentPanel()?->getResources() ?? [] as $resource) {
            try {
                if (! $resource::hasPage('create') || ! $resource::shouldRegisterNavigation() || ! $resource::canAccess() || ! $resource::canCreate()) {
                    continue;
                }
                $group = (string) ($resource::getNavigationGroup() ?? 'Home');
                $out[$group][] = ['label' => ucfirst((string) $resource::getModelLabel()), 'url' => $resource::getUrl('create')];
            } catch (Throwable) {
                continue; // a resource that cannot answer for this person is simply not offered
            }
        }

        return self::sortCreate($out);
    }

    private static function sortCreate(array $out): array
    {
        $order = array_flip(array_merge(...array_values(self::TABS)));
        uksort($out, fn ($a, $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99) ?: strcmp($a, $b));

        return array_map(fn ($l) => collect($l)->sortBy('label')->values()->all(), $out);
    }
}

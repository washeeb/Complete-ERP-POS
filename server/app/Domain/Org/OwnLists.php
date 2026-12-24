<?php

namespace App\Domain\Org;

use App\Domain\Crm\Crm;
use App\Domain\Inventory\ExpiryService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Pos\ReturnService;
use App\Domain\Service\ServiceDesk;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\CrmLead;
use App\Models\LandedCost;
use App\Models\ListEntry;
use App\Models\MaintenanceAsset;
use App\Models\StockCountLine;
use App\Models\SupplierReturn;
use App\Models\Ticket;
use App\Security\Authorizer;
use App\Support\Codes;
use App\Support\RequestMemo;
use App\Support\TenantContext;
use Illuminate\Support\Collection;

/**
 * The lists people choose from, with what the company adds to them (owner 2026-12-24): reasons, sources, categories. The
 * system's own entries stay in code, because rules depend on them; a company adds its own beside them, says how each one
 * behaves where that matters, and hides what it never uses. Nothing is deleted, so old records keep their names.
 *
 * To show a record use label(); to offer a choice use choices(); to accept one from a till, a file or a service use has().
 */
final class OwnLists
{
    /**
     * key => what it is called and for, who may change it (company-wide), the length of its codes, how entries may behave
     * (flag => [question, hint, the system's own entries that do]), and the system's entries that cannot be hidden because
     * forms or services start from them.
     */
    public const LISTS = [
        'adjustment_reasons' => ['label' => 'Stock adjustment reasons', 'for' => 'Why stock is changed by hand.', 'permission' => 'stock.adjust.approve', 'length' => 30,
            'flags' => ['photo' => ['It is a loss', 'A photo of the goods is needed when Settings → Stock asks for photos of losses.', ['damaged', 'expired', 'spoilage', 'theft']]],
            'keep' => ['correction', 'found', 'damaged', 'expired']],
        'count_reasons' => ['label' => 'Stock count reasons', 'for' => 'Why a counted quantity is short or over.', 'permission' => 'stock.adjust.approve', 'length' => 20, 'flags' => [], 'keep' => ['other']],
        'return_reasons' => ['label' => 'Customer return reasons', 'for' => 'Why a customer brings something back, at the till and in the back office.', 'permission' => 'returns.office.approve', 'length' => 20,
            'flags' => ['quarantine' => ['The goods may not be sold again', 'They go to the quarantine store instead of back on the shelf.', ['damaged', 'expired']]], 'keep' => ['other']],
        'supplier_return_reasons' => ['label' => 'Supplier return reasons', 'for' => 'Why goods go back to a supplier.', 'permission' => 'stock.adjust.approve', 'length' => 20,
            'flags' => ['fault' => ['It is the supplier\'s fault', 'It counts as a quality problem in the supplier\'s score.', ['damaged', 'recalled', 'other']]], 'keep' => ['expired', 'near_expiry']],
        'disposal_methods' => ['label' => 'Disposal methods', 'for' => 'How expired or damaged stock is got rid of.', 'permission' => 'stock.adjust.approve', 'length' => 30, 'flags' => [], 'keep' => ['other']],
        'import_costs' => ['label' => 'Import cost types', 'for' => 'The charges spread over deliveries (landed costs).', 'permission' => 'purchasing.manage', 'length' => 20, 'flags' => [], 'keep' => ['freight', 'other']],
        'lead_sources' => ['label' => 'Lead sources', 'for' => 'Where a possible customer came from.', 'permission' => 'crm.setup', 'length' => 20, 'flags' => [], 'keep' => ['walk_in', 'other']],
        'ticket_kinds' => ['label' => 'Ticket types', 'for' => 'What a customer\'s request or complaint is about.', 'permission' => 'helpdesk.manage', 'length' => 12,
            'flags' => ['warranty' => ['Look up the warranty', 'The ticket shows whether the item on the receipt is still under warranty.', ['warranty', 'return']],
                'public' => ['Customers can choose it on the web form', 'Off: only your staff see it.', ['support', 'complaint', 'return', 'warranty']]],
            'keep' => ['support', 'internal']],
        'ticket_sources' => ['label' => 'Ticket sources', 'for' => 'How a request reached you, when staff enter it.', 'permission' => 'helpdesk.manage', 'length' => 10, 'flags' => [], 'keep' => ['counter']],
        'equipment_categories' => ['label' => 'Equipment categories', 'for' => 'The kinds of equipment you look after.', 'permission' => 'maintenance.manage', 'length' => 30, 'flags' => [], 'keep' => ['other']],
    ];

    /** Set by the system on tickets it opens itself: shown on them, never offered. */
    private const NOT_OFFERED = ['ticket_sources' => ['web', 'staff', 'sensor']];

    /** A list longer than this is no longer a list people can choose from. */
    public const MOST = 60;

    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    /** @return array<string, string> the system's own entries */
    public static function builtIn(string $list): array
    {
        return match ($list) {
            'adjustment_reasons' => InventoryService::ADJUSTMENT_REASONS,
            'count_reasons' => StockCountLine::REASONS,
            'return_reasons' => ReturnService::REASONS,
            'supplier_return_reasons' => SupplierReturn::REASONS,
            'disposal_methods' => ExpiryService::DISPOSAL_METHODS,
            'import_costs' => LandedCost::KINDS,
            'lead_sources' => CrmLead::SOURCES,
            'ticket_kinds' => Ticket::KINDS,
            'ticket_sources' => Ticket::SOURCES,
            'equipment_categories' => MaintenanceAsset::CATEGORIES,
        };
    }

    /** Lists of an add-on the company does not have are left out. */
    public static function inUse(string $list): bool
    {
        return match ($list) {
            'lead_sources' => Crm::enabled(),
            'ticket_kinds', 'ticket_sources', 'equipment_categories' => ServiceDesk::enabled(),
            default => true,
        };
    }

    /** @return Collection<int, ListEntry> the company's rows of one list, read once per request */
    private static function entries(string $list): Collection
    {
        if (! app(TenantContext::class)->id()) {
            return collect(); // nobody's list in particular
        }

        return RequestMemo::get('own-lists', fn () => ListEntry::orderBy('name')->get()->groupBy('list'))->get($list, collect());
    }

    /** @return array<string, string> code => name of every entry, hidden ones too, with the company's own before "Other" */
    public static function labels(string $list): array
    {
        $builtIn = self::builtIn($list);
        $own = self::entries($list)->reject(fn ($e) => isset($builtIn[$e->code]))->pluck('name', 'code')->all();
        $other = array_intersect_key($builtIn, ['other' => 1]);

        return array_diff_key($builtIn, $other) + $own + $other;
    }

    public static function label(string $list, ?string $code): string
    {
        return self::labels($list)[$code ?? ''] ?? (string) $code;
    }

    public static function has(string $list, mixed $code): bool
    {
        return is_string($code) && isset(self::labels($list)[$code]);
    }

    /** @return array<string, string> what people choose from; a record being changed keeps its own, even when hidden since */
    public static function choices(string $list, ?string $current = null): array
    {
        $hidden = [...self::entries($list)->where('is_active', false)->pluck('code'), ...self::NOT_OFFERED[$list] ?? []];

        return array_diff_key(self::labels($list), array_flip(array_diff($hidden, [$current])));
    }

    /** The code of what a file says: the code itself or the name, in any case. */
    public static function find(string $list, string $text): ?string
    {
        $text = mb_strtolower(trim($text));
        foreach (self::labels($list) as $code => $name) {
            if ($text === mb_strtolower((string) $code) || $text === mb_strtolower($name)) {
                return (string) $code;
            }
        }

        return null;
    }

    /** @return list<string> the codes that behave this way */
    public static function that(string $list, string $flag): array
    {
        $builtIn = self::builtIn($list);

        return [...self::LISTS[$list]['flags'][$flag][2], ...self::entries($list)->filter(fn ($e) => ! isset($builtIn[$e->code]) && ($e->flags[$flag] ?? false))->pluck('code')];
    }

    /** One list for its page: every entry, whose it is, how it behaves and what may be done with it. */
    public static function page(string $list): array
    {
        $def = self::LISTS[$list];
        $rows = self::entries($list)->keyBy('code');
        $flags = array_map(fn ($f) => self::that($list, $f), array_combine(array_keys($def['flags']), array_keys($def['flags'])));
        $offered = array_diff_key(self::labels($list), array_flip(self::NOT_OFFERED[$list] ?? []));
        $builtIn = self::builtIn($list);

        return ['key' => $list, 'label' => $def['label'], 'for' => $def['for'],
            'flags' => array_map(fn ($k, $f) => ['id' => $k, 'label' => $f[0], 'hint' => $f[1]], array_keys($def['flags']), $def['flags']),
            'rows' => array_map(fn ($code, $name) => ['code' => (string) $code, 'name' => $name, 'own' => ! isset($builtIn[$code]), 'shown' => $rows->get($code)->is_active ?? true,
                'can_hide' => ! in_array($code, $def['keep'], true), 'flags' => array_keys(array_filter($flags, fn ($codes) => in_array((string) $code, $codes, true)))],
                array_keys($offered), $offered)];
    }

    /** Add an entry, or change the name and behaviour of one the company added. @param array{name: string, flags?: list<string>} $d */
    public function save(Actor $actor, string $list, ?string $code, array $d): ListEntry
    {
        $this->require($actor, $list);
        $name = trim((string) preg_replace('/\s+/', ' ', $d['name']));
        if ($name === '' || mb_strlen($name) > 60) {
            throw new DomainException('Enter the name (at most 60 letters).');
        }
        if (str_contains($name, ':')) {
            throw new DomainException('Leave out the colon ( : ): reports use it to separate the reason from the note.');
        }
        if ($code !== null && isset(self::builtIn($list)[$code])) {
            throw new DomainException('This one comes with the system and keeps its name. Hide it and add your own instead.');
        }

        return $this->recorder->transaction(function () use ($actor, $list, $code, $d, $name) {
            $entry = $code === null ? new ListEntry : ListEntry::where('list', $list)->where('code', $code)->lockForUpdate()->firstOrFail();
            $labels = self::labels($list);
            foreach ($labels as $c => $label) {
                if ((string) $c !== $code && mb_strtolower($label) === mb_strtolower($name)) {
                    throw new DomainException("{$label} is already in the list".(isset(self::choices($list)[$c]) ? '.' : ', but hidden. Show it again.'));
                }
            }
            if ($code === null && count($labels) - count(self::builtIn($list)) >= self::MOST) {
                throw new DomainException('This list is full ('.self::MOST.' of your own). Rename one you no longer need.');
            }
            $entry->forceFill(['tenant_id' => $actor->tenantId, 'list' => $list, 'name' => $name,
                'code' => $entry->exists ? $entry->code : self::newCode($name, array_map('strval', array_keys($labels)), self::LISTS[$list]['length']),
                'flags' => array_fill_keys(array_values(array_intersect(array_keys(self::LISTS[$list]['flags']), $d['flags'] ?? [])), true)]);

            return $this->recorder->save($actor, $entry, $entry->exists ? 'list_entry.updated' : 'list_entry.created', self::LISTS[$list]['label'].": {$name}");
        });
    }

    /** Take an entry off the lists people choose from, or put it back. */
    public function show(Actor $actor, string $list, string $code, bool $shown): ListEntry
    {
        $this->require($actor, $list);
        $name = self::labels($list)[$code] ?? throw new DomainException('That entry is not in the list. Open the page again.');
        if (! $shown && in_array($code, self::LISTS[$list]['keep'], true)) {
            throw new DomainException("{$name} stays: the system itself uses it.");
        }

        return $this->recorder->transaction(function () use ($actor, $list, $code, $name, $shown) {
            $entry = ListEntry::where('list', $list)->where('code', $code)->lockForUpdate()->first()
                ?? (new ListEntry)->forceFill(['tenant_id' => $actor->tenantId, 'list' => $list, 'code' => $code, 'name' => $name]);
            $entry->forceFill(['is_active' => $shown]);

            return $this->recorder->save($actor, $entry, $shown ? 'list_entry.shown' : 'list_entry.hidden', self::LISTS[$list]['label'].": {$name}");
        });
    }

    /** Never only digits (PHP would make it a number), and never one the system uses. @param list<string> $taken */
    private static function newCode(string $name, array $taken, int $length): string
    {
        $words = preg_match('/^\s*[a-z]/i', $name) ? $name : "own {$name}";

        return strtolower(Codes::fromName($words, $taken, $length, '_', 'OWN'));
    }

    private function require(Actor $actor, string $list): void
    {
        if (! isset(self::LISTS[$list])) {
            throw new DomainException('There is no such list.');
        }
        if (! $actor->user || ! self::inUse($list) || ! $this->authz->allows($actor->user, self::LISTS[$list]['permission'])) {
            throw new AccessDenied;
        }
    }
}

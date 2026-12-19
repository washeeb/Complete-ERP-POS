<?php

namespace App\Modules;

use App\Models\Branch;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;

/**
 * The parts the installed modules add to shared code (see Module). A module counts when its folder holds Module.php;
 * an edition built without a module's folder simply contributes nothing from it.
 */
final class ModuleParts
{
    /** @var array<string, Module>|null folder => module */
    private ?array $modules = null;

    public function __construct(private readonly string $path) {}

    public static function get(): self
    {
        return app(self::class);
    }

    /** @return array<string, Module> folder => module, in folder order */
    public function all(): array
    {
        if ($this->modules !== null) {
            return $this->modules;
        }
        $this->modules = [];
        foreach (glob($this->path.'/*/Module.php') ?: [] as $file) {
            $folder = basename(dirname($file));
            $class = "Modules\\{$folder}\\Module";
            if (class_exists($class) && is_subclass_of($class, Module::class)) {
                $this->modules[$folder] = new $class;
            }
        }
        ksort($this->modules);

        return $this->modules;
    }

    /** @return list<array<string, mixed>> */
    public function menu(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->menu(), array_values($this->all())));
    }

    /** @return list<array<int, mixed>> */
    public function search(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->search(), array_values($this->all())));
    }

    /** @return array<class-string, array{0: string, 1: string}> */
    public function syncChildren(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->syncChildren(), array_values($this->all())));
    }

    /** @return array<class-string, array{0: string, 1: string, 2: string, 3: string, 4: bool}> */
    public function archiveTypes(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->archiveTypes(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\SaleStep>> */
    public function saleSteps(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->saleSteps(), array_values($this->all())));
    }

    /** @return array<string, class-string<Hooks\TillEvent>> */
    public function tillEvents(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->tillEvents(), array_values($this->all())));
    }

    public function shopDelivery(): ?Hooks\ShopDelivery
    {
        foreach ($this->all() as $m) {
            if ($c = $m->shopDelivery()) {
                return app($c);
            }
        }

        return null;
    }

    public function orderTerms(): ?Hooks\OrderTerms
    {
        foreach ($this->all() as $m) {
            if ($c = $m->orderTerms()) {
                return app($c);
            }
        }

        return null;
    }

    /** @return array<string, Hooks\DeviceKind> */
    public function deviceKinds(): array
    {
        return array_map(fn (string $c) => app($c), array_merge([], ...array_map(fn (Module $m) => $m->deviceKinds(), array_values($this->all()))));
    }

    /** @return array<string, class-string<Hooks\TillStartPart>> */
    public function tillStart(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->tillStart(), array_values($this->all())));
    }

    /** @return array<string, class-string<Hooks\Relay>> */
    public function relays(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->relays(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\SaleLinePart>> */
    public function saleLines(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->saleLines(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\ReturnStep>> */
    public function returnSteps(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->returnSteps(), array_values($this->all())));
    }

    /** @return array<string, class-string<Hooks\TillCatalogPart>> */
    public function tillCatalog(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->tillCatalog(), array_values($this->all())));
    }

    /** @return array<string, class-string<Hooks\ReceiptPart>> */
    public function receipt(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->receipt(), array_values($this->all())));
    }

    /** @return array<string, class-string<Hooks\ProductField>> */
    public function productFields(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->productFields(), array_values($this->all())));
    }

    /** @return array<string, list<array{0: class-string, 1: string, 2: string}>> the moves of every module, per kind */
    public function mergeMoves(): array
    {
        $out = [];
        foreach ($this->all() as $m) {
            foreach ($m->mergeMoves() as $kind => $moves) {
                $out[$kind] = [...($out[$kind] ?? []), ...$moves];
            }
        }

        return $out;
    }

    /** @return list<class-string<Command>> */
    public function commands(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->commands(), array_values($this->all())));
    }

    public function schedule(Schedule $schedule): void
    {
        foreach ($this->all() as $m) {
            $m->schedule($schedule);
        }
    }

    /** @return array{0: string, 1: int}|null the first service charge an installed module adds at this branch: [product id, basis points] */
    public function serviceCharge(string $tenantId, Branch $branch): ?array
    {
        foreach ($this->all() as $m) {
            $part = $m->serviceCharge();
            if ($part !== null && ($found = app($part)->for($tenantId, $branch)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @return array<string, class-string<Hooks\TenderUse>> */
    public function tenderUses(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->tenderUses(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\TillChannel>> */
    public function tillChannels(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->tillChannels(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\OnlineOrderCheck>> */
    public function onlineOrderChecks(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->onlineOrderChecks(), array_values($this->all())));
    }

    /** @return array<string, class-string<Hooks\ChannelIntake>> */
    public function channelIntakes(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->channelIntakes(), array_values($this->all())));
    }

    /** @return array<string, class-string<Hooks\ProductChoices>> */
    public function productChoices(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->productChoices(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\SaleRule>> */
    public function saleRules(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->saleRules(), array_values($this->all())));
    }

    /** @return array<string, class-string<Hooks\TenderCheck>> */
    public function tenderChecks(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->tenderChecks(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\TillCustomerFields>> */
    public function tillCustomers(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->tillCustomers(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\DayCloseCheck>> */
    public function dayCloseChecks(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->dayCloseChecks(), array_values($this->all())));
    }

    /** @return array<string, list<class-string<Hooks\MergeStep>>> the steps of every module, per kind */
    public function mergeSteps(): array
    {
        $out = [];
        foreach ($this->all() as $m) {
            foreach ($m->mergeSteps() as $kind => $steps) {
                $out[$kind] = [...($out[$kind] ?? []), ...$steps];
            }
        }

        return $out;
    }

    /** @return array<string, class-string<Hooks\CustomerPart>> */
    public function customerParts(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->customerParts(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\StatementPart>> */
    public function statementParts(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->statementParts(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\TodoPart>> */
    public function todoParts(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->todoParts(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\DemoPart>> */
    public function demoParts(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->demoParts(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\DemoRange>> */
    public function demoRanges(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->demoRanges(), array_values($this->all())));
    }

    /** @return list<class-string<Hooks\DemoLife>> */
    public function demoLives(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->demoLives(), array_values($this->all())));
    }

    /** @return array<string, array{0: class-string, 1: class-string}> */
    public function markdownPages(): array
    {
        return array_merge([], ...array_map(fn (Module $m) => $m->markdownPages(), array_values($this->all())));
    }

    /** Include each module's routes/<group>.php; called inside the shared route group of that name (office, api, kds, print). */
    public function routes(string $group): void
    {
        foreach (array_keys($this->all()) as $folder) {
            $file = "{$this->path}/{$folder}/routes/{$group}.php";
            if (is_file($file)) {
                require $file;
            }
        }
    }
}

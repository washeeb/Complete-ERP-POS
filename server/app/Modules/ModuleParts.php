<?php

namespace App\Modules;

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

    /** Include each module's routes/<group>.php; called inside the shared route group of that name. */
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

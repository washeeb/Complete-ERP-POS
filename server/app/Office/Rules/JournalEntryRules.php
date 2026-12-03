<?php

namespace App\Office\Rules;

use App\Models\JournalEntry;
use App\Support\Erp;
use App\Support\Ui\FinanceUi;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use JournalEntryResource's screens, and which records they see (moved from the classic class, part 3). */
class JournalEntryRules
{
    /** Follows the industry in view (owner 2026-11-09: every industry independent). */
    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::journal(JournalEntry::query());
    }

    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('finance.view') && config('erp.node.role') !== 'branch';
    }

    public static function canCreate(): bool
    {
        return false; // the "New journal" action posts through the journal service
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function toLines(array $data): array
    {
        return array_map(fn ($l) => ['account_id' => $l['account_id'], 'debit_minor' => FinanceUi::toMinor($l['debit'] ?? null),
            'credit_minor' => FinanceUi::toMinor($l['credit'] ?? null), 'branch_id' => $l['branch_id'] ?? null], array_values($data['lines'] ?? []));
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    /** The classic framework's default. */
    public static function canView(Model $record): bool
    {
        return true;
    }

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}

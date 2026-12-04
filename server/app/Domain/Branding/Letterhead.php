<?php

namespace App\Domain\Branding;

use App\Models\Branch;
use App\Models\Industry;
use App\Models\LegalEntity;
use App\Models\Tenant;
use App\Support\BranchContext;
use App\Support\IndustryContext;

/**
 * The top and bottom of a printed report (owner 2026-12-03: a pharmacy's shift report said "the group" instead of the
 * pharmacy). A report about one branch carries that branch's brand on top: its trading name (else its industry's, else
 * the company it trades as), logo, branch, address, phone and TIN. A report covering one industry carries the
 * industry's. A report covering everything carries the company's. The legal name, with its TIN, is always in small
 * print at the bottom, since that is who stands behind the document.
 */
final class Letterhead
{
    /**
     * @return array{name: string, branch: ?string, address: ?string, phone: ?string, tin: ?string, vat_no: ?string, logo: ?string,
     *               legal: string, legal_tin: ?string, branch_id: ?string, industry_id: ?string}
     */
    public static function for(string $tenantId, ?string $branchId = null, ?string $industryId = null): array
    {
        $tenant = Tenant::withoutGlobalScopes()->find($tenantId);
        $branch = $branchId ? Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($branchId) : null;
        $industryId = $branch?->industry_id ?? $industryId;
        $brand = Branding::forTenant($tenant, $industryId, $branch?->id);
        $hq = $branch ?? Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('is_hq', true)->first();
        $entityId = $branch?->legal_entity_id ?: ($industryId ? Industry::withoutGlobalScopes()->whereKey($industryId)->value('legal_entity_id') : null);
        $entity = $entityId ? LegalEntity::withoutGlobalScopes()->find($entityId) : LegalEntity::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('is_primary', true)->first();

        return [
            'name' => $brand['company'], 'branch' => $branch ? "{$branch->name} ({$branch->code})" : null,
            'address' => $hq?->address, 'phone' => $hq?->phone, 'tin' => $entity?->tin, 'vat_no' => $entity?->vat_no,
            'logo' => Branding::logoDataUri($tenantId, svgOk: false, industryId: $industryId, branchId: $branch?->id),
            'legal' => $entity?->name ?: ($tenant?->name ?? ''), 'legal_tin' => $entity?->tin,
            'branch_id' => $branch?->id, 'industry_id' => $brand['industry_id'],
        ];
    }

    /**
     * The scope of a report being printed now, when the report itself names none: the branch its filters chose (one
     * branch), else the branch or industry chosen at the top of the back office, else the whole company.
     */
    public static function current(string $tenantId): array
    {
        $request = request();
        $asked = $request?->query('branch') ?? $request?->query('branch_id');
        if (is_string($asked) && preg_match('/^[0-9a-f-]{36}$/i', $asked)) {
            return self::for($tenantId, $asked);
        }
        $industry = $request?->query('industry');
        if (is_string($industry) && preg_match('/^[0-9a-f-]{36}$/i', $industry)) { // the financial reports' industry filter
            return self::for($tenantId, null, $industry);
        }
        if ($branch = BranchContext::selected()) {
            return self::for($tenantId, $branch);
        }

        return self::for($tenantId, null, IndustryContext::selected());
    }
}

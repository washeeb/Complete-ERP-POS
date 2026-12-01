<?php

namespace App\Domain\Pos;

use App\Domain\Branding\Branding;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\DisplayImage;
use App\Models\Tenant;
use App\Security\Authorizer;

/**
 * The customer screen's pictures (owner 2026-11-29): promotion slides between sales and the mobile money merchant QR
 * code at payment, for one branch or for every branch. Whoever may change a branch's till settings manages them
 * (pos.settings: at that branch, or anywhere for every branch). Images are cleaned and resized like the brand's.
 */
final class DisplayImages
{
    public const MAX_SLIDES = 12;

    public const MAX_UPLOAD_BYTES = 6 * 1024 * 1024;

    public const MAX_STORED_BYTES = 900 * 1024;

    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    /** May this person manage the pictures of that branch (null: every branch)? */
    public function allowed(Actor $actor, ?Branch $branch): bool
    {
        return $actor->user !== null && ($branch ? $this->authz->allows($actor->user, 'pos.settings', $branch) : $this->authz->allowsAnywhere($actor->user, 'pos.settings'));
    }

    private function require(Actor $actor, ?Branch $branch): void
    {
        if (! $this->allowed($actor, $branch)) {
            throw new AccessDenied('Changing the customer screen needs the right to change the till settings'.($branch ? " at {$branch->name}." : ' of every branch.'));
        }
    }

    /** The pictures set for one branch (null: those for every branch), slides in order. */
    public function of(?string $branchId): array
    {
        $rows = DisplayImage::where('branch_id', $branchId)->where('bytes', '>', 0)->orderBy('kind')->orderBy('sort')->orderBy('created_at')
            ->get(['id', 'kind', 'caption', 'sort', 'is_active', 'mime', 'width', 'height', 'bytes', 'sha256', 'tenant_id']);

        return ['slides' => $rows->where('kind', 'slide')->values()->map(fn ($r) => $this->row($r))->all(),
            'momo_qr' => ($qr = $rows->firstWhere('kind', 'momo_qr')) ? $this->row($qr) : null];
    }

    /** What a branch's tills show: its own slides and those for every branch; its own QR code, else the one for every branch. */
    public function forTill(Branch $branch): array
    {
        $rows = DisplayImage::where('tenant_id', $branch->tenant_id)->where('bytes', '>', 0)->where('is_active', true)
            ->where(fn ($q) => $q->where('branch_id', $branch->id)->orWhereNull('branch_id'))
            ->orderByRaw('branch_id is null')->orderBy('sort')->orderBy('created_at')->get(['id', 'kind', 'caption', 'sha256', 'tenant_id', 'branch_id']);
        $qr = $rows->where('kind', 'momo_qr')->first();

        return ['slides' => $rows->where('kind', 'slide')->values()->map(fn ($r) => ['url' => $this->url($r), 'caption' => $r->caption])->all(),
            'momo_qr' => $qr ? ['url' => $this->url($qr), 'caption' => $qr->caption] : null, 'slide_seconds' => 8];
    }

    public function upload(Actor $actor, string $kind, string $path, ?Branch $branch, ?string $caption): DisplayImage
    {
        $this->require($actor, $branch);
        if (! isset(DisplayImage::KINDS[$kind])) {
            throw new DomainException('Unknown kind of picture.');
        }
        $bytes = @file_get_contents($path);
        if ($bytes === false || $bytes === '') {
            throw new DomainException('The file could not be read.');
        }
        if (strlen($bytes) > self::MAX_UPLOAD_BYTES) {
            throw new DomainException('The picture is larger than 6 MB. Save it smaller (1920 pixels wide is plenty).');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw new DomainException('Use a JPEG, PNG or WebP picture.');
        }
        [$data, $mime, $w, $h] = Branding::reencode($bytes, $kind === 'slide' ? 'slide' : 'qr');
        if (strlen($data) > self::MAX_STORED_BYTES) {
            throw new DomainException('The picture is still too large after resizing. Use a simpler one.');
        }
        if ($kind === 'slide' && DisplayImage::where('branch_id', $branch?->id)->where('kind', 'slide')->where('bytes', '>', 0)->count() >= self::MAX_SLIDES) {
            throw new DomainException('A customer screen shows at most '.self::MAX_SLIDES.' slides. Remove one first.');
        }

        return $this->recorder->transaction(function () use ($actor, $kind, $branch, $caption, $data, $mime, $w, $h) {
            // One QR code per branch (and one for every branch): a new one replaces it.
            $image = $kind === 'momo_qr' ? (DisplayImage::where('branch_id', $branch?->id)->where('kind', 'momo_qr')->first() ?? new DisplayImage) : new DisplayImage;
            $image->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $branch?->id, 'kind' => $kind, 'caption' => mb_substr(trim((string) $caption), 0, 160) ?: null,
                'sort' => $image->exists ? $image->sort : (int) DisplayImage::where('branch_id', $branch?->id)->where('kind', $kind)->max('sort') + 1,
                'is_active' => true, 'mime' => $mime, 'data' => base64_encode($data), 'width' => $w, 'height' => $h, 'bytes' => strlen($data), 'sha256' => hash('sha256', $data)]);

            return $this->recorder->save($actor, $image, $image->exists ? 'display.image_replaced' : 'display.image_added', DisplayImage::KINDS[$kind].($branch ? " · {$branch->name}" : ' · every branch'), $branch?->id);
        });
    }

    /** Caption, shown or hidden, or moved up/down among the slides. */
    public function change(Actor $actor, DisplayImage $image, array $data): DisplayImage
    {
        $branch = $image->branch_id ? Branch::find($image->branch_id) : null;
        $this->require($actor, $branch);

        return $this->recorder->transaction(function () use ($actor, $image, $data, $branch) {
            if (array_key_exists('caption', $data)) {
                $image->caption = mb_substr(trim((string) $data['caption']), 0, 160) ?: null;
            }
            if (array_key_exists('is_active', $data)) {
                $image->is_active = (bool) $data['is_active'];
            }
            if (in_array($data['move'] ?? null, ['up', 'down'], true)) {
                $list = DisplayImage::where('branch_id', $image->branch_id)->where('kind', 'slide')->where('bytes', '>', 0)->orderBy('sort')->orderBy('created_at')->get()->values();
                $i = $list->search(fn ($x) => $x->id === $image->id);
                $j = $data['move'] === 'up' ? $i - 1 : $i + 1;
                if ($i !== false && isset($list[$j])) {
                    $order = $list->all();
                    [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
                    foreach (array_values($order) as $n => $row) {
                        if ($row->sort !== $n + 1) {
                            $row->sort = $n + 1;
                            $this->recorder->save($actor, $row, 'display.image_moved', null, $branch?->id);
                        }
                    }
                    $image->refresh();
                }
            }

            return $image->isDirty() ? $this->recorder->save($actor, $image, 'display.image_changed', null, $branch?->id) : $image;
        });
    }

    /** Emptied rather than deleted, so the removal reaches branch servers like any other change. */
    public function remove(Actor $actor, DisplayImage $image): void
    {
        $branch = $image->branch_id ? Branch::find($image->branch_id) : null;
        $this->require($actor, $branch);
        $image->forceFill(['data' => '', 'bytes' => 0, 'width' => 0, 'height' => 0, 'is_active' => false, 'sha256' => hash('sha256', '')]);
        $this->recorder->transaction(fn () => $this->recorder->save($actor, $image, 'display.image_removed', DisplayImage::KINDS[$image->kind] ?? null, $branch?->id));
    }

    private function url(DisplayImage $r): string
    {
        $slug = Tenant::whereKey($r->tenant_id)->value('slug');

        return url("/display/{$slug}/{$r->id}?v=".substr($r->sha256, 0, 12));
    }

    private function row(DisplayImage $r): array
    {
        return ['id' => $r->id, 'kind' => $r->kind, 'caption' => $r->caption, 'active' => (bool) $r->is_active, 'url' => $this->url($r),
            'about' => ($r->mime === 'image/png' ? 'PNG' : 'JPEG').' · '.$r->width.'×'.$r->height.' · '.number_format($r->bytes / 1024).' KB'];
    }
}

<?php

namespace App\Domain\Licensing\Vendor;

use App\Domain\Messaging\Gateways;
use App\Domain\Support\Actor;
use App\Domain\Support\AuditLog;
use App\Domain\Support\DomainException;
use App\Models\Vendor\VendorInvoice;
use App\Models\Vendor\VendorLicense;
use App\Models\Vendor\VendorMessageCredit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SyncLytics SMS and WhatsApp credit (licence server only; owner 2026-12-13: an option beside the client's own
 * provider account). Credit comes in bundles on a paid invoice, recorded in SES Licensing; a client's installation
 * sends through SyncLytics' provider accounts here, and each message that goes is charged (SMS by parts, WhatsApp by
 * message). A batch that needs more than is left is refused whole, before anything is sent.
 *
 * The installation proves itself with its licence, its installation id and a relay token this server hands it in
 * the signed check-in answer (only to the installation the licence belongs to).
 */
final class MessageCredit
{
    public const MAX_BATCH = 100;

    public function __construct(private readonly AuditLog $audit) {}

    public static function enabled(): bool
    {
        return (bool) config('license.server.enabled') && (bool) config('license.messages.enabled');
    }

    /** @return array{sms: int, whatsapp: int} */
    public static function balance(string $licenseId): array
    {
        $sum = fn (string $table) => DB::table($table)->where('license_id', $licenseId)->groupBy('channel')->selectRaw('channel, sum(units) as total')->pluck('total', 'channel');
        [$in, $out] = [$sum('vendor_message_credits'), $sum('vendor_message_sends')];

        return ['sms' => (int) ($in['sms'] ?? 0) - (int) ($out['sms'] ?? 0), 'whatsapp' => (int) ($in['whatsapp'] ?? 0) - (int) ($out['whatsapp'] ?? 0)];
    }

    /** Balances of every licence that ever had credit, for the SES Licensing app. @return array<string, array{sms: int, whatsapp: int}> */
    public static function balances(): array
    {
        return DB::table('vendor_message_credits')->distinct()->pluck('license_id')->mapWithKeys(fn ($id) => [$id => self::balance($id)])->all();
    }

    /**
     * Credit added in SES Licensing. Bought credit names a paid invoice of the licence's customer (one top-up per
     * invoice and channel); credit given free, or taken back, needs a note. Credit is never taken below nothing.
     */
    public function add(Actor $actor, string $id, array $d): VendorMessageCredit
    {
        return DB::transaction(function () use ($actor, $id, $d) {
            $lic = VendorLicense::whereKey($d['license_id'] ?? '')->lockForUpdate()->first();
            if (! $lic) {
                throw new DomainException('That licence is not on the server.');
            }
            $units = (int) $d['units'];
            $channel = (string) $d['channel'];
            $note = trim((string) ($d['note'] ?? '')) ?: null;
            $invoice = filled($d['invoice_id'] ?? null) ? VendorInvoice::whereKey($d['invoice_id'])->first() : null;
            if (filled($d['invoice_id'] ?? null)) {
                if (! $invoice || $invoice->customer_id !== $lic->customer_id) {
                    throw new DomainException('That invoice is not this client\'s.');
                }
                if ($invoice->status !== 'paid') {
                    throw new DomainException('Credit is added once the invoice is paid in full.');
                }
                if ($units < 0 || VendorMessageCredit::query()->where('invoice_id', $invoice->id)->where('channel', $channel)->exists()) {
                    throw new DomainException('That invoice\'s credit was already added.');
                }
            } elseif ($note === null) {
                throw new DomainException('Say why: credit without a paid invoice (given free, or taken back) needs a note.');
            }
            if ($units < 0 && self::balance($lic->id)[$channel] + $units < 0) {
                throw new DomainException('Only '.self::balance($lic->id)[$channel].' is left to take back.');
            }
            $c = VendorMessageCredit::create(['id' => $id, 'license_id' => $lic->id, 'channel' => $channel, 'units' => $units, 'invoice_id' => $invoice?->id,
                'note' => $note ? mb_substr($note, 0, 255) : null, 'recorded_by' => mb_substr((string) ($d['recorded_by'] ?? $actor->name), 0, 255)]);
            $this->audit->record($actor, $units > 0 ? 'vendor.message_credit.added' : 'vendor.message_credit.taken_back', $c, ['units' => [null, $units]], $note);

            return $c;
        });
    }

    /**
     * What a check-in answer carries for an active licence that has (or had) credit: the relay token, the balances and
     * the approved SMS sender name. Nothing when this server does not sell credit.
     *
     * @return ?array{token: string, sms: int, whatsapp: int, sender: string}
     */
    public static function grant(string $licenseId): ?array
    {
        if (! self::enabled() || ! DB::table('vendor_message_credits')->where('license_id', $licenseId)->exists()) {
            return null;
        }
        $lic = VendorLicense::query()->findOrFail($licenseId);
        if (! $lic->message_token) {
            $lic->forceFill(['message_token' => Str::random(48)])->saveQuietly(); // not a synced field: no version change
        }

        return ['token' => $lic->message_token, 'sender' => $lic->message_sender ?: (string) config('license.messages.sms_sender')] + self::balance($lic->id);
    }

    /** The installation behind a relay request, or a refusal. */
    public static function authorise(array $r): VendorLicense
    {
        $lic = self::enabled() ? VendorLicense::query()->find($r['license_id']) : null;
        if (! $lic || $lic->revoked_at || $lic->installation_id !== $r['installation_id'] || ! $lic->message_token
            || ! hash_equals((string) $lic->message_token, (string) $r['token']) || in_array($lic->status(), ['expired', 'replaced'], true)) {
            throw new DomainException('SyncLytics message credit is not open to this installation.');
        }

        return $lic;
    }

    /**
     * Sends a batch for an installation: SMS with the approved sender name (or SyncLytics'), WhatsApp with
     * SyncLytics' template naming the client. Each message is answered by itself; only those that went are charged.
     *
     * @param  list<array{to: string, text: string}>  $messages
     * @return array{results: list<array{ok: bool, ref: ?string, error: ?string}>, sms: int, whatsapp: int}
     */
    public function send(VendorLicense $lic, string $channel, array $messages, ?string $sender): array
    {
        $cfg = (array) config('license.messages');
        if ($channel === 'sms' ? ! ($cfg['sms_provider'] ?? null) : empty($cfg['whatsapp']['phone_number_id'])) {
            throw new DomainException('SyncLytics '.VendorMessageCredit::CHANNELS[$channel].' is not set up on the licence server yet.');
        }
        $units = array_map(fn ($m) => $channel === 'sms' ? self::parts((string) $m['text']) : 1, $messages);

        // The licence row is the lock: two batches from one client cannot both spend the last credit.
        return DB::transaction(function () use ($lic, $channel, $messages, $sender, $cfg, $units) {
            VendorLicense::whereKey($lic->id)->lockForUpdate()->first();
            $left = self::balance($lic->id)[$channel];
            if (array_sum($units) > $left) {
                throw new DomainException('Not enough SyncLytics '.VendorMessageCredit::CHANNELS[$channel].' credit: '.array_sum($units).' needed, '.$left.' left.');
            }
            $from = $sender !== null && $lic->message_sender && strcasecmp($sender, $lic->message_sender) === 0 ? $lic->message_sender : (string) $cfg['sms_sender'];
            $results = [];
            $charged = 0;
            foreach ($messages as $i => $m) {
                try {
                    $ref = $channel === 'sms'
                        ? Gateways::sms((string) $cfg['sms_provider'], (array) $cfg['sms_keys'], $from, (string) $m['to'], (string) $m['text'], null)
                        : Gateways::whatsapp((array) $cfg['whatsapp'], (string) $m['to'], (string) $cfg['whatsapp_template'], (string) $cfg['whatsapp_language'],
                            [mb_substr((string) $lic->customer, 0, 60), self::oneLine((string) $m['text'])]);
                    $results[] = ['ok' => true, 'ref' => $ref ?: null, 'error' => null];
                    $charged += $units[$i];
                } catch (DomainException $e) {
                    $results[] = ['ok' => false, 'ref' => null, 'error' => mb_substr($e->getMessage(), 0, 200)];
                }
            }
            DB::table('vendor_message_sends')->insert(['id' => (string) Str::uuid7(), 'license_id' => $lic->id, 'channel' => $channel, 'messages' => count($messages),
                'sent' => count(array_filter($results, fn ($r) => $r['ok'])), 'units' => $charged, 'error' => null, 'created_at' => now()]);

            return ['results' => $results] + self::balance($lic->id);
        });
    }

    /** SMS parts: 160 plain characters (153 each when split), or 70 (67) when a character is outside the GSM alphabet. */
    public static function parts(string $text): int
    {
        $gsm = preg_match('/^[\x{0040}\x{00A3}\x{0024}\x{00A5}\x{00E8}\x{00E9}\x{00F9}\x{00EC}\x{00F2}\x{00C7}\n\x{00D8}\x{00F8}\r\x{00C5}\x{00E5}\x{0394}_\x{03A6}\x{0393}\x{039B}\x{03A9}\x{03A0}\x{03A8}\x{03A3}\x{0398}\x{039E}\x{00C6}\x{00E6}\x{00DF}\x{00C9} !"#\x{00A4}%&\'()*+,\-.\/0-9:;<=>?\x{00A1}A-Z\x{00C4}\x{00D6}\x{00D1}\x{00DC}\x{00A7}\x{00BF}a-z\x{00E4}\x{00F6}\x{00F1}\x{00FC}\x{00E0}^{}\\\\\[~\]|\x{20AC}]*$/u', $text) === 1;
        $length = $gsm ? mb_strlen($text) + preg_match_all('/[\^{}\\\\\[~\]|\x{20AC}]/u', $text) : mb_strlen($text);
        [$one, $many] = $gsm ? [160, 153] : [70, 67];

        return $length <= $one ? 1 : (int) ceil($length / $many);
    }

    /** WhatsApp refuses new lines, tabs and long runs of spaces in a template's blank. */
    private static function oneLine(string $text): string
    {
        return mb_substr((string) preg_replace('/ {4,}/', '   ', (string) preg_replace('/\s*[\r\n\t]+\s*/', ' · ', trim($text))), 0, 1000);
    }
}

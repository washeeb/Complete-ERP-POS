<?php

namespace App\Domain\Messaging;

use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\MessageTemplate;
use App\Models\Tenant;

/**
 * Message wording, editable under Messaging → Templates. Defaults are added for every company (missing rows only, so
 * edits are never overwritten). Placeholders in {braces} are filled in when a message goes out; unknown ones stay.
 * Messages to customers that the business may not want sent automatically start switched off.
 */
final class Templates
{
    /** key => [label, placeholders, [channel => [subject, body, active, whatsapp template]]] */
    public const DEFAULTS = [
        'receipt' => ['Receipt (sent from the till on request)', '{company} {branch} {receipt_no} {date} {total} {items} {lines}', [
            'sms' => [null, 'Thank you for shopping at {company} {branch}. Receipt {receipt_no} of {date}: items: {items}, total {total}.', true, null],
            'whatsapp' => [null, 'Thank you for shopping at {company}. Receipt {receipt_no}, total {total}.', true, 'receipt'],
            'email' => ['Your receipt {receipt_no} from {company}', "Thank you for shopping at {company} {branch}.\n\nReceipt {receipt_no} — {date}\n\n{lines}\n\nTotal: {total}", true, null],
        ]],
        'reservation_booked' => ['Table booking confirmed', '{who} {party_size} {when} {number} {call}', [
            'sms' => [null, '{who}: table for {party_size} booked for {when} (booking {number}).{call}', true, null],
            'whatsapp' => [null, '{who}: table for {party_size} booked for {when} (booking {number}).', true, 'booking_confirmed'],
        ]],
        'reservation_reminder' => ['Table booking reminder', '{who} {party_size} {time} {number}', [
            'sms' => [null, '{who}: reminder of your table for {party_size} today at {time} (booking {number}).', true, null],
            'whatsapp' => [null, '{who}: reminder of your table for {party_size} today at {time} (booking {number}).', true, 'booking_reminder'],
        ]],
        'appointment_booked' => ['Appointment confirmed', '{who} {service} {when} {number} {call}', [
            'sms' => [null, '{who}: {service} booked for {when} ({number}).{call}', true, null],
            'whatsapp' => [null, '{who}: {service} booked for {when} ({number}).', true, 'appointment_confirmed'],
        ]],
        'appointment_reminder' => ['Appointment reminder', '{who} {service} {time} {number}', [
            'sms' => [null, '{who}: reminder of your {service} appointment today at {time} ({number}).', true, null],
            'whatsapp' => [null, '{who}: reminder of your {service} appointment today at {time} ({number}).', true, 'appointment_reminder'],
        ]],
        'invoice_issued' => ['Invoice sent to the customer', '{company} {customer} {number} {total} {due_on}', [
            'email' => ['Invoice {number} from {company}', "Dear {customer},\n\nPlease find our invoice {number} for {total}, due on {due_on}.\n\nThank you for your business.\n{company}", false, null],
            'sms' => [null, '{company}: invoice {number} for {total} is due on {due_on}. Thank you.', false, null],
        ]],
        'payment_received' => ['Payment received from a customer', '{company} {customer} {amount} {number} {balance}', [
            'sms' => [null, '{company}: we received {amount} ({number}). Balance now {balance}. Thank you.', false, null],
            'email' => ['Payment received — {number}', "Dear {customer},\n\nWe received {amount} ({number}). Your balance is now {balance}.\n\nThank you.\n{company}", false, null],
        ]],
        'refill_reminder' => ['Refill reminder to a customer', '{customer} {company} {branch} {phone} {medicines} {runs_out}', [
            'whatsapp' => [null, 'Hello {customer}, your {medicines} from {company} should run out around {runs_out}. We have it ready for you at {branch}. Call {phone} to reserve.', true, 'refill_reminder'],
            'sms' => [null, '{customer}: your {medicines} runs out around {runs_out}. Refill at {company} {branch}. Tel {phone}', true, null],
        ]],
        'daily_summary' => ['Daily summary of the business', '{company} {date} {sales} {text}', [
            'email' => ['{company} — {date}', "{text}\n\nThe same summary is on the bell in the back office. Change it under Setup → Settings → Daily summary.", true, null],
            'whatsapp' => [null, '{company}, {date}: sales {sales}. The full summary is in the back office and your e-mail.', true, 'daily_summary'],
        ]],
        'payment_alert' => ['Payment alert (mobile money / card)', '{company} {method} {amount} {receipt_no} {branch} {till} {cashier} {reference} {time}', [
            'whatsapp' => [null, '{company}: {method} payment of {amount} at {branch} ({till}), receipt {receipt_no}, {time}. Ref {reference}.', true, 'payment_alert'],
            'sms' => [null, '{company}: {method} {amount} at {branch} {till}, receipt {receipt_no}, {time}. Ref {reference}.', true, null],
            'email' => ['{method} payment of {amount} — {receipt_no}', "{method} payment of {amount}\n\nReceipt {receipt_no}, {branch} ({till}), {time}\nCashier: {cashier}\nReference: {reference}\n\n{company}", true, null],
        ]],
        'payment_summary' => ['Daily mobile money and card summary', '{company} {date} {total} {count} {lines}', [
            'whatsapp' => [null, '{company}: mobile money and card on {date}: {total}; payments: {count}.', true, 'payment_summary'],
            'sms' => [null, '{company} {date}: MoMo and card {total}; payments: {count}. {lines}', true, null],
            'email' => ['Mobile money and card on {date}: {total}', "Mobile money and card payments on {date}: {total}; payments: {count}.\n\n{lines}\n\n{company}", true, null],
        ]],
        'signin_code' => ['Sign-in code (back office)', '{code} {company} {minutes}', [
            'whatsapp' => [null, '{code} is your sign-in code for {company}. It works for {minutes} minutes. Do not share it.', true, 'signin_code'],
            'email' => ['Your sign-in code for {company}', "Your sign-in code is {code}.\n\nIt works once, for {minutes} minutes. If you did not try to sign in, tell your administrator.\n\n{company}", true, null],
        ]],
        'password_reset_code' => ['Code to choose a new password (back office)', '{code} {company} {minutes}', [
            'sms' => [null, '{code} is your code to choose a new {company} password. It works for {minutes} minutes. Do not share it.', true, null],
            'whatsapp' => [null, '{code} is your sign-in code for {company}. It works for {minutes} minutes. Do not share it.', true, 'signin_code'],
            'email' => ['Choose a new password for {company}', "Your code to choose a new password is {code}.\n\nIt works once, for {minutes} minutes. If you did not ask for it, someone typed your username: tell your administrator.\n\n{company}", true, null],
        ]],
        'signin_username' => ['Your username (back office)', '{company} {name} {username} {link}', [
            'sms' => [null, '{company}: your username is {username}. Sign in at {link}', true, null],
            'whatsapp' => [null, 'Hello {name}, your {company} username is {username}. Sign in at {link}', true, 'signin_username'],
            'email' => ['Your username for {company}', "Hello {name},\n\nYour username is {username}. Sign in at {link}\n\nIf you did not ask for it, you can ignore this message.\n\n{company}", true, null],
        ]],
        'payslip' => ['Payslip sent to a member of staff', '{company} {name} {month} {password_hint} {how}', [
            'email' => ['Your payslip for {month}', "Hello {name},\n\nYour payslip for {month} is attached. It is locked: open it with {password_hint}.\n\nIf anything on it looks wrong, speak to HR.\n\n{company}", true, null],
            'whatsapp' => [null, 'Hello {name}, your payslip for {month} from {company} is ready. {how}', true, 'payslip_ready'],
            'sms' => [null, '{company}: hello {name}, your payslip for {month} is ready. {how}', true, null],
        ]],
        'purchase_order' => ['Purchase order sent to a supplier', '{company} {supplier} {number} {total} {deliver_by} {note} {link}', [
            'email' => ['Purchase order {number} from {company}', "Dear {supplier},\n\nPlease find attached our purchase order {number} for {total}.{deliver_by}\n\n{note}\n\nPlease quote {number} on your delivery note and invoice, and deliver only the items and quantities on the order.\n\nThank you.\n{company}", true, null],
            'whatsapp' => [null, '{company}: purchase order {number} for {total}. Download it here: {link}', true, 'purchase_order'],
        ]],
        'statement' => ['Customer statement', '{company} {customer} {period} {balance} {overdue} {notes} {link}', [
            'sms' => [null, '{company}: your statement for {period}. Balance {balance}.{overdue} {link}', true, null],
            'whatsapp' => [null, '{company}: your statement for {period}. Balance {balance}.{overdue}{notes} Open it here: {link}', true, 'statement_ready'],
            'email' => ['Your statement from {company}, {period}', "Dear {customer},\n\nYour statement for {period} is ready: {link}\n\nBalance: {balance}.{overdue}{notes}\n\nThank you for your business.\n{company}", true, null],
        ]],
        'trade_portal_code' => ['Trade portal sign-in code', '{code} {company} {minutes}', [
            'sms' => [null, '{code} is your {company} trade portal code. It works for {minutes} minutes. Do not share it.', true, null],
            'whatsapp' => [null, '{code} is your sign-in code for {company}. It works for {minutes} minutes. Do not share it.', true, 'signin_code'],
            'email' => ['Your {company} trade portal code', "Your sign-in code is {code}.\n\nIt works once, for {minutes} minutes. If you did not ask for it, you can ignore this message.\n\n{company}", true, null],
        ]],
        'trade_portal_invite' => ['Trade portal invitation', '{company} {name} {customer} {link}', [
            'sms' => [null, '{company}: order for {customer} online at your prices, follow deliveries and pay. Sign in with your phone: {link}', true, null],
            'whatsapp' => [null, 'Hello {name}, you can now order for {customer} online from {company}: your prices, deliveries, statement and payments. Sign in with this number: {link}', true, 'trade_portal_invite'],
            'email' => ['Order from {company} online', "Hello {name},\n\nYou can now order for {customer} online: at your prices, with your deliveries, statement and payments in one place.\n\nOpen {link} and sign in with this e-mail address: we send you a code each time, no password needed.\n\n{company}", true, null],
        ]],
        'trade_portal_order' => ['Trade portal order received', '{company} {customer} {number} {total} {status} {link}', [
            'sms' => [null, '{company}: we have your order {number} for {total}. {status} {link}', true, null],
            'whatsapp' => [null, '{company}: we have your order {number} for {total}. {status} Follow it here: {link}', true, 'trade_order_received'],
            'email' => ['Your order {number} with {company}', "Dear {customer},\n\nWe have your order {number} for {total}.\n\n{status}\n\nFollow it here: {link}\n\nThank you.\n{company}", true, null],
        ]],
        'rfq_invite' => ['Request for quotation to a supplier', '{company} {supplier} {number} {title} {lines} {closes} {note} {link}', [
            'email' => ['Request for quotation {number} from {company}', "Dear {supplier},\n\nPlease quote your best prices for {title} (items: {lines}), before VAT, with your delivery time and credit terms.\n\nOpen this link to see the list and enter your prices: {link}\n\nQuotes close on {closes}. Quotes are sealed: no one sees them before then.\n\n{note}\n\nThank you.\n{company}", true, null],
            'whatsapp' => [null, '{company}: request for quotation {number}, {title} (items: {lines}). Enter your prices here before {closes}: {link}', true, 'rfq_invite'],
        ]],
        'supplier_portal' => ['Supplier portal link', '{company} {supplier} {link}', [
            'email' => ['Your supplier page at {company}', "Dear {supplier},\n\nThis is your own page at {company}: {link}\n\nOn it you can quote on our requests, confirm our purchase orders with a delivery date, tell us when goods are on the way, send invoices, and see what is due and what we have paid.\n\nKeep the link private: anyone who has it can see your page.\n\n{company}", true, null],
            'whatsapp' => [null, '{company}: your supplier page (orders, invoices, payments). Keep this link private: {link}', true, 'supplier_portal'],
        ]],
        'scheduled_report' => ['Scheduled report', '{company} {report} {period} {rows}', [
            'email' => ['{report} — {period}', "Attached: {report} for {period} (rows: {rows}).\n\nSent automatically by {company}'s business system. Change the schedule under Reports.", true, null],
            'whatsapp' => [null, '{company}: {report} for {period} is ready (rows: {rows}). It was e-mailed to the recipients.', true, 'report_ready'],
        ]],
        'delivery_out' => ['Delivery on its way (code and tracking link)', '{company} {branch} {customer} {number} {rider} {code} {link} {phone}', [
            'whatsapp' => [null, '{company}: your order {number} is on its way with {rider}. Your delivery code is {code}; give it to the rider only when you have your goods. Follow it here: {link}', true, 'delivery_out'],
            'sms' => [null, '{company}: {number} is on its way. Code {code}, give it only when you have your goods. {link}', true, null],
        ]],
        'delivery_done' => ['Delivered', '{company} {branch} {customer} {number} {received_by} {phone}', [
            'whatsapp' => [null, '{company}: order {number} was delivered to {received_by}. Thank you. Not you? Call {phone}.', false, 'delivery_done'],
            'sms' => [null, '{company}: order {number} was delivered to {received_by}. Not you? Call {phone}.', false, null],
        ]],
        'delivery_failed' => ['Delivery could not be made', '{company} {branch} {customer} {number} {reason} {phone}', [
            'whatsapp' => [null, '{company}: we could not deliver order {number} ({reason}). Call {phone} to choose another time.', false, 'delivery_failed'],
            'sms' => [null, '{company}: we could not deliver order {number} ({reason}). Call {phone} to choose another time.', false, null],
        ]],
        'iot_alarm' => ['Sensor alarm to staff on duty', '{sensor} {problem} {value} {since} {number}', [
            'whatsapp' => [null, 'ALARM {number}: {problem} — {sensor} {value}, since {since}. Check it and acknowledge in ZionEX.', true, 'sensor_alarm'],
            'sms' => [null, 'ALARM {number}: {problem} - {sensor} {value}, since {since}. Check and acknowledge in ZionEX.', true, null],
        ]],
    ];

    public function __construct(private readonly Recorder $recorder) {}

    /** Add the default wording a company does not have yet. */
    public static function seed(Tenant $tenant): int
    {
        $n = 0;
        foreach (self::DEFAULTS as $key => [, , $channels]) {
            foreach ($channels as $channel => [$subject, $body, $active, $wa]) {
                $exists = MessageTemplate::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('key', $key)->where('channel', $channel)->exists();
                if (! $exists) {
                    (new MessageTemplate)->forceFill(['tenant_id' => $tenant->id, 'key' => $key, 'channel' => $channel, 'subject' => $subject, 'body' => $body,
                        'is_active' => $active, 'whatsapp_template' => $wa, 'whatsapp_language' => $wa ? 'en' : null])->save();
                    $n++;
                }
            }
        }

        return $n;
    }

    public static function find(string $tenantId, string $key, string $channel): ?MessageTemplate
    {
        return MessageTemplate::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('key', $key)->where('channel', $channel)->first();
    }

    /** @return array{0: ?string, 1: string, 2: list<string>} subject, body, WhatsApp parameters (placeholder values in order of appearance) */
    public static function render(MessageTemplate $t, array $vars): array
    {
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{'.$k.'}'] = (string) $v;
        }
        preg_match_all('/\{(\w+)\}/', $t->body, $m);
        $params = array_values(array_map(fn ($k) => (string) ($vars[$k] ?? ''), array_unique($m[1])));

        return [$t->subject === null ? null : strtr($t->subject, $map), strtr($t->body, $map), $params];
    }

    /** Change the wording (or switch a message on or off). */
    public function save(Actor $actor, MessageTemplate $t, array $data): MessageTemplate
    {
        $t->fill(array_intersect_key($data, array_flip(['subject', 'body', 'is_active', 'whatsapp_template', 'whatsapp_language'])));
        if (trim((string) $t->body) === '' || ($t->channel === 'email' && trim((string) $t->subject) === '')) {
            throw new DomainException('A message needs its text (and an e-mail its subject).');
        }
        if ($t->channel === 'sms' && mb_strlen($t->body) > 480) {
            throw new DomainException('Keep SMS text under 480 characters (3 SMS).');
        }
        if ($t->channel === 'whatsapp' && $t->is_active && trim((string) $t->whatsapp_template) === '') {
            throw new DomainException('WhatsApp messages need the name of the template approved by Meta.');
        }

        return $this->recorder->save($actor, $t, 'message_template.updated');
    }
}

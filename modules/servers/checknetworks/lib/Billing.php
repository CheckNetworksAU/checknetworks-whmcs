<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * Usage and one-off charges onto the customer's WHMCS invoice, priced in
 * WHMCS: our charge for each, at the wholesaler's markup, as a billable item
 * on the client's next invoice. End-user billing stays off with us, so we
 * build no invoice of our own for the customer and nothing is charged twice.
 *
 * - Usage: each service's calls, SMS and fax for a closed calendar month,
 *   from GET /usage/summary (our charge), once the month is no longer
 *   provisional. A later correction to a billed month is billed as the
 *   difference, once.
 * - One-off charges: setup, early termination, appointment and port fees and
 *   the like, from GET /account/charges, as they are raised.
 *
 * Every line is recorded against its key in mod_checknetworks_charges
 * before the billable item is made, so a line is never added twice.
 */
final class Billing
{
    public const USAGE_MARKUP = 'usage_markup_pct';
    public const CHARGE_MARKUP = 'charge_markup_pct';
    /** @var array<int, int> service id => client id */
    private array $clients = [];
    public function __construct(private readonly \WHMCS\Module\Server\Checknetworks\Api $api, private readonly \WHMCS\Module\Server\Checknetworks\Store $store, private readonly \WHMCS\Module\Server\Checknetworks\Whmcs $whmcs)
    {
    }
    /**
     * @return array{usage: int, charges: int}
     */
    public function sync(?\DateTimeImmutable $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');
        $usage = 0;
        // The last two closed months: a month stays provisional for a few
        // days while late calls arrive and are rated.
        foreach ([2, 1] as $back) {
            $from = $today->modify('first day of this month')->modify('-' . $back . ' month');
            $usage += $this->usageFor($from, $from->modify('last day of this month'));
        }
        return ['usage' => $usage, 'charges' => $this->charges($today)];
    }
    private function usageFor(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        $billed = 0;
        $markup = $this->markup(self::USAGE_MARKUP);
        $page = 1;
        do {
            $body = $this->api->get('/usage/summary', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'serviceType' => 'trunk,residential_line,number,sms_sender,fax_plan', 'page' => $page, 'perPage' => 200]);
            foreach (is_array($body['results'] ?? null) ? $body['results'] : [] as $row) {
                if (!is_array($row) || ($row['provisional'] ?? \true) === \true) {
                    continue;
                }
                $serviceId = self::serviceId($row['externalRef'] ?? null);
                if ($serviceId === null) {
                    continue;
                }
                $base = 'usage:' . $row['serviceType'] . ':' . ($row['serviceRef'] ?? '') . ':' . $from->format('Y-m');
                $total = (float) ($row['totalChargeExGst'] ?? 0);
                $owed = round($total - (float) $this->store->billedSoFar($base), 2);
                if (abs($owed) < 0.005) {
                    continue;
                }
                $key = $base . ($this->store->billedSoFar($base) === '0.00' ? '' : ':' . ($row['lastChangedAt'] ?? 'correction'));
                $what = self::usageWords($row);
                $description = 'Usage ' . $from->format('F Y') . ($what !== '' ? ': ' . $what : '') . ($key !== $base ? ' (correction)' : '');
                if ($this->bill($key, $serviceId, number_format($owed, 2, '.', ''), $description, $markup)) {
                    $billed++;
                }
            }
            $more = ($body['page'] ?? $page) * ($body['perPage'] ?? 200) < ($body['total'] ?? 0);
            $page++;
        } while ($more);
        return $billed;
    }
    private function charges(\DateTimeImmutable $today): int
    {
        $billed = 0;
        $markup = $this->markup(self::CHARGE_MARKUP);
        $page = 1;
        do {
            $body = $this->api->get('/account/charges', ['raisedFrom' => $today->modify('-62 days')->format('Y-m-d'), 'page' => $page, 'perPage' => 200]);
            foreach (is_array($body['results'] ?? null) ? $body['results'] : [] as $charge) {
                if (!is_array($charge) || ($charge['status'] ?? '') === 'cancelled') {
                    continue;
                }
                $serviceId = self::serviceId($charge['externalRef'] ?? null);
                if ($serviceId === null || !isset($charge['id'])) {
                    continue;
                }
                if ($this->bill('charge:' . $charge['id'], $serviceId, (string) ($charge['amountExGst'] ?? '0'), (string) ($charge['description'] ?? 'Charge'), $markup)) {
                    $billed++;
                }
            }
            $more = ($body['page'] ?? $page) * ($body['perPage'] ?? 200) < ($body['total'] ?? 0);
            $page++;
        } while ($more);
        return $billed;
    }
    /**
     * Makes one billable item, once. $ourCharge is our charge ex GST; the
     * customer's price is it with the markup.
     */
    private function bill(string $key, int $serviceId, string $ourCharge, string $description, float $markup): bool
    {
        if ($this->store->link($serviceId) === null) {
            return \false;
        }
        $clientId = $this->clientFor($serviceId);
        if ($clientId === 0) {
            return \false;
        }
        if (!$this->store->claimCharge($key, $serviceId, $ourCharge)) {
            return \false;
        }
        $amount = round((float) $ourCharge * (1 + $markup / 100), 2);
        $result = $this->whmcs->api('AddBillableItem', ['clientid' => $clientId, 'description' => substr($description . ' — service #' . $serviceId, 0, 255), 'amount' => number_format($amount, 2, '.', ''), 'unit' => 'quantity', 'quantity' => 1, 'invoiceaction' => 'nextinvoice']);
        if (($result['result'] ?? $result['status'] ?? '') !== 'success' || empty($result['billableid'])) {
            $this->store->releaseCharge($key);
            $this->whmcs->log('could not add "' . $description . '" for service #' . $serviceId . ': ' . ($result['message'] ?? 'no reason given'), $clientId);
            return \false;
        }
        $this->store->chargeBilled($key, (int) $result['billableid']);
        return \true;
    }
    private function clientFor(int $serviceId): int
    {
        if (!isset($this->clients[$serviceId])) {
            $found = $this->whmcs->api('GetClientsProducts', ['serviceid' => $serviceId]);
            $this->clients[$serviceId] = (int) ($found['products']['product'][0]['clientid'] ?? 0);
        }
        return $this->clients[$serviceId];
    }
    private function markup(string $setting): float
    {
        return max(-100.0, (float) ($this->store->setting($setting, '0') ?? '0'));
    }
    private static function serviceId(mixed $externalRef): ?int
    {
        return is_string($externalRef) && preg_match('/^whmcs-(\d+)$/', $externalRef, $m) ? (int) $m[1] : null;
    }
    /**
     * @param  array<string, mixed>  $row
     */
    private static function usageWords(array $row): string
    {
        $parts = [];
        if (is_array($row['calls'] ?? null) && (int) ($row['calls']['count'] ?? 0) > 0) {
            $parts[] = $row['calls']['count'] . ' calls, ' . round((float) ($row['calls']['minutes'] ?? 0)) . ' min';
        }
        if (is_array($row['sms'] ?? null) && (int) ($row['sms']['messages'] ?? 0) > 0) {
            $parts[] = $row['sms']['messages'] . ' SMS';
        }
        if (is_array($row['fax'] ?? null) && (int) ($row['fax']['pages'] ?? 0) > 0) {
            $parts[] = $row['fax']['pages'] . ' fax pages';
        }
        return implode(', ', $parts);
    }
}

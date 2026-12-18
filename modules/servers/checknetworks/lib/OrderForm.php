<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * What the order form asks of us while a customer fills it in: find their
 * address, qualify it for the product's plan, and find and hold a number.
 * order.php answers the page's script from here.
 *
 * Everything returned goes to the customer's browser, so it carries no price:
 * the qualification and number answers hold the wholesaler's own buy prices
 * when its key has billing:read, and those must never reach its customers.
 */
final class OrderForm
{
    public function __construct(private readonly \WHMCS\Module\Server\Checknetworks\Api $api)
    {
    }
    /**
     * Type-ahead over our copy of G-NAF.
     *
     * @return list<array{label: string, gnafId: ?string, locId: ?string}>
     */
    public function addresses(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 4) {
            return [];
        }
        $found = $this->api->get('/addresses/search', ['q' => mb_substr($query, 0, 200), 'limit' => 8]);
        $out = [];
        foreach (is_array($found['results'] ?? null) ? $found['results'] : [] as $match) {
            $out[] = ['label' => (string) ($match['fullAddress'] ?? ''), 'gnafId' => self::stringOrNull($match['gnafId'] ?? null), 'locId' => self::stringOrNull($match['nbnLocId'] ?? null) ?? self::stringOrNull($match['opticommOpcId'] ?? null)];
        }
        return $out;
    }
    /**
     * The premises' location id: the one the match carried, or nbn's for its
     * G-NAF id.
     */
    public function location(?string $gnafId, ?string $locId): ?string
    {
        if ($locId !== null && preg_match('/^(LOC|OPC)[A-Z0-9]{9,12}$/i', $locId)) {
            return strtoupper($locId);
        }
        if ($gnafId === null || !preg_match('/^[A-Z]{2,3}[A-Z0-9]{6,12}$/i', $gnafId)) {
            return null;
        }
        $found = $this->api->get('/nbn/address/search', ['gnaf' => $gnafId]);
        $first = is_array($found) && isset($found[0]) && is_array($found[0]) ? $found[0] : [];
        return self::stringOrNull($first['id'] ?? null);
    }
    /**
     * The plans the premises can have, by name, and whether the product's own
     * plan is one of them.
     *
     * @return array{serviceable: bool, plans: list<string>, planAvailable: ?bool}
     */
    public function qualify(string $locId, ?string $plan): array
    {
        $sq = $this->api->get('/data/sq/' . rawurlencode($locId))['result'] ?? [];
        $plans = [];
        $available = null;
        foreach (is_array($sq['availablePlans'] ?? null) ? $sq['availablePlans'] : [] as $p) {
            $plans[] = (string) ($p['name'] ?? $p['sku'] ?? '');
            if ($plan !== null && $plan !== '') {
                $available = $available === \true || in_array($plan, [(string) ($p['productSku'] ?? ''), (string) ($p['sku'] ?? '')], \true);
            }
        }
        return ['serviceable' => (bool) ($sq['serviceable'] ?? \false), 'plans' => array_values(array_unique(array_filter($plans))), 'planAvailable' => $plan !== null && $plan !== '' ? (bool) $available : null];
    }
    /**
     * Up to five numbers of the product's type, without their prices.
     *
     * @return list<array{number: string, lastNumber: string, holdable: bool, offerId: ?string}>
     */
    public function numbers(string $type, ?string $area): array
    {
        $query = ['type' => $type];
        if ($area !== null && trim($area) !== '') {
            $query['szu'] = mb_substr(trim($area), 0, 120);
        }
        $found = $this->api->get('/numbers/available', $query);
        $out = [];
        foreach (is_array($found['results'] ?? null) ? $found['results'] : [] as $offer) {
            $out[] = ['number' => (string) ($offer['number'] ?? ''), 'lastNumber' => (string) ($offer['lastNumber'] ?? $offer['number'] ?? ''), 'holdable' => ($offer['source'] ?? '') === 'stock', 'offerId' => self::stringOrNull($offer['offerId'] ?? null)];
        }
        return $out;
    }
    /**
     * Holds a number for 24 hours, for the order to take.
     *
     * @return array{holdId: string, number: string, heldUntil: string}
     */
    public function hold(string $number): array
    {
        $number = preg_replace('/\D/', '', $number) ?? '';
        if ($number === '' || strlen($number) > 20) {
            throw new \WHMCS\Module\Server\Checknetworks\Refused('That is not a number.');
        }
        $held = $this->api->post('/numbers/holds', ['number' => $number])['result'] ?? [];
        return ['holdId' => (string) ($held['holdId'] ?? ''), 'number' => (string) ($held['number'] ?? $number), 'heldUntil' => (string) ($held['heldUntil'] ?? '')];
    }
    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}

<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * What the module knows about one WHMCS service: which of our products it
 * is, our reference for it once there is one, the order behind it, and the
 * end user it belongs to. Kept in mod_checknetworks_services.
 */
final class ServiceLink
{
    /**
     * @param  array<string, mixed>  $data  product-specific details, such as a held appointment
     */
    public function __construct(public readonly int $serviceId, public string $product, public ?string $ref = null, public ?string $orderId = null, public ?string $endUser = null, public string $state = 'pending', public array $data = [])
    {
    }
}

<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * What the module asks of WHMCS itself, outside a module call: its local
 * API and activity log. LocalWhmcs is the real one; the tests record calls.
 */
interface Whmcs
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function api(string $command, array $data): array;
    public function log(string $message, int $clientId = 0): void;
    /**
     * The module parameters' server part (serverusername, serverpassword,
     * serverhostname) of the first Check Networks server, for calls made
     * outside a service: the daily sync and the event catch-up.
     *
     * @return array<string, string>|null
     */
    public function serverParams(): ?array;
}

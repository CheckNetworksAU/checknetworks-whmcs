<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use WHMCS\Database\Capsule;
final class LocalWhmcs implements \WHMCS\Module\Server\Checknetworks\Whmcs
{
    public function api(string $command, array $data): array
    {
        $result = localAPI($command, $data);
        return is_array($result) ? $result : [];
    }
    public function log(string $message, int $clientId = 0): void
    {
        logActivity('Check Networks: ' . $message, $clientId);
    }
    public function serverParams(): ?array
    {
        $server = Capsule::table('tblservers')->where('type', 'checknetworks')->where('disabled', 0)->orderBy('id')->first();
        if ($server === null) {
            return null;
        }
        $password = $this->api('DecryptPassword', ['password2' => (string) $server->password]);
        return ['serverusername' => (string) $server->username, 'serverpassword' => (string) ($password['password'] ?? ''), 'serverhostname' => (string) $server->hostname];
    }
}

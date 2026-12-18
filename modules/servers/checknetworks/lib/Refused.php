<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use RuntimeException;
/**
 * An action the module will not take for this service, with the reason the
 * admin sees: suspending a product we don't suspend, or a change with no
 * call behind it. Nothing reached the API.
 */
final class Refused extends RuntimeException
{
}

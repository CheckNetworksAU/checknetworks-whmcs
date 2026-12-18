<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * The custom fields the module reads from a WHMCS product: what the customer
 * gives on the order form, or the admin enters before accepting the order.
 * The prices page creates the ones each product needs, with these names.
 */
final class Fields
{
    /** Data: the LOC… or OPC… id the address check found. */
    public const LOCATION = 'Location ID';
    /** Data: the customer's informed consent to the order, ticked on the order form. */
    public const CONSENT = 'Informed Consent';
    /** Data: an appointment reserved for the order. */
    public const APPOINTMENT = 'Appointment';
    /** Voice: the G-NAF id of the address for the emergency services register. */
    public const SERVICE_ADDRESS = 'Service Address ID';
    /** SIP trunk: the number shown when the trunk calls. */
    public const CALLER_ID = 'Caller ID';
    /** Numbers: the area (SZU) for a geographic number. */
    public const AREA = 'Number Area';
    /** Numbers: the number picked on the order form, held for 24 hours. */
    public const HOLD = 'Number Hold';
    /** Numbers: the SIP username the number routes to; blank orders it as a spare. */
    public const TRUNK = 'Route To';
    /** SMS: the sender ID or number requested. */
    public const SMS_SENDER = 'Sender';
    /** Enterprise Ethernet: the accepted quote. */
    public const QUOTE = 'Quote ID';
    /** Port in: the numbers, one per line, and the losing provider. */
    public const PORT_NUMBERS = 'Numbers to Port';
    public const LOSING_PROVIDER = 'Current Provider';
    public const PORT_TYPE = 'Port Type';
    /** Port in: the customer's authority to move the numbers, ticked on the order form. */
    public const PORT_AUTHORITY = 'Porting Authority';
    public static function truthy(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['on', 'yes', '1', 'true', 'checked'], \true);
    }
    /**
     * The fields each product reads, for the prices page to create.
     *
     * @return array<string, list<array{name: string, type: string, description: string, required: bool, admin: bool}>>
     */
    public static function forProducts(): array
    {
        $field = fn(string $name, string $description, bool $required = \true, string $type = 'text', bool $admin = \false) => compact('name', 'type', 'description', 'required', 'admin');
        return ['data' => [$field(self::LOCATION, 'Filled by the address check.', \true), $field(self::CONSENT, 'I agree to the carrier placing this order at my address.', \true, 'tickbox'), $field(self::APPOINTMENT, 'Filled when an appointment is booked.', \false, 'text', \true)], 'residential_line' => [$field(self::SERVICE_ADDRESS, 'Filled by the address search: where the line is used, for emergency calls.', \true)], 'sip_trunk' => [$field(self::CALLER_ID, 'The number the trunk shows when it calls. It must be one of yours or authorised.', \true)], 'number' => [$field(self::AREA, 'Geographic numbers: the area, as the number picker chose it.', \false), $field(self::HOLD, 'Filled by the number picker.', \false), $field(self::TRUNK, 'The SIP username the number rings; blank keeps it spare.', \false, 'text', \true), $field(self::SERVICE_ADDRESS, 'Filled by the address search: where the number is used.', \false)], 'port' => [$field(self::PORT_TYPE, 'CatA, CatC, Mob or Inbound.', \true, 'text', \true), $field(self::PORT_NUMBERS, 'The numbers to bring over, one per line.', \true, 'textarea'), $field(self::LOSING_PROVIDER, 'Who provides the numbers today.', \true), $field(self::PORT_AUTHORITY, 'I am the holder of these numbers, or authorised by them, and I authorise moving them to this service and accept the porting terms.', \true, 'tickbox'), $field(self::TRUNK, 'The SIP username the numbers ring once ported.', \true, 'text', \true), $field(self::SERVICE_ADDRESS, 'Filled by the address search: where the numbers are used.', \true)], 'sms_sender' => [$field(self::SMS_SENDER, 'A mobile number or a sender ID of 3 to 11 letters and digits.', \true)], 'enterprise_ethernet' => [$field(self::QUOTE, 'The accepted quote, from the Check Networks portal.', \true, 'text', \true)]];
    }
}

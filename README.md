# Check Networks for WHMCS

Sell Check Networks services from your own WHMCS: NBN and Opticomm data
services, Residential Lines, SIP trunks, numbers and porting, fax, SMS
senders, VPN users, colocation and Enterprise Ethernet. The module orders
each service when your customer pays, keeps its status in step with ours,
and adds usage and one-off charges to your customer's WHMCS invoice.

It needs WHMCS 8.13 or later, on PHP 8.2 or 8.3.

## Install

1. Download this repository's latest tag as a zip.
2. Copy its `modules` folder into your WHMCS folder.
3. In WHMCS, go to System Settings, then Addon Modules, and activate
   **Check Networks**.

Then connect it to your account, set your prices and add the webhook, as
the guide describes:
<https://api.checknetworks.tools/docs/sdks/whmcs/>

## Support

Email support@checknetworks.com.au, or raise a ticket in our portal.

The module is MIT licensed (LICENSE). Its dependencies are bundled under
`modules/servers/checknetworks/vendor`, prefixed so they never clash with
WHMCS's own.

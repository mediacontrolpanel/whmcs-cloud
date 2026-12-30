# MediaCP Cloud Video for WHMCS

Provision and manage MediaCP Cloud Video accounts from WHMCS. Map each WHMCS product to a Cloud Video plan and optionally create a Live channel, a TV channel, or both when the service is activated.

**[Installation and configuration guide](https://www.mediacp.net/doc/cloud/admin-manual/whmcs-billing-provisioning-module/)**

## Compatibility

| WHMCS | PHP | Verification |
| --- | --- | --- |
| 9.1.x | 8.2, 8.3, 8.4 | Staging tests passed on WHMCS 9.1.3 with PHP 8.3.37. |

WHMCS 9.1 requires ionCube Loader 15.0.0 or later. The module uses PHP cURL. Check the [WHMCS 9.1 system requirements](https://docs.whmcs.com/9-1/installation-guide/system-requirements/) before upgrading PHP.

## Installation and updates

1. Download `whmcs-cloud.zip` from the [latest release](https://github.com/mediacontrolpanel/whmcs-cloud/releases/latest) and extract it. The archive contains a single top-level folder named `modules/`.
2. If upgrading, back up the existing `modules/servers/mediacpcloud/` directory.
3. Merge the extracted `modules/` folder into your WHMCS installation root. Keep other modules in place.
4. Follow the [setup guide](https://www.mediacp.net/doc/cloud/admin-manual/whmcs-billing-provisioning-module/) to generate an API token, configure the **MediaCP Cloud** server and select a plan for each product.

## Account management and billing

- Create, suspend, reactivate and terminate customer accounts.
- Change plans when customers upgrade or downgrade.
- Match existing accounts with WHMCS Server Sync.
- Configure usage billing for bandwidth, storage, channels, publishers and transcoding.

WHMCS stores the Cloud Video customer ID in the service’s **Domain** field. Leave this value in place so the module can match accounts and retrieve usage.

## Development and testing

Run `composer test` with PHP 8.2–8.6 and cURL. The tests simulate WHMCS and the Cloud API. They require no credentials or live services.

Pull requests to `master` run Composer validation, PHP syntax checks and module tests on PHP 8.2, 8.3, 8.4, 8.5 and 8.6. PHP 8.5 and 8.6 are standalone test targets only. WHMCS 9.1 supports PHP 8.2–8.4.

## License

[MIT](LICENSE)

# PSe Kredivo API Implementation

A custom WooCommerce payment gateway for **Kredivo Direct API**, developed for PS Enterprise.

This plugin integrates Kredivo checkout into WooCommerce and processes payment status notifications through a WordPress REST API callback.

## Features

- Adds **Kredivo** as a WooCommerce payment method.
- Supports Kredivo staging and production environments.
- Sends checkout requests to the Kredivo API.
- Receives payment status notifications through a REST API callback.
- Stores the Kredivo transaction ID and updates the corresponding WooCommerce order status.

## Requirements

- WordPress
- WooCommerce
- PHP 7.4 or later

PHP 7.4 is required because the plugin uses typed class properties.

## Installation

1. Create a directory named `custom-pse-kredivo` inside `wp-content/plugins/`.
2. Place `custom-pse-kredivo.php` in that directory. The resulting path should be:

   ```
   wp-content/plugins/custom-pse-kredivo/custom-pse-kredivo.php
   ```

3. In the WordPress administration panel, go to **Plugins** and activate **Custom Kredivo Direct Payment Gateway**.
4. Open **WooCommerce → Settings → Payments → Kredivo → Manage**.
5. Enter the Kredivo Server Key and displayed name on payment page

## Environment configuration

The environment is selected in `custom-pse-kredivo.php`:

```php
define('KREDIVO_ENV', 'production'); // 'production' or 'staging'
```

Use `staging` for Kredivo's staging environment and `production` for live transactions.

The API base URL is selected automatically based on this constant. The current implementation has the environment hard-coded in the plugin file; it is not configurable from the WooCommerce settings screen.

## Callback endpoint

The plugin registers the following WordPress REST API endpoint:

```
POST /wp-json/kredivo/v1/callback
```

This endpoint is supplied to Kredivo as the `push_uri` during checkout. It receives transaction status notifications and uses them to update the associated WooCommerce order.

The endpoint is publicly reachable so Kredivo can send notifications to it. Do not assume that a request reaching this URL is, by itself, proof that a payment is genuine. Review the callback handling and transaction verification logic before deploying modified versions of this plugin.

## Documentation and implementation notes

- The integration is based on the [Kredivo API documentation](https://doc.kredivo.com/).
- Only the API operations required by the current checkout and callback flow have been implemented. Other Kredivo APIs under "Additional APIs" are not included.
- The implementation has evolved through manual changes and backups. The Git history in this repository was reconstructed from those backups; its commits are snapshots of earlier versions, not the original development history.

### Logging
The code includes diagnostic logging added during development. Due to my inexperience at the time, the outgoing request-payload log was implemented without redacting sensitive values. **The current code has the ability to log the Kredivo `server_key` as part of that payload,** as follows:
* Line 157 - 161: KREDIVO ITEMS DEBUG → Logs order item details and totals. Customer purchase information isn't necessary in routine production logs.
* Line 215 - 218: KREDIVO REQUEST PAYLOAD → Critical. Logs the complete request, including the Kredivo server_key, customer details and order information.
* Line 233: KREDIVO RESPONSE → Logs the complete HTTP response. May contain transaction or redirect information.
* Line 242: KREDIVO RESPONSE → Logs the decoded response body. Duplicates the previous diagnostic and may expose transaction details.
* Line 315: KREDIVO RAW CALLBACK → Logs the entire incoming callback, potentially including transaction identifiers and signature-related data.
* Line 328: KREDIVO CALLBACK PARSED → Logs the decoded callback, with the same exposure risk.
* Line 404: KREDIVO UPDATE BODY → Logs the complete response body from the transaction update request.

If these logging statements are enabled, treat logs from affected versions as sensitive: do not publish or share them, avoid performing logged tests during store hours, and rotate the Kredivo Server Key if the logs may have been exposed.

Depending on the server configuration, these messages may be recorded in `wp-content/debug.log` when WordPress debugging and debug logging are enabled, or in the PHP error log (such as `php_errorlog`) when PHP error logging is enabled.

## License

No license has been assigned to this repository. Unless a license is added, all rights are reserved by the copyright holder.

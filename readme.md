# PSe-Kredivo API Implementation
A private repository of PS Enterprise's implementation of Kredivo API as Woocommerce Plugin

## Notice
This plugin was written back on February 2026 without github, thus only manual backups were kept. The file on this repository has been overwritten from each backups to simulate the changes over time.

# Usage
* Put the `custom-pse-kredivo.php` under `wp-content/plugins/custom-pse-kredivo/ustom-pse-kredivo.php`
* Change the `// Kredivo environment` as needed:
 * `define('KREDIVO_ENV', 'staging'); ` for staging
 * `define('KREDIVO_ENV', 'production'); ` for production

## Wordpress Admin Panel
* Activate the Plugin `Custom Kredivo Direct Payment Gateway`
* Credentials must be inputted from Wordpress Admin Panel: Woocommerce ➡️ Payment ➡️ Kredivo (Manage Button)

# Documentation
* Kredivo API was based on [Kredivo Documentation](https://doc.kredivo.com/)
* Additional APIs are not implemented
* The entire code should be self documenting, but alas it was written like a caveman.

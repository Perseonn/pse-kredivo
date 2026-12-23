<?php
/**
 * Plugin Name: Custom Kredivo Direct Payment Gateway
 * Description: Custom Kredivo payment gateway using Direct API.
 * Version: 2026-12-02 (Bismillah, I'm not a coder)
 * Author: Perseonn Balthasaar
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

/*
 * Copyright (C) 2026 Perseonn Balthasaar
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * See the LICENSE file for details.
 */

// WordPress please notice me
if ( ! defined( 'ABSPATH' ) ) {
    exit; // No sneaky access
}

// Kredivo environment
define('KREDIVO_ENV', 'production'); // available values are 'production' or 'staging'

if (KREDIVO_ENV === 'staging') {
    define('KREDIVO_API_URL', 'https://staging.kredivo.com/');
} else {
    define('KREDIVO_API_URL', 'https://api.kredivo.com/');
}

// Summon the base URL
function get_kredivo_base_url() {
    // Probably need a setting for this
    if (defined('KREDIVO_API_URL')) {
        return KREDIVO_API_URL;
    }
    // Fallback safety net (should never trigger)
    return 'https://staging.kredivo.com/';
}

add_action( 'plugins_loaded', 'pse_kredivo_init', 11 );
add_action('rest_api_init', function () {
    //error_log('KREDIVO entering route registration');
    register_rest_route('kredivo/v1', '/callback', [
        'methods'  => 'POST',
        'callback' => 'pse_kredivo_handle_callback',
        'permission_callback' => '__return_true',
    ]);
    //error_log('KREDIVO: route registered');
});

// I will only play if WooCommerce is here.
function pse_kredivo_init() {

    if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
        return; // WooCommerce not active, stop
    }

    // Behold, the gateway code!
    class WC_Gateway_Kredivo extends WC_Payment_Gateway {
        // 2025-02-06 PHP 8.2 compliance: need to declare as property, please
        protected string $server_key = '';

        public function __construct() {
            $this->id = 'kredivo';
            $this->method_title = 'Kredivo (Custom)';
            $this->method_description = 'Pay using Kredivo';
            $this->has_fields = false;

            $this->init_form_fields();
            $this->init_settings();

            $this->title = $this->get_option( 'title' );
            // 2025-10-20 We need description, even if it's empty.
            $this->description = 'Bayar menggunakan Kredivo. Ikuti petunjuk pembayaran untuk menyelesaikan pesanan Anda.';
            $this->server_key = $this->get_option( 'server_key' );

            add_action(
                'woocommerce_update_options_payment_gateways_' . $this->id,
                [ $this, 'process_admin_options' ]
            );
        }

        public function init_form_fields() {
            $this->form_fields = [
                'enabled' => [
                    'title'   => 'Enable/Disable',
                    'type'    => 'checkbox',
                    'label'   => 'Enable Kredivo',
                    'default' => 'no'
                ],
                'title' => [
                    'title'   => 'Title',
                    'type'    => 'text',
                    'default' => 'Kredivo'
                ],
                'server_key' => [
                    'title' => 'Kredivo Server Key',
                    'type'  => 'password'
                ],
            ];
        }

        // Transaction details
        public function get_order_items_for_kredivo( $order ) {
            $items = [];
            
            // 2026-02-27 Update: Set item total to 0 for now, as we will calculate it manually
            $items_total = 0;

            foreach ( $order->get_items() as $item ) {
                $product = $item->get_product();
                $price    = (int) $order->get_item_total($item, false);
                $quantity = (int) $item->get_quantity();

                $items[] = [
                    'id'       => (string) $product->get_id(),
                    'name'     => $product->get_name(),
                    'price'    => $price,
                    'quantity' => $quantity,
                ];
                // 2026-02-27 Update: Log the items being sent to Kredivo
                $items_total += ($price * $quantity);

            }

            // 2026-02-27 Update: Add shipping total
            // 2026-03-16 Update: Changed id shipping to shippingfee to match the expected format in Kredivo documentation
            $shipping_total = (int) $order->get_shipping_total();
            if ($shipping_total > 0) {
                $items[] = [
                    'id'       => 'shippingfee',
                    'name'     => 'Shipping',
                    'price'    => $shipping_total,
                    'quantity' => 1,
                ];
                $items_total += $shipping_total;
            }

            // 2026-03-16 Update: Future Proofing for admin fee
            foreach ( $order->get_fees() as $fee ) {
                $items[] = [
                    'id'       => 'adminfee',
                    'name'     => $fee->get_name(),
                    'price'    => (int) $fee->get_total(),
                    'quantity' => 1,
                ];
                $items_total += (int) $fee->get_total();
            }

            // 2026-02-27 Update: Discount (if used)
            $discount_total = (int) $order->get_discount_total();
            if ($discount_total > 0) {
                $items[] = [
                    'id'       => 'discount',
                    'name'     => 'Discount',
                    'price'    => -$discount_total,
                    'quantity' => 1,
                ];

                $items_total -= $discount_total;
            }

            // 2026-02-27 Update: Log the item total
            //error_log('KREDIVO ITEMS DEBUG: ' . wp_json_encode([
            //    'items'       => $items,
            //    'items_total' => $items_total,
            //    'order_total' => (int) $order->get_total(),
            //]));
            return $items;
        }

        // And now, the payment function
        public function process_payment( $order_id ) {

            $order = wc_get_order( $order_id );

            // 2026-02-05 Update: Guard Kredivo Checkout API
            if ($order->get_meta('_kredivo_status') === 'PROCESS') {
                wc_add_notice(
                    'This order is already being processed by Kredivo. Please complete the existing payment.',
                    'error'
                );
                return [
                    'result'   => 'success',
                    'redirect' => wc_get_checkout_url(), // or stored redirect if you saved it
                ];
            }

            $payload = [
                'server_key' => $this->server_key,
                'payment_type' => '30_days',

                'transaction_details' => [
                    'order_id' => (string) $order->get_id(),
                    'amount'   => (int) $order->get_total(),
                    'items'    => $this->get_order_items_for_kredivo( $order ),
                ],
                
                //2025-04-21 Update: Add Shipping address, with fallback to billing if shipping is not provided
                'shipping_address' => [
                    'first_name'   => $order->get_shipping_first_name() ?: $order->get_billing_first_name(),
                    'last_name'    => $order->get_shipping_last_name() ?: $order->get_billing_last_name(),
                    'address'      => $order->get_shipping_address_1(),
                    'city'         => $order->get_shipping_city(),
                    'postal_code'  => $order->get_shipping_postcode(),
                    'phone'        => $order->get_billing_phone(),
                    'country_code' => 'IDN',
                ],

                'customer_details' => [
                    'first_name' => $order->get_billing_first_name(),
                    'last_name'  => $order->get_billing_last_name(),
                    'email'      => $order->get_billing_email(),
                    'phone'      => $order->get_billing_phone(),
                ],

                'push_uri' => home_url( '/wp-json/kredivo/v1/callback' ),
                'back_to_store_uri' => $order->get_checkout_order_received_url(),
            ];

            //2025-02-05 Update: Add logging of what being sent
            //error_log('KREDIVO REQUEST PAYLOAD: ' . wp_json_encode(
            //    $payload,
            //    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            //));

            // Send data
            $response = wp_remote_post(
                get_kredivo_base_url() . 'kredivo/v2/checkout_url',
                [
                    'headers' => [
                        'Content-Type' => 'application/json',
                    ],
                    'body'    => wp_json_encode( $payload ),
                    'timeout' => 60,
                ]
            );

            //2025-02-27 Update: Add logging of what being received
            //error_log('KREDIVO RESPONSE: ' . wp_json_encode($response));

            if ( is_wp_error( $response ) ) {
                wc_add_notice( 'Kredivo payment error. Please try again.', 'error' );
                return;
            }

            //Obtain response from Kredivo after initial request
            $body = json_decode( wp_remote_retrieve_body( $response ), true );
            //error_log( 'KREDIVO RESPONSE: ' . print_r( $body, true ) ); // Log for error
            

            // 2026-02-05 Update: Store Kredivo transaction state and redirect URL
            // 2026-02-27 Update: Transaction ID is not yet available at this stage, so we will store the status only.
            // $order->update_meta_data('_kredivo_transaction_id', $response['transaction_id']);
            $order->update_meta_data('_kredivo_status', 'PROCESS');
            $order->save();

            // Check if Redirect URL is empty.
            if ( empty( $body['redirect_url'] ) ) {
                wc_add_notice( 'Kredivo did not return a payment URL.', 'error' );
                return;
            }

            // Mark order as awaiting payment
            $order->update_status( 'pending', 'Redirected to Kredivo' );

            return [
                'result'   => 'success',
                'redirect' => $body['redirect_url'],
            ];
        } // Payment function over.

        // 2026-02-04 Final Transaction Check, after WP status update
        public function check_kredivo_transaction_status( $order_id ) {

            $url = get_kredivo_base_url() . '/kredivo/transaction/status';

            $body = [
                'server_key' => $this->server_key, // from gateway settings
                'order_id'   => (string) $order_id,
            ];

            $response = wp_remote_post( $url, [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'body'    => wp_json_encode( $body ),
                'timeout' => 30,
            ] );

            if ( is_wp_error( $response ) ) {
                error_log( 'KREDIVO STATUS CHECK ERROR: ' . $response->get_error_message() );
                return false;
            }

            $response_body = wp_remote_retrieve_body( $response );
            $data = json_decode( $response_body, true );

            if ( empty( $data ) ) {
                error_log('KREDIVO STATUS CHECK: Invalid API response received.');
                return false;
            }

            return $data;
        } // Final Transaction Check function over!


    } // Gateway Class is over

    //Please add my button to checkout.
    add_filter( 'woocommerce_payment_gateways', function( $methods ) {
        $methods[] = 'WC_Gateway_Kredivo';
        return $methods;
    });
}

// Handle the callback gateway
function pse_kredivo_handle_callback( WP_REST_Request $request ) {

    // Get RAW payload
    $raw = $request->get_body();
    //error_log('KREDIVO RAW CALLBACK: ' . $raw);
    error_log('KREDIVO BASE URL CHECK: ' . get_kredivo_base_url());
    
    // Decode JSON manually
    $data = json_decode($raw, true);

    // Invalid JSON error
    if (!$data || !is_array($data)) {
        error_log('KREDIVO CALLBACK ERROR: Invalid JSON');
        return new WP_REST_Response(['error' => 'Invalid JSON'], 400);
    }

    // Log Parsed snapshot
    //error_log('KREDIVO CALLBACK PARSED: ' . json_encode($data));

    // Validate required fields
    if (empty($data['order_id']) || empty($data['transaction_status'])) {
        error_log('KREDIVO CALLBACK ERROR: Missing fields');
        return new WP_REST_Response(['error' => 'Invalid payload'], 400);
    }

    // Load WooCommerce order
    $order = wc_get_order($data['order_id']);

    // Order not found guard
    if (!$order) {
        error_log('KREDIVO CALLBACK ERROR: Order not found ' . $data['order_id']);
        //return new WP_REST_Response(['error' => 'Order not found'], 404);
        return new WP_REST_Response(['status' => 'OK'], 200); //2025-02-05 Update: No Retries
    }

    // 2025-02-27 Update: Store transaction_id if provided
    if (!empty($data['transaction_id'])) {
        $order->update_meta_data('_kredivo_transaction_id', $data['transaction_id']);
        $order->save();
    }

    // 2025-02-05 Update: Add timeout
    $created = $order->get_date_created();
    if (! $created) {
        error_log('KREDIVO CALLBACK WARNING: Order has no creation date');
        return new WP_REST_Response(['status' => 'OK'], 200);
    }
    $age = time() - $created->getTimestamp();
    // Timeout recovery guard
    if (
        $order->get_meta('_kredivo_status') === 'PROCESS'
        && $age > 3600
    ) {
        $order->delete_meta_data('_kredivo_status');
        $order->save();

        error_log('KREDIVO CALLBACK: PROCESS state cleared due to timeout');
    }

    // Idempotency guard: do nothing if already paid
    if ($order->is_paid()) {
        return new WP_REST_Response(['status' => 'OK'], 200);
    }

    // Status mapping
    switch ($data['transaction_status']) {

        case 'pending':
            // Call Kredivo Update API
            $transaction_id = $data['transaction_id'];
            $signature_key  = urldecode($data['signature_key']);
            $response = wp_remote_get(
                get_kredivo_base_url() . '/kredivo/v2/update?' . http_build_query([
                    'transaction_id' => $transaction_id,
                    'signature_key'  => $signature_key,
                ]),
                [
                    'headers' => [
                        'Accept' => 'application/json',
                    ],
                    'timeout' => 30,
                ]
            );

            if (is_wp_error($response)) {
                error_log('KREDIVO UPDATE WP_ERROR: ' . $response->get_error_message());
                return;
            }

            $code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);

            error_log('KREDIVO UPDATE HTTP CODE: ' . $code);
            //error_log('KREDIVO UPDATE BODY: ' . $body);

            $body = json_decode(wp_remote_retrieve_body($response), true);

            // If Kredivo confirms settlement
            if (!empty($body['transaction_status']) && $body['transaction_status'] === 'settlement') {

                if ($order->get_status() !== 'completed') {
                    $order->payment_complete($data['transaction_id']);
                    $order->add_order_note('Kredivo payment settled.');
                }

            } else {

                // Still pending, keep Woo status pending
                if ($order->get_status() !== 'pending') {
                    $order->update_status(
                        'pending',
                        'Kredivo payment pending approval.'
                    );
                }
            }

            break;
        case 'success':
            if ($order->get_status() !== 'completed') {
                $order->payment_complete($data['transaction_id'] ?? '');
                $order->add_order_note('Kredivo payment confirmed.');
            }
            break;
        
        // 2026-02-04 Update: Settlement check.
        case 'settlement':
            $gateway = new WC_Gateway_Kredivo();
            $verify  = $gateway->check_kredivo_transaction_status($order->get_id());

            if (
                !$verify ||
                ($verify['transaction_status'] ?? '') !== 'settlement'
            ) {
                $order->add_order_note(
                    'Kredivo settlement callback received, but verification failed'
                );

                return new WP_REST_Response([
                    'status'  => 'ERROR',
                    'message' => 'Verification failed'
                ], 400);
            }
            // All green lights
            $order->payment_complete();
            $order->add_order_note(
                'Kredivo payment settled and verified'
            );
            break;
        
        //case 'failed':
        //    $order->update_status('failed', 'Kredivo payment failed.');
        //    break;
        
        // 2026-02-09 Update: case for deny and failed
        case 'deny':
        case 'failed':
            $order->update_status(
                'failed',
                'Kredivo payment denied.'
            );

            // Prevent future retries
            $order->delete_meta_data('_kredivo_status');
            $order->save();
        break;

        case 'cancelled':
            $order->update_status('cancelled', 'Kredivo payment cancelled.');
            break;

        case 'expired':
            $order->update_status('cancelled', 'Kredivo payment expired.');
            break;

        default:
             error_log('KREDIVO CALLBACK WARNING: Unknown status ' . ($data['transaction_status'] ?? 'null'));
            break;
    } // End Status Switch

    return new WP_REST_Response([
        'status'  => 'OK',
        'message' => 'Order processed'
    ], 200);
}

// 2025-02-09 Update: intercept the thank you label, please
add_action('woocommerce_thankyou', function ($order_id) {
    if (! $order_id) return;

    $order = wc_get_order($order_id);
    if (! $order) return;

    if ($order->get_payment_method() === 'kredivo' && $order->has_status('failed')) {
        wc_add_notice(
            __('Kredivo payment was denied. Please try another payment method.', 'woocommerce'),
            'error'
        );

        wp_safe_redirect(wc_get_checkout_url());
        exit;
    }
});
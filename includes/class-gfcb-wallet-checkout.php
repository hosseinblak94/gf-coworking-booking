<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GFCB_Wallet_Checkout {

    /**
     * @return true|WP_Error
     */
    public static function complete(
        int $reservation_id
    ) {
        global $wpdb;

        $reservation = GFCB_Reservation::get(
            $reservation_id
        );

        if ( ! $reservation ) {
            return new WP_Error(
                'gfcb_wallet_checkout_not_found',
                'رزرو برای پرداخت کیف پول یافت نشد.'
            );
        }

        if (
            (float) $reservation->gateway_payable_total > 0.01
            || (float) $reservation->wallet_paid_total <= 0
            || (int) $reservation->wallet_hold_transaction_id <= 0
        ) {
            return new WP_Error(
                'gfcb_wallet_checkout_invalid_amounts',
                'اطلاعات پرداخت کامل کیف پول معتبر نیست.'
            );
        }

        $reference = 'WALLET-'
            . $reservation_id;

        $transaction = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT *
                 FROM ' . GFCB_DB::transactions_table() . '
                 WHERE reservation_id = %d
                   AND gateway = %s
                   AND ref_id = %s
                   AND status = %s
                 ORDER BY id DESC
                 LIMIT 1',
                $reservation_id,
                'wallet',
                $reference,
                'verified'
            )
        );

        if ( ! $transaction ) {
            $now = current_time( 'mysql' );

            $inserted = $wpdb->insert(
                GFCB_DB::transactions_table(),
                [
                    'reservation_id' => $reservation_id,
                    'gateway'        => 'wallet',
                    'authority'      => null,
                    'ref_id'         => $reference,
                    'amount'         => (float) $reservation->amount,
                    'currency'       => (string) $reservation->currency,
                    'status'         => 'verified',
                    'gateway_status' => 'wallet_paid',
                    'created_at'     => $now,
                    'verified_at'    => $now,
                ],
                [
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                    '%f',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                ]
            );

            if ( $inserted !== 1 ) {
                return new WP_Error(
                    'gfcb_wallet_checkout_transaction_failed',
                    'ثبت تراکنش پرداخت کیف پول انجام نشد.'
                );
            }

            $transaction_id = (int) $wpdb->insert_id;
        } else {
            $transaction_id = (int) $transaction->id;
        }

        return GFCB_Order::pay_verified(
            $reservation_id,
            $transaction_id
        );
    }
}
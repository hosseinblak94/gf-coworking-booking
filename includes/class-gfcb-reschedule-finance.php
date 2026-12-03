<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * تسویه اختلاف مالی Reschedule داخل Transaction فعال Inventory.
 */
class GFCB_Reschedule_Finance {

    /**
     * @return object|WP_Error
     */
    public static function settle_wallet_in_transaction(
        int $adjustment_id,
        object $reservation,
        int $admin_id
    ) {
        $adjustment = GFCB_Reschedule_Adjustments::get(
            $adjustment_id
        );

        if ( ! $adjustment ) {
            return new WP_Error(
                'gfcb_reschedule_wallet_adjustment_not_found',
                'رکورد اختلاف مالی یافت نشد.'
            );
        }

        if (
            (string) $adjustment->status
            === GFCB_Reschedule_Adjustments::STATUS_SETTLED
        ) {
            return $adjustment;
        }

        if (
            (string) $adjustment->status
            !== GFCB_Reschedule_Adjustments::STATUS_PENDING
        ) {
            return new WP_Error(
                'gfcb_reschedule_wallet_status_invalid',
                'اختلاف مالی در وضعیت قابل تسویه نیست.'
            );
        }

        $user_id = absint(
            $reservation->user_id ?? 0
        );

        if ( $user_id <= 0 ) {
            return new WP_Error(
                'gfcb_reschedule_wallet_user_required',
                'سفارش برای تسویه کیف پول مالک حساب معتبر ندارد.'
            );
        }

        $difference = round(
            max(
                0,
                (float) $adjustment->difference_amount
            ),
            2
        );

        if ( $difference <= 0 ) {
            return new WP_Error(
                'gfcb_reschedule_wallet_difference_invalid',
                'مبلغ اختلاف مالی معتبر نیست.'
            );
        }

        $idempotency_key = 'reschedule-wallet-'
            . $adjustment_id;

        if (
            (string) $adjustment->adjustment_type
            === GFCB_Reschedule_Adjustments::TYPE_PAYABLE
        ) {
            $wallet_transaction = GFCB_Wallet::debit_in_transaction(
                $user_id,
                $difference,
                GFCB_Wallet::TYPE_RESCHEDULE_PAYMENT,
                [
                    'reservation_id' => (int) $adjustment->reservation_id,
                    'idempotency_key'=> $idempotency_key,
                    'description'    => 'پرداخت مابه‌التفاوت تغییر زمان رزرو',
                    'created_by'     => $admin_id,
                ]
            );
        } elseif (
            (string) $adjustment->adjustment_type
            === GFCB_Reschedule_Adjustments::TYPE_REFUNDABLE
        ) {
            $wallet_transaction = GFCB_Wallet::credit_in_transaction(
                $user_id,
                $difference,
                GFCB_Wallet::FUND_WITHDRAWABLE,
                GFCB_Wallet::TYPE_RESCHEDULE_REFUND,
                [
                    'reservation_id' => (int) $adjustment->reservation_id,
                    'idempotency_key'=> $idempotency_key,
                    'description'    => 'بازگشت مابه‌التفاوت تغییر زمان رزرو',
                    'created_by'     => $admin_id,
                ]
            );
        } else {
            return new WP_Error(
                'gfcb_reschedule_wallet_type_invalid',
                'نوع اختلاف مالی معتبر نیست.'
            );
        }

        if ( is_wp_error( $wallet_transaction ) ) {
            return $wallet_transaction;
        }

        $reference = 'WALLET-TXN-'
            . (int) $wallet_transaction->id;

        $settled = GFCB_Reschedule_Adjustments::settle(
            $adjustment_id,
            $admin_id,
            GFCB_Reschedule_Adjustments::METHOD_WALLET,
            $reference,
            'تسویه خودکار اختلاف تغییر زمان با کیف پول'
        );

        if ( is_wp_error( $settled ) ) {
            return $settled;
        }

        return GFCB_Reschedule_Adjustments::get(
            $adjustment_id
        );
    }
}
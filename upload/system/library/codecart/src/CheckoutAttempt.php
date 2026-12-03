<?php
namespace CodeCart\Core;

/** Checkout generation uses durable cart-row IDs and session voucher IDs.
 * New items after a successful cart clear have new identities, even if the
 * commercial payload is identical. Concurrent first confirms use the same
 * generation without relying on a racing session write.
 */
final class CheckoutAttempt {
    public static function context(string $sessionId, array $products, array $vouchers, array $order): array {
        $cartIds = array_map('intval', array_column($products, 'cart_id'));
        sort($cartIds, SORT_NUMERIC);
        $voucherIds = array_map('strval', array_keys($vouchers));
        sort($voucherIds, SORT_STRING);
        // The actual voucher redemption code is generated on each confirm.
        // Exclude that generated value from the request fingerprint only.
        foreach ($order['vouchers'] ?? array() as $key => $voucher) {
            unset($order['vouchers'][$key]['code']);
        }
        $fingerprint = hash('sha256', json_encode($order, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $generation = json_encode(array($sessionId, $cartIds, $voucherIds), JSON_THROW_ON_ERROR);
        return array(
            'scope' => 'checkout.order',
            'key' => hash('sha256', 'v2|' . $generation . '|' . $fingerprint),
            'fingerprint' => $fingerprint,
            'ttl' => 86400
        );
    }
}

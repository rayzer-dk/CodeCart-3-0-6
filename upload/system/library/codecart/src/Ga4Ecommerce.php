<?php
namespace CodeCart\Core;

final class Ga4Ecommerce {
    public static function validId(string $id): bool {
        return preg_match('/^G-[A-Z0-9]{4,20}$/D', $id) === 1;
    }

    public static function measurementId($config): string {
        if (!$config->get('analytics_google_status') || $config->get('analytics_google_mode') !== 'native' || !$config->get('config_cookie_consent_status')) {
            return '';
        }
        // Secondary shops inherit store 0 configuration unless explicitly overridden.
        $owner = $config->get('analytics_google_native_store_id');
        if (!is_scalar($owner) || !preg_match('/^[0-9]+$/D', (string)$owner) || (int)$owner !== (int)$config->get('config_store_id')) { return ''; }
        $id = trim((string)$config->get('analytics_google_measurement_id'));
        return self::validId($id) ? $id : '';
    }

    public static function consented($registry): bool {
        if (self::measurementId($registry->get('config')) === '') { return false; }
        return (new CookieConsent($registry))->allowed('analytics');
    }

    public static function addedProducts(array $before, array $after, int $productId): array {
        $added = [];
        foreach ($after as $row) {
            if ((int)$row['product_id'] !== $productId) { continue; }
            $delta = (int)$row['quantity'] - (int)($before[$row['cart_id']] ?? 0);
            if ($delta > 0) {
                $row['quantity'] = $delta;
                $added[] = $row;
            }
        }
        return $added;
    }

    public static function cartEvent($registry, string $event, array $rows): array {
        $currency = $registry->get('currency');
        $code = (string)($registry->get('session')->data['currency'] ?? '');
        if (!$currency->has($code)) { return []; }
        return self::event($event, $rows, $code, (float)$currency->getValue($code), (int)$currency->getDecimalPlace($code));
    }

    public static function event(string $event, array $rows, string $currency, float $rate, int $decimals, float $discount = 0.0): array {
        if (!in_array($event, ['view_item','view_cart','add_to_cart','begin_checkout','purchase'], true)
            || !preg_match('/^[A-Z]{3}$/D', $currency) || !is_finite($rate) || $rate <= 0 || count($rows) > 200) { return []; }
        $decimals = max(0, min(4, $decimals));
        $weights = [];
        $items = [];
        foreach ($rows as $i => $row) {
            if ((int)($row['product_id'] ?? 0) <= 0 || (int)($row['quantity'] ?? 0) <= 0 || !isset($row['price']) || !is_numeric($row['price']) || !is_finite((float)$row['price']) || (float)$row['price'] < 0) { return []; }
            $weights[$i] = Money::multiply($row['price'], (int)$row['quantity']);
        }
        // Only recorded order-level reductions are apportioned. Customer gift
        // certificates and account credit are settlement, not merchandise discounts.
        $sum = array_sum($weights);
        $alloc = $discount > 0 && $sum > 0 ? Money::distribute(min($discount, $sum), $weights) : [];
        $value = 0.0;
        foreach ($rows as $i => $row) {
            $quantity = (int)$row['quantity'];
            $reduction = (float)($alloc[$i] ?? 0);
            $unit = max(0, (float)$row['price'] - $reduction / $quantity);
            $price = Money::decimal($unit * $rate, 6);
            $value += $price * $quantity;
            // Deliberately omit free-form options, customer, address, coupon and contact fields.
            $item = ['item_id'=>(string)(int)$row['product_id'], 'quantity'=>$quantity, 'price'=>$price];
            $name = trim(strip_tags(html_entity_decode((string)($row['name'] ?? ''), ENT_QUOTES, 'UTF-8')));
            if ($name !== '') { $item['item_name'] = mb_substr($name, 0, 100, 'UTF-8'); }
            if ($reduction > 0) { $item['discount'] = Money::decimal($reduction / $quantity * $rate, 6); }
            $items[] = $item;
        }
        if (!$items) { return []; }
        return ['event'=>$event,'params'=>['currency'=>$currency,'value'=>Money::decimal($value,$decimals),'items'=>$items]];
    }

    public static function acceptedStatuses($config): array {
        $statuses = array_map('intval', array_merge((array)$config->get('config_processing_status'), (array)$config->get('config_complete_status')));
        $fraud = (int)$config->get('config_fraud_status_id');
        return array_values(array_unique(array_filter($statuses, static function (int $id) use ($fraud): bool { return $id > 0 && $id !== $fraud; })));
    }

    public static function purchase(array $order, array $products, array $totals, int $storeId, array $acceptedStatuses, int $decimals = 2): array {
        if ((int)($order['store_id'] ?? -1) !== $storeId || (int)($order['order_id'] ?? 0) <= 0 || !in_array((int)($order['order_status_id'] ?? 0), $acceptedStatuses, true)) { return []; }
        $tax = $shipping = $discount = 0.0;
        foreach ($totals as $total) {
            $amount = (float)$total['value'];
            $code = (string)$total['code'];
            if ($code === 'tax') { $tax += $amount; }
            elseif ($code === 'shipping') { $shipping += $amount; }
            elseif (in_array($code, ['coupon','reward'], true) && $amount < 0) { $discount -= $amount; }
        }
        $rate = (float)($order['currency_value'] ?? 0);
        $result = self::event('purchase', $products, (string)($order['currency_code'] ?? ''), $rate, $decimals, $discount);
        if (!$result) { return []; }
        $url = parse_url((string)($order['store_url'] ?? ''));
        if (!is_array($url) || empty($url['host'])) { return []; }
        $site = strtolower((string)$url['host']) . rtrim((string)($url['path'] ?? ''), '/');
        if (isset($url['port'])) { $site .= ':' . (int)$url['port']; }
        $result['params']['transaction_id'] = 'cc-' . substr(hash('sha256', $site), 0, 16) . '-' . $storeId . '-' . (int)$order['order_id'];
        $result['params']['tax'] = Money::decimal(max(0,$tax) * $rate, $decimals);
        $result['params']['shipping'] = Money::decimal(max(0,$shipping) * $rate, $decimals);
        return $result;
    }
}

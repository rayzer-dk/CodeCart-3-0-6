<?php
namespace CodeCart\Core;

/** Local, explicit-consent UTM attribution. No external traffic or visitor identifiers. */
final class CampaignAttribution {
    private const KEYS=['utm_source','utm_medium','utm_campaign','utm_content','utm_term','utm_id'];
    private const TTL=2592000;

    private static function clean(array $input): array {
        $out=[];
        foreach (self::KEYS as $key) {
            $value=$input[$key] ?? null;
            if (!is_string($value)) { continue; }
            $value=trim($value);
            if ($value!=='' && strlen($value)<=160 && preg_match('/^[\p{L}\p{N} _.-]+$/uD',$value)) { $out[$key]=$value; }
        }
        return $out;
    }

    private static function touch($value,int $now): array {
        if (!is_array($value) || !is_int($value['at'] ?? null) || $value['at']>$now || $value['at']<$now-self::TTL || !is_array($value['values'] ?? null)) { return []; }
        $clean=self::clean($value['values']);
        return !empty($clean['utm_source']) ? ['at'=>$value['at'],'values'=>$clean] : [];
    }

    public static function capture(array $query,array $previous,bool $consent,int $now): array {
        if (!$consent) { return []; }
        $first=self::touch($previous['first'] ?? [],$now);
        $last=self::touch($previous['last'] ?? [],$now);
        $values=self::clean($query);
        if (!empty($values['utm_source'])) {
            $last=['at'=>$now,'values'=>$values];
            if (!$first) { $first=$last; }
        }
        return $first || $last ? ['first'=>$first,'last'=>$last] : [];
    }

    private static function permitted($registry): bool {
        if (!$registry->get('config')->get('analytics_marketing_analytics_pro_status')) { return false; }
        $consent=new CookieConsent($registry);
        return $consent->enabled() && $consent->hasDecision() && $consent->allowed('analytics');
    }

    private static function storefront($registry): bool {
        $request=$registry->get('request');
        $route=$request->get['route'] ?? '';
        return !defined('DIR_CATALOG') && PHP_SAPI!=='cli' && !empty($request->server['HTTP_HOST']) && is_string($route) && !preg_match('~^(?:api|cron|startup|extension/payment)(?:/|$)~',$route);
    }

    public static function captureSession($registry): void {
        $session=$registry->get('session');
        if (!$session) { return; }
        $store=(int)$registry->get('config')->get('config_store_id');
        if (!self::permitted($registry)) { unset($session->data['codecart_campaign'][$store]); return; }
        $request=$registry->get('request');
        if (!self::storefront($registry) || ($request->server['REQUEST_METHOD'] ?? '')!=='GET' || strtolower((string)($request->server['HTTP_X_REQUESTED_WITH'] ?? ''))==='xmlhttprequest') { return; }
        $previous=$session->data['codecart_campaign'][$store] ?? [];
        $state=self::capture($request->get,is_array($previous)?$previous:[],true,time());
        if ($state) { $session->data['codecart_campaign'][$store]=$state; }
        else { unset($session->data['codecart_campaign'][$store]); }
    }

    /** Called after the order transaction commits. Analytics cannot abort an order. */
    public static function recordOrder($registry,int $order,int $store): void {
        try {
            if ($order<1 || $store!==(int)$registry->get('config')->get('config_store_id') || !self::storefront($registry) || !self::permitted($registry)) { return; }
            $session=$registry->get('session');
            $old=$session->data['codecart_campaign'][$store] ?? [];
            $state=self::capture([],is_array($old)?$old:[],true,time());
            if (empty($state['last'])) { return; }
            $db=$registry->get('db');
            $first=$state['first']['values'] ?? [];
            $last=$state['last']['values'];
            $json=json_encode($state,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            $db->query("INSERT INTO ".DB_PREFIX."codecart_order_campaign SET order_id=".$order.", store_id=".$store.", first_source='".$db->escape($first['utm_source'] ?? '')."', last_source='".$db->escape($last['utm_source'])."', medium='".$db->escape($last['utm_medium'] ?? '')."', campaign='".$db->escape($last['utm_campaign'] ?? '')."', attribution='".$db->escape($json)."', date_added=NOW() ON DUPLICATE KEY UPDATE order_id=order_id");
        } catch (\Throwable $e) {
            try { $registry->get('log')->write('Marketing Analytics PRO: order attribution unavailable ('.get_class($e).')'); } catch (\Throwable $ignored) {}
        }
    }

    public static function purge($registry): int {
        $db=$registry->get('db');
        $db->query("DELETE FROM ".DB_PREFIX."codecart_order_campaign WHERE date_added<DATE_SUB(NOW(),INTERVAL 90 DAY) ORDER BY date_added LIMIT 2000");
        return (int)$db->countAffected();
    }
}

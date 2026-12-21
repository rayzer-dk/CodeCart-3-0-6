<?php
namespace CodeCart\Core;

final class CookieConsent {
    const COOKIE = 'CCPCONSENT';
    const VERSION = 1;

    private $request;
    private $config;

    public function __construct($registry) {
        $this->request = $registry->get('request');
        $this->config = $registry->get('config');
    }

    public function enabled(): bool {
        return (bool)(int)$this->config->get('config_cookie_consent_status');
    }

    public function state(): array {
        $base = array('necessary' => true, 'analytics' => false, 'marketing' => false, 'version' => self::VERSION);
        if (!$this->enabled()) {
            $base['analytics'] = true;
            $base['marketing'] = true;
            return $base;
        }
        $decoded = $this->decision();
        if ($decoded === null) { return $base; }
        $base['analytics'] = $decoded['a'] === 1 || $decoded['a'] === true;
        $base['marketing'] = $decoded['m'] === 1 || $decoded['m'] === true;
        return $base;
    }

    public function hasDecision(): bool {
        if (!$this->enabled()) { return true; }
        return $this->decision() !== null;
    }

    private function decision(): ?array {
        $raw = $this->request->cookie[self::COOKIE] ?? '';
        if (!is_string($raw) || $raw === '' || strlen($raw) > 1024) { return null; }
        // PHP decodes cookie percent escapes; Request::clean then encodes quotes.
        // Restore only the bounded consent JSON structure, never arbitrary output.
        $decoded = json_decode(html_entity_decode(rawurldecode($raw), ENT_QUOTES, 'UTF-8'), true);
        if (!is_array($decoded) || ($decoded['v'] ?? null) !== self::VERSION
            || !in_array($decoded['a'] ?? null, [0,1,false,true], true)
            || !in_array($decoded['m'] ?? null, [0,1,false,true], true)) { return null; }
        return $decoded;
    }

    public function allowed(string $category): bool {
        $category = strtolower(trim($category));
        if ($category === 'necessary') { return true; }
        $state = $this->state();
        return !empty($state[$category]);
    }
}

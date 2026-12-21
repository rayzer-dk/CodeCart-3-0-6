<?php
namespace CodeCart\Core;

/** Bounded, admin-only parsing of manually selected Search Console and crawl evidence. */
final class SeoDiagnostics {
    public const MAX_BYTES = 500000;
    private const MAX_CRAWL_BYTES = 3000000;
    private const MAX_ROWS = 1000;

    private static function urlParts(string $url): ?array {
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f<>"\x60\\\\]/', $url) || str_contains($url, '#')) { return null; }
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) { return null; }
        $parts['scheme'] = strtolower($parts['scheme']);
        $parts['host'] = strtolower($parts['host']);
        $parts['port'] = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);
        $parts['path'] = $parts['path'] ?? '/';
        // Browsers normalize mixed escaped dot segments (e.g. %2e.) too.
        // Reject ambiguous separators and traversal before comparing store paths.
        if (preg_match('/%2f|%5c/i', $parts['path'])) { return null; }
        $decodedPath = rawurldecode($parts['path']);
        if (preg_match('#(?:^|/)\.{1,2}(?:/|$)#', $decodedPath) || preg_match('/[\x00-\x1f\x7f\\\\]|%2e|%2f|%5c/i', $decodedPath)) { return null; }
        return $parts;
    }

    /** Do not fetch imported URLs, and do not mix reports from a different store origin/path. */
    public static function belongs(string $url, string $base): bool {
        $p = self::urlParts($url);
        $b = self::urlParts($base);
        if (!$p || !$b || $p['scheme'] !== $b['scheme'] || $p['host'] !== $b['host'] || $p['port'] !== $b['port']) { return false; }
        $prefix = rtrim($b['path'], '/');
        return $p['path'] === $prefix || str_starts_with($p['path'], $prefix . '/');
    }

    private static function date(string $date): \DateTimeImmutable {
        $result = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('America/Los_Angeles'));
        if (!$result || $result->format('Y-m-d') !== $date) { throw new \InvalidArgumentException('dates'); }
        return $result;
    }

    private static function period(array $range): array {
        if (count($range) !== 2 || !is_string($range[0] ?? null) || !is_string($range[1] ?? null)) { throw new \InvalidArgumentException('dates'); }
        $first = self::date($range[0]);
        $last = self::date($range[1]);
        $days = $first->diff($last)->days + 1;
        if ($last < $first || $days > 365 || $last >= new \DateTimeImmutable('today', new \DateTimeZone('America/Los_Angeles'))) { throw new \InvalidArgumentException('dates'); }
        return [$first, $last, $days];
    }

    private static function metric(string $raw): int {
        if (!preg_match('/^[0-9]{1,12}$/D', $raw)) { throw new \InvalidArgumentException('metrics'); }
        return (int)$raw;
    }

    private static function csv(string $raw, array $range, string $base): array {
        if ($raw === '' || strlen($raw) > self::MAX_BYTES || !mb_check_encoding($raw, 'UTF-8') || str_contains($raw, "\0")) { throw new \InvalidArgumentException('file'); }
        [$first, $last, $days] = self::period($range);
        $fp = fopen('php://memory', 'w+b');
        if (!$fp) { throw new \RuntimeException('stream'); }
        try {
            fwrite($fp, preg_replace('/^\xEF\xBB\xBF/', '', $raw));
            rewind($fp);
            $header = fgetcsv($fp, 0, ',', '"', '');
            if (!is_array($header)) { throw new \InvalidArgumentException('header'); }
            $header = array_map(static function ($s) { return strtolower(trim((string)$s)); }, $header);
            if (count($header) !== count(array_unique($header))) { throw new \InvalidArgumentException('header'); }
            $kind = $header[0] === 'date' ? 'chart' : (in_array($header[0], ['top pages','page','pages','url'], true) ? 'pages' : '');
            $ci = array_search('clicks', $header, true);
            $ii = array_search('impressions', $header, true);
            if (!$kind || $ci === false || $ii === false) { throw new \InvalidArgumentException('header'); }
            $allowed = [$header[0], 'clicks', 'impressions', 'ctr', 'position'];
            if (array_diff($header, $allowed)) { throw new \InvalidArgumentException('header'); }
            $rows = [];
            $totals = ['clicks'=>0,'impressions'=>0];
            while (($row = fgetcsv($fp, 0, ',', '"', '')) !== false) {
                if ($row === [null]) { continue; }
                if (count($rows) >= self::MAX_ROWS || count($row) !== count($header)) { throw new \InvalidArgumentException('rows'); }
                $key = trim((string)$row[0]);
                if ($key === '' || isset($rows[$key])) { throw new \InvalidArgumentException('rows'); }
                if ($kind === 'chart') {
                    $date = self::date($key);
                    if ($date < $first || $date > $last) { throw new \InvalidArgumentException('dates'); }
                } elseif (!self::belongs($key, $base)) { throw new \InvalidArgumentException('store'); }
                $clicks = self::metric(trim((string)$row[$ci]));
                $impressions = self::metric(trim((string)$row[$ii]));
                if ($clicks > $impressions) { throw new \InvalidArgumentException('metrics'); }
                $rows[$key] = ['clicks'=>$clicks, 'impressions'=>$impressions];
                $totals['clicks'] += $clicks;
                $totals['impressions'] += $impressions;
            }
            if ($kind === 'chart' && count($rows) !== $days) { throw new \InvalidArgumentException('dates'); }
            if (!$rows && $kind === 'pages') { throw new \InvalidArgumentException('rows'); }
            return ['kind'=>$kind, 'rows'=>$rows, 'totals'=>$totals];
        } finally { fclose($fp); }
    }

    public static function compare(string $current, string $previous, array $currentRange, array $previousRange, string $base): array {
        [$currentFirst, , $currentDays] = self::period($currentRange);
        [, $previousLast, $previousDays] = self::period($previousRange);
        if ($currentDays !== $previousDays || $previousLast >= $currentFirst) { throw new \InvalidArgumentException('dates'); }
        $now = self::csv($current, $currentRange, $base);
        $before = self::csv($previous, $previousRange, $base);
        if ($now['kind'] !== $before['kind']) { throw new \InvalidArgumentException('header'); }
        $drops = [];
        if ($now['kind'] === 'pages') {
            foreach (array_intersect_key($now['rows'], $before['rows']) as $url => $row) {
                $prior = $before['rows'][$url];
                $delta = $row['clicks'] - $prior['clicks'];
                if ($delta < 0 || $row['impressions'] < $prior['impressions']) {
                    $drops[] = ['url'=>$url,'clicks'=>$row['clicks'],'previous_clicks'=>$prior['clicks'],'click_delta'=>$delta,'impression_delta'=>$row['impressions']-$prior['impressions']];
                }
            }
            usort($drops, static function ($a, $b) { return [$a['click_delta'],$a['impression_delta'],$a['url']] <=> [$b['click_delta'],$b['impression_delta'],$b['url']]; });
        }
        return ['kind'=>$now['kind'],'current_range'=>$currentRange,'previous_range'=>$previousRange,
            'current'=>$now['totals'],'previous'=>$before['totals'],
            'click_delta'=>$now['totals']['clicks']-$before['totals']['clicks'],
            'impression_delta'=>$now['totals']['impressions']-$before['totals']['impressions'],
            'current_rows'=>count($now['rows']),'previous_rows'=>count($before['rows']),
            'missing_in_current'=>count(array_diff_key($before['rows'],$now['rows'])),
            'new_in_current'=>count(array_diff_key($now['rows'],$before['rows'])),
            'drops_total'=>count($drops),'drops'=>array_slice($drops,0,50)];
    }

    /** Invert only the HTML escaping performed once by OpenCart Request::clean(). */
    public static function inspectionRequestUrl($input): string {
        if (!is_string($input) || strlen($input)>12000) { return ''; }
        return htmlspecialchars_decode($input, ENT_COMPAT);
    }

    /** URL Inspection API response does not echo the requested URL. Pair it explicitly with the selected URL. */
    public static function inspection(string $raw, string $url, string $base): array {
        if (!self::belongs($url,$base) || $raw === '' || strlen($raw)>self::MAX_BYTES) { throw new \InvalidArgumentException('inspection'); }
        $decoded=json_decode($raw,true,32);
        $data=$decoded['inspectionResult']['indexStatusResult']??null;
        if (!is_array($data) || !in_array($data['verdict']??null,['VERDICT_UNSPECIFIED','PASS','PARTIAL','FAIL','NEUTRAL'],true)) { throw new \InvalidArgumentException('inspection'); }
        $output=['url'=>$url,'verdict'=>$data['verdict']];
        foreach (['coverageState','robotsTxtState','indexingState','pageFetchState','lastCrawlTime','googleCanonical','userCanonical'] as $key) {
            $value=$data[$key]??'';
            if (!is_string($value) || strlen($value)>2048) { throw new \InvalidArgumentException('inspection'); }
            $output[$key]=$value;
        }
        return $output;
    }

    public static function crawl(string $raw, string $base): array {
        if ($raw === '' || strlen($raw)>self::MAX_CRAWL_BYTES) { throw new \InvalidArgumentException('file'); }
        $data = json_decode($raw,true,32);
        if (!is_array($data) || ($data['scope'] ?? '') !== 'homepage_and_sampled_sitemap_pages' || !is_string($data['root'] ?? null) || !self::belongs($data['root'],$base) || !is_bool($data['incomplete'] ?? null) || !is_array($data['pages'] ?? null) || !array_is_list($data['pages']) || count($data['pages'])>20000) { throw new \InvalidArgumentException('crawl'); }
        $allowedStatuses=['ok','not_checked','noindex','noncanonical','homepage','possible_orphan','not_reached_from_home_in_sample','linked','not_html','redirect','fetch_error','blocked'];
        $allowedIssues=['multiple_canonicals','missing_canonical','duplicate_hreflang','missing_hreflang_return','missing_hreflang_self','canonical_hreflang_conflict'];
        $count = ['noncanonical'=>0,'noindex'=>0,'possible_orphan'=>0,'unchecked'=>0,'observations'=>0];
        $rows=[]; $seen=[];
        foreach ($data['pages'] as $page) {
            if (!is_array($page) || !is_string($page['url']??null) || !self::belongs($page['url'],$base) || isset($seen[$page['url']]) || !in_array($page['status']??null,$allowedStatuses,true) || !is_int($page['incoming_sample']??null) || $page['incoming_sample']<0) { throw new \InvalidArgumentException('crawl'); }
            $seen[$page['url']]=true;
            $status=$page['status'];
            if (array_key_exists($status,$count)) { ++$count[$status]; }
            if (in_array($status,['not_checked','fetch_error','blocked','not_html','redirect'],true)) { ++$count['unchecked']; }
            $observations=$page['observations']??[];
            if (!is_array($observations) || !array_is_list($observations) || count($observations)>count($allowedIssues)) { throw new \InvalidArgumentException('crawl'); }
            foreach ($observations as $issue) {
                if (!in_array($issue,$allowedIssues,true)) { throw new \InvalidArgumentException('crawl'); }
            }
            $observations=array_values(array_unique($observations));
            if ($observations) { ++$count['observations']; }
            if (count($rows)<100 && ($observations || in_array($status,['noncanonical','noindex','possible_orphan','not_reached_from_home_in_sample','fetch_error','blocked','redirect'],true))) {
                $canon=$page['canonical']??'';
                if (!is_string($canon) || strlen($canon)>2048) { throw new \InvalidArgumentException('crawl'); }
                $rows[]=['url'=>$page['url'],'status'=>$status,'incoming'=>$page['incoming_sample'],'canonical'=>$canon,'observations'=>$observations];
            }
        }
        return ['pages'=>count($seen),'sample_incomplete'=>$data['incomplete'] || $count['unchecked']>0,'counts'=>$count,'rows'=>$rows,'has_observations'=>isset($data['observations_version']) && $data['observations_version']===1];
    }
}

<?php
namespace CodeCart\Core;

/** Explicitly imported daily advertising totals, never inferred spend. */
final class CampaignSpend {
    public static function parse(string $csv): array {
        if (strlen($csv)>250000 || !mb_check_encoding($csv,'UTF-8')) { throw new \InvalidArgumentException('Invalid CSV size or encoding'); }
        $csv=preg_replace('/^\xEF\xBB\xBF/','',$csv);
        $lines=preg_split('/\r\n|\r|\n/',$csv);
        $header=['date','source','medium','campaign','currency','spend'];
        $first=trim((string)array_shift($lines));
        $delimiter=null;
        foreach ([',',';'] as $candidate) {
            if (str_getcsv($first,$candidate,'"','')===$header) { $delimiter=$candidate; break; }
        }
        if ($delimiter===null) { throw new \InvalidArgumentException('Invalid CSV header'); }
        $rows=[]; $seen=[];
        foreach ($lines as $line) {
            if (trim($line)==='') { continue; }
            if (count($rows)>=500) { throw new \InvalidArgumentException('Too many CSV rows'); }
            $fields=array_map('trim',str_getcsv($line,$delimiter,'"',''));
            if (count($fields)!==6) { throw new \InvalidArgumentException('Invalid CSV columns'); }
            [$date,$source,$medium,$campaign,$currency,$spend]=$fields;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) || !checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)) || $date<'2000-01-01' || $date>date('Y-m-d')) { throw new \InvalidArgumentException('Invalid date'); }
            foreach ([$source,$medium,$campaign] as $tag) {
                if (strlen($tag)>160 || !preg_match('/^[\p{L}\p{N} _.-]*$/uD',$tag)) { throw new \InvalidArgumentException('Invalid campaign tag'); }
            }
            if ($source==='' || $campaign==='' || !preg_match('/^[A-Z]{3}$/D',$currency) || !preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D',$spend)) { throw new \InvalidArgumentException('Invalid campaign amount or currency'); }
            $key=mb_strtolower(implode("\x1f",[$date,$source,$medium,$campaign,$currency]),'UTF-8');
            if (isset($seen[$key])) { throw new \InvalidArgumentException('Duplicate daily total'); }
            $seen[$key]=true; $rows[]=compact('date','source','medium','campaign','currency','spend');
        }
        if (!$rows) { throw new \InvalidArgumentException('Empty CSV'); }
        return $rows;
    }

    public static function install($db): void {
        $db->query("CREATE TABLE IF NOT EXISTS ".DB_PREFIX."codecart_campaign_spend (store_id INT UNSIGNED NOT NULL, spend_date DATE NOT NULL, source VARCHAR(160) NOT NULL, medium VARCHAR(160) NOT NULL, campaign VARCHAR(160) NOT NULL, currency CHAR(3) NOT NULL, spend DECIMAL(14,4) UNSIGNED NOT NULL, PRIMARY KEY(store_id,spend_date,source,medium,campaign,currency)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function import($db,int $store,string $csv): int {
        $rows=self::parse($csv);
        self::install($db);
        $db->beginTransaction();
        try {
            foreach ($rows as $row) {
                $values=array_map(static fn($v)=>"'".$db->escape($v)."'",$row);
                $db->query("INSERT INTO ".DB_PREFIX."codecart_campaign_spend (store_id,spend_date,source,medium,campaign,currency,spend) VALUES (".$store.",".implode(',',$values).") ON DUPLICATE KEY UPDATE spend=VALUES(spend)");
            }
            $db->commit();
        } catch (\Throwable $e) { $db->rollback(); throw $e; }
        return count($rows);
    }

    /** Calendar-day report by last tagged source, medium, campaign and order currency. */
    public static function report($db,int $store,int $days,array $statuses,string $search): array {
        $days=max(1,min(90,$days))-1;
        $status=implode(',',array_map('intval',$statuses));
        $start="DATE_SUB(CURDATE(), INTERVAL ".$days." DAY)";
        $end="DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
        $spend="SELECT source,medium,campaign,currency,0 AS orders,0 AS revenue,spend AS cost,1 AS imported FROM ".DB_PREFIX."codecart_campaign_spend WHERE store_id=".$store." AND spend_date>=".$start." AND spend_date<".$end;
        $orders="SELECT a.last_source AS source,a.medium,a.campaign,CONVERT(o.currency_code USING utf8mb4) COLLATE utf8mb4_unicode_ci AS currency,1 AS orders,o.total*o.currency_value AS revenue,0 AS cost,0 AS imported FROM ".DB_PREFIX."codecart_order_campaign a JOIN `".DB_PREFIX."order` o ON o.order_id=a.order_id AND o.store_id=a.store_id WHERE a.store_id=".$store." AND a.last_source<>'' AND a.date_added>=".$start." AND a.date_added<".$end." AND o.order_status_id IN (".($status!==''?$status:'0').")";
        $where='';
        if ($search!=='') {
            $term=$db->escape(str_replace(['!','%','_'],['!!','!%','!_'],$search));
            $where=" WHERE (source LIKE '%".$term."%' ESCAPE '!' OR medium LIKE '%".$term."%' ESCAPE '!' OR campaign LIKE '%".$term."%' ESCAPE '!')";
        }
        return $db->query("SELECT source,medium,campaign,currency,SUM(orders) AS orders,ROUND(SUM(revenue),2) AS revenue,ROUND(SUM(cost),4) AS cost,SUM(imported) AS imported,CASE WHEN SUM(cost)>0 AND ".($status!==''?'1':'0')."=1 THEN ROUND(SUM(revenue)/SUM(cost),2) ELSE NULL END AS roas FROM (".$spend." UNION ALL ".$orders.") spend_report".$where." GROUP BY source,medium,campaign,currency ORDER BY SUM(cost) DESC,SUM(revenue) DESC,source,medium,campaign,currency LIMIT 200")->rows;
    }
}

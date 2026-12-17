<?php
define('DB_PREFIX','oc_');
require dirname(__DIR__).'/upload/system/library/codecart/src/CampaignSpend.php';
use CodeCart\Core\CampaignSpend;
$csv="date,source,medium,campaign,currency,spend\n2025-01-01,google,cpc,winter,DKK,123.45";
$r=CampaignSpend::parse($csv);
if (count($r)!==1 || $r[0]['spend']!=='123.45') throw new RuntimeException('Invalid parsing');
foreach ([$csv."\n2025-01-01,google,cpc,winter,DKK,2",str_replace('123.45','-1',$csv),str_replace('2025-01-01','2025-02-30',$csv),str_replace('DKK','DK',$csv)] as $bad) {
    try { CampaignSpend::parse($bad); throw new RuntimeException('Invalid input accepted'); } catch (InvalidArgumentException $expected) {}
}
$db=new class { public $sql='';public function escape($v){return addslashes($v);}public function query($s){$this->sql=$s;return (object)['rows'=>[]];} };
CampaignSpend::report($db,3,7,[5],'winter');
foreach (['store_id=3','INTERVAL 6 DAY','GROUP BY source,medium,campaign,currency','CASE WHEN SUM(cost)>0','o.order_status_id IN (5)'] as $part) if (!str_contains($db->sql,$part)) throw new RuntimeException('Missing report scope');
echo "PASS campaign spend CSV validation and ROAS grouping\n";

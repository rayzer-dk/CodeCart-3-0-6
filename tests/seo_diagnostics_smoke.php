<?php
require dirname(__DIR__).'/upload/system/library/codecart/src/SeoDiagnostics.php';

use CodeCart\Core\SeoDiagnostics;
function check($ok, $name) {
    if (!$ok) { fwrite(STDERR,"FAIL $name\n"); exit(1); }
    echo "PASS $name\n";
}
function rejects(callable $fn, string $reason) {
    try { $fn(); } catch (InvalidArgumentException $e) { return $e->getMessage()===$reason; }
    return false;
}
$site='https://store.example/shop/';
$from=['2026-01-03','2026-01-04'];
$prior=['2026-01-01','2026-01-02'];
$head="Date,Clicks,Impressions,CTR,Position\n";
$now=$head."2026-01-03,8,90,8.88%,3\n2026-01-04,7,80,8.75%,3";
$before=$head."2026-01-01,10,100,10%,3\n2026-01-02,10,100,10%,3";
$chart=SeoDiagnostics::compare("\xef\xbb\xbf".$now,$before,$from,$prior,$site);
check($chart['kind']==='chart' && $chart['current']['clicks']===15 && $chart['previous']['impressions']===200 && $chart['click_delta']===-5 && $chart['impression_delta']===-30,'chart property totals');
check(rejects(fn()=>SeoDiagnostics::compare($now,$before,['2026-01-03','2026-01-05'],$prior,$site),'dates'),'unequal periods rejected');
check(rejects(fn()=>SeoDiagnostics::compare($now,$before,$from,$from,$site),'dates'),'overlap rejected');
check(rejects(fn()=>SeoDiagnostics::compare($head."2026-01-03,8,90,8%,3",$before,$from,$prior,$site),'dates'),'missing chart dates rejected');
check(rejects(fn()=>SeoDiagnostics::compare(str_replace('8,90','100,90',$now),$before,$from,$prior,$site),'metrics'),'invalid metrics rejected');
check(rejects(fn()=>SeoDiagnostics::compare(str_replace('2026-01-04','2026-01-03',$now),$before,$from,$prior,$site),'rows'),'duplicate dates rejected');
$ph="Top pages,Clicks,Impressions,CTR,Position\n";
$a=$site.'a';$b=$site.'b';$c=$site.'c';
$pages=$ph."$a,10,50,20%,2\n$b,5,50,10%,2";
$old=$ph."$a,20,80,25%,2\n$c,100,150,66%,2";
$report=SeoDiagnostics::compare($pages,$old,$from,$prior,$site);
check($report['kind']==='pages' && $report['missing_in_current']===1 && $report['new_in_current']===1 && count($report['drops'])===1 && $report['drops'][0]['url']===$a && $report['drops'][0]['click_delta']===-10,'page drops only intersection, absent unknown');
check(rejects(fn()=>SeoDiagnostics::compare($pages,$before,$from,$prior,$site),'header'),'wrong export dimensions rejected');
check(rejects(fn()=>SeoDiagnostics::compare(str_replace($a,'https://other.example/a',$pages),$old,$from,$prior,$site),'store'),'wrong origin rejected');
check(!SeoDiagnostics::belongs('https://store.example/shopper/a',$site) && !SeoDiagnostics::belongs('https://store.example/shop/../outside',$site) && !SeoDiagnostics::belongs('https://store.example/shop/%2e%2e/outside',$site) && !SeoDiagnostics::belongs('https://store.example/shop/%2Foutside',$site) && !SeoDiagnostics::belongs('https://store.example:444/shop/a',$site) && !SeoDiagnostics::belongs('https://store.example@evil.example/shop/a',$site) && !SeoDiagnostics::belongs('javascript:alert(1)',$site),'strict scoped store URLs');
check(SeoDiagnostics::belongs('https://STORE.EXAMPLE:443/shop/a?cat=1',$site),'default port and case allowed');
foreach (['%2e.','.%2E','%2e%2e','%252e%252e','%2F','%5C','%255c'] as $segment) {
    check(!SeoDiagnostics::belongs($site.$segment.'/private',$site),'ambiguous path segment rejected: '.$segment);
}
check(SeoDiagnostics::belongs($site.'sku%2E1/canonical',$site),'ordinary encoded dot in a valid segment');
$sample=['scope'=>'homepage_and_sampled_sitemap_pages','root'=>$site,'incomplete'=>true,'observations_version'=>1,'pages'=>[
    ['url'=>$a,'status'=>'possible_orphan','incoming_sample'=>0,'canonical'=>$a,'observations'=>['missing_hreflang_return']],
    ['url'=>$b,'status'=>'not_checked','incoming_sample'=>0,'canonical'=>'','observations'=>[]],
    ['url'=>$c,'status'=>'noncanonical','incoming_sample'=>1,'canonical'=>$a,'observations'=>['multiple_canonicals']]
]];
$crawl=SeoDiagnostics::crawl(json_encode($sample),$site);
check($crawl['sample_incomplete'] && $crawl['counts']['noncanonical']===1 && $crawl['counts']['possible_orphan']===1 && $crawl['counts']['observations']===2 && $crawl['counts']['unchecked']===1 && count($crawl['rows'])===2,'bounded graph evidence');
$sample['pages'][0]['url']='https://evil.example/';
check(rejects(fn()=>SeoDiagnostics::crawl(json_encode($sample),$site),'crawl'),'cross-store crawl rejected');
$inspect=['inspectionResult'=>['indexStatusResult'=>['verdict'=>'PASS','googleCanonical'=>$a,'userCanonical'=>$a,'coverageState'=>'Submitted and indexed']]];
$inspection=SeoDiagnostics::inspection(json_encode($inspect),$a,$site);
check($inspection['verdict']==='PASS' && $inspection['googleCanonical']===$a && $inspection['robotsTxtState']==='','actual API result, absent unknown');
check(rejects(fn()=>SeoDiagnostics::inspection('{}',$a,$site),'inspection'),'no invented index verdict');
check(rejects(fn()=>SeoDiagnostics::inspection(json_encode($inspect),'https://evil.example/a',$site),'inspection'),'inspection wrong store rejected');
$rawQuery=$a.'?a=1&b=2';
$cleanQuery=trim(htmlspecialchars($rawQuery,ENT_COMPAT,'UTF-8'));
$query=SeoDiagnostics::inspectionRequestUrl($cleanQuery);
check($query===$rawQuery && SeoDiagnostics::inspection(json_encode($inspect),$query,$site)['url']===$rawQuery,'OpenCart request ampersands decoded once');
$literal=$a.'?note=&amp;next=2';
check(SeoDiagnostics::inspectionRequestUrl(htmlspecialchars($literal,ENT_COMPAT,'UTF-8'))===$literal,'no second HTML decode');
$xss=$a.'?q=<script>alert(1)</script>';
check(rejects(fn()=>SeoDiagnostics::inspection(json_encode($inspect),SeoDiagnostics::inspectionRequestUrl(htmlspecialchars($xss,ENT_COMPAT,'UTF-8')),$site),'inspection'),'decoded dangerous raw URL rejected');
echo "SEO diagnostics fixtures complete. No Google connection or live crawl.\n";

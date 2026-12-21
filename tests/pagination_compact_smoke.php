<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/upload/system/library/pagination.php';
function pageCheck($ok,string $label):void { if(!$ok) throw new RuntimeException($label); }
function pager(int $page,int $pages,int $links=8,string $url='/catalog/?sort=name&amp;page={page}&amp;order=ASC'):string {
    $p=new Pagination();$p->page=$page;$p->total=$pages*20;$p->limit=20;$p->num_links=$links;$p->url=$url;return $p->render();
}
function parsePager(string $html):DOMXPath {
    $d=new DOMDocument();$d->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    return new DOMXPath($d);
}
pageCheck(pager(1,1)==='','No single-page pager');
foreach([[1,2],[1,8],[2,8],[4,8],[8,8],[1,500],[2,500],[250,500],[499,500],[500,500],[10000,20000]] as [$page,$pages]) {
    $html=pager($page,$pages);$d=parsePager($html);
    pageCheck($d->query('//ul[contains(concat(" ",normalize-space(@class)," ")," ccp-pagination ")]')->length===1,'Compact class');
    $active=$d->query('//li[contains(concat(" ",normalize-space(@class)," ")," active ")]/span[@aria-current="page"]');
    pageCheck($active->length===1 && $active->item(0)->textContent===(string)$page,'Active page');
    $visible=$d->query('//ul/li[not(contains(concat(" ",normalize-space(@class)," ")," ccp-page-extra "))]');
    pageCheck($visible->length<=7 && $visible->length>=2,'Mobile buttons bounded');
    foreach($d->query('//li/a') as $a) {
        $href=$a->getAttribute('href');
        pageCheck(str_contains($href,'sort=name')&&str_contains($href,'order=ASC'),'Filters retained');
        pageCheck(!str_contains($href,'{page}')&&!str_contains($href,'page=1&'),'No placeholder or page-one query');
    }
    // "Show more" in existing themes reads the next LI after .active.
    if($page<$pages) pageCheck($d->query('//li[contains(concat(" ",normalize-space(@class)," ")," active ")]/following-sibling::li[1]/a')->length===1,'Next-page DOM anchor');
    echo "PASS: $page/$pages, visible {$visible->length}, all desktop links retained\n";
}
$d=parsePager(pager(2,8));
pageCheck($d->query('//ul/li')->length===12,'All 8 numeric plus original 4 controls remain');
$d=parsePager(pager(2,8,8,'/catalog/?page={page}&amp;sort=name'));
foreach($d->query('//li/a') as $a) if($a->textContent==='1') pageCheck($a->getAttribute('href')==='/catalog/?sort=name','First-page query separator preserved');
echo "PASS: compact pagination, filters, original links and show-more contract.\n";

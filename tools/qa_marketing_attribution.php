<?php
require_once dirname(__DIR__).'/upload/system/library/codecart/src/CampaignAttribution.php';
use CodeCart\Core\CampaignAttribution;
function campaignAssert($actual,$expected) { if ($actual!==$expected) { throw new RuntimeException(var_export([$actual,$expected],true)); } }
$first=CampaignAttribution::capture(['utm_source'=>'google','utm_campaign'=>'winter'],[],true,100);
$last=CampaignAttribution::capture(['utm_source'=>'facebook','utm_term'=>['invalid'],'utm_content'=>'test@example.com'],$first,true,200);
campaignAssert($last['first']['values']['utm_source'],'google');
campaignAssert($last['last']['values'],['utm_source'=>'facebook']);
campaignAssert(CampaignAttribution::capture([],$last,true,201),$last);
campaignAssert(CampaignAttribution::capture([],$last,false,201),[]);
campaignAssert(CampaignAttribution::capture([],$last,true,3000000),[]);
campaignAssert(CampaignAttribution::capture(['utm_source'=>'<script>'],[],true,100),[]);
echo "PASS: campaign normalization, first/last touch, consent, expiry\n";

$items=[['product_id'=>3,'quantity'=>2],['product_id'=>4,'quantity'=>1]];
$marker=['at'=>100,'fingerprint'=>CampaignAttribution::cartFingerprint($items)];
campaignAssert(CampaignAttribution::matchesWebMcpCart($marker,array_reverse($items),101),true);
campaignAssert(CampaignAttribution::matchesWebMcpCart($marker,[['product_id'=>3,'quantity'=>1],['product_id'=>4,'quantity'=>1]],101),false);
campaignAssert(CampaignAttribution::matchesWebMcpCart($marker,$items,7301),false);
campaignAssert(CampaignAttribution::matchesWebMcpCart($marker,[],101),false);
campaignAssert(CampaignAttribution::matchesWebMcpCart($marker,$items,99),false);
echo "PASS: WebMCP matching cart scope and expiry\n";

<?php
declare(strict_types=1);
// Minimal regression fixture for the optional checkout OCMOD, no theme files shipped.
$xml = simplexml_load_file(dirname(__DIR__).'/bonus-source/unishop2_compatibility/install.xml');
$ops = $xml->xpath('/modification/file[@path="catalog/controller/checkout/uni_checkout.php"]/operation');
if (count($ops) !== 1 || (string)$ops[0]['error'] !== 'skip') { throw new RuntimeException('Related-price operation missing or mandatory'); }
$op=$ops[0];
$search=trim((string)$op->search);
$replace=trim((string)$op->add);
$fixture= <<<'PHP'
if ((float)$result['special']) {
					$price = $this->currency->format($this->tax->calculate($result['special'], $result['tax_class_id'], $this->config->get('config_tax')), $currency);
				}
					
				if ($this->config->get('config_tax')) {
					$tax = $this->currency->format((float)$result['special'] ? $result['special'] : $result['price'], $currency);
				} else {
					$tax = false;
				}
				
				if ($this->config->get('config_review_status')) {
					$rating = (int)$result['rating'];
				} else {
					$rating = false;
				}
				
				$new_data = $this->model_extension_module_uni_new_data->getNewData($result);
			
				if($new_data['special_date_end']) {
					$data['show_timer'] = true;
				}
					
				if($result['quantity'] > 0)	{
					$products[] = [
						'product_id' 	=> $result['product_id'],
						'thumb'   	 	=> $image,
						'name'    		=> $result['name'],
						'price'   	 	=> $price,
						'special' 	 	=> $special,
						'price_value' 	=> $this->tax->calculate($result['price'], $result['tax_class_id'], $this->config->get('config_tax'))*$this->currency->getValue($currency),
						'special_value'	=> $this->tax->calculate($result['special'], $result['tax_class_id'], $this->config->get('config_tax'))*$this->currency->getValue($currency),
];
}
PHP;
$patched=preg_replace($search,$replace,$fixture,1,$count);
if ($count !== 1 || $patched === null || !str_contains($patched,'$special = ($price !== false && $has_special)') || !str_contains($patched,"? $". "this->currency->format") || preg_match($search,$patched)) {
    throw new RuntimeException('Related price patch did not apply once');
}
token_get_all('<?php function fixture() {'.$patched.'}', TOKEN_PARSE);
if (preg_replace($search,$replace,$patched,1,$count) !== $patched || $count !== 0) { throw new RuntimeException('Patch is not idempotent'); }
$unknown=str_replace("'special_value'", "'different_value'", $fixture);
if (preg_replace($search,$replace,$unknown,1,$count) !== $unknown || $count !== 0) { throw new RuntimeException('Unknown theme must not be changed'); }
echo "PASS: related-price atomic OCMOD, PHP syntax and guarded fallback.\n";

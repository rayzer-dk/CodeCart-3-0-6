<?php
namespace CodeCart\Core;

/** Explicit groups of independent products, labelled by existing attributes. */
final class ProductVariants {
    private $db;
    private $config;
    public function __construct($registry) { $this->db=$registry->get('db'); $this->config=$registry->get('config'); }
    public static function parseIds(string $raw,int $limit): array {
        if (strlen($raw)>4000 || !preg_match('/^\s*[1-9][0-9]*(?:[\s,;]+[1-9][0-9]*)*\s*$/D',$raw)) { throw new \InvalidArgumentException('Invalid IDs'); }
        $parts=preg_split('/[\s,;]+/',trim($raw));
        $ids=array_map('intval',$parts);
        if (count($ids)>$limit || count(array_unique($ids))!==count($ids) || min($ids)<1 || max($ids)>2147483647) { throw new \InvalidArgumentException('Invalid or duplicate IDs'); }
        return $ids;
    }

    /** Return labels only if each product has all selected axes and distinct combinations. */
    public static function labels(array $ids,array $axes,array $rows): array {
        $map=[]; $names=[];
        foreach ($rows as $row) {
            $id=(int)$row['product_id']; $axis=(int)$row['attribute_id'];
            $value=trim((string)$row['text']);
            if ($value!=='' && strlen($value)<=200 && mb_check_encoding($value,'UTF-8')) {
                $map[$id][$axis]=$value; $names[$axis]=trim((string)$row['name']);
            }
        }
        $result=[]; $seen=[];
        foreach ($ids as $id) {
            $tuple=[]; $labels=[];
            foreach ($axes as $axis) {
                if (!isset($map[$id][$axis]) || empty($names[$axis])) { throw new \InvalidArgumentException('Missing attribute value'); }
                $value=$map[$id][$axis];
                $tuple[]=mb_strtolower(preg_replace('/[\p{Z}\s]+/u',' ',$value) ?? $value,'UTF-8');
                $labels[]=$names[$axis].': '.$value;
            }
            $key=json_encode($tuple,JSON_THROW_ON_ERROR);
            if (isset($seen[$key])) { throw new \InvalidArgumentException('Duplicate variant combination'); }
            $seen[$key]=true; $result[$id]=implode(' · ',$labels);
        }
        return $result;
    }

    public function install(): void {
        $this->db->query("CREATE TABLE IF NOT EXISTS ".DB_PREFIX."codecart_variant_family (family_id INT UNSIGNED NOT NULL AUTO_INCREMENT,name VARCHAR(191) NOT NULL,axes VARCHAR(255) NOT NULL,date_modified DATETIME NOT NULL,PRIMARY KEY(family_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->query("CREATE TABLE IF NOT EXISTS ".DB_PREFIX."codecart_variant_member (product_id INT UNSIGNED NOT NULL,family_id INT UNSIGNED NOT NULL,PRIMARY KEY(product_id),KEY family_id(family_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function listFamilies(): array {
        return $this->db->query("SELECT f.family_id,f.name,f.axes,COUNT(m.product_id) AS members FROM ".DB_PREFIX."codecart_variant_family f LEFT JOIN ".DB_PREFIX."codecart_variant_member m ON m.family_id=f.family_id GROUP BY f.family_id,f.name,f.axes ORDER BY f.family_id DESC LIMIT 200")->rows;
    }

    public function getFamily(int $id): array {
        if ($id<1) { return []; }
        $q=$this->db->query("SELECT * FROM ".DB_PREFIX."codecart_variant_family WHERE family_id=".$id);
        if (!$q->num_rows) { return []; }
        $row=$q->row;
        $row['products']=array_map('intval',array_column($this->db->query("SELECT product_id FROM ".DB_PREFIX."codecart_variant_member WHERE family_id=".$id." ORDER BY product_id")->rows,'product_id'));
        return $row;
    }

    private function values(array $ids,array $axes,int $lang): array {
        if (!$ids || !$axes) { return []; }
        return $this->db->query("SELECT pa.product_id,pa.attribute_id,pa.text,ad.name FROM ".DB_PREFIX."product_attribute pa JOIN ".DB_PREFIX."attribute_description ad ON ad.attribute_id=pa.attribute_id AND ad.language_id=pa.language_id WHERE pa.product_id IN (".implode(',',array_map('intval',$ids)).") AND pa.attribute_id IN (".implode(',',array_map('intval',$axes)).") AND pa.language_id=".$lang)->rows;
    }

    /** Conservative preview only. Never assign a product to a family automatically. */
    public function suggest(int $seed,string $prefix,string $rawAxes,int $lang): array {
        $prefix=trim($prefix);
        if ($seed<1 || $lang<1 || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]{2,63}$/uD',$prefix)) { throw new \InvalidArgumentException('Invalid model or SKU prefix'); }
        $axes=self::parseIds($rawAxes,5);
        $pattern=$this->db->escape(str_replace(['!','%','_'],['!!','!%','!_'],$prefix));
        $sql="SELECT DISTINCT p.product_id,p.model,p.sku,pd.name FROM ".DB_PREFIX."product seed JOIN ".DB_PREFIX."product_to_category sc ON sc.product_id=seed.product_id JOIN ".DB_PREFIX."product_to_category pc ON pc.category_id=sc.category_id JOIN ".DB_PREFIX."product p ON p.product_id=pc.product_id AND p.manufacturer_id=seed.manufacturer_id JOIN ".DB_PREFIX."product_description pd ON pd.product_id=p.product_id AND pd.language_id=".$lang." LEFT JOIN ".DB_PREFIX."codecart_variant_member m ON m.product_id=p.product_id WHERE seed.product_id=".$seed." AND m.product_id IS NULL AND (p.model LIKE '".$pattern."%' ESCAPE '!' OR p.sku LIKE '".$pattern."%' ESCAPE '!') ORDER BY p.product_id LIMIT 51";
        $rows=$this->db->query($sql)->rows;
        $ids=array_map('intval',array_column($rows,'product_id'));
        if (count($ids)<2 || count($ids)>50 || !in_array($seed,$ids,true)) { throw new \InvalidArgumentException('Preview needs 2 to 50 ungrouped products including seed'); }
        $labels=self::labels($ids,$axes,$this->values($ids,$axes,$lang));
        foreach ($rows as &$row) { $row['label']=$labels[(int)$row['product_id']]; } unset($row);
        return $rows;
    }

    public function save(int $family,string $name,string $rawIds,string $rawAxes,int $lang): int {
        $name=trim($name);
        if ($name==='' || !mb_check_encoding($name,'UTF-8') || mb_strlen($name,'UTF-8')>191 || preg_match('/[\x00-\x1f]/',$name)) { throw new \InvalidArgumentException('Invalid group name'); }
        $ids=self::parseIds($rawIds,50); $axes=self::parseIds($rawAxes,5);
        if (count($ids)<2 || $lang<1 || $family<0) { throw new \InvalidArgumentException('Invalid group'); }
        $lock=$this->db->query("SELECT GET_LOCK('cc_variant_families',0) AS acquired");
        if (empty($lock->row['acquired'])) { throw new \RuntimeException('Group editor busy'); }
        try {
            $this->db->beginTransaction();
            try {
                if ($family && !$this->getFamily($family)) { throw new \InvalidArgumentException('Unknown group'); }
                $list=implode(',',$ids);
                $products=$this->db->query("SELECT product_id FROM ".DB_PREFIX."product WHERE product_id IN (".$list.") FOR UPDATE");
                if ($products->num_rows!==count($ids)) { throw new \InvalidArgumentException('Unknown products'); }
                if ($this->db->query("SELECT product_id FROM ".DB_PREFIX."codecart_variant_member WHERE product_id IN (".$list.") AND family_id<>".$family." LIMIT 1")->num_rows) { throw new \InvalidArgumentException('Product already belongs to another group'); }
                self::labels($ids,$axes,$this->values($ids,$axes,$lang));
                $data="name='".$this->db->escape($name)."',axes='".$this->db->escape(implode(',',$axes))."',date_modified=NOW()";
                if ($family) { $this->db->query("UPDATE ".DB_PREFIX."codecart_variant_family SET ".$data." WHERE family_id=".$family); }
                else { $this->db->query("INSERT INTO ".DB_PREFIX."codecart_variant_family SET ".$data); $family=(int)$this->db->getLastId(); }
                $this->db->query("DELETE FROM ".DB_PREFIX."codecart_variant_member WHERE family_id=".$family);
                foreach ($ids as $id) { $this->db->query("INSERT INTO ".DB_PREFIX."codecart_variant_member SET family_id=".$family.",product_id=".$id); }
                $this->db->commit();
                return $family;
            } catch (\Throwable $e) { $this->db->rollback(); throw $e; }
        } finally { $this->db->query("SELECT RELEASE_LOCK('cc_variant_families')"); }
    }

    public function delete(int $family): void {
        if ($family<1) { return; }
        $lock=$this->db->query("SELECT GET_LOCK('cc_variant_families',0) AS acquired");
        if (empty($lock->row['acquired'])) { throw new \RuntimeException('Group editor busy'); }
        try {
            $this->db->beginTransaction();
            try {
                $this->db->query("DELETE FROM ".DB_PREFIX."codecart_variant_member WHERE family_id=".$family);
                $this->db->query("DELETE FROM ".DB_PREFIX."codecart_variant_family WHERE family_id=".$family);
                $this->db->commit();
            } catch (\Throwable $e) { $this->db->rollback(); throw $e; }
        } finally { $this->db->query("SELECT RELEASE_LOCK('cc_variant_families')"); }
    }

    public function visibleGroups(array $products): array {
        if (!$this->config->get('codecart_variants_status')) { return []; }
        $ids=array_values(array_unique(array_filter(array_map('intval',$products),static function($id){return $id>0;})));
        if (!$ids) { return []; }
        $store=(int)$this->config->get('config_store_id'); $lang=(int)$this->config->get('config_language_id');
        $result=[];
        foreach (array_chunk($ids,50) as $batch) {
            $rows=$this->db->query("SELECT f.family_id,f.name AS family_name,f.axes,p.product_id,p.noindex,pa.attribute_id,pa.text,ad.name FROM ".DB_PREFIX."codecart_variant_family f JOIN ".DB_PREFIX."codecart_variant_member m ON m.family_id=f.family_id JOIN ".DB_PREFIX."product p ON p.product_id=m.product_id JOIN ".DB_PREFIX."product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=".$store." JOIN ".DB_PREFIX."product_description pd ON pd.product_id=p.product_id AND pd.language_id=".$lang." LEFT JOIN ".DB_PREFIX."product_attribute pa ON pa.product_id=p.product_id AND pa.language_id=".$lang." AND FIND_IN_SET(pa.attribute_id,f.axes)>0 LEFT JOIN ".DB_PREFIX."attribute_description ad ON ad.attribute_id=pa.attribute_id AND ad.language_id=pa.language_id WHERE p.status=1 AND p.date_available<=NOW() AND f.family_id IN (SELECT family_id FROM ".DB_PREFIX."codecart_variant_member WHERE product_id IN (".implode(',',$batch).")) ORDER BY f.family_id,p.product_id,pa.attribute_id")->rows;
            $families=[];
            foreach ($rows as $row) {
                $family=(int)$row['family_id']; $product=(int)$row['product_id'];
                $families[$family]['name']=(string)$row['family_name'];
                $families[$family]['axes']=(string)$row['axes'];
                $families[$family]['members'][$product]=true;
                if (!$this->config->get('config_noindex_status') || (int)($row['noindex'] ?? 0)>0) { $families[$family]['schema_members'][$product]=true; }
                $families[$family]['rows'][]=$row;
                $families[$family]['options'][$product][(int)$row['attribute_id']]=['name'=>trim((string)$row['name']),'value'=>trim((string)$row['text'])];
            }
            foreach ($families as $family=>$data) {
                $members=array_keys($data['members']);
                if (count($members)<2 || count($members)>50) { continue; }
                try {
                    $axes=self::parseIds($data['axes'],5);
                    $labels=self::labels($members,$axes,$data['rows']);
                } catch (\InvalidArgumentException $e) { continue; }
                // Merchant metadata must be valid for every member, not only the current item.
                // Keep the existing storefront labels even when a group cannot be advertised.
                $merchantValid=MerchantData::validXmlText($data['name']) && trim($data['name'])!=='';
                $memberOptions=[];
                foreach ($members as $product) {
                    $options=[];
                    foreach ($axes as $axis) { $options[]=$data['options'][$product][$axis]; }
                    $memberOptions[$product]=$options;
                    $merchantValid=$merchantValid && MerchantData::validOptions($options);
                }
                foreach (array_intersect($batch,$members) as $product) {
                    $options=$memberOptions[$product];
                    $result[$product]=['id'=>'cc-'.$store.'-'.$family,'name'=>$data['name'],'members'=>$members,'schema_members'=>array_keys($data['schema_members'] ?? []),'labels'=>$labels,'options'=>$options,'merchant_valid'=>$merchantValid];
                }
            }
        }
        return $result;
    }

    public function visible(int $product): array {
        return $this->visibleGroups([$product])[$product]['labels'] ?? [];
    }
}

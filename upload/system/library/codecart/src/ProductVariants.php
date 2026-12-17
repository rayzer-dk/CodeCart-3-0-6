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

    public function visible(int $product): array {
        if (!$this->config->get('codecart_variants_status') || $product<1) { return []; }
        $store=(int)$this->config->get('config_store_id'); $lang=(int)$this->config->get('config_language_id');
        $q=$this->db->query("SELECT f.family_id,f.axes FROM ".DB_PREFIX."codecart_variant_member m JOIN ".DB_PREFIX."codecart_variant_family f ON f.family_id=m.family_id WHERE m.product_id=".$product." LIMIT 1");
        if (!$q->num_rows) { return []; }
        $axes=self::parseIds((string)$q->row['axes'],5);
        $rows=$this->db->query("SELECT p.product_id FROM ".DB_PREFIX."codecart_variant_member m JOIN ".DB_PREFIX."product p ON p.product_id=m.product_id JOIN ".DB_PREFIX."product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=".$store." JOIN ".DB_PREFIX."product_description pd ON pd.product_id=p.product_id AND pd.language_id=".$lang." WHERE m.family_id=".(int)$q->row['family_id']." AND p.status=1 AND p.date_available<=NOW() ORDER BY p.product_id LIMIT 50")->rows;
        $ids=array_map('intval',array_column($rows,'product_id'));
        if (count($ids)<2 || !in_array($product,$ids,true)) { return []; }
        try { return self::labels($ids,$axes,$this->values($ids,$axes,$lang)); }
        catch (\InvalidArgumentException $e) { return []; }
    }
}

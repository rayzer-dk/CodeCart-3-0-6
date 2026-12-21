<?php
namespace CodeCart\Core;

final class MerchantData {
    public static function validGtin(string $raw): string {
        $value = preg_replace('/[\s-]+/', '', trim($raw));
        if (!is_string($value) || !preg_match('/^[0-9]+$/D', $value) || !in_array(strlen($value), [8,12,13,14], true) || trim($value, '0') === '') { return ''; }
        $sum = 0;
        $weight = 3;
        for ($i = strlen($value)-2; $i >= 0; --$i) {
            $sum += (int)$value[$i] * $weight;
            $weight = 4-$weight;
        }
        return (10-$sum%10)%10 === (int)$value[strlen($value)-1] ? $value : '';
    }

    public static function gtin(array $product): string {
        foreach (['ean','upc','jan','isbn'] as $key) {
            $valid = self::validGtin((string)($product[$key] ?? ''));
            if ($valid !== '') { return $valid; }
        }
        return '';
    }

    public static function feedName(int $store, string $language, string $currency): string {
        return 'google-merchant-s'.max(0,$store).'-'.preg_replace('/[^a-z0-9_-]/i','_',$language).'-'.preg_replace('/[^A-Z0-9_-]/','_',$currency).'.xml';
    }

    public static function offerPrices($base, $discount, $special): array {
        $normal = (float)($discount ? $discount : $base);
        if ($special !== null && $special !== '' && (float)$special >= 0) {
            $actual = (float)$special;
            if ($actual > 0 && $actual < $normal) { return [$normal,$actual]; }
            return [$actual,null];
        }
        return [$normal,null];
    }

    public static function fresh(int $modified, int $now): bool {
        return $modified>0 && $now >= $modified && $now-$modified<300;
    }

    // Only unambiguous standard attribute names map to Google's supported axes.
    public static function standardAxis(string $name): string {
        $name = mb_strtolower(trim($name),'UTF-8');
        $map = [
            'color'=>['color','colour','цвет','колір','farve'],
            'size'=>['size','размер','розмір','størrelse'],
            'material'=>['material','материал','матеріал','materiale'],
            'pattern'=>['pattern','узор','візерунок','mønster']
        ];
        foreach ($map as $axis=>$names) { if (in_array($name,$names,true)) { return $axis; } }
        return '';
    }

    // XML 1.0 character range; reject invalid source values rather than corrupt the feed.
    public static function validXmlText(string $value): bool {
        return preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*\z/u', $value) === 1;
    }

    public static function validOptions(array $options): bool {
        if (!$options || count($options)>5) { return false; }
        $seen=[];
        foreach ($options as $option) {
            if (!self::validXmlText($option['name']) || !self::validXmlText($option['value'])) { return false; }
            $name=mb_strtolower(trim($option['name']),'UTF-8');
            $axis=self::standardAxis($name);
            $key=$axis!==''?$axis:$name;
            if ($name==='' || trim($option['value'])==='' || mb_strlen($name,'UTF-8')>250 || mb_strlen($option['value'],'UTF-8')>250 || isset($seen[$key])) { return false; }
            $seen[$key]=true;
        }
        return true;
    }

    public static function variantSchema(array $group, int $product, array $urls): array {
        $urls = array_intersect_key($urls, array_fill_keys($group['schema_members'] ?? $group['members'],true));
        if (count($urls)<2 || empty($urls[$product]) || !($group['merchant_valid'] ?? true) || !self::validXmlText($group['name']) || !self::validOptions($group['options'])) { return []; }
        $current = $urls[$product];
        $properties = ['inProductGroupWithID'=>$group['id']];
        $axes = [];
        $other = [];
        foreach ($group['options'] as $option) {
            $axis = self::standardAxis($option['name']);
            if ($axis !== '' && !isset($properties[$axis])) {
                $properties[$axis] = $option['value'];
                $axes[] = 'https://schema.org/'.$axis;
            } else {
                $other[] = ['@type'=>'PropertyValue','name'=>$option['name'],'value'=>$option['value']];
            }
        }
        if ($other) { $properties['additionalProperty'] = $other; }
        // Independent variant pages share the ID but not a synthetic parent URL.
        $parent = ['@type'=>'ProductGroup','@id'=>$current.'#productgroup','name'=>$group['name'],'productGroupID'=>$group['id'],'hasVariant'=>[]];
        if ($axes) { $parent['variesBy'] = $axes; }
        $properties['isVariantOf'] = ['@id'=>$parent['@id']];
        $parent['hasVariant'][] = ['@id'=>$current.'#product'];
        foreach ($urls as $id=>$url) {
            if ((int)$id !== $product && $url !== $current) { $parent['hasVariant'][] = ['@type'=>'Product','url'=>$url]; }
        }
        return ['product'=>$properties,'group'=>$parent];
    }
}

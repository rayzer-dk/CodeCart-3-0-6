<?php
namespace CodeCart\Core;

/**
 * Optional adapter for a verified UniShop2 news carousel signature.
 * Never rewrites unrelated markup or suppresses an unknown theme variant.
 */
final class UniShopRelationBridge {
    public static function replaceLegacyNewsBlock(string $html,string $replacement): string {
        if (strpos($html,'news_from_this_category')===false) { return $html; }
        $pattern=<<<'REGEX'
~<div\s+class="heading">[^<]*</div>\s*<div\s+class="uni-module news-module news_from_this_category">(?:(?!<div\s+class="content-bottom"|</main>|<footer\b).)*?<script\b[^>]*>\s*\$\(\s*['"]\.news_from_this_category['"]\s*\)\.uniModules\((?:(?!</script>).)*?\);\s*</script>~s
REGEX;
        $count=0;
        $result=preg_replace_callback($pattern,static function()use($replacement){return $replacement;},$html,-1,$count);
        return $result!==null && $count===1 ? $result : $html;
    }
}

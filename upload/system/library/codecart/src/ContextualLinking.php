<?php
namespace CodeCart\Core;

/**
 * Opt-in contextual links. The original HTML bytes are preserved except for
 * exact phrase matches in ordinary text paragraphs. Never rewrites stored text.
 */
final class ContextualLinking {
    public static function forPage($registry,string $type,int $id,string $html): string {
        $config=$registry->get('config');
        if (!$config->get('codecart_relation_contextual_status') || $html==='' || $id<1) { return $html; }
        $layer=new RelationLayer($registry);
        if (!$layer->storefrontEnabled()) { return $html; }
        $url=$registry->get('url');
        if (!$url) { return $html; }
        $links=array();
        foreach ($layer->recommendedArticleCards($type,$id,max(0,min(12,(int)($config->get('codecart_relation_article_limit')??3)))) as $card) {
            $news=$card['_source']==='news';
            $links[]=array('name'=>$card['name'],'href'=>$url->link($news?'information/uni_news_story':'blog/article',($news?'news_id=':'article_id=').(int)$card['article_id']));
        }
        if ($type==='article' || $type==='news') {
            $preview=$layer->previewMixedRecommendations($type,$id,0,max(1,min(24,(int)($config->get('codecart_relation_product_limit')?:8))),false);
            foreach ($preview['products'] as $card) {
                $links[]=array('name'=>$card['name'],'href'=>$url->link('product/product','product_id='.(int)$card['id']));
            }
        }
        $hosts=array();
        foreach (array('config_url','config_ssl') as $key) {
            $host=parse_url((string)$config->get($key),PHP_URL_HOST);
            if (is_string($host) && $host!=='') { $hosts[]=strtolower($host); }
        }
        if (defined('HTTP_SERVER')) {
            $host=parse_url(HTTP_SERVER,PHP_URL_HOST);
            if (is_string($host) && $host!=='') { $hosts[]=strtolower($host); }
        }
        return self::insert($html,$links,array_unique($hosts),3);
    }

    /** Conservative insertion in ordinary paragraphs, preserving existing markup. */
    public static function insert(string $html,array $links,array $hosts,int $limit=3): string {
        if (!$links || !$hosts || $limit<1 || strlen($html)>1000000) { return $html; }
        $limit=min(3,$limit);
        // Refuse raw-text or interactive fragments rather than risk interpreting
        // markup in script strings, templates, form controls or code examples.
        if (preg_match('~<(?:script|style|textarea|template|svg|math|iframe|object|form|pre|code|noscript)\b~i',$html) || strpos($html,'<!--')!==false) { return $html; }
        $decoded=html_entity_decode($html,ENT_QUOTES|ENT_HTML5,'UTF-8');
        $candidates=array();
        foreach ($links as $link) {
            $name=trim(strip_tags(html_entity_decode((string)($link['name']??''),ENT_QUOTES|ENT_HTML5,'UTF-8')));
            $href=trim(html_entity_decode((string)($link['href']??''),ENT_QUOTES|ENT_HTML5,'UTF-8'));
            if (mb_strlen($name,'UTF-8')<8 || !preg_match('/[\p{L}\p{N}]+\s+[\p{L}\p{N}]+/u',$name) || !filter_var($href,FILTER_VALIDATE_URL)) { continue; }
            $parts=parse_url($href);
            if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme']??'')),array('http','https'),true) || !in_array(strtolower((string)($parts['host']??'')),$hosts,true) || isset($parts['user']) || isset($parts['pass'])) { continue; }
            // Existing destination anywhere in the fragment wins.
            if (strpos($decoded,$href)!==false || isset($candidates[$href])) { continue; }
            $encoded=htmlspecialchars($name,ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8');
            $candidates[$href]=array('phrase'=>$encoded,'href'=>htmlspecialchars($href,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
        }
        if (!$candidates) { return $html; }
        uasort($candidates,static function($a,$b){return strlen($b['phrase'])<=>strlen($a['phrase']);});
        // A complete tokenization prevents matching a paragraph-like string
        // inside a quoted HTML attribute. Fail closed on malformed fragments.
        $tokenPattern=<<<'REGEX'
~<(?:/?[a-zA-Z][a-zA-Z0-9:-]*)(?:[^<>"']|"[^"]*"|'[^']*')*>|[^<]+~s
REGEX;
        if (!preg_match_all($tokenPattern,$html,$matches) || implode('',$matches[0])!==$html) { return $html; }
        $tokens=$matches[0];$stack=array();$added=0;$used=array();
        $void=array('area','base','br','col','embed','hr','img','input','link','meta','param','source','track','wbr');
        foreach($tokens as $i=>$token) {
            if ($token[0]==='<') {
                if (!preg_match('~^<(/?)([a-zA-Z][a-zA-Z0-9:-]*)\b~',$token,$tag)) { return $html; }
                $name=strtolower($tag[2]);
                if ($tag[1]==='/') {
                    if (!$stack || end($stack)!==$name) { return $html; }
                    array_pop($stack);
                } elseif (!in_array($name,$void,true) && substr(rtrim($token),-2)!=='/>') {
                    $stack[]=$name;
                }
                continue;
            }
            if ($added>=$limit || !$stack || end($stack)!=='p' || array_intersect($stack,array('a','button','label','h1','h2','h3','h4','h5','h6','table','select'))) { continue; }
            // Split the original text at the matched phrase and stop after one
            // insertion per text node; no inserted markup is searched again.
            foreach($candidates as $href=>$candidate) {
                if (isset($used[$href])) { continue; }
                $pattern='~(?<![\p{L}\p{N}])'.preg_quote($candidate['phrase'],'~').'(?![\p{L}\p{N}])~iu';
                if (!preg_match($pattern,$token,$match,PREG_OFFSET_CAPTURE)) { continue; }
                $original=$match[0][0];$offset=$match[0][1];
                $tokens[$i]=substr($token,0,$offset).'<a href="'.$candidate['href'].'">'.$original.'</a>'.substr($token,$offset+strlen($original));
                $used[$href]=true;$added++;break;
            }
        }
        if ($stack) { return $html; }
        return $added?implode('',$tokens):$html;
    }
}

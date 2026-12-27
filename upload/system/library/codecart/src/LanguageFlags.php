<?php
namespace CodeCart\Core;

/** Local, individually requested SVG alternatives for known language packs. */
final class LanguageFlags {
    public const VERSION = '7.10.0';
    private const ASSET_DIRECTORY = 'view/javascript/codecart/flags/';
    private const FLAGS = array('en-gb' => 'gb', 'uk-ua' => 'ua', 'ru-ru' => 'ru', 'da-dk' => 'dk', 'pl-pl' => 'pl', 'de-de' => 'de', 'fr-fr' => 'fr');

    /** Exact bundled assets; also used by release integrity tools. */
    public static function packageAssets(): array {
        $assets = array();
        foreach (array('admin', 'catalog') as $side) {
            foreach (array_unique(self::FLAGS) as $country) {
                $assets[] = $side . '/' . self::ASSET_DIRECTORY . $country . '.svg';
            }
            $assets[] = $side . '/' . self::ASSET_DIRECTORY . 'LICENSE.txt';
        }
        return $assets;
    }

    public static function urls(string $appDirectory, bool $catalog): array {
        static $cache = array();
        $directory = rtrim($appDirectory, '/\\') . '/';
        $key = $directory . ($catalog ? 'catalog' : 'admin');
        if (isset($cache[$key])) { return $cache[$key]; }

        $urls = array();
        $assetDirectory = self::ASSET_DIRECTORY;
        $urlPrefix = $catalog ? 'catalog/' : '';
        foreach (self::FLAGS as $language => $country) {
            $path = $assetDirectory . $country . '.svg';
            // Partial updates continue rendering the original PNG without a broken SVG URL.
            if (is_file($directory . $path)) {
                $urls[$language] = $urlPrefix . $path . '?v=' . self::VERSION;
            }
        }
        return $cache[$key] = $urls;
    }
}

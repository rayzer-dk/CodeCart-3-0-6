<?php
namespace CodeCart\Core;

/**
 * Compatibility adapter for UniShop2 on the modern CodeCart catalog core.
 *
 * This adapter intentionally preserves CodeCart's batched category loading,
 * image pipeline and strict core architecture. It exposes only the legacy
 * data contracts that UniShop2 expects where its OpenCart 3 OCMOD anchors no
 * longer exist in CodeCart.
 */
final class Unishop2Compatibility implements CompatibilityAdapterInterface {
    private $config;


    public function id(): string {
        return 'theme.unishop2';
    }

    public function priority(): int {
        return 100;
    }

    public function adapt(string $contract, array $payload): array {
        switch ($contract) {
            case 'catalog.menu.data':
                return $this->adaptMenu($payload);

            case 'catalog.category_module.full_tree':
                $payload['value'] = $this->categoryModuleNeedsFullTree() || !empty($payload['value']);
                return $payload;

            case 'catalog.category_page.subcategories':
                if ($this->active()) {
                    $payload['enabled'] = $this->subcategoriesEnabled();
                    $payload['images'] = $this->subcategoryImagesEnabled();
                }
                return $payload;

            case 'catalog.category_page.banner_in_category':
                if ($this->active()) {
                    $payload['enabled'] = $this->bannerInCategoryEnabled((int)($payload['page'] ?? 1));
                }
                return $payload;

            case 'catalog.product.option_image_size':
                $size = $this->optionImageSize((int)($payload['width'] ?? 50), (int)($payload['height'] ?? 50));
                $payload['width'] = $size[0];
                $payload['height'] = $size[1];
                return $payload;

            case 'catalog.product.option_value':
                if (isset($payload['value']) && is_array($payload['value'])) {
                    $payload['value'] = $this->adaptOptionValue($payload['value'], (float)($payload['raw_price'] ?? 0));
                }
                return $payload;

            case 'catalog.layout.modules':
                return $this->adaptLayoutModules($payload);

            case 'catalog.banner.item':
                if (isset($payload['item']) && is_array($payload['item'])) {
                    $payload['item'] = $this->adaptBannerItem($payload['item'], (int)($payload['width'] ?? 1), (int)($payload['height'] ?? 1));
                }
                return $payload;
        }

        return $payload;
    }

    public function __construct($registry) {
        $this->config = $registry->get('config');
    }

    /**
     * Run after the legacy startup action. The vendor OCMOD normally calls
     * this model itself; a missing or stale generated tree must not prevent
     * the active theme from receiving its settings.
     */
    public static function initializeSettings($registry): void {
        $config = $registry->get('config');
        if ((string)$config->get('config_theme') !== 'unishop2'
            || ($config->has('theme_unishop2_status') && !(bool)$config->get('theme_unishop2_status'))) {
            return;
        }

        $settings = $config->get('config_unishop2');
        if (is_array($settings) && $settings !== array()) {
            return;
        }

        // Catalog bootstrap is shared with cron; no storefront initialization
        // or vendor cache maintenance on background cron requests.
        $request = $registry->get('request');
        $route = (string)($request->get['route'] ?? '');
        if ((defined('CODECART_CLI') && CODECART_CLI) || strpos($route, 'cron/') === 0) {
            return;
        }

        if ($registry->has('codecart_unishop_settings_attempted')) {
            return;
        }
        $registry->set('codecart_unishop_settings_attempted', true);

        try {
            if (!is_file(DIR_APPLICATION . 'model/setting/uni_settings.php')) {
                throw new \RuntimeException('UniShop2 settings model is missing.');
            }
            $registry->get('load')->model('setting/uni_settings');
            $registry->get('model_setting_uni_settings')->getSetting();
            if (!is_array($config->get('config_unishop2')) || !$config->get('config_unishop2')) {
                throw new \RuntimeException('UniShop2 settings model did not populate config_unishop2.');
            }
        } catch (\Throwable $e) {
            // Do not fabricate settings or hide a genuine installation error.
            $log = $registry->get('log');
            if ($log) {
                $log->write('[CodeCart Compatibility] UniShop2 settings initialization: ' . $e->getMessage());
            }
        }
    }

    public function active(): bool {
        $settings = $this->config->get('config_unishop2');
        if (!is_array($settings) || !$settings) {
            return false;
        }

        $theme = (string)$this->config->get('config_theme');
        if ($theme !== 'unishop2') {
            return false;
        }

        // OFF means OFF: an installed but inactive UniShop theme must not alter catalog data.
        if ($this->config->has('theme_unishop2_status') && !(bool)$this->config->get('theme_unishop2_status')) {
            return false;
        }

        return true;
    }

    public function settings(): array {
        $settings = $this->config->get('config_unishop2');
        return is_array($settings) ? $settings : array();
    }

    /**
     * UniShop2 uses configured relative paths for custom header/footer links.
     * Browsers respect the base tag, but some crawlers resolve them against
     * the current category URL instead. Keep the same configured store base
     * (including a subdirectory), without changing database settings.
     */
    public function normalizeNavigationLinks(string $route, array $data, string $base): array {
        if (!$this->active() || !in_array($route, array('common/header', 'common/footer'), true)) {
            return $data;
        }
        $parts = parse_url($base);
        if (!is_array($parts) || empty($parts['host']) || !in_array(strtolower((string)($parts['scheme'] ?? '')), array('http','https'), true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return $data;
        }
        $base = rtrim($base, '/') . '/';
        $absolute = static function ($value) use ($base) {
            if (!is_string($value) || $value === '' || $value !== trim($value)
                || preg_match('~^(?:[a-z][a-z0-9+.-]*:|[/#?.])~i', $value)
                || preg_match('~[\x00-\x20\\\\]~', $value)) {
                return $value;
            }
            return $base . $value;
        };
        if ($route === 'common/header' && isset($data['toplinks']) && is_array($data['toplinks'])) {
            foreach ($data['toplinks'] as &$link) {
                if (is_array($link) && array_key_exists('link', $link)) {
                    $link['link'] = $absolute($link['link']);
                }
            }
            unset($link);
        }
        if ($route === 'common/footer' && isset($data['footer_columns']) && is_array($data['footer_columns'])) {
            foreach ($data['footer_columns'] as &$column) {
                if (!is_array($column) || !isset($column['links']) || !is_array($column['links'])) { continue; }
                foreach ($column['links'] as &$link) {
                    if (is_array($link) && array_key_exists('href', $link)) {
                        $link['href'] = $absolute($link['href']);
                    }
                }
                unset($link);
            }
            unset($column);
        }
        return $data;
    }

    public function adaptMenu(array $data): array {
        if (!$this->active() || empty($data['categories']) || !is_array($data['categories'])) {
            return $data;
        }

        $settings = $this->settings();
        $showImages = array();
        if (isset($settings['menu']['second_level']['image']) && is_array($settings['menu']['second_level']['image'])) {
            $showImages = array_fill_keys(array_map('intval', $settings['menu']['second_level']['image']), true);
        }
        $thirdLimit = isset($settings['menu']['third_level']['limit']) ? max(0, (int)$settings['menu']['third_level']['limit']) : 0;
        $topOnly = isset($settings['menu_links_show']);

        foreach ($data['categories'] as &$category) {
            $categoryId = isset($category['category_id']) ? (int)$category['category_id'] : 0;
            $category['icon'] = isset($data['icons'][$categoryId]) ? $data['icons'][$categoryId] : array();
            $category['banner'] = isset($data['banners'][$categoryId]) && (int)($category['column'] ?? 1) > 1 ? $data['banners'][$categoryId] : array();
            if (!isset($category['sort_order'])) {
                $category['sort_order'] = 0;
            }

            if (empty($category['children']) || !is_array($category['children'])) {
                continue;
            }

            foreach ($category['children'] as &$child) {
                $childId = isset($child['category_id']) ? (int)$child['category_id'] : 0;
                $child['image'] = isset($showImages[$categoryId]) ? (string)($child['thumb'] ?? '') : '';
                if (!isset($child['sort_order'])) {
                    $child['sort_order'] = 0;
                }

                if (!empty($child['children']) && is_array($child['children'])) {
                    $children = array();
                    foreach ($child['children'] as $third) {
                        if ($topOnly && isset($third['top']) && !$third['top']) {
                            continue;
                        }
                        if (!isset($third['sort_order'])) {
                            $third['sort_order'] = 0;
                        }
                        $children[] = $third;
                    }
                    $total = count($children);
                    if ($thirdLimit > 0 && $total > $thirdLimit) {
                        $child['more'] = $total;
                        $children = array_slice($children, 0, $thirdLimit);
                    } else {
                        $child['more'] = 0;
                    }
                    $child['children'] = $children;
                } else {
                    $child['children'] = array();
                    $child['more'] = 0;
                }

                if (isset($data['landinglinks'][$childId]) && is_array($data['landinglinks'][$childId])) {
                    $child['children'] = array_merge($child['children'], $data['landinglinks'][$childId]);
                    $this->sortByOrder($child['children']);
                }
            }
            unset($child);

            if (isset($data['landinglinks'][$categoryId]) && is_array($data['landinglinks'][$categoryId])) {
                $category['children'] = array_merge($category['children'], $data['landinglinks'][$categoryId]);
                $this->sortByOrder($category['children']);
            }
        }
        unset($category);

        return $data;
    }

    public function categoryModuleNeedsFullTree(): bool {
        return $this->active();
    }

    public function subcategoriesEnabled(): bool {
        if (!$this->active()) {
            return false;
        }
        $settings = $this->settings();
        return !isset($settings['catalog']['subcategory']['disabled']);
    }

    public function subcategoryImagesEnabled(): bool {
        if (!$this->active()) {
            return false;
        }
        $settings = $this->settings();
        return isset($settings['catalog']['subcategory']['image']);
    }

    public function bannerInCategoryEnabled(int $page): bool {
        return $this->active() && $page === 1 && (bool)$this->config->get('module_uni_banner_in_category_status');
    }

    public function optionImageSize(int $defaultWidth, int $defaultHeight): array {
        if (!$this->active()) {
            return array(max(1, $defaultWidth), max(1, $defaultHeight));
        }
        $settings = $this->settings();
        $thumbWidth = max(1, (int)$this->config->get('theme_' . $this->config->get('config_theme') . '_image_thumb_width'));
        $thumbHeight = max(1, (int)$this->config->get('theme_' . $this->config->get('config_theme') . '_image_thumb_height'));
        if (isset($settings['options']['img_prop'])) {
            $thumbWidth = $thumbHeight;
        }
        return array(max(1, (int)round($thumbWidth / 2)), max(1, (int)round($thumbHeight / 2)));
    }

    public function adaptOptionValue(array $value, float $rawPrice): array {
        if (!$this->active()) {
            return $value;
        }
        $quantity = isset($value['quantity']) ? (int)$value['quantity'] : 0;
        $subtract = !empty($value['subtract']);
        $value['ended'] = $subtract && $quantity <= 0;
        $value['maximum'] = $subtract ? max(0, $quantity) : 100000;
        if (!isset($value['price_value'])) {
            $value['price_value'] = $rawPrice;
        }
        return $value;
    }

    public function adaptBannerItem(array $item, int $width, int $height): array {
        if ($this->active()) {
            $item['width'] = $width;
            $item['height'] = $height;
        }
        return $item;
    }

    public function satisfiesOcmod(string $code, string $file, string $search): bool {
        $file = str_replace('\\', '/', $file);
        $search = trim($search);
        if (trim($code) === 'UniShop2 fix') {
            // CodeCart's Twig wrapper already chains the array loader with the active theme directory.
            return $file === 'system/library/template/twig.php'
                && $search === '$loader = new \\Twig\\Loader\\ArrayLoader(array($filename . \'.twig\' => $code));';
        }
        if (trim($code) !== 'UniShop2 template') {
            return false;
        }
        $contracts = array(
            'catalog/controller/common/menu.php' => array(
                '$children_data = array();',
                '$category[\'name\'],',
                '$children = $this->model_catalog_category->getCategories($category[\'category_id\']);',
                '// Level 1'
            ),
            'catalog/controller/extension/module/category.php' => array(
                'if (isset($this->request->get[\'path\'])) {',
                'if ($category[\'category_id\'] == $data[\'category_id\']) {',
                '$children = $this->model_catalog_category->getCategories($category[\'category_id\']);'
            ),
            'catalog/controller/product/category.php' => array(
                '$this->model_catalog_category->getCategories($category_id);',
                '$data[\'categories\'][] = array(',
                '$data[\'categories\'] = array();'
            ),
            'catalog/controller/product/product.php' => array(
                '($option_value[\'quantity\'] > 0)',
                '$this->model_tool_image->resize($option_value[\'image\'], 50, 50),'
            ),
            'catalog/controller/extension/module/banner.php' => array(
                '\'image\' => $this->model_tool_image->resize($result[\'image\'], $setting[\'width\'], $setting[\'height\'])'
            ),
            'catalog/model/design/layout.php' => array(
                'return $query->rows;'
            )
        );
        return isset($contracts[$file]) && in_array($search, $contracts[$file], true);
    }

    /** Normalize only the known UniShop2 stock-sort injection before OCMOD applies it. */
    public static function normalizeOcmodAdd(string $code, string $version, string $file, string $search, string $add): string {
        // A stock-sort OCMOD may match ORDER BY in helpers other than getProducts().
        // Those helpers never initialize $sort_qty. Guard this exact SQL injection
        // regardless of the vendor's XML code/version (which can vary by package).
        if (str_replace('\\\\', '/', $file) === 'catalog/model/catalog/product.php'
            && trim($search) === '$sql .= " ORDER BY'
            && preg_match('~^\\s*\\$sql\\s*\\.\\s*=\\s*" ORDER BY "\\s*\\.\\s*\\$sort_qty\\s*\\.\\s*"\\s*$~D', $add)) {
            return str_replace('$sort_qty', "(\$sort_qty ?? '')", $add);
        }
        if ($code !== 'UniShop2 template' || !preg_match('/^3\\.(?:6\\.[6-9]|7\\.0)\\.0$/D', $version)
            || str_replace('\\', '/', $file) !== 'catalog/model/catalog/product.php') {
            return $add;
        }

        if (trim($search) === '$sql .= " ORDER BY'
            && preg_match('~^\s*\$sql\s*\.\s*=\s*" ORDER BY "\s*\.\s*\$sort_qty\s*\.\s*"\s*$~D', $add)) {
            // The vendor operation also matches helpers that do not initialize stock sorting.
            return str_replace('$sort_qty', "(\$sort_qty ?? '')", $add);
        }

        $compact = static function (string $source): string {
            $result = '';
            foreach (token_get_all('<?php ' . $source) as $token) {
                if (is_array($token)) {
                    if (in_array($token[0], array(T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
                        continue;
                    }
                    $result .= $token[1];
                } else {
                    $result .= $token;
                }
            }
            return $result;
        };
        if ($compact($search) !== "if(isset(\$data['sort'])&&in_array(\$data['sort'],\$sort_data)){") {
            return $add;
        }

        $mode = '(?:\(int\))?' . preg_quote("\$uniset['sort_qty']", '~');
        $stock = preg_quote("\$sort_qty='(p.quantity > 0) DESC,';", '~');
        $expected = '~^' . preg_quote("\$uniset=\$this->config->get('config_unishop2');\$sort_qty='';", '~')
            . 'if\(' . $mode . '==1\)\{'
            . preg_quote("if(isset(\$data['sort'])&&\$data['sort']=='p.sort_order'){", '~') . $stock . '\}\}'
            . 'elseif\(' . $mode . '==2\)\{' . $stock . '\}$~D';
        if (!preg_match($expected, $compact($add))) {
            return $add;
        }

        $condition = '~\b(if|elseif)\s*\(\s*(?:\(\s*int\s*\)\s*)?\$uniset\s*\[\s*\'sort_qty\'\s*\]\s*==\s*([12])\s*\)~';
        $count = 0;
        $normalized = preg_replace_callback($condition, static function (array $match): string {
            return $match[1] . " ((int)(\$uniset['sort_qty'] ?? 0) === " . $match[2] . ')';
        }, $add, -1, $count);
        return $count === 2 && is_string($normalized) ? $normalized : $add;
    }

    /**
     * UniShop2 appends its "home banners" module to a layout position through an OCMOD
     * anchor in the stock layout model. CodeCart batches layout modules, so the same
     * entry is added here on the already loaded rows instead.
     */
    public function adaptLayoutModules(array $payload): array {
        if (!$this->active() || !isset($payload['modules']) || !is_array($payload['modules'])) {
            return $payload;
        }

        $settings = $this->settings();
        $position = (string)($payload['position'] ?? '');
        if (!isset($settings['home_banners_position']) || (string)$settings['home_banners_position'] !== $position) {
            return $payload;
        }

        $layoutId = (int)($payload['layout_id'] ?? 0);
        $layouts = isset($settings['home_banners_layout'])
            ? array_map('intval', explode(',', (string)$settings['home_banners_layout']))
            : array(1);
        if (!in_array($layoutId, $layouts, true)) {
            return $payload;
        }

        foreach ($payload['modules'] as $row) {
            if (isset($row['code']) && $row['code'] === 'uni_home_banner') {
                return $payload;
            }
        }

        $payload['modules'][] = array(
            'layout_module_id' => 99999999,
            'layout_id'        => $layoutId,
            'code'             => 'uni_home_banner',
            'position'         => $position,
            'sort_order'       => (int)($settings['home_banners_position_n'] ?? 0)
        );
        $this->config->set('module_uni_home_banner_status', 1);
        $this->sortByOrder($payload['modules']);

        return $payload;
    }

    private function sortByOrder(array &$items): void {
        if (count($items) < 2) {
            return;
        }
        usort($items, static function ($a, $b) {
            return (int)($a['sort_order'] ?? 0) <=> (int)($b['sort_order'] ?? 0);
        });
    }
}

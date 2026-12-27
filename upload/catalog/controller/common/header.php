<?php
// *	@source		See SOURCE.txt for source and other copyright.
// *	@license	GNU General Public License version 3; see LICENSE.txt

class ControllerCommonHeader extends Controller {
	public function index() {
		// Analytics
		$this->load->model('setting/extension');

		$data['analytics'] = array();

		$analytics = $this->model_setting_extension->getExtensions('analytics');

		foreach ($analytics as $analytic) {
			if ($this->config->get('analytics_' . $analytic['code'] . '_status')) {
				$data['analytics'][] = $this->load->controller('extension/analytics/' . $analytic['code'], $this->config->get('analytics_' . $analytic['code'] . '_status'));
			}
		}

		$is_https = codecart_is_https((array)$this->request->server);

		if ($is_https) {
			$server = $this->config->get('config_ssl');
		} else {
			$server = $this->config->get('config_url');
		}

		$store_icon = trim((string)$this->config->get('config_icon'));
		if ($store_icon !== '' && is_file(DIR_IMAGE . $store_icon)) {
			$icon_path = str_replace('\\', '/', $store_icon);
			$icon_version = (int)@filemtime(DIR_IMAGE . $store_icon);
			$icon_url = $server . 'image/' . str_replace(' ', '%20', $icon_path);
			if ($icon_version > 0) {
				$icon_url .= (strpos($icon_url, '?') === false ? '?' : '&') . 'v=' . $icon_version;
			}
			$this->document->addLink($icon_url, 'icon');
		}

		$apple_touch_icon = trim((string)$this->config->get('config_apple_touch_icon'));
		if ($apple_touch_icon !== '' && is_file(DIR_IMAGE . $apple_touch_icon)) {
			$this->document->addLink($server . 'image/' . str_replace(' ', '%20', str_replace('\\', '/', $apple_touch_icon)), 'apple-touch-icon');
		}

		$data['title'] = $this->document->getTitle();
		// Titles arrive HTML-encoded (request and catalog data); the bundled templates escape
		// title_text themselves, so names with quotes or ampersands are encoded once.
		$data['title_text'] = html_entity_decode((string)$data['title'], ENT_QUOTES, 'UTF-8');

		$data['base'] = $server;
		$data['description'] = $this->document->getDescription();
		$data['keywords'] = $this->document->getKeywords();
		$data['description_text'] = html_entity_decode((string)$data['description'], ENT_QUOTES, 'UTF-8');
		$data['keywords_text'] = html_entity_decode((string)$data['keywords'], ENT_QUOTES, 'UTF-8');
		$data['links'] = $this->document->getLinks();
		$data['robots'] = $this->document->getRobots();
		// Older SEO modifications can override the native homepage canonical in header data.
		// Normalize it after link collection, only when configured language roots are distinct.
		$data['links'] = $this->normalizeHomeCanonical($data['links'], $is_https);
		$canonical_url = $this->getCanonicalUrl($data['links']);
		$data['alternate_links'] = $this->buildAlternateLinks($canonical_url, $is_https);
		// Browser-only static asset caching; absent libraries or HTTP keep the feature inert.
		$data['codecart_pwa_enabled'] = $is_https && (int)$this->config->get('config_codecart_pwa_status') === 1;
		$data['codecart_pwa_used'] = (int)$this->config->get('config_codecart_pwa_used') === 1;
		$promptDays = (int)$this->config->get('config_codecart_pwa_prompt_days');
		$data['codecart_pwa_prompt_days'] = in_array($promptDays, array(1, 3, 7, 14, 30), true) ? $promptDays : 7;
		$data['codecart_pwa_manifest_url'] = $server . 'index.php?route=common/pwa/manifest';
		$data['codecart_pwa_icon_url'] = $server . 'index.php?route=common/pwa/icon&size=180';
		$data['codecart_workbox_used'] = (int)$this->config->get('config_codecart_workbox_used') === 1;
		$data['codecart_workbox_enabled'] = $is_https
			&& (int)$this->config->get('config_codecart_workbox_status') === 1
			&& is_file(DIR_APPLICATION . 'view/javascript/codecart/workbox/v7.4.1/workbox-sw.js');
		$data['core_script'] = 'catalog/view/javascript/common.js?v=' . (defined('CODECART_PACKAGE_BUILD') ? CODECART_PACKAGE_BUILD : '3.0.6.1');
		// Compatibility CSS for FA4 icon classes used by UniShop2 and legacy modules.
		$this->document->addStyle('catalog/view/javascript/font-awesome/css/codecart-fa7-legacy-aliases.css?v=1.0.0');
		$this->document->addStyle('catalog/view/javascript/codecart/catalog/pagination.css?v=1');
		$data['styles'] = $this->document->getStyles();
		$data['scripts'] = $this->document->getScripts('header');
		$data['modern_assets'] = $this->document->getAssets('header');
		try {
			$assetOptimizer = new \CodeCart\Core\StorefrontAssetOptimizer($this->config);
			$data['styles'] = $assetOptimizer->styles($data['styles']);
			$data['scripts'] = $assetOptimizer->scripts($data['scripts']);
			$data['modern_assets'] = $assetOptimizer->assets($data['modern_assets']);
			$data['core_script'] = $assetOptimizer->scripts(array($data['core_script']))[0];
		} catch (\Throwable $e) {
			// Optimization is optional: storefront must always fall back to original assets.
		}
		$data['lang'] = $this->language->get('code');
		$data['direction'] = $this->language->get('direction');

		$storefront_colors = array(
			'theme_accent_color' => array('theme_default_accent_color', '#0b6fd3'),
			'theme_accent_hover' => array('theme_default_accent_hover', '#095eb4'),
			'theme_button_color' => array('theme_default_button_color', '#0b6fd3'),
			'theme_button_hover' => array('theme_default_button_hover', '#095eb4'),
			'theme_button_text_color' => array('theme_default_button_text_color', '#ffffff'),
			'theme_buy_button_color' => array('theme_default_buy_button_color', '#0b6fd3'),
			'theme_buy_button_hover' => array('theme_default_buy_button_hover', '#095eb4'),
			'theme_buy_button_text_color' => array('theme_default_buy_button_text_color', '#ffffff'),
			'theme_sale_price_color' => array('theme_default_sale_price_color', '#d92d20'),
			'theme_cart_button_color' => array('theme_default_cart_button_color', '#0b6fd3'),
			'theme_cart_button_hover' => array('theme_default_cart_button_hover', '#095eb4'),
			'theme_cart_button_text_color' => array('theme_default_cart_button_text_color', '#ffffff'),
			'theme_text_color' => array('theme_default_text_color', '#3d4652'),
			'theme_heading_color' => array('theme_default_heading_color', '#273142'),
			'theme_h1_color' => array('theme_default_h1_color', '#273142'),
			'theme_h2_color' => array('theme_default_h2_color', '#273142'),
			'theme_background_color' => array('theme_default_background_color', '#ffffff'),
			'theme_surface_color' => array('theme_default_surface_color', '#f7f9fb'),
			'theme_border_color' => array('theme_default_border_color', '#e5e9ef'),
			'theme_footer_background_color' => array('theme_default_footer_background_color', '#303030'),
			'theme_footer_text_color' => array('theme_default_footer_text_color', '#e2e2e2'),
			'theme_footer_link_color' => array('theme_default_footer_link_color', '#cccccc'),
			'theme_footer_heading_color' => array('theme_default_footer_heading_color', '#ffffff')
		);

		foreach ($storefront_colors as $data_key => $color_setting) {
			$color = (string)$this->config->get($color_setting[0]);
			$data[$data_key] = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : $color_setting[1];
		}

		$font_stacks = array(
			'system' => "-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif",
			'inter' => "Inter,-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif",
			'arial' => "Arial,Helvetica,sans-serif",
			'verdana' => "Verdana,Geneva,sans-serif",
			'tahoma' => "Tahoma,Verdana,sans-serif",
			'trebuchet' => "Trebuchet MS,Arial,sans-serif",
			'georgia' => "Georgia,Times New Roman,serif"
		);
		$font_key = (string)$this->config->get('theme_default_font_family');
		if (!isset($font_stacks[$font_key])) { $font_key = 'system'; }
		$radius_setting = $this->config->get('theme_default_border_radius');
		$radius = ($radius_setting === null || $radius_setting === '') ? 8 : (int)$radius_setting;
		if ($radius < 0 || $radius > 24) { $radius = 8; }
		$data['theme_border_radius'] = $radius;

		$data['theme_font_family'] = $font_stacks[$font_key];
		$data['theme_font_key'] = $font_key;
		$active_theme = strtolower(trim((string)$this->config->get('config_theme')));
		if ($active_theme === '') { $active_theme = 'default'; }
		$title_prefix = $active_theme === 'codecart' ? 'theme_codecart_' : 'theme_default_';
		$light_title = \CodeCart\Core\StorefrontH1Colors::lightOverride(
			$this->config->get($title_prefix . 'h1_light_color'),
			$this->config->get($title_prefix . 'h1_color')
		);
		$dark_title = \CodeCart\Core\StorefrontH1Colors::normalize($this->config->get($title_prefix . 'h1_dark_color'));
		$data['theme_page_title_color'] = $light_title !== '' ? $light_title : $data['theme_accent_color'];
		$data['theme_page_title_dark_color'] = $dark_title ?: \CodeCart\Core\StorefrontH1Colors::DARK_DEFAULT;
		$theme_directory = trim((string)$this->config->get('theme_' . $active_theme . '_directory'));
		if ($theme_directory === '') { $theme_directory = $active_theme; }
		$is_default_theme = in_array($active_theme, array('default', 'codecart'), true) && in_array($theme_directory, array('default', 'codecart'), true);

		$icon_mode = (string)$this->config->get('theme_default_icon_mode');
		if ($icon_mode === '' || $icon_mode === 'standard') { $icon_mode = $icon_mode === 'standard' ? 'full' : 'auto'; }
		$data['font_awesome_unresolved_css'] = '';
		try {
			// Free Regular glyphs require the complete font for first-party themes.
			// Keep the configured mode for third-party storefronts.
			$fontAwesome = new \CodeCart\Core\FontAwesomeManager($theme_directory, explode(',', (string)$this->config->get('codecart_fontawesome_extra_icons')));
			$effective_icon_mode = $fontAwesome->resolveCatalogMode($is_default_theme ? 'full' : $icon_mode, false);
			if ($is_default_theme) {
				$data['font_awesome_unresolved_css'] = $fontAwesome->unresolvedPlaceholderCss(null, false);
			}
		} catch (\Throwable $e) {
			// Compatibility-first fallback: a scanner failure must never hide extension icons.
			$effective_icon_mode = 'full';
		}
		$data['font_awesome_mode'] = $icon_mode;
		$data['font_awesome_mode_effective'] = $effective_icon_mode;
		if ($effective_icon_mode === 'core') {
			$data['font_awesome_css'] = 'catalog/view/javascript/font-awesome/css/font-awesome-core.min.css?v=7.3.1-cc244';
		} else {
			$data['font_awesome_css'] = 'catalog/view/javascript/font-awesome/css/font-awesome.min.css?v=7.3.1-cc179';
		}
		$data['catalog_ajax_status'] = ($is_default_theme && (bool)$this->config->get('theme_default_catalog_ajax_status'));
		$dark_status = $this->config->get('theme_default_dark_mode_status');
		$data['theme_dark_mode_status'] = $is_default_theme && ($dark_status === null || $dark_status === '' || (int)$dark_status === 1);
		$dark_default = (string)$this->config->get('theme_default_dark_mode_default');
		$data['theme_dark_mode_default'] = in_array($dark_default, array('light','system','dark'), true) ? $dark_default : 'light';
		$picker_theme = (string)$this->config->get('theme_default_datetimepicker_theme');
		$data['theme_datetimepicker_theme'] = in_array($picker_theme, array('light','system','dark'), true) ? $picker_theme : 'light';
		$header_phone_status = $this->config->get('theme_default_header_phone_status');
		$header_email_status = $this->config->get('theme_default_header_email_status');
		$data['theme_header_phone_status'] = ($header_phone_status === null || $header_phone_status === '' || (int)$header_phone_status === 1);
		$data['theme_header_email_status'] = ($header_email_status === null || $header_email_status === '' || (int)$header_email_status === 1);
		$custom_css = $is_default_theme ? (string)$this->config->get('theme_default_custom_css') : '';
		$custom_css = str_replace(chr(0), '', $custom_css);
		$custom_css = preg_replace('#</?style\b[^>]*>#i', '', $custom_css);
		$data['theme_custom_css'] = $custom_css;

		$data['name'] = $this->config->get('config_name');
		// Asset minification is independent of OpenCart's template-cache setting.
		$stylesheet_theme = (string)$this->config->get('config_theme') === 'default' ? (string)$this->config->get('theme_default_directory') : (string)$this->config->get('config_theme');
		$stylesheet_theme = preg_replace('/[^a-zA-Z0-9_-]/', '', $stylesheet_theme);
		$stylesheet_dir = DIR_APPLICATION . 'view/theme/' . ($stylesheet_theme !== '' ? $stylesheet_theme : 'default') . '/stylesheet/';
		$stylesheet_source = $stylesheet_dir . 'stylesheet.css';
		$stylesheet_min = $stylesheet_dir . 'stylesheet.min.css';
		$data['developer_theme'] = !$this->config->get('codecart_storefront_minify_css_status')
			|| !\CodeCart\Core\MinifiedAsset::isCurrent($stylesheet_source, $stylesheet_min);

		$this->load->model('tool/image');
		$data['product_image_options'] = array();
		foreach (array('catalog', 'gallery', 'thumbnail') as $image_context) {
			$data['product_image_options'][$image_context] = $this->model_tool_image->getProductImageOptions($image_context);
		}

		$data['logo_width'] = 0;
		$data['logo_height'] = 0;
		$data['logo_srcset'] = '';
		$logo_name = (string)$this->config->get('config_logo');
		$data['codecart_default_brand_logo'] = $logo_name === 'catalog/logo.webp' || $logo_name === '';
		$logo_file = DIR_IMAGE . $logo_name;
		if ($logo_name !== '' && is_file($logo_file)) {
			$logo_size = @getimagesize($logo_file);
			if (is_array($logo_size)) {
				$source_logo_width = max(1, (int)$logo_size[0]);
				$source_logo_height = max(1, (int)$logo_size[1]);
				$max_logo_width = 320;
				if ($source_logo_width > $max_logo_width) {
					$data['logo_width'] = $max_logo_width;
					$data['logo_height'] = max(1, (int)round($source_logo_height * ($max_logo_width / $source_logo_width)));
				} else {
					$data['logo_width'] = $source_logo_width;
					$data['logo_height'] = $source_logo_height;
				}
				$this->load->model('tool/image');
				$data['logo'] = $this->model_tool_image->resize($logo_name, $data['logo_width'], $data['logo_height']);
				// A 320px logo was being downloaded for a ~190px mobile slot.
				// Offer a smaller candidate without changing the desktop logo quality.
				$small_logo_width = min(200, $data['logo_width']);
				if ($small_logo_width < $data['logo_width']) {
					$small_logo_height = max(1, (int)round($data['logo_height'] * ($small_logo_width / $data['logo_width'])));
					$small_logo = $this->model_tool_image->resize($logo_name, $small_logo_width, $small_logo_height);
					$data['logo_srcset'] = $small_logo . ' ' . $small_logo_width . 'w, ' . $data['logo'] . ' ' . $data['logo_width'] . 'w';
				}
			} else {
				$data['logo'] = $server . 'image/' . $logo_name;
			}
		} else {
			// Bundled CodeCart branding is a fallback only: store-specific logos win.
			$data['logo'] = $server . 'catalog/view/theme/codecart/image/codecart-logo.webp';
			$data['logo_width'] = 320;
			$data['logo_height'] = 107;
		}

		$this->load->language('common/header');
		$data['text_theme_toggle'] = $this->language->get('text_theme_toggle');
		$data['text_pwa_install'] = $this->language->get('text_pwa_install');
		$data['text_pwa_banner_title'] = $this->language->get('text_pwa_banner_title');
		$data['text_pwa_banner_desc'] = $this->language->get('text_pwa_banner_desc');
		$data['text_pwa_dismiss'] = $this->language->get('text_pwa_dismiss');
		$data['text_pwa_ios_help'] = $this->language->get('text_pwa_ios_help');
		$data['text_pwa_mac_help'] = $this->language->get('text_pwa_mac_help');
		if ($data['text_theme_toggle'] === 'text_theme_toggle' || $data['text_theme_toggle'] === '') { $data['text_theme_toggle'] = 'Switch theme'; }
		$data['cart_add_url'] = $this->url->link('checkout/cart/add', '', true);
		$data['cart_edit_url'] = $this->url->link('checkout/cart/edit', '', true);
		$data['cart_remove_url'] = $this->url->link('checkout/cart/remove', '', true);
		$data['cart_info_url'] = $this->url->link('common/cart/info', '', true);
		$data['wishlist_add_url'] = $this->url->link('account/wishlist/add', '', true);
		$data['compare_add_url'] = $this->url->link('product/compare/add', '', true);

		$data['button_in_cart'] = $this->language->get('button_in_cart');
		$checkout_route = \CodeCart\Core\CheckoutRouteResolver::resolve(
			$this->config, DIR_APPLICATION, defined('DIR_STORAGE') ? DIR_STORAGE : ''
		);
		$data['codecart_ui_routes'] = array(
			'checkout' => $this->url->link($checkout_route, '', true),
			'cart' => $this->url->link('checkout/cart', '', true)
		);
		$data['codecart_ui_i18n'] = array();
		if (strpos(strtolower((string)$data['lang']), 'uk') === 0) {
			foreach (array('ui_select_date','ui_wishlist','ui_compare','ui_share','ui_search','ui_previous','ui_next','ui_close','ui_increase','ui_decrease','ui_upload','ui_action','ui_request_failed','ui_request_busy','ui_continue_shopping','text_checkout') as $ui_key) {
				$data['codecart_ui_i18n'][$ui_key] = $this->language->get($ui_key);
			}
		}
		if ($data['button_in_cart'] === 'button_in_cart' || $data['button_in_cart'] === '') { $data['button_in_cart'] = 'In Cart'; }
		
		
		$host = $is_https ? HTTPS_SERVER : HTTP_SERVER;
		$request_uri = isset($this->request->server['REQUEST_URI']) ? (string)$this->request->server['REQUEST_URI'] : '/';
		if ($canonical_url !== '') {
			$data['og_url'] = html_entity_decode((string)$canonical_url, ENT_QUOTES, 'UTF-8');
		} elseif ($request_uri == '/') {
			$data['og_url'] = html_entity_decode((string)$this->url->link('common/home'), ENT_QUOTES, 'UTF-8');
		} else {
			$data['og_url'] = rtrim($host, '/') . '/' . ltrim($request_uri, '/');
		}

		$data['og_type'] = $this->document->getOgType();
		$data['og_description'] = (string)$this->document->getDescription();
		$data['og_image'] = $this->document->getOgImage();
		if (!$data['og_image']) {
			$social_preview = trim((string)$this->config->get('config_social_preview_image'));
			if ($social_preview !== '' && is_file(DIR_IMAGE . $social_preview)) {
				$data['og_image'] = rtrim($server, '/') . '/image/' . str_replace(' ', '%20', ltrim(str_replace('\\', '/', $social_preview), '/'));
			}
		}
		


		// Wishlist
		if ($this->customer->isLogged()) {
			$this->load->model('account/wishlist');

			$data['text_wishlist'] = sprintf($this->language->get('text_wishlist'), $this->model_account_wishlist->getTotalWishlist());
		} else {
			$data['text_wishlist'] = sprintf($this->language->get('text_wishlist'), (isset($this->session->data['wishlist']) ? count($this->session->data['wishlist']) : 0));
		}

		$data['text_logged'] = sprintf($this->language->get('text_logged'), $this->url->link('account/account', '', true), $this->customer->getFirstName(), $this->url->link('account/logout', '', true));
		
		$data['home'] = $this->url->link('common/home');
		$data['wishlist'] = $this->url->link('account/wishlist', '', true);
		$data['logged'] = $this->customer->isLogged();
		$data['account'] = $this->url->link('account/account', '', true);
		$data['register'] = $this->url->link('account/register', '', true);
		$data['login'] = $this->url->link('account/login', '', true);
		$data['order'] = $this->url->link('account/order', '', true);
		$data['transaction'] = $this->url->link('account/transaction', '', true);
		$data['download'] = $this->url->link('account/download', '', true);
		$data['logout'] = $this->url->link('account/logout', '', true);
		$quick_cart_link = $checkout_route === 'checkout/checkout'
			&& (string)$this->config->get('theme_default_commerce_style') === 'modern'
			&& (bool)$this->config->get('config_quick_checkout_status');
		$data['quick_checkout_enabled'] = $quick_cart_link;
		$data['shopping_cart'] = $quick_cart_link ? $this->url->link($checkout_route, '', true) : $this->url->link('checkout/cart');
		$data['checkout'] = $this->url->link($checkout_route, '', true);
		$data['contact'] = $this->url->link('information/contact');
		$data['telephone'] = $this->config->get('config_telephone');
		$data['email'] = $this->config->get('config_email');
		
		$data['language'] = $this->load->controller('common/language');
		$data['currency'] = $this->load->controller('common/currency');
		if ($this->config->get('configblog_blog_menu')) {
			$data['blog_menu'] = $this->load->controller('blog/menu');
		} else {
			$data['blog_menu'] = '';
		}
		$data['search'] = $this->load->controller('common/search');
		$data['cart'] = $this->load->controller('common/cart');
		$data['menu'] = $this->load->controller('common/menu');

		return $this->load->view('common/header', $data);
	}

	/** Keep home canonical and alternate self-URL consistent even with legacy header modifiers. */
	private function normalizeHomeCanonical(array $links, $secure) {
		$route = $this->request->get['route'] ?? 'common/home';
		if ($route !== 'common/home' || $this->response->getStatusCode() >= 400) {
			return $links;
		}
		$this->load->model('localisation/language');
		$homes = \CodeCart\Core\HomeSeo::folderUrls($this->config, $this->model_localisation_language->getLanguages(), $secure);
		$canonical = $homes[(int)$this->config->get('config_language_id')] ?? '';
		if ($canonical === '') {
			return $links;
		}
		// Preserve every noncanonical link and emit exactly one canonical.
		foreach ($links as $key => $link) {
			if (isset($link['rel']) && strcasecmp((string)$link['rel'], 'canonical') === 0) {
				unset($links[$key]);
			}
		}
		$links[] = array('href' => $canonical, 'rel' => 'canonical');
		return $links;
	}

	private function getCanonicalUrl(array $links) {
		foreach ($links as $link) {
			if (isset($link['rel'], $link['href']) && strtolower((string)$link['rel']) === 'canonical') {
				return (string)$link['href'];
			}
		}

		return '';
	}

	private function buildAlternateLinks($canonical_url, $secure) {
		if ($canonical_url === '' || $this->response->getStatusCode()>=400 || stripos((string)$this->document->getRobots(), 'noindex') !== false) {
			return array();
		}

		$route = isset($this->request->get['route']) ? (string)$this->request->get['route'] : 'common/home';
		$supported = array(
			'common/home',
			'product/product',
			'product/category',
			'product/manufacturer',
			'product/manufacturer/info',
            'product/special',
			'information/information',
			'information/contact',
			'information/sitemap',
			'blog/article',
			'blog/category',
			'blog/latest',
            'information/uni_news_story',
            'information/uni_news',
            'information/uni_gallery'
		);

		if (!in_array($route, $supported, true)) {
			return array();
		}

		$params = array();
		$route_keys = array(
			'product/product' => array('product_id'),
			'product/category' => array('path'),
			'product/manufacturer/info' => array('manufacturer_id'),
			'information/information' => array('information_id'),
			'blog/article' => array('article_id'),
			'blog/category' => array('blog_category_id'),
            'information/uni_news_story' => array('news_id'),
            'information/uni_news' => array('news_path'),
            'information/uni_gallery' => array('gallery_id')
		);

		if (isset($route_keys[$route])) {
			foreach ($route_keys[$route] as $key) {
				if (isset($this->request->get[$key])) {
					$params[$key] = $this->request->get[$key];
				}
			}
		}

		$canonical_parts = parse_url(str_replace('&amp;', '&', (string)$canonical_url));
		$canonical_query = array();
		if (is_array($canonical_parts) && !empty($canonical_parts['query'])) {
			parse_str($canonical_parts['query'], $canonical_query);
		}

		// Only canonicalized content-state parameters may be repeated in alternates.
		// Presentation parameters such as sort/order/limit never belong in hreflang.
		foreach (array('filter', 'page') as $key) {
			if (isset($canonical_query[$key]) && $canonical_query[$key] !== '' && !is_array($canonical_query[$key])) {
				if ($key !== 'page' || (int)$canonical_query[$key] > 1) {
					$params[$key] = $canonical_query[$key];
				}
			}
		}

		$this->load->model('localisation/language');
		$languages = $this->model_localisation_language->getLanguages();
		$active = array();
		foreach ($languages as $code => $language) {
			if (!empty($language['status'])) {
				$active[$code] = $language;
			}
		}

        if ($route==='information/uni_news' && isset($params['news_path'])) {
            if (!is_scalar($params['news_path']) || !preg_match('/^[0-9]+(?:_[0-9]+)*$/D',(string)$params['news_path'])) { return array(); }
            $parts=explode('_',(string)$params['news_path']);
            $params['news_path']=(int)end($parts);
        }
        // Third-party pagination totals are not assumed. Only announce verified
        // first-page news/gallery URLs until the adapter supplies their totals.
        if (in_array($route,array('information/uni_news','information/uni_gallery'),true) && max((int)($params['page']??1),\CodeCart\Core\SeoPolicy::pageNumber($this->request->get['page']??null))>1) { return array(); }
        $policy=new \CodeCart\Core\SeoPolicy($this->registry);
        $saved_language_id=(int)$this->config->get('config_language_id');
        $saved_prefix=(string)$this->config->get('codecart_language_prefix_current');
        $current='';
        foreach ($active as $code=>$language) {
            if ((int)$language['language_id']===$saved_language_id) { $current=(string)$code; }
        }
        if ($current==='') { return array(); }
        if (count($active)===1 && count($policy->languageHreflangs($saved_language_id,$current))<2) { return array(); }

        // Without distinct language URLs, do not announce cookie-only variants.
        if (count($active)>1&&!$this->config->get('config_seo_url')&&!$this->config->get('codecart_language_prefix_enabled')&&!$this->config->get('langdir_status')) { return array(); }
        if (isset($this->request->get['limit'])&&(int)($params['page']??1)>1) { return array(); }
        $available=$policy->availableAlternateLanguages($route,$params,array_column($active,'language_id'));
        if (!in_array($saved_language_id,$available,true)) { return array(); }
        $query=$params?http_build_query($params,'','&'):'';
        $homeUrls=$route==='common/home'?\CodeCart\Core\HomeSeo::folderUrls($this->config,$active,$secure):array();
        $candidates=array();
        try {
            foreach ($active as $code=>$language) {
                $id=(int)$language['language_id'];
                if (!in_array($id,$available,true)) { continue; }
                $codes=$policy->languageHreflangs($id,(string)$code);
                if (!$codes) { continue; }
                $this->config->set('config_language_id',$id);
                $this->config->set('codecart_language_prefix_current',strtolower(trim((string)($language['url_prefix']??''))));
                if ($route==='information/uni_gallery' && $id!==$saved_language_id) {
                    $this->load->model('extension/module/uni_gallery');
                    $gallery=$this->registry->get('model_extension_module_uni_gallery');
                    if (empty($params['gallery_id']) || !$gallery || !$gallery->getGallery((int)$params['gallery_id'])) { continue; }
                }
                $href=$id===$saved_language_id?html_entity_decode((string)$canonical_url,ENT_QUOTES,'UTF-8'):($homeUrls[$id]??html_entity_decode((string)$this->url->link($route,$query,$secure),ENT_QUOTES,'UTF-8'));
                if ($href!=='') { $candidates[$code]=array('codes'=>$codes,'href'=>$href); }
            }
        } catch (\Throwable $e) { return array(); }
        finally {
            $this->config->set('config_language_id',$saved_language_id);
            $this->config->set('codecart_language_prefix_current',$saved_prefix);
        }
        return \CodeCart\Core\SeoPolicy::buildHreflangSet($candidates,$current,(string)$this->config->get('config_language'));
	}
}

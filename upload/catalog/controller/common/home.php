<?php
class ControllerCommonHome extends Controller {
	public function index() {
		$language_id = (int)$this->config->get('config_language_id');
		$home_meta = \CodeCart\Core\HomeSeo::meta($this->config, $language_id);
		$this->document->setTitle($home_meta['meta_title']);
		$this->document->setDescription($home_meta['meta_description']);
		$this->document->setKeywords($home_meta['meta_keyword']);
		$is_https = codecart_is_https((array)$this->request->server);
		$this->load->model('localisation/language');
		$homes = \CodeCart\Core\HomeSeo::folderUrls($this->config, $this->model_localisation_language->getLanguages(), $is_https);
		$canonical = $homes[$language_id] ?? null;
		if ($canonical === null) {
			$canonical = $this->url->link('common/home', '', $is_https);
			if ($this->config->get('config_seo_pro') && !$this->config->get('config_seopro_addslash')) {
				$canonical = rtrim($canonical, '/');
			}
		}
		$this->document->addLink($canonical, 'canonical');

		if ($this->config->get('config_codecart_structured_data_status')) {
			$home_url = $canonical;
			$schema_base = $is_https ? $this->config->get('config_ssl') : $this->config->get('config_url');
			$this->document->addStructuredData(array(
				'@type' => 'WebPage',
				'@id' => $home_url . '#webpage',
				'url' => $home_url,
				'name' => $home_meta['meta_title'],
				'description' => $home_meta['meta_description'],
				'isPartOf' => array('@id' => rtrim((string)$schema_base, '/') . '/#website')
			), 'home');
		}

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('common/home', $data));
	}
}
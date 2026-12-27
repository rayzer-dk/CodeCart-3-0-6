<?php
class ControllerCommonSearch extends Controller {
	public function index() {
		$this->load->language('common/search');

		$data['text_search'] = $this->language->get('text_search');
		$data['text_suggest_label'] = $this->language->get('text_suggest_label');
		$data['suggest_url'] = $this->url->link('product/search/suggest');
		$data['search_action'] = $this->url->link('product/search');

		if (isset($this->request->get['search'])) {
			$data['search'] = $this->request->get['search'];
		} else {
			$data['search'] = '';
		}

		return $this->load->view('common/search', $data);
	}
}

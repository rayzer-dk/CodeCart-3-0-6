<?php
class ControllerExtensionAnalyticsGoogle extends Controller {
	private $error = array();

	public function index() {
		$this->request->get['store_id'] = isset($this->request->get['store_id']) ? (int)$this->request->get['store_id'] : 0;

		$this->load->language('extension/analytics/google');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');
		
		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$settings = $this->request->post;
            $settings['analytics_google_native_store_id'] = $this->request->get['store_id'];
            $this->model_setting_setting->editSetting('analytics_google', $settings, $this->request->get['store_id']);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=analytics', true));
		}

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} else {
			$data['error_warning'] = '';
		}

		if (isset($this->error['code'])) {
			$data['error_code'] = $this->error['code'];
		} else {
			$data['error_code'] = '';
		}

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=analytics', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/analytics/google', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $this->request->get['store_id'], true)
		);

		$data['action'] = $this->url->link('extension/analytics/google', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $this->request->get['store_id'], true);

		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=analytics', true);
		
		$data['user_token'] = $this->session->data['user_token'];
				
		if (isset($this->request->post['analytics_google_code'])) {
			$data['analytics_google_code'] = $this->request->post['analytics_google_code'];
		} else {
			$data['analytics_google_code'] = $this->model_setting_setting->getSettingValue('analytics_google_code', $this->request->get['store_id']);
		}
		
		if (isset($this->request->post['analytics_google_status'])) {
			$data['analytics_google_status'] = $this->request->post['analytics_google_status'];
		} else {
			$data['analytics_google_status'] = $this->model_setting_setting->getSettingValue('analytics_google_status', $this->request->get['store_id']);
		}
		
        foreach (['analytics_google_mode','analytics_google_measurement_id'] as $setting) {
            $data[$setting] = $this->request->post[$setting] ?? $this->model_setting_setting->getSettingValue($setting, $this->request->get['store_id']);
        }
        $data['analytics_google_mode'] = $data['analytics_google_mode'] === 'native' ? 'native' : 'legacy';
        $data['error_measurement_id'] = $this->error['measurement_id'] ?? '';
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/analytics/google', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/analytics/google')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

        $mode = $this->request->post['analytics_google_mode'] ?? 'legacy';
        if (!is_string($mode) || !in_array($mode, ['legacy','native'], true)) {
            $this->error['warning'] = $this->language->get('error_mode');
        }
        if (!empty($this->request->post['analytics_google_status'])) {
            if ($mode === 'native') {
                $id = $this->request->post['analytics_google_measurement_id'] ?? '';
                if (!class_exists(\CodeCart\Core\Ga4Ecommerce::class) || !is_file(DIR_CATALOG . 'view/javascript/codecart/analytics/ga4-ecommerce.js')) {
                    $this->error['warning'] = $this->language->get('error_native_unavailable');
                } elseif (!is_string($id) || !\CodeCart\Core\Ga4Ecommerce::validId(trim($id))) {
                    $this->error['measurement_id'] = $this->language->get('error_measurement_id');
                }
            } elseif (empty($this->request->post['analytics_google_code'])) {
                $this->error['code'] = $this->language->get('error_code');
            }
        }			

		return !$this->error;
	}
}

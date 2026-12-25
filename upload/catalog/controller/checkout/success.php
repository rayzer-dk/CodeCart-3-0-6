<?php
// *	@source		See SOURCE.txt for source and other copyright.
// *	@license	GNU General Public License version 3; see LICENSE.txt

class ControllerCheckoutSuccess extends Controller {
	public function index() {
		$this->load->language('checkout/success');

		if (isset($this->session->data['order_id'])) {
            // Only a confirmed order bound to this session can be measured.
            try {
                if (class_exists(\CodeCart\Core\Ga4Ecommerce::class) && \CodeCart\Core\Ga4Ecommerce::consented($this->registry)) {
                    $this->load->model('checkout/order');
                    $ga4_order_id = (int)$this->session->data['order_id'];
                    $ga4_order = $this->model_checkout_order->getOrder($ga4_order_id);
                    if ($ga4_order && (int)$ga4_order['store_id'] === (int)$this->config->get('config_store_id') && in_array((int)$ga4_order['order_status_id'], \CodeCart\Core\Ga4Ecommerce::acceptedStatuses($this->config), true) && ((int)$ga4_order['customer_id'] === 0 || (int)$ga4_order['customer_id'] === (int)$this->customer->getId())) {
                        $ga4_code = (string)$ga4_order['currency_code'];
                        $ga4_event = \CodeCart\Core\Ga4Ecommerce::purchase($ga4_order, $this->model_checkout_order->getOrderProducts($ga4_order_id), $this->model_checkout_order->getOrderTotals($ga4_order_id), (int)$this->config->get('config_store_id'), \CodeCart\Core\Ga4Ecommerce::acceptedStatuses($this->config), $this->currency->has($ga4_code) ? (int)$this->currency->getDecimalPlace($ga4_code) : 2);
                        if ($ga4_event) { $this->registry->set('codecart_ga4_page_events', [$ga4_event]); }
                    }
                }
            } catch (\Throwable $e) {
                // Optional analytics must not interrupt the successful checkout.
                $this->log->write('GA4 purchase event unavailable.');
            }

			$this->session->data['last_order_id'] = $this->session->data['order_id'];
			$this->cart->clear();

			unset($this->session->data['shipping_method']);
			unset($this->session->data['shipping_methods']);
			unset($this->session->data['payment_method']);
			unset($this->session->data['payment_methods']);
			unset($this->session->data['guest']);
			unset($this->session->data['comment']);
			unset($this->session->data['order_id']);
			unset($this->session->data['coupon']);
			unset($this->session->data['reward']);
			unset($this->session->data['voucher']);
			unset($this->session->data['vouchers']);
			unset($this->session->data['totals']);
		}

		if (!empty($this->session->data['last_order_id']) ) {
			$this->document->setTitle(sprintf($this->language->get('heading_title_customer'), $this->session->data['last_order_id']));
			$this->document->setRobots('noindex,follow');
		} else {
			$this->document->setTitle($this->language->get('heading_title'));
			$this->document->setRobots('noindex,follow');
		}

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home')
		);

		$unified_checkout = (string)$this->config->get('theme_default_commerce_style') === 'modern' && (bool)$this->config->get('config_quick_checkout_status');
		if (!$unified_checkout) {
			$data['breadcrumbs'][] = array(
				'text' => $this->language->get('text_basket'),
				'href' => $this->url->link('checkout/cart')
			);
		}

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_checkout'),
			'href' => $this->url->link('checkout/checkout', '', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_success'),
			'href' => $this->url->link('checkout/success')
		);

		$data['order_id'] = !empty($this->session->data['last_order_id']) ? (int)$this->session->data['last_order_id'] : 0;
		$data['text_order_number'] = $this->language->get('text_order_number');

		if ($data['order_id']) {
			$data['heading_title'] = sprintf($this->language->get('heading_title_customer'), $data['order_id']);
		} else {
			$data['heading_title'] = $this->language->get('heading_title');
		}

		if ($this->customer->isLogged() && !empty($this->session->data['last_order_id'])) {
			$data['text_message'] = sprintf($this->language->get('text_customer'), $this->url->link('account/order/info&order_id=' . $this->session->data['last_order_id'], '', true), $this->url->link('account/account', '', true), $this->url->link('account/order', '', true), $this->url->link('information/contact'), $this->url->link('product/special'), $this->session->data['last_order_id'], $this->url->link('account/download', '', true));
		} else {
			$data['text_message'] = sprintf($this->language->get('text_guest'), $this->url->link('information/contact'));
		}

		$data['continue'] = $this->url->link('common/home');

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('common/success', $data));
	}
}

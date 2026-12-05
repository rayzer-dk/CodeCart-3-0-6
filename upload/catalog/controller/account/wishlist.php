<?php
// *	@source		See SOURCE.txt for source and other copyright.
// *	@license	GNU General Public License version 3; see LICENSE.txt

class ControllerAccountWishList extends Controller {
	public function index() {
		$this->load->language('account/wishlist');

		$this->load->model('account/wishlist');

		$this->load->model('catalog/product');

		$this->load->model('tool/image');

		if (isset($this->request->get['remove'])) {
			$product_id = (int)$this->request->get['remove'];

			if ($this->customer->isLogged()) {
				$this->model_account_wishlist->deleteWishlist($product_id);
			} elseif (isset($this->session->data['wishlist']) && is_array($this->session->data['wishlist'])) {
				$this->session->data['wishlist'] = array_values(array_filter($this->session->data['wishlist'], function($value) use ($product_id) {
					return (int)$value !== $product_id;
				}));
			}

			$this->session->data['success'] = $this->language->get('text_remove');
			$this->response->redirect($this->url->link('account/wishlist'));
		}

		$this->document->setTitle($this->language->get('heading_title'));
		$this->document->setRobots('noindex,follow');

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home')
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_account'),
			'href' => $this->url->link('account/account', '', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('account/wishlist')
		);

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['products'] = array();

		if ($this->customer->isLogged()) {
			$results = $this->model_account_wishlist->getWishlist();
		} else {
			$results = array();
			$guest_wishlist = isset($this->session->data['wishlist']) && is_array($this->session->data['wishlist']) ? array_unique(array_map('intval', $this->session->data['wishlist'])) : array();
			foreach ($guest_wishlist as $product_id) {
				if ($product_id > 0) {
					$results[] = array('product_id' => $product_id);
				}
			}
		}

		$product_ids = array();
		foreach ($results as $result) {
			$product_ids[] = (int)$result['product_id'];
		}
		$product_cards = $this->model_catalog_product->getProductCardsByIds($product_ids);
		$products_by_id = array();
		foreach ($product_cards as $product_card) {
			$products_by_id[(int)$product_card['product_id']] = $product_card;
		}

		foreach ($results as $result) {
			$product_info = isset($products_by_id[(int)$result['product_id']]) ? $products_by_id[(int)$result['product_id']] : false;

			if ($product_info) {
				if ($product_info['image']) {
					$image = $this->model_tool_image->resize($product_info['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_wishlist_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_wishlist_height'));
				} else {
					$image = false;
				}

				if ($product_info['quantity'] <= 0) {
					$stock = $product_info['stock_status'];
				} elseif ($this->config->get('config_stock_display')) {
					$stock = $product_info['quantity'];
				} else {
					$stock = $this->language->get('text_instock');
				}

				if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
					$price = $this->currency->format($this->tax->calculate($product_info['price'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
				} else {
					$price = false;
				}

				if ((float)$product_info['special']) {
					$special = $this->currency->format($this->tax->calculate($product_info['special'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
				} else {
					$special = false;
				}

				$data['products'][] = array(
					'product_id' => $product_info['product_id'],
					'thumb'      => $image,
					'name'       => $product_info['name'],
					'model'      => $product_info['model'],
					'stock'      => $stock,
					'price'      => $price,
					'special'    => $special,
					'href'       => $this->url->link('product/product', 'product_id=' . $product_info['product_id']),
					'remove'     => $this->url->link('account/wishlist', 'remove=' . $product_info['product_id'])
				);
			} else {
				if ($this->customer->isLogged()) {
					$this->model_account_wishlist->deleteWishlist($result['product_id']);
				} elseif (isset($this->session->data['wishlist']) && is_array($this->session->data['wishlist'])) {
					$invalid_id = (int)$result['product_id'];
					$this->session->data['wishlist'] = array_values(array_filter($this->session->data['wishlist'], function($value) use ($invalid_id) {
						return (int)$value !== $invalid_id;
					}));
				}
			}
		}

		$data['continue'] = $this->customer->isLogged() ? $this->url->link('account/account', '', true) : $this->url->link('common/home');

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('account/wishlist', $data));
	}

	public function add() {
		$this->load->language('account/wishlist');

		$json = array();

		if (isset($this->request->post['product_id'])) {
			$product_id = $this->request->post['product_id'];
		} else {
			$product_id = 0;
		}

		$this->load->model('catalog/product');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if ($product_info) {
			if ($this->customer->isLogged()) {
				// Edit customers cart
				$this->load->model('account/wishlist');

				$this->model_account_wishlist->addWishlist($this->request->post['product_id']);

				$json['success'] = sprintf($this->language->get('text_success'), $this->url->link('product/product', 'product_id=' . (int)$this->request->post['product_id']), htmlspecialchars((string)$product_info['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false), $this->url->link('account/wishlist'));

				$json['total'] = sprintf($this->language->get('text_wishlist'), $this->model_account_wishlist->getTotalWishlist());
			} else {
				if (!isset($this->session->data['wishlist'])) {
					$this->session->data['wishlist'] = array();
				}

				$this->session->data['wishlist'][] = $this->request->post['product_id'];

				$this->session->data['wishlist'] = array_unique($this->session->data['wishlist']);

				$json['success'] = sprintf($this->language->get('text_login'), $this->url->link('account/login', '', true), $this->url->link('account/register', '', true), $this->url->link('product/product', 'product_id=' . (int)$this->request->post['product_id']), htmlspecialchars((string)$product_info['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false), $this->url->link('account/wishlist'));

				$json['total'] = sprintf($this->language->get('text_wishlist'), (isset($this->session->data['wishlist']) ? count($this->session->data['wishlist']) : 0));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}

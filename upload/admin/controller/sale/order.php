<?php
class ControllerSaleOrder extends Controller {
	private $error = array();

	/**
	 * Native BlackBox actions use the existing order permissions and session token.
	 * The browser never supplies a telephone number, name, or API key.
	 */
	public function blackbox() {
		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('Cache-Control: no-store, private');
		$this->load->language('sale/blackbox');
		$token = $this->request->get['user_token'] ?? '';
		$expected = $this->session->data['user_token'] ?? '';
		$action = $this->request->post['action'] ?? '';
		$reply = function (array $data, int $status = 200): void {
			$this->response->setStatusCode($status);
			$this->response->setOutput(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
		};
		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST'
			|| !$this->user->isLogged() || !is_string($token) || !is_string($expected)
			|| $expected === '' || !hash_equals($expected, $token)
			|| !$this->user->hasPermission('access', 'sale/order')
			|| !is_string($action)
			|| ($action !== 'status' && !$this->user->hasPermission('modify', 'sale/order'))) {
			$reply(['ok' => false, 'message' => $this->language->get('bb_denied')], 403);
			return;
		}
		$this->load->model('sale/blackbox');
		if (!$this->model_sale_blackbox->enabled()) {
			$reply(['ok' => false, 'message' => $this->language->get('bb_denied')], 403);
			return;
		}
		$this->load->model('sale/order');
		try {
			if ($action === 'bulk_start') {
				// Freeze the upper order ID; later orders belong to the next run.
				$row = $this->db->query("SELECT MAX(order_id) AS last_id, COUNT(*) AS total FROM \x60" . DB_PREFIX . "order\x60 WHERE order_status_id > 0")->row;
				$reply(['ok' => true, 'last_id' => (int)($row['last_id'] ?? 0), 'total' => (int)($row['total'] ?? 0)]);
				return;
			}
			if ($action === 'bulk_next') {
				$cursor = max(0, (int)($this->request->post['cursor'] ?? 0));
				$last = max(0, (int)($this->request->post['last_id'] ?? 0));
				$row = $this->db->query("SELECT order_id FROM \x60" . DB_PREFIX . "order\x60 WHERE order_status_id > 0 AND order_id > " . $cursor . " AND order_id <= " . $last . " ORDER BY order_id ASC LIMIT 1")->row;
				if (!$row) {
					$reply(['ok' => true, 'finished' => true]);
					return;
				}
				$id = (int)$row['order_id'];
			} else {
				$id = (int)($this->request->post['order_id'] ?? 0);
			}
			$order = $id > 0 ? $this->model_sale_order->getOrder($id) : [];
			if (!$order || (int)$order['order_status_id'] < 1) {
				$reply(['ok' => false, 'message' => $this->language->get('bb_invalid')], 400);
				return;
			}
			if ($action === 'report') {
				if (($this->request->post['confirmed'] ?? '') !== '1') {
					$reply(['ok' => false, 'message' => $this->language->get('bb_report_warning')], 400);
					return;
				}
				$fields = [];
				foreach (['carrier', 'ttn', 'date', 'comment', 'cost', 'firstname', 'lastname'] as $name) {
					$value = $this->request->post[$name] ?? '';
					if (!is_string($value)) {
						$reply(['ok' => false, 'message' => $this->language->get('bb_invalid')], 400);
						return;
					}
					$fields[$name] = $value;
				}
				$state = $this->model_sale_blackbox->report($order, $fields, (int)$this->user->getId());
				$reply(['ok' => $state === 'submitted', 'state' => $state, 'message' => $this->language->get($state === 'invalid' ? 'bb_report_invalid' : 'bb_' . $state)]);
				return;
			}
			$unknown = ['state' => 'unknown', 'count' => null, 'checked_at' => null];
			if ($action === 'status') {
				$result = $this->model_sale_blackbox->cached([$order])[$id] ?? $unknown;
			} elseif (in_array($action, ['check', 'bulk_next'], true)) {
				$force = $action === 'check' && ($this->request->post['force'] ?? '') === '1';
				$result = $this->model_sale_blackbox->check($order, $force);
			} else {
				$reply(['ok' => false, 'message' => $this->language->get('bb_invalid')], 400);
				return;
			}
			$result['message'] = $this->language->get('bb_' . ($result['state'] === 'unknown' && !empty($result['checked_at']) ? 'unresolved' : $result['state']));
			if ($result['state'] === 'error' && in_array($result['reason'] ?? '', ['api','auth','limit','network','schema','curl','http','params','missing','server'], true)) {
				$result['message'] .= ': ' . $this->language->get('bb_reason_' . $result['reason']);
                if (isset($result['api_code'])) { $result['message'] .= ' (API ' . (int)$result['api_code'] . ')'; }
                if (isset($result['http_status'])) { $result['message'] .= ' (HTTP ' . (int)$result['http_status'] . ')'; }
			}
			// Use the official search form; individual phone paths are not a supported permalink.
			$result['details_url'] = 'https://blackbox.net.ua/';
			$reply(['ok' => true, 'order_id' => $id, 'result' => $result]);
		} catch (\Throwable $e) {
			// Never log the exception: DB errors can contain customer data.
			$reply(['ok' => false, 'message' => $this->language->get('bb_error')], 503);
		}
	}

	/** Cached status and a shared compact dialog for the order list and detail view. */
	private function blackboxView(array &$data, array $orders, bool $isList): void {
		$data['bb_enabled'] = false;
		if (!$this->config->get('config_blackbox_status')) {
			return;
		}
		$this->load->model('sale/blackbox');
		if (!$this->model_sale_blackbox->enabled()) {
			return;
		}
		$data['bb_enabled'] = true;
		$data['bb_can_modify'] = $this->user->hasPermission('modify', 'sale/order');
		$data['bb_threshold'] = max(1, min(100, (int)($this->config->get('config_blackbox_threshold') ?: 3)));
		$this->load->language('sale/blackbox');
		$labels = [];
		foreach (['bulk','detail','unknown','clean','match','error','stale','invalid','pending','check','repeat','checked','count','selected','page','all','stop','close','done','no_selected','confirm_all','external','denied','report','report_warning','carrier','ttn','comment','city','date','cost','send','submitted','ambiguous','duplicate','bulk_skipped','bulk_unresolved','bulk_errors','bulk_paused','bulk_confirmed','report_confirm','yes','no','report_invalid','firstname','lastname','report_cancel','quota','count_unknown','details_missing','details_title','shipment_date','reason','record_cost','record_carrier','details_refresh','response_schema','unresolved','bulk_clean','bulk_match','bulk_high','bulk_last_error','bulk_finished','bulk_stopped','bulk_pending','ui_revision','record_type','date_missing','record_title'] as $name) {
			$labels[$name] = $this->language->get('bb_' . $name);
		}
		$data['bb_labels'] = $labels;
		$cached = $this->model_sale_blackbox->cached($orders);
		$unknown = ['state' => 'unknown', 'count' => null, 'checked_at' => null];
		if ($isList) {
			foreach ($data['orders'] as &$order) {
				$order['bb'] = $cached[(int)$order['order_id']] ?? $unknown;
			}
			unset($order);
		} else {
			$data['bb'] = $cached[(int)$data['order_id']] ?? $unknown;
		}
		$data['bb_is_list'] = $isList;
		$data['bb_report_order_id'] = $isList ? 0 : (int)$data['order_id'];
		$data['bb_report_available'] = !$isList && $data['bb_can_modify'] && ($data['bb']['state'] ?? '') !== 'invalid';
		$data['bb_url'] = html_entity_decode($this->url->link('sale/order/blackbox', 'user_token=' . $this->session->data['user_token'], true), ENT_QUOTES, 'UTF-8');
		$data['bb_panel'] = $this->load->view('sale/blackbox_panel', $data);
	}


	public function index() {
		$this->load->language('sale/order');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('sale/order');

		$this->getList();
	}

	public function export() {
		$this->load->language('sale/order');
		if (!$this->user->hasPermission('access', 'sale/order')) {
			$this->response->setStatusCode(403);
			$this->response->setOutput($this->language->get('error_permission'));
			return;
		}
		$filters = $this->orderFilters();
		foreach ($filters as $key => $value) {
			if (isset($this->request->get[$key]) && !is_scalar($this->request->get[$key])) {
				$this->response->setStatusCode(400);
				$this->response->setOutput($this->language->get('error_export_date'));
				return;
			}
		}
		$date_start = $filters['filter_date_start'];
		$date_end = $filters['filter_date_end'];
		$valid = static function($value) {
			if ($value === '') { return true; }
			$d = \DateTime::createFromFormat('!Y-m-d', $value);
			return $d && $d->format('Y-m-d') === $value;
		};
		if (!$valid($date_start) || !$valid($date_end) || !$valid($filters['filter_date_added']) || !$valid($filters['filter_date_modified']) || ($date_start && $date_end && $date_start > $date_end)) {
			$this->response->setStatusCode(400);
			$this->response->setOutput($this->language->get('error_export_date'));
			return;
		}
		$this->load->model('sale/order');
		$tmp = tempnam(DIR_UPLOAD, 'orders_');
		if (!$tmp) { throw new \RuntimeException('Unable to create order export file.'); }
		$handle = fopen($tmp, 'wb');
		fwrite($handle, "\xEF\xBB\xBF");
		fputcsv($handle, array(
			$this->language->get('column_order_id'), $this->language->get('column_date_added'), $this->language->get('text_store'),
			$this->language->get('column_customer'), $this->language->get('text_customer_group'), $this->language->get('text_email'), $this->language->get('text_telephone'), $this->language->get('column_status'),
			$this->language->get('text_products'), $this->language->get('text_subtotal'), $this->language->get('text_shipping_total'), $this->language->get('text_tax_total'), $this->language->get('text_discount_total'), $this->language->get('column_total'), $this->language->get('entry_currency'),
			$this->language->get('text_payment_method'), $this->language->get('text_payment_address'), $this->language->get('text_shipping_method'), $this->language->get('text_shipping_address'), $this->language->get('text_comment')
		), ';', '"', '');
		$offset = 0; $batch = 500;
		do {
			$rows = $this->model_sale_order->getOrdersForExport($filters + array('start'=>$offset,'limit'=>$batch));
			$ids = array(); foreach ($rows as $row) { $ids[] = (int)$row['order_id']; }
			$products = $this->model_sale_order->getProductsForOrderIds($ids);
			$totals = $this->model_sale_order->getTotalsForOrderIds($ids);
			foreach ($rows as $row) {
				$order_id = (int)$row['order_id'];
				$order_totals = isset($totals[$order_id]) ? $totals[$order_id] : array();
				$subtotal = isset($order_totals['sub_total']) ? $order_totals['sub_total'] : 0;
				$shipping_total = isset($order_totals['shipping']) ? $order_totals['shipping'] : 0;
				$tax_total = isset($order_totals['tax']) ? $order_totals['tax'] : 0;
				$discount_total = 0;
				foreach (array('coupon', 'voucher', 'reward', 'credit') as $discount_code) {
					if (isset($order_totals[$discount_code])) { $discount_total += $order_totals[$discount_code]; }
				}
				$payment_address = trim(implode(', ', array_filter(array($row['payment_company'], $row['payment_address_1'], $row['payment_address_2'], $row['payment_city'], $row['payment_postcode'], $row['payment_zone'], $row['payment_country']))));
				$shipping_address = trim(implode(', ', array_filter(array($row['shipping_company'], $row['shipping_address_1'], $row['shipping_address_2'], $row['shipping_city'], $row['shipping_postcode'], $row['shipping_zone'], $row['shipping_country']))));
				// Avoid spreadsheet formula execution for customer-supplied text.
				$safe = static function ($value) {
					$value = (string)$value;
					if (preg_match('/^[+\-]?[0-9][0-9\s().\-]*$/', $value)) { return $value; }
					return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) ? "'" . $value : $value;
				};
				fputcsv($handle, array(
					$row['order_id'], $row['date_added'], $safe($row['store_name']), $safe($row['customer']), $safe($row['customer_group']), $safe($row['email']), $safe($row['telephone']), $row['order_status'],
					$safe(implode(' | ', isset($products[$order_id]) ? $products[$order_id] : array())), $subtotal, $shipping_total, $tax_total, $discount_total, $row['total'], $row['currency_code'],
					$safe($row['payment_method']), $safe($payment_address), $safe($row['shipping_method']), $safe($shipping_address), $safe(preg_replace('/\s+/', ' ', (string)$row['comment']))
				), ';', '"', '');
			}
			$count = count($rows); $offset += $count;
		} while ($count === $batch);
		fclose($handle);
		$from = $date_start ?: 'all'; $to = $date_end ?: 'all';
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->addHeader('Content-Type: text/csv; charset=UTF-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="orders_' . $from . '_to_' . $to . '.csv"');
		$this->response->addHeader('Content-Length: ' . (int)filesize($tmp));
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->setFile($tmp, true);
	}

	/** Authenticated AJAX order items. Only called on a single expanded row. */
	public function preview() {
		$this->load->language('sale/order');
		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('Cache-Control: no-store, private');
		$token = isset($this->request->get['user_token']) ? (string)$this->request->get['user_token'] : '';
		$expected = isset($this->session->data['user_token']) ? (string)$this->session->data['user_token'] : '';
		if (!$this->user->isLogged() || !$this->user->hasPermission('access', 'sale/order')
			|| $token === '' || $expected === '' || !hash_equals($expected, $token)) {
			$this->response->setStatusCode(403);
			$this->response->setOutput(json_encode(array('error' => $this->language->get('error_permission'))));
			return;
		}
		$orderId = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;
		if ($orderId < 1) {
			$this->response->setStatusCode(400);
			$this->response->setOutput(json_encode(array('error' => $this->language->get('text_order_preview_error'))));
			return;
		}
		$this->load->model('sale/order');
		$preview = $this->model_sale_order->getOrderPreview($orderId);
		if (!$preview) {
			$this->response->setStatusCode(404);
			$this->response->setOutput(json_encode(array('error' => $this->language->get('text_order_preview_error'))));
			return;
		}
		$this->load->model('tool/image');
		$items = array();
		foreach ($preview['products'] as $product) {
			$items[] = array(
				'name' => $product['name'],
				'model' => $product['model'],
				'quantity' => (int)$product['quantity'],
				'image' => $this->orderProductThumb($product),
				'price' => $this->currency->format(
					$product['price'] + ($this->config->get('config_tax') ? $product['tax'] : 0),
					$preview['order']['currency_code'], $preview['order']['currency_value']
				),
				'total' => $this->currency->format(
					$product['total'] + ($this->config->get('config_tax') ? $product['tax'] * $product['quantity'] : 0),
					$preview['order']['currency_code'], $preview['order']['currency_value']
				),
				'href' => (int)$product['product_id'] > 0 ? html_entity_decode(
					$this->url->link('catalog/product/edit', 'user_token=' . $expected . '&product_id=' . (int)$product['product_id'], true),
					ENT_QUOTES, 'UTF-8') : ''
			);
		}
		$this->response->setOutput(json_encode(array('products' => $items, 'total' => $preview['total'], 'href' => html_entity_decode($this->url->link('sale/order/info', 'user_token=' . $expected . '&order_id=' . $orderId, true), ENT_QUOTES, 'UTF-8')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function orderProductThumb(array $product): string {
		$image = isset($product['product_image']) ? (string)$product['product_image'] : '';
		$source = $image !== '' && is_file(DIR_IMAGE . $image) ? $image : 'no_image.webp';
		return $this->model_tool_image->resize($source, 40, 40);
	}

	/**
	 * Include enabled storefront methods in addition to method names saved in orders.
	 * Historical labels are retained even when an extension is no longer installed.
	 */
	private function getOrderMethodFilterChoices(string $type): array {
		if (!in_array($type, array('shipping', 'payment'), true)) {
			return array();
		}
		$choices = array();
		// Historical order snapshots remain available even when modules are uninstalled.
		foreach ($this->model_sale_order->getOrderMethodChoices($type . '_method') as $name) {
			$name = trim((string)$name);
			if ($name !== '') {
				$choices[mb_strtolower($name, 'UTF-8')] = array('value' => 'name:' . $name, 'name' => $name);
			}
		}
		$this->load->model('setting/extension');
		foreach ($this->model_setting_extension->getInstalled($type) as $code) {
			if (!is_string($code) || !preg_match('/^[a-z0-9_]{1,64}$/D', $code)) {
				continue;
			}
			$enabled = $this->config->get($type . '_' . $code . '_status');
			if (!$enabled && !$this->config->get($code . '_status')) {
				continue;
			}
			$locale = (string)$this->config->get('config_admin_language');
			$relative = '/extension/' . $type . '/' . $code . '.php';
			$name = ucwords(str_replace('_', ' ', $code));
			if (is_file(DIR_LANGUAGE . $locale . $relative) || is_file(DIR_LANGUAGE . 'en-gb' . $relative)) {
				$translation = $this->load->language('extension/' . $type . '/' . $code);
				$title = isset($translation['text_title']) ? (string)$translation['text_title'] : '';
				if ($title === '' || $title === 'text_title') {
					$title = isset($translation['heading_title']) ? (string)$translation['heading_title'] : '';
				}
				if ($title !== '' && $title !== 'heading_title') {
					$name = trim(strip_tags(html_entity_decode($title, ENT_QUOTES, 'UTF-8')));
				}
			}
			// Prefer the enabled module's stable code for filtering existing order records.
			$choices[mb_strtolower($name, 'UTF-8')] = array('value' => 'code:' . $code, 'name' => $name);
		}
		$choices = array_values($choices);
		usort($choices, static function (array $a, array $b): int {
			return strcasecmp($a['name'], $b['name']);
		});
		return $choices;
	}

	/** Shared applied filters for list, count, links and CSV. */
	private function orderFilters(): array {
		$data = array();
		foreach (array('filter_order_id', 'filter_customer', 'filter_order_status', 'filter_order_status_id', 'filter_total', 'filter_date_added', 'filter_date_start', 'filter_date_end', 'filter_older_than_day', 'filter_date_modified', 'filter_email', 'filter_phone', 'filter_product', 'filter_shipping_method', 'filter_payment_method', 'filter_total_min', 'filter_total_max') as $key) {
			$value = $this->request->get[$key] ?? '';
			$data[$key] = is_scalar($value) ? trim((string)$value) : '';
		}
		$data['filter_customer_id'] = \CodeCart\Core\OrderAdminSearch::customerFilterId($this->request->get['filter_customer_id'] ?? '');
		return $data;
	}

	private function orderFilterUrl(string $exclude = ''): string {
		$url = '';
		foreach ($this->orderFilters() as $key => $value) {
			if ($key !== $exclude && $value !== '') {
				$url .= '&' . $key . '=' . rawurlencode(html_entity_decode($value, ENT_QUOTES, 'UTF-8'));
			}
		}
		return $url;
	}

	public function add() {
		$this->load->language('sale/order');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('sale/order');

		$this->getForm();
	}

	public function edit() {
		$this->load->language('sale/order');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('sale/order');

		$this->getForm();
	}
	
	public function delete() {
		$this->load->language('sale/order');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->session->data['success'] = $this->language->get('text_success');

		$url = $this->orderFilterUrl();

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$this->response->redirect($this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . $url, true));
	}
			
	protected function getList() {
		$applied = $this->orderFilters();
		$filter_order_id = $applied['filter_order_id'];
		$filter_customer = $applied['filter_customer'];
		$filter_order_status = $applied['filter_order_status'];
		$filter_order_status_id = $applied['filter_order_status_id'];
		$filter_total = $applied['filter_total'];
		$filter_date_added = $applied['filter_date_added'];
		$filter_date_start = $applied['filter_date_start'];
		$filter_date_end = $applied['filter_date_end'];
		$filter_date_modified = $applied['filter_date_modified'];

		if (isset($this->request->get['sort'])) {
			$sort = $this->request->get['sort'];
		} else {
			$sort = 'o.order_id';
		}

		if (isset($this->request->get['order'])) {
			$order = $this->request->get['order'];
		} else {
			$order = 'DESC';
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$url = $this->orderFilterUrl();

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . $url, true)
		);

		$data['invoice'] = $this->url->link('sale/order/invoice', 'user_token=' . $this->session->data['user_token'], true);
		$data['shipping'] = $this->url->link('sale/order/shipping', 'user_token=' . $this->session->data['user_token'], true);
		$data['add'] = $this->url->link('sale/order/add', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['delete'] = str_replace('&amp;', '&', $this->url->link('sale/order/delete', 'user_token=' . $this->session->data['user_token'] . $url, true));

		$data['orders'] = array();
		// This label is still used inside the expandable product preview.
		$data['column_image'] = $this->language->get('column_image');
		$data['text_order_units_label'] = $this->language->get('text_order_units_label');

		$filter_data = $applied + array(
			'sort' => $sort,
			'order' => $order,
			'start' => ($page - 1) * $this->config->get('config_limit_admin'),
			'limit' => $this->config->get('config_limit_admin')
		);
		if ($filter_data['filter_total_min'] === '' && $filter_data['filter_total_max'] === '' && $filter_total !== '') {
			$filter_data['filter_total_min'] = (string)$filter_total;
			$filter_data['filter_total_max'] = (string)$filter_total;
		}
		$order_total = $this->model_sale_order->getTotalOrders($filter_data);

		$results = $this->model_sale_order->getOrders($filter_data);

		// Count all ordered units (quantity sum), not just distinct product rows.
		// This fetch is scoped to the visible orders and is independent of the live catalog.
		$orderIds = array_column($results, 'order_id');
		$orderCounts = $this->model_sale_order->getProductCountsForOrderIds($orderIds);
		// A partial FTP update must not make the entire order list unavailable.
		$unreadOrders = class_exists('\\CodeCart\\Core\\OrderReadState') ? \CodeCart\Core\OrderReadState::unreadIds($this->db, $orderIds) : [];
		foreach ($results as $result) {
			$counts = $orderCounts[(int)$result['order_id']] ?? array('units' => 0, 'positions' => 0);
		$data['orders'][] = array(
				'order_id'      => $result['order_id'],
				'is_unread' => isset($unreadOrders[(int)$result['order_id']]),
				'product_units' => $counts['units'],
				'product_count_tooltip' => sprintf(
					$this->language->get('text_order_product_count'),
					$counts['units'],
					$counts['positions']
				),
				'customer'      => $result['customer'],
				'telephone'     => $result['telephone'],
				'order_status'  => $result['order_status'] ? $result['order_status'] : $this->language->get('text_missing'),
				'total'         => $this->currency->format($result['total'], $result['currency_code'], $result['currency_value']),
				'date_added'    => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
				'date_modified' => date($this->language->get('date_format_short'), strtotime($result['date_modified'])),
				'shipping_code' => $result['shipping_code'],
				'view'          => $this->url->link('sale/order/info', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . $result['order_id'] . $url, true),
				'edit'          => $this->url->link('sale/order/edit', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . $result['order_id'] . $url, true)
			);
		}

		$data['user_token'] = $this->session->data['user_token'];

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} else {
			$data['error_warning'] = '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}
		
		if (isset($this->request->post['selected'])) {
			$data['selected'] = (array)$this->request->post['selected'];
		} else {
			$data['selected'] = array();
		}

		$url = $this->orderFilterUrl();

		if ($order == 'ASC') {
			$url .= '&order=DESC';
		} else {
			$url .= '&order=ASC';
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['sort_order'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . '&sort=o.order_id' . $url, true);
		$data['sort_customer'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . '&sort=customer' . $url, true);
		$data['sort_status'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . '&sort=order_status' . $url, true);
		$data['sort_total'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . '&sort=o.total' . $url, true);
		$data['sort_date_added'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . '&sort=o.date_added' . $url, true);
		$data['sort_date_modified'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . '&sort=o.date_modified' . $url, true);

		$url = $this->orderFilterUrl();

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		$pagination = new Pagination();
		$pagination->total = $order_total;
		$pagination->page = $page;
		$pagination->limit = $this->config->get('config_limit_admin');
		$pagination->url = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}', true);

		$data['pagination'] = $pagination->render();

		$data['results'] = sprintf($this->language->get('text_pagination'), ($order_total) ? (($page - 1) * $this->config->get('config_limit_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_limit_admin')) > ($order_total - $this->config->get('config_limit_admin'))) ? $order_total : ((($page - 1) * $this->config->get('config_limit_admin')) + $this->config->get('config_limit_admin')), $order_total, ceil($order_total / $this->config->get('config_limit_admin')));

		$data['filter_order_id'] = $filter_order_id;
		$data['filter_customer'] = $filter_customer;
		$data['filter_customer_id'] = $applied['filter_customer_id'];
		if ($applied['filter_customer_id'] !== '') {
			$data['without_customer_filter'] = $this->url->link(
				'sale/order', 'user_token=' . $this->session->data['user_token'] . $this->orderFilterUrl('filter_customer_id'), true
			);
		}
		$data['filter_order_status'] = $filter_order_status;
		$data['filter_order_status_id'] = $filter_order_status_id;
		$data['filter_total'] = $filter_total;
		foreach (array('filter_email', 'filter_phone', 'filter_product', 'filter_shipping_method',
			'filter_payment_method', 'filter_total_min', 'filter_total_max') as $key) {
			$data[$key] = $filter_data[$key];
		}
		// Combine historical order labels with currently enabled checkout extensions.
		// An extension with no prior orders must still be selectable in the filter.
		$data['shipping_methods'] = $this->getOrderMethodFilterChoices('shipping');
		$data['payment_methods'] = $this->getOrderMethodFilterChoices('payment');
		// Extension translations must not override the order page labels or title.
		$this->load->language('sale/order');
		$data['heading_title'] = $this->language->get('heading_title');
		$data['text_reset_filter'] = $this->language->get('text_reset_filter');
		$data['entry_order_id'] = $this->language->get('entry_order_id');
		$data['column_telephone'] = $this->language->get('column_telephone');
		$this->document->setTitle($data['heading_title']);
		$data['order_preview_url'] = html_entity_decode($this->url->link(
			'sale/order/preview', 'user_token=' . $this->session->data['user_token'], true
		), ENT_QUOTES, 'UTF-8');
		$data['filter_date_added'] = $filter_date_added;
		$data['filter_date_start'] = $filter_date_start;
		$data['filter_date_end'] = $filter_date_end;
		$data['filter_older_than_day'] = $applied['filter_older_than_day'] === '1';
		$data['entry_order_older_than_day'] = $this->language->get('entry_order_older_than_day');
		$data['export'] = $this->url->link('sale/order/export', 'user_token=' . $this->session->data['user_token'] . $this->orderFilterUrl(), true);
		$data['export_count'] = $order_total;
		$data['filter_date_modified'] = $filter_date_modified;

		$data['sort'] = $sort;
		$data['order'] = $order;

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		// API login
		$data['catalog'] = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;
		
		// API login
		$this->load->model('user/api');

		$api_info = $this->model_user_api->getApi($this->config->get('config_api_id'));

		if ($api_info && $this->user->hasPermission('modify', 'sale/order')) {
			$session = new Session($this->config->get('session_engine'), $this->registry);
			
			$session->start();
					
			$this->model_user_api->deleteApiSessionBySessionId($session->getId());
			
			$this->model_user_api->addApiSession($api_info['api_id'], $session->getId(), $this->request->server['REMOTE_ADDR']);
			
			$session->data['api_id'] = $api_info['api_id'];

			$data['api_token'] = $session->getId();
		} else {
			$data['api_token'] = '';
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->blackboxView($data, $data['orders'], true);
		$this->response->setOutput($this->load->view('sale/order_list', $data));
	}
		
	public function getForm() {
		$data['text_form'] = !isset($this->request->get['order_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');

		$url = $this->orderFilterUrl();

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . $url, true)
		);

		$data['cancel'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . $url, true);

		$data['user_token'] = $this->session->data['user_token'];

		if (isset($this->request->get['order_id'])) {
			$order_info = $this->model_sale_order->getOrder($this->request->get['order_id']);
		}

		if (!empty($order_info)) {
			$data['order_id'] = (int)$this->request->get['order_id'];
			$data['store_id'] = $order_info['store_id'];
			$data['store_url'] = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;

			$data['customer'] = $order_info['customer'];
			$data['customer_id'] = $order_info['customer_id'];
			$data['customer_group_id'] = $order_info['customer_group_id'];
			$data['firstname'] = $order_info['firstname'];
			$data['lastname'] = $order_info['lastname'];
			$data['email'] = $order_info['email'];
			$data['telephone'] = $order_info['telephone'];
			$data['account_custom_field'] = $order_info['custom_field'];

			$this->load->model('customer/customer');

			$data['addresses'] = $this->model_customer_customer->getAddresses($order_info['customer_id']);

			$data['payment_firstname'] = $order_info['payment_firstname'];
			$data['payment_lastname'] = $order_info['payment_lastname'];
			$data['payment_company'] = $order_info['payment_company'];
			$data['payment_address_1'] = $order_info['payment_address_1'];
			$data['payment_address_2'] = $order_info['payment_address_2'];
			$data['payment_city'] = $order_info['payment_city'];
			$data['payment_postcode'] = $order_info['payment_postcode'];
			$data['payment_country_id'] = $order_info['payment_country_id'];
			$data['payment_zone_id'] = $order_info['payment_zone_id'];
			$data['payment_custom_field'] = $order_info['payment_custom_field'];
			$data['payment_method'] = $order_info['payment_method'];
			$data['payment_code'] = $order_info['payment_code'];

			$data['shipping_firstname'] = $order_info['shipping_firstname'];
			$data['shipping_lastname'] = $order_info['shipping_lastname'];
			$data['shipping_company'] = $order_info['shipping_company'];
			$data['shipping_address_1'] = $order_info['shipping_address_1'];
			$data['shipping_address_2'] = $order_info['shipping_address_2'];
			$data['shipping_city'] = $order_info['shipping_city'];
			$data['shipping_postcode'] = $order_info['shipping_postcode'];
			$data['shipping_country_id'] = $order_info['shipping_country_id'];
			$data['shipping_zone_id'] = $order_info['shipping_zone_id'];
			$data['shipping_custom_field'] = $order_info['shipping_custom_field'];
			$data['shipping_method'] = $order_info['shipping_method'];
			$data['shipping_code'] = $order_info['shipping_code'];

			// Products
			$data['order_products'] = array();
			$this->load->model('tool/image');

			$products = $this->model_sale_order->getOrderProducts($this->request->get['order_id']);
			$order_options = $this->model_sale_order->getOrderOptionsByOrderId($this->request->get['order_id']);

			foreach ($products as $product) {
				$data['order_products'][] = array(
					'thumb'      => $this->orderProductThumb($product),
					'product_id' => $product['product_id'],
					'name'       => $product['name'],
					'model'      => $product['model'],
					'option'     => isset($order_options[(int)$product['order_product_id']]) ? $order_options[(int)$product['order_product_id']] : array(),
					'quantity'   => $product['quantity'],
					'price'      => $product['price'],
					'total'      => $product['total'],
					'reward'     => $product['reward']
				);
			}

			// Vouchers
			$data['order_vouchers'] = $this->model_sale_order->getOrderVouchers($this->request->get['order_id']);

			$data['coupon'] = '';
			$data['voucher'] = '';
			$data['reward'] = '';

			$data['order_totals'] = array();

			$order_totals = $this->model_sale_order->getOrderTotals($this->request->get['order_id']);

			foreach ($order_totals as $order_total) {
				// If coupon, voucher or reward points
				$start = strpos($order_total['title'], '(');
				$end = strrpos($order_total['title'], ')');

				if ($start !== false && $end !== false && $end > $start) {
					$data[$order_total['code']] = substr($order_total['title'], $start + 1, $end - $start - 1);
				}
			}

			$data['order_status_id'] = $order_info['order_status_id'];
			$data['comment'] = $order_info['comment'];
			$data['affiliate_id'] = $order_info['affiliate_id'];
			$data['affiliate'] = $order_info['affiliate_firstname'] . ' ' . $order_info['affiliate_lastname'];
			$data['currency_code'] = $order_info['currency_code'];
		} else {
			$data['order_id'] = 0;
			$data['store_id'] = 0;
			$data['store_url'] = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;
			
			$data['customer'] = '';
			$data['customer_id'] = '';
			$data['customer_group_id'] = $this->config->get('config_customer_group_id');
			$data['firstname'] = '';
			$data['lastname'] = '';
			$data['email'] = '';
			$data['telephone'] = '';
			$data['customer_custom_field'] = array();

			$data['addresses'] = array();

			$data['payment_firstname'] = '';
			$data['payment_lastname'] = '';
			$data['payment_company'] = '';
			$data['payment_address_1'] = '';
			$data['payment_address_2'] = '';
			$data['payment_city'] = '';
			$data['payment_postcode'] = '';
			$data['payment_country_id'] = '';
			$data['payment_zone_id'] = '';
			$data['payment_custom_field'] = array();
			$data['payment_method'] = '';
			$data['payment_code'] = '';

			$data['shipping_firstname'] = '';
			$data['shipping_lastname'] = '';
			$data['shipping_company'] = '';
			$data['shipping_address_1'] = '';
			$data['shipping_address_2'] = '';
			$data['shipping_city'] = '';
			$data['shipping_postcode'] = '';
			$data['shipping_country_id'] = '';
			$data['shipping_zone_id'] = '';
			$data['shipping_custom_field'] = array();
			$data['shipping_method'] = '';
			$data['shipping_code'] = '';

			$data['order_products'] = array();
			$data['order_vouchers'] = array();
			$data['order_totals'] = array();

			$data['order_status_id'] = $this->config->get('config_order_status_id');
			$data['comment'] = '';
			$data['affiliate_id'] = '';
			$data['affiliate'] = '';
			$data['currency_code'] = $this->config->get('config_currency');

			$data['coupon'] = '';
			$data['voucher'] = '';
			$data['reward'] = '';
		}

		// Stores
		$this->load->model('setting/store');

		$data['stores'] = array();

		$data['stores'][] = array(
			'store_id' => 0,
			'name'     => $this->language->get('text_default')
		);

		$results = $this->model_setting_store->getStores();

		foreach ($results as $result) {
			$data['stores'][] = array(
				'store_id' => $result['store_id'],
				'name'     => $result['name']
			);
		}

		// Customer Groups
		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		// Custom Fields
		$this->load->model('customer/custom_field');
		$this->load->model('tool/upload');

		$data['custom_fields'] = array();

		$custom_field_locations = array(
			'account_custom_field',
			'payment_custom_field',
			'shipping_custom_field'
		);

		$filter_data = array(
			'sort'  => 'cf.sort_order',
			'order' => 'ASC'
		);

		$custom_fields = $this->model_customer_custom_field->getCustomFields($filter_data);

		foreach ($custom_fields as $custom_field) {
			$data['custom_fields'][] = array(
				'custom_field_id'    => $custom_field['custom_field_id'],
				'custom_field_value' => $this->model_customer_custom_field->getCustomFieldValues($custom_field['custom_field_id']),
				'name'               => $custom_field['name'],
				'value'              => $custom_field['value'],
				'type'               => $custom_field['type'],
				'location'           => $custom_field['location'],
				'sort_order'         => $custom_field['sort_order']
			);

			if($custom_field['type'] == 'file') {
				foreach($custom_field_locations as $location) {
					if(isset($data[$location][$custom_field['custom_field_id']])) {
						$code = $data[$location][$custom_field['custom_field_id']];

						$upload_result = $this->model_tool_upload->getUploadByCode($code);

						$data[$location][$custom_field['custom_field_id']] = array();
						if($upload_result) {
							$data[$location][$custom_field['custom_field_id']]['name'] = $upload_result['name'];
							$data[$location][$custom_field['custom_field_id']]['code'] = $upload_result['code'];
						} else {
							$data[$location][$custom_field['custom_field_id']]['name'] = "";
							$data[$location][$custom_field['custom_field_id']]['code'] = $code;
						}
					}
				}
			}
		}

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('localisation/country');

		$data['countries'] = $this->model_localisation_country->getCountries();

		$this->load->model('localisation/currency');

		$data['currencies'] = $this->model_localisation_currency->getCurrencies();

		$data['voucher_min'] = $this->config->get('config_voucher_min');

		$this->load->model('sale/voucher_theme');

		$data['voucher_themes'] = $this->model_sale_voucher_theme->getVoucherThemes();

		// API login
		$data['catalog'] = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;
		
		// API login
		$this->load->model('user/api');

		$api_info = $this->model_user_api->getApi($this->config->get('config_api_id'));

		if ($api_info && $this->user->hasPermission('modify', 'sale/order')) {
			$session = new Session($this->config->get('session_engine'), $this->registry);
			
			$session->start();
					
			$this->model_user_api->deleteApiSessionBySessionId($session->getId());
			
			$this->model_user_api->addApiSession($api_info['api_id'], $session->getId(), $this->request->server['REMOTE_ADDR']);
			
			$session->data['api_id'] = $api_info['api_id'];

			$data['api_token'] = $session->getId();
		} else {
			$data['api_token'] = '';
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$html = $this->load->view('sale/order_form', $data);
		if (!empty($order_info)) {
			if (class_exists('\\CodeCart\\Core\\OrderReadState')) {
				\CodeCart\Core\OrderReadState::markSeen($this->db, (int)$data['order_id']);
			}
		}
		$this->response->setOutput($html);
	}

	public function info() {
		$this->load->model('sale/order');

		if (isset($this->request->get['order_id'])) {
			$order_id = $this->request->get['order_id'];
		} else {
			$order_id = 0;
		}

		$order_info = $this->model_sale_order->getOrder($order_id);

		if ($order_info) {
			$this->load->language('sale/order');

			$data['heading_title'] = $this->language->get('heading_title');
			$this->document->setTitle($data['heading_title']);

			$data['text_ip_add'] = sprintf($this->language->get('text_ip_add'), $this->request->server['REMOTE_ADDR']);
			$data['text_order'] = sprintf($this->language->get('text_order'), $this->request->get['order_id']);

			$url = $this->orderFilterUrl();

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$data['breadcrumbs'] = array();

			$data['breadcrumbs'][] = array(
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
			);

			$data['breadcrumbs'][] = array(
				'text' => $data['heading_title'],
				'href' => $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . $url, true)
			);

			$data['shipping'] = $this->url->link('sale/order/shipping', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . (int)$this->request->get['order_id'], true);
			$data['invoice'] = $this->url->link('sale/order/invoice', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . (int)$this->request->get['order_id'], true);
			$data['edit'] = $this->url->link('sale/order/edit', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . (int)$this->request->get['order_id'], true);
			$data['cancel'] = $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'] . $url, true);

			$data['user_token'] = $this->session->data['user_token'];

			$data['order_id'] = (int)$this->request->get['order_id'];

			$data['store_id'] = $order_info['store_id'];
			$data['store_name'] = $order_info['store_name'];
			
			if ($order_info['store_id'] == 0) {
				$data['store_url'] = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;
			} else {
				$data['store_url'] = $order_info['store_url'];
			}

			if ($order_info['invoice_no']) {
				$data['invoice_no'] = $order_info['invoice_prefix'] . $order_info['invoice_no'];
			} else {
				$data['invoice_no'] = '';
			}

			$data['date_added'] = date($this->language->get('date_format_short'), strtotime($order_info['date_added']));

			$data['firstname'] = $order_info['firstname'];
			$data['lastname'] = $order_info['lastname'];

			if ($order_info['customer_id']) {
				$data['customer'] = $this->url->link('customer/customer/edit', 'user_token=' . $this->session->data['user_token'] . '&customer_id=' . $order_info['customer_id'], true);
			} else {
				$data['customer'] = '';
			}

			$this->load->model('customer/customer_group');

			$customer_group_info = $this->model_customer_customer_group->getCustomerGroup($order_info['customer_group_id']);

			if ($customer_group_info) {
				$data['customer_group'] = $customer_group_info['name'];
			} else {
				$data['customer_group'] = '';
			}

			$data['email'] = $order_info['email'];
			$data['telephone'] = $order_info['telephone'];

			$data['shipping_method'] = $order_info['shipping_method'];
			$data['payment_method'] = $order_info['payment_method'];

			// Payment Address
			if ($order_info['payment_address_format']) {
				$format = $order_info['payment_address_format'];
			} else {
				$format = '{firstname} {lastname}' . "\n" . '{company}' . "\n" . '{address_1}' . "\n" . '{address_2}' . "\n" . '{city} {postcode}' . "\n" . '{zone}' . "\n" . '{country}';
			}

			$find = array(
				'{firstname}',
				'{lastname}',
				'{company}',
				'{address_1}',
				'{address_2}',
				'{city}',
				'{postcode}',
				'{zone}',
				'{zone_code}',
				'{country}'
			);

			$replace = array(
				'firstname' => $order_info['payment_firstname'],
				'lastname'  => $order_info['payment_lastname'],
				'company'   => $order_info['payment_company'],
				'address_1' => $order_info['payment_address_1'],
				'address_2' => $order_info['payment_address_2'],
				'city'      => $order_info['payment_city'],
				'postcode'  => $order_info['payment_postcode'],
				'zone'      => $order_info['payment_zone'],
				'zone_code' => $order_info['payment_zone_code'],
				'country'   => $order_info['payment_country']
			);

			$data['payment_address'] = str_replace(array("\r\n", "\r", "\n"), '<br />', preg_replace(array("/\s\s+/", "/\r\r+/", "/\n\n+/"), '<br />', trim(str_replace($find, $replace, $format))));

			// Shipping Address
			if ($order_info['shipping_address_format']) {
				$format = $order_info['shipping_address_format'];
			} else {
				$format = '{firstname} {lastname}' . "\n" . '{company}' . "\n" . '{address_1}' . "\n" . '{address_2}' . "\n" . '{city} {postcode}' . "\n" . '{zone}' . "\n" . '{country}';
			}

						$replace = array(
				'firstname' => $order_info['shipping_firstname'],
				'lastname'  => $order_info['shipping_lastname'],
				'company'   => $order_info['shipping_company'],
				'address_1' => $order_info['shipping_address_1'],
				'address_2' => $order_info['shipping_address_2'],
				'city'      => $order_info['shipping_city'],
				'postcode'  => $order_info['shipping_postcode'],
				'zone'      => $order_info['shipping_zone'],
				'zone_code' => $order_info['shipping_zone_code'],
				'country'   => $order_info['shipping_country']
			);

			$data['shipping_address'] = str_replace(array("\r\n", "\r", "\n"), '<br />', preg_replace(array("/\s\s+/", "/\r\r+/", "/\n\n+/"), '<br />', trim(str_replace($find, $replace, $format))));

			// The same 40x40 thumbnails as the admin product list.
			$this->load->model('tool/image');
			$data['shipping_address_copy'] = trim(implode("\n", array_filter(array(
				$order_info['shipping_firstname'] . ' ' . $order_info['shipping_lastname'],
				$order_info['shipping_company'], $order_info['shipping_address_1'],
				$order_info['shipping_address_2'], $order_info['shipping_city'] . ' ' . $order_info['shipping_postcode'],
				$order_info['shipping_zone'], $order_info['shipping_country']
			), static function($part): bool { return trim((string)$part) !== ''; })));
			$data['payment_address_copy'] = trim(implode("\n", array_filter(array(
				$order_info['payment_firstname'] . ' ' . $order_info['payment_lastname'],
				$order_info['payment_company'], $order_info['payment_address_1'],
				$order_info['payment_address_2'], $order_info['payment_city'] . ' ' . $order_info['payment_postcode'],
				$order_info['payment_zone'], $order_info['payment_country']
			), static function($part): bool { return trim((string)$part) !== ''; })));

			// Uploaded files
			$this->load->model('tool/upload');

			$data['products'] = array();

			$products = $this->model_sale_order->getOrderProducts($this->request->get['order_id']);
			$order_options = $this->model_sale_order->getOrderOptionsByOrderId($this->request->get['order_id']);

			foreach ($products as $product) {
				$option_data = array();

				$options = isset($order_options[(int)$product['order_product_id']]) ? $order_options[(int)$product['order_product_id']] : array();

				foreach ($options as $option) {
					if ($option['type'] != 'file') {
						$option_data[] = array(
							'name'  => $option['name'],
							'value' => $option['value'],
							'type'  => $option['type']
						);
					} else {
						$upload_info = $this->model_tool_upload->getUploadByCode($option['value']);

						if ($upload_info) {
							$option_data[] = array(
								'name'  => $option['name'],
								'value' => $upload_info['name'],
								'type'  => $option['type'],
								'href'  => $this->url->link('tool/upload/download', 'user_token=' . $this->session->data['user_token'] . '&code=' . $upload_info['code'], true)
							);
						}
					}
				}

				$data['products'][] = array(
					'order_product_id' => $product['order_product_id'],
					'image'            => $this->orderProductThumb($product),
					'product_id'       => $product['product_id'],
					'name'    	 	   => $product['name'],
					'model'    		   => $product['model'],
					'option'   		   => $option_data,
					'quantity'		   => $product['quantity'],
					'price'    		   => $this->currency->format($product['price'] + ($this->config->get('config_tax') ? $product['tax'] : 0), $order_info['currency_code'], $order_info['currency_value']),
					'total'    		   => $this->currency->format($product['total'] + ($this->config->get('config_tax') ? ($product['tax'] * $product['quantity']) : 0), $order_info['currency_code'], $order_info['currency_value']),
					'href'     		   => $this->url->link('catalog/product/edit', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $product['product_id'], true)
				);
			}

			$data['vouchers'] = array();

			$vouchers = $this->model_sale_order->getOrderVouchers($this->request->get['order_id']);

			foreach ($vouchers as $voucher) {
				$data['vouchers'][] = array(
					'description' => $voucher['description'],
					'amount'      => $this->currency->format($voucher['amount'], $order_info['currency_code'], $order_info['currency_value']),
					'href'        => $this->url->link('sale/voucher/edit', 'user_token=' . $this->session->data['user_token'] . '&voucher_id=' . $voucher['voucher_id'], true)
				);
			}

			$data['totals'] = array();

			$totals = $this->model_sale_order->getOrderTotals($this->request->get['order_id']);

			foreach ($totals as $total) {
				$data['totals'][] = array(
					'title' => isset($total['code']) && $total['code'] === 'total' ? $this->language->get('column_total') : $total['title'],
					'text'  => $this->currency->format($total['value'], $order_info['currency_code'], $order_info['currency_value'])
				);
			}

			$data['comment'] = nl2br($order_info['comment']);

			$this->load->model('customer/customer');

			$data['reward'] = $order_info['reward'];

			$data['reward_total'] = $this->model_customer_customer->getTotalCustomerRewardsByOrderId($this->request->get['order_id']);

			$data['affiliate_firstname'] = $order_info['affiliate_firstname'];
			$data['affiliate_lastname'] = $order_info['affiliate_lastname'];

			if ($order_info['affiliate_id']) {
				$data['affiliate'] = $this->url->link('customer/customer/edit', 'user_token=' . $this->session->data['user_token'] . '&customer_id=' . $order_info['affiliate_id'], true);
			} else {
				$data['affiliate'] = '';
			}

			$data['commission'] = $this->currency->format($order_info['commission'], $order_info['currency_code'], $order_info['currency_value']);

			$data['commission_total'] = $this->model_customer_customer->getTotalTransactionsByOrderId($this->request->get['order_id']);

			$this->load->model('localisation/order_status');

			$order_status_info = $this->model_localisation_order_status->getOrderStatus($order_info['order_status_id']);

			if ($order_status_info) {
				$data['order_status'] = $order_status_info['name'];
			} else {
				$data['order_status'] = '';
			}

			$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

			$data['order_status_id'] = $order_info['order_status_id'];

			$data['account_custom_field'] = $order_info['custom_field'];

			// Custom Fields
			$this->load->model('customer/custom_field');

			$data['account_custom_fields'] = array();

			$filter_data = array(
				'sort'  => 'cf.sort_order',
				'order' => 'ASC'
			);

			$custom_fields = $this->model_customer_custom_field->getCustomFields($filter_data);

			foreach ($custom_fields as $custom_field) {
				if ($custom_field['location'] == 'account' && isset($order_info['custom_field'][$custom_field['custom_field_id']])) {
					if ($custom_field['type'] == 'select' || $custom_field['type'] == 'radio') {
						$custom_field_value_info = $this->model_customer_custom_field->getCustomFieldValue($order_info['custom_field'][$custom_field['custom_field_id']]);

						if ($custom_field_value_info) {
							$data['account_custom_fields'][] = array(
								'name'  => $custom_field['name'],
								'value' => $custom_field_value_info['name']
							);
						}
					}

					if ($custom_field['type'] == 'checkbox' && is_array($order_info['custom_field'][$custom_field['custom_field_id']])) {
						foreach ($order_info['custom_field'][$custom_field['custom_field_id']] as $custom_field_value_id) {
							$custom_field_value_info = $this->model_customer_custom_field->getCustomFieldValue($custom_field_value_id);

							if ($custom_field_value_info) {
								$data['account_custom_fields'][] = array(
									'name'  => $custom_field['name'],
									'value' => $custom_field_value_info['name']
								);
							}
						}
					}

					if ($custom_field['type'] == 'text' || $custom_field['type'] == 'textarea' || $custom_field['type'] == 'file' || $custom_field['type'] == 'date' || $custom_field['type'] == 'datetime' || $custom_field['type'] == 'time') {
						$data['account_custom_fields'][] = array(
							'name'  => $custom_field['name'],
							'value' => $order_info['custom_field'][$custom_field['custom_field_id']]
						);
					}

					if ($custom_field['type'] == 'file') {
						$upload_info = $this->model_tool_upload->getUploadByCode($order_info['custom_field'][$custom_field['custom_field_id']]);

						if ($upload_info) {
							$data['account_custom_fields'][] = array(
								'name'  => $custom_field['name'],
								'value' => $upload_info['name']
							);
						}
					}
				}
			}

			// Custom fields
			$data['payment_custom_fields'] = array();

			foreach ($custom_fields as $custom_field) {
				if ($custom_field['location'] == 'address' && isset($order_info['payment_custom_field'][$custom_field['custom_field_id']])) {
					if ($custom_field['type'] == 'select' || $custom_field['type'] == 'radio') {
						$custom_field_value_info = $this->model_customer_custom_field->getCustomFieldValue($order_info['payment_custom_field'][$custom_field['custom_field_id']]);

						if ($custom_field_value_info) {
							$data['payment_custom_fields'][] = array(
								'name'  => $custom_field['name'],
								'value' => $custom_field_value_info['name'],
								'sort_order' => $custom_field['sort_order']
							);
						}
					}

					if ($custom_field['type'] == 'checkbox' && is_array($order_info['payment_custom_field'][$custom_field['custom_field_id']])) {
						foreach ($order_info['payment_custom_field'][$custom_field['custom_field_id']] as $custom_field_value_id) {
							$custom_field_value_info = $this->model_customer_custom_field->getCustomFieldValue($custom_field_value_id);

							if ($custom_field_value_info) {
								$data['payment_custom_fields'][] = array(
									'name'  => $custom_field['name'],
									'value' => $custom_field_value_info['name'],
									'sort_order' => $custom_field['sort_order']
								);
							}
						}
					}

					if ($custom_field['type'] == 'text' || $custom_field['type'] == 'textarea' || $custom_field['type'] == 'file' || $custom_field['type'] == 'date' || $custom_field['type'] == 'datetime' || $custom_field['type'] == 'time') {
						$data['payment_custom_fields'][] = array(
							'name'  => $custom_field['name'],
							'value' => $order_info['payment_custom_field'][$custom_field['custom_field_id']],
							'sort_order' => $custom_field['sort_order']
						);
					}

					if ($custom_field['type'] == 'file') {
						$upload_info = $this->model_tool_upload->getUploadByCode($order_info['payment_custom_field'][$custom_field['custom_field_id']]);

						if ($upload_info) {
							$data['payment_custom_fields'][] = array(
								'name'  => $custom_field['name'],
								'value' => $upload_info['name'],
								'sort_order' => $custom_field['sort_order']
							);
						}
					}
				}
			}

			// Shipping
			$data['shipping_custom_fields'] = array();

			foreach ($custom_fields as $custom_field) {
				if ($custom_field['location'] == 'address' && isset($order_info['shipping_custom_field'][$custom_field['custom_field_id']])) {
					if ($custom_field['type'] == 'select' || $custom_field['type'] == 'radio') {
						$custom_field_value_info = $this->model_customer_custom_field->getCustomFieldValue($order_info['shipping_custom_field'][$custom_field['custom_field_id']]);

						if ($custom_field_value_info) {
							$data['shipping_custom_fields'][] = array(
								'name'  => $custom_field['name'],
								'value' => $custom_field_value_info['name'],
								'sort_order' => $custom_field['sort_order']
							);
						}
					}

					if ($custom_field['type'] == 'checkbox' && is_array($order_info['shipping_custom_field'][$custom_field['custom_field_id']])) {
						foreach ($order_info['shipping_custom_field'][$custom_field['custom_field_id']] as $custom_field_value_id) {
							$custom_field_value_info = $this->model_customer_custom_field->getCustomFieldValue($custom_field_value_id);

							if ($custom_field_value_info) {
								$data['shipping_custom_fields'][] = array(
									'name'  => $custom_field['name'],
									'value' => $custom_field_value_info['name'],
									'sort_order' => $custom_field['sort_order']
								);
							}
						}
					}

					if ($custom_field['type'] == 'text' || $custom_field['type'] == 'textarea' || $custom_field['type'] == 'file' || $custom_field['type'] == 'date' || $custom_field['type'] == 'datetime' || $custom_field['type'] == 'time') {
						$data['shipping_custom_fields'][] = array(
							'name'  => $custom_field['name'],
							'value' => $order_info['shipping_custom_field'][$custom_field['custom_field_id']],
							'sort_order' => $custom_field['sort_order']
						);
					}

					if ($custom_field['type'] == 'file') {
						$upload_info = $this->model_tool_upload->getUploadByCode($order_info['shipping_custom_field'][$custom_field['custom_field_id']]);

						if ($upload_info) {
							$data['shipping_custom_fields'][] = array(
								'name'  => $custom_field['name'],
								'value' => $upload_info['name'],
								'sort_order' => $custom_field['sort_order']
							);
						}
					}
				}
			}

			$data['ip'] = $order_info['ip'];
			$data['forwarded_ip'] = $order_info['forwarded_ip'];
			$data['user_agent'] = $order_info['user_agent'];
			$data['accept_language'] = $order_info['accept_language'];

			// Additional Tabs
			$data['tabs'] = array();

			if ($this->user->hasPermission('access', 'extension/payment/' . $order_info['payment_code'])) {
				if (is_file(DIR_CATALOG . 'controller/extension/payment/' . $order_info['payment_code'] . '.php')) {
					$content = $this->load->controller('extension/payment/' . $order_info['payment_code'] . '/order');
				} else {
					$content = '';
				}

				if ($content) {
					$key = 'extension_payment_' . $order_info['payment_code'];
					$this->load->language('extension/payment/' . $order_info['payment_code'], $key);

					$data['tabs'][] = array(
						'code'    => $order_info['payment_code'],
						'title'   => $this->language->get($key)->get('heading_title'),
						'content' => $content
					);
				}
			}

			$this->load->model('setting/extension');

			$extensions = $this->model_setting_extension->getInstalled('fraud');

			foreach ($extensions as $extension) {
				if ($this->config->get('fraud_' . $extension . '_status')) {
					$key = 'extension_fraud_'.$extension;
					$this->load->language('extension/fraud/' . $extension, $key);

					$content = $this->load->controller('extension/fraud/' . $extension . '/order');

					if ($content) {
						$data['tabs'][] = array(
							'code'    => $extension,
							'title'   => $this->language->get($key)->get('heading_title'),
							'content' => $content
						);
					}
				}
			}
			
			// The URL we send API requests to
			$data['catalog'] = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;
			
			// API login
			$this->load->model('user/api');

			$api_info = $this->model_user_api->getApi($this->config->get('config_api_id'));

			if ($api_info && $this->user->hasPermission('modify', 'sale/order')) {
				$session = new Session($this->config->get('session_engine'), $this->registry);
				
				$session->start();
				
				$this->model_user_api->deleteApiSessionBySessionId($session->getId());
				
				$this->model_user_api->addApiSession($api_info['api_id'], $session->getId(), $this->request->server['REMOTE_ADDR']);
				
				$session->data['api_id'] = $api_info['api_id'];

				$data['api_token'] = $session->getId();
			} else {
				$data['api_token'] = '';
			}

			$data['header'] = $this->load->controller('common/header');
			$data['column_left'] = $this->load->controller('common/column_left');
			$data['footer'] = $this->load->controller('common/footer');

            // Read only recorded attribution for this exact order/store, with analytics permission.
            $data['campaign_attribution'] = [];
            if ($this->user->hasPermission('access','extension/analytics/marketing_analytics_pro')) {
                try {
                    $this->load->model('setting/setting');
                    if ($this->model_setting_setting->getSettingValue('analytics_marketing_analytics_pro_status',(int)$data['store_id'])) {
                        $data['campaign_attribution'] = $this->db->query("SELECT first_source,last_source,medium,campaign FROM ".DB_PREFIX."codecart_order_campaign WHERE order_id=".(int)$data['order_id']." AND store_id=".(int)$data['store_id']." AND date_added>=DATE_SUB(NOW(),INTERVAL 90 DAY) LIMIT 1")->row;
                        if ($data['campaign_attribution']) {
                            $this->load->language('extension/analytics/marketing_analytics_pro','campaign_language');
                            $language=$this->language->get('campaign_language');
                            foreach (['heading_title','column_first','column_source','column_medium','column_campaign'] as $key) { $data['campaign_'.$key]=$language->get($key); }
                        }
                    }
                } catch (\Throwable $e) { $this->log->write('Marketing Analytics PRO: order details unavailable ('.get_class($e).')'); }
            }
			$this->blackboxView($data, [['order_id' => $data['order_id'], 'telephone' => $data['telephone']]], false);
			$html = $this->load->view('sale/order_info', $data);
			if (class_exists('\\CodeCart\\Core\\OrderReadState')) {
				\CodeCart\Core\OrderReadState::markSeen($this->db, (int)$order_id);
			}
			$this->response->setOutput($html);
		} else {
			return new Action('error/not_found');
		}
	}
	
	protected function validate() {
		if (!$this->user->hasPermission('modify', 'sale/order')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
	
	public function createInvoiceNo() {
		$this->load->language('sale/order');

		$json = array();

		if (!$this->user->hasPermission('modify', 'sale/order')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (isset($this->request->get['order_id'])) {
			if (isset($this->request->get['order_id'])) {
				$order_id = $this->request->get['order_id'];
			} else {
				$order_id = 0;
			}

			$this->load->model('sale/order');

			$invoice_no = $this->model_sale_order->createInvoiceNo($order_id);

			if ($invoice_no) {
				$json['invoice_no'] = $invoice_no;
			} else {
				$json['error'] = $this->language->get('error_action');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addReward() {
		$this->load->language('sale/order');

		$json = array();

		if (!$this->user->hasPermission('modify', 'sale/order')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			if (isset($this->request->get['order_id'])) {
				$order_id = $this->request->get['order_id'];
			} else {
				$order_id = 0;
			}

			$this->load->model('sale/order');

			$order_info = $this->model_sale_order->getOrder($order_id);

			if ($order_info && $order_info['customer_id'] && ($order_info['reward'] > 0)) {
				$this->load->model('customer/customer');

				$reward_total = $this->model_customer_customer->getTotalCustomerRewardsByOrderId($order_id);

				if (!$reward_total) {
					$this->model_customer_customer->addReward($order_info['customer_id'], $this->language->get('text_order_id') . ' #' . $order_id, $order_info['reward'], $order_id);
				}
			}

			$json['success'] = $this->language->get('text_reward_added');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function removeReward() {
		$this->load->language('sale/order');

		$json = array();

		if (!$this->user->hasPermission('modify', 'sale/order')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			if (isset($this->request->get['order_id'])) {
				$order_id = $this->request->get['order_id'];
			} else {
				$order_id = 0;
			}

			$this->load->model('sale/order');

			$order_info = $this->model_sale_order->getOrder($order_id);

			if ($order_info) {
				$this->load->model('customer/customer');

				$this->model_customer_customer->deleteReward($order_id);
			}

			$json['success'] = $this->language->get('text_reward_removed');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addCommission() {
		$this->load->language('sale/order');

		$json = array();

		if (!$this->user->hasPermission('modify', 'sale/order')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			if (isset($this->request->get['order_id'])) {
				$order_id = $this->request->get['order_id'];
			} else {
				$order_id = 0;
			}

			$this->load->model('sale/order');

			$order_info = $this->model_sale_order->getOrder($order_id);

			if ($order_info) {
				$this->load->model('customer/customer');

				$affiliate_total = $this->model_customer_customer->getTotalTransactionsByOrderId($order_id);

				if (!$affiliate_total) {
					$this->model_customer_customer->addTransaction($order_info['affiliate_id'], $this->language->get('text_order_id') . ' #' . $order_id, $order_info['commission'], $order_id);
				}
			}

			$json['success'] = $this->language->get('text_commission_added');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function removeCommission() {
		$this->load->language('sale/order');

		$json = array();

		if (!$this->user->hasPermission('modify', 'sale/order')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			if (isset($this->request->get['order_id'])) {
				$order_id = $this->request->get['order_id'];
			} else {
				$order_id = 0;
			}

			$this->load->model('sale/order');

			$order_info = $this->model_sale_order->getOrder($order_id);

			if ($order_info) {
				$this->load->model('customer/customer');

				$this->model_customer_customer->deleteTransactionByOrderId($order_id);
			}

			$json['success'] = $this->language->get('text_commission_removed');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function history() {
		$this->load->language('sale/order');

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$data['histories'] = array();

		$this->load->model('sale/order');

		$results = $this->model_sale_order->getOrderHistories($this->request->get['order_id'], ($page - 1) * 10, 10);

		foreach ($results as $result) {
			$data['histories'][] = array(
				'notify'     => $result['notify'] ? $this->language->get('text_yes') : $this->language->get('text_no'),
				'status'     => $result['status'],
				'comment'    => nl2br($result['comment']),
				'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added']))
			);
		}

		$history_total = $this->model_sale_order->getTotalOrderHistories($this->request->get['order_id']);

		$pagination = new Pagination();
		$pagination->total = $history_total;
		$pagination->page = $page;
		$pagination->limit = 10;
		$pagination->url = $this->url->link('sale/order/history', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . $this->request->get['order_id'] . '&page={page}', true);

		$data['pagination'] = $pagination->render();

		$data['results'] = sprintf($this->language->get('text_pagination'), ($history_total) ? (($page - 1) * 10) + 1 : 0, ((($page - 1) * 10) > ($history_total - 10)) ? $history_total : ((($page - 1) * 10) + 10), $history_total, ceil($history_total / 10));

		$this->response->setOutput($this->load->view('sale/order_history', $data));
	}

	public function invoice() {
		$this->load->language('sale/order');

		$data['title'] = $this->language->get('text_invoice');

		if ($this->request->server['HTTPS']) {
			$data['base'] = HTTPS_SERVER;
		} else {
			$data['base'] = HTTP_SERVER;
		}

		$data['direction'] = $this->language->get('direction');
		
		$data['lang'] = $this->language->get('code');

		$this->load->model('sale/order');

		$this->load->model('setting/setting');

		$data['orders'] = array();

		$orders = array();

		if (isset($this->request->post['selected'])) {
			$orders = $this->request->post['selected'];
		} elseif (isset($this->request->get['order_id'])) {
			$orders[] = $this->request->get['order_id'];
		}

		$store_settings = array();

		foreach ($orders as $order_id) {
			$order_info = $this->model_sale_order->getOrder($order_id);
			
			$text_order = sprintf($this->language->get('text_order'), $order_id);
			
			if ($order_info) {
				if (!array_key_exists((int)$order_info['store_id'], $store_settings)) {
					$store_settings[(int)$order_info['store_id']] = $this->model_setting_setting->getSetting('config', $order_info['store_id']);
				}
				$store_info = $store_settings[(int)$order_info['store_id']];

				if ($store_info) {
					$store_address = $store_info['config_address'];
					$store_email = $store_info['config_email'];
					$store_telephone = $store_info['config_telephone'];
					$store_fax = $store_info['config_fax'];
				} else {
					$store_address = $this->config->get('config_address');
					$store_email = $this->config->get('config_email');
					$store_telephone = $this->config->get('config_telephone');
					$store_fax = $this->config->get('config_fax');
				}

				if ($order_info['invoice_no']) {
					$invoice_no = $order_info['invoice_prefix'] . $order_info['invoice_no'];
				} else {
					$invoice_no = '';
				}

				if ($order_info['payment_address_format']) {
					$format = $order_info['payment_address_format'];
				} else {
					$format = '{firstname} {lastname}' . "\n" . '{company}' . "\n" . '{address_1}' . "\n" . '{address_2}' . "\n" . '{city} {postcode}' . "\n" . '{zone}' . "\n" . '{country}';
				}

				$find = array(
					'{firstname}',
					'{lastname}',
					'{company}',
					'{address_1}',
					'{address_2}',
					'{city}',
					'{postcode}',
					'{zone}',
					'{zone_code}',
					'{country}'
				);

				$replace = array(
					'firstname' => $order_info['payment_firstname'],
					'lastname'  => $order_info['payment_lastname'],
					'company'   => $order_info['payment_company'],
					'address_1' => $order_info['payment_address_1'],
					'address_2' => $order_info['payment_address_2'],
					'city'      => $order_info['payment_city'],
					'postcode'  => $order_info['payment_postcode'],
					'zone'      => $order_info['payment_zone'],
					'zone_code' => $order_info['payment_zone_code'],
					'country'   => $order_info['payment_country']
				);

				$payment_address = str_replace(array("\r\n", "\r", "\n"), '<br />', preg_replace(array("/\s\s+/", "/\r\r+/", "/\n\n+/"), '<br />', trim(str_replace($find, $replace, $format))));

				if ($order_info['shipping_address_format']) {
					$format = $order_info['shipping_address_format'];
				} else {
					$format = '{firstname} {lastname}' . "\n" . '{company}' . "\n" . '{address_1}' . "\n" . '{address_2}' . "\n" . '{city} {postcode}' . "\n" . '{zone}' . "\n" . '{country}';
				}

								$replace = array(
					'firstname' => $order_info['shipping_firstname'],
					'lastname'  => $order_info['shipping_lastname'],
					'company'   => $order_info['shipping_company'],
					'address_1' => $order_info['shipping_address_1'],
					'address_2' => $order_info['shipping_address_2'],
					'city'      => $order_info['shipping_city'],
					'postcode'  => $order_info['shipping_postcode'],
					'zone'      => $order_info['shipping_zone'],
					'zone_code' => $order_info['shipping_zone_code'],
					'country'   => $order_info['shipping_country']
				);

				$shipping_address = str_replace(array("\r\n", "\r", "\n"), '<br />', preg_replace(array("/\s\s+/", "/\r\r+/", "/\n\n+/"), '<br />', trim(str_replace($find, $replace, $format))));

				$this->load->model('tool/upload');

				$product_data = array();

				$products = $this->model_sale_order->getOrderProducts($order_id);
				$order_options = $this->model_sale_order->getOrderOptionsByOrderId($order_id);

				foreach ($products as $product) {
					$option_data = array();

					$options = isset($order_options[(int)$product['order_product_id']]) ? $order_options[(int)$product['order_product_id']] : array();

					foreach ($options as $option) {
						if ($option['type'] != 'file') {
							$value = $option['value'];
						} else {
							$upload_info = $this->model_tool_upload->getUploadByCode($option['value']);

							if ($upload_info) {
								$value = $upload_info['name'];
							} else {
								$value = '';
							}
						}

						$option_data[] = array(
							'name'  => $option['name'],
							'value' => $value
						);
					}

					$product_data[] = array(
						'name'     => $product['name'],
						'model'    => $product['model'],
						'option'   => $option_data,
						'quantity' => $product['quantity'],
						'price'    => $this->currency->format($product['price'] + ($this->config->get('config_tax') ? $product['tax'] : 0), $order_info['currency_code'], $order_info['currency_value']),
						'total'    => $this->currency->format($product['total'] + ($this->config->get('config_tax') ? ($product['tax'] * $product['quantity']) : 0), $order_info['currency_code'], $order_info['currency_value'])
					);
				}

				$voucher_data = array();

				$vouchers = $this->model_sale_order->getOrderVouchers($order_id);

				foreach ($vouchers as $voucher) {
					$voucher_data[] = array(
						'description' => $voucher['description'],
						'amount'      => $this->currency->format($voucher['amount'], $order_info['currency_code'], $order_info['currency_value'])
					);
				}

				$total_data = array();

				$totals = $this->model_sale_order->getOrderTotals($order_id);

				foreach ($totals as $total) {
					$total_data[] = array(
						'title' => $total['title'],
						'text'  => $this->currency->format($total['value'], $order_info['currency_code'], $order_info['currency_value'])
					);
				}

				$data['orders'][] = array(
					'order_id'	   => $order_id,
					'invoice_no'       => $invoice_no,
					'text_order'	   => $text_order,
					'date_added'       => date($this->language->get('date_format_short'), strtotime($order_info['date_added'])),
					'store_name'       => $order_info['store_name'],
					'store_url'        => rtrim($order_info['store_url'], '/'),
					'store_address'    => nl2br($store_address),
					'store_email'      => $store_email,
					'store_telephone'  => $store_telephone,
					'store_fax'        => $store_fax,
					'email'            => $order_info['email'],
					'telephone'        => $order_info['telephone'],
					'shipping_address' => $shipping_address,
					'shipping_method'  => $order_info['shipping_method'],
					'payment_address'  => $payment_address,
					'payment_method'   => $order_info['payment_method'],
					'product'          => $product_data,
					'voucher'          => $voucher_data,
					'total'            => $total_data,
					'comment'          => nl2br($order_info['comment'])
				);
			}
		}

		$this->response->setOutput($this->load->view('sale/order_invoice', $data));
	}

	public function shipping() {
		$this->load->language('sale/order');

		$data['title'] = $this->language->get('text_shipping');

		if ($this->request->server['HTTPS']) {
			$data['base'] = HTTPS_SERVER;
		} else {
			$data['base'] = HTTP_SERVER;
		}

		$data['direction'] = $this->language->get('direction');
		$data['lang'] = $this->language->get('code');

		$this->load->model('sale/order');

		$this->load->model('catalog/product');

		$this->load->model('setting/setting');

		$data['orders'] = array();

		$orders = array();

		if (isset($this->request->post['selected'])) {
			$orders = $this->request->post['selected'];
		} elseif (isset($this->request->get['order_id'])) {
			$orders[] = $this->request->get['order_id'];
		}

		$store_settings = array();

		foreach ($orders as $order_id) {
			$order_info = $this->model_sale_order->getOrder($order_id);

			// Make sure there is a shipping method
			if ($order_info && $order_info['shipping_code']) {
				if (!array_key_exists((int)$order_info['store_id'], $store_settings)) {
					$store_settings[(int)$order_info['store_id']] = $this->model_setting_setting->getSetting('config', $order_info['store_id']);
				}
				$store_info = $store_settings[(int)$order_info['store_id']];

				if ($store_info) {
					$store_address = $store_info['config_address'];
					$store_email = $store_info['config_email'];
					$store_telephone = $store_info['config_telephone'];
				} else {
					$store_address = $this->config->get('config_address');
					$store_email = $this->config->get('config_email');
					$store_telephone = $this->config->get('config_telephone');
				}

				if ($order_info['invoice_no']) {
					$invoice_no = $order_info['invoice_prefix'] . $order_info['invoice_no'];
				} else {
					$invoice_no = '';
				}

				if ($order_info['shipping_address_format']) {
					$format = $order_info['shipping_address_format'];
				} else {
					$format = '{firstname} {lastname}' . "\n" . '{company}' . "\n" . '{address_1}' . "\n" . '{address_2}' . "\n" . '{city} {postcode}' . "\n" . '{zone}' . "\n" . '{country}';
				}

				$find = array(
					'{firstname}',
					'{lastname}',
					'{company}',
					'{address_1}',
					'{address_2}',
					'{city}',
					'{postcode}',
					'{zone}',
					'{zone_code}',
					'{country}'
				);

				$replace = array(
					'firstname' => $order_info['shipping_firstname'],
					'lastname'  => $order_info['shipping_lastname'],
					'company'   => $order_info['shipping_company'],
					'address_1' => $order_info['shipping_address_1'],
					'address_2' => $order_info['shipping_address_2'],
					'city'      => $order_info['shipping_city'],
					'postcode'  => $order_info['shipping_postcode'],
					'zone'      => $order_info['shipping_zone'],
					'zone_code' => $order_info['shipping_zone_code'],
					'country'   => $order_info['shipping_country']
				);

				$shipping_address = str_replace(array("\r\n", "\r", "\n"), '<br />', preg_replace(array("/\s\s+/", "/\r\r+/", "/\n\n+/"), '<br />', trim(str_replace($find, $replace, $format))));

				$this->load->model('tool/upload');

				$product_data = array();

				$products = $this->model_sale_order->getOrderProducts($order_id);
				$order_options = $this->model_sale_order->getOrderOptionsByOrderId($order_id);
				$products_info = $this->model_catalog_product->getProductsByIds(array_column($products, 'product_id'));
				$option_value_ids = array();
				foreach ($order_options as $product_options) {
					foreach ($product_options as $product_option) {
						$option_value_ids[] = (int)$product_option['product_option_value_id'];
					}
				}
				$option_values = $this->model_catalog_product->getProductOptionValuesByIds($option_value_ids);

				foreach ($products as $product) {
					$option_weight = 0;

					$product_info = isset($products_info[(int)$product['product_id']]) ? $products_info[(int)$product['product_id']] : array();

					if ($product_info) {
						$option_data = array();

						$options = isset($order_options[(int)$product['order_product_id']]) ? $order_options[(int)$product['order_product_id']] : array();

						foreach ($options as $option) {
							if ($option['type'] != 'file') {
								$value = $option['value'];
							} else {
								$upload_info = $this->model_tool_upload->getUploadByCode($option['value']);

								if ($upload_info) {
									$value = $upload_info['name'];
								} else {
									$value = '';
								}
							}

							$option_data[] = array(
								'name'  => $option['name'],
								'value' => $value
							);

							$product_option_value_info = isset($option_values[(int)$option['product_option_value_id']]) && (int)$option_values[(int)$option['product_option_value_id']]['product_id'] === (int)$product['product_id'] ? $option_values[(int)$option['product_option_value_id']] : array();

							if (!empty($product_option_value_info['weight'])) {
								if ($product_option_value_info['weight_prefix'] == '+') {
									$option_weight += $product_option_value_info['weight'];
								} elseif ($product_option_value_info['weight_prefix'] == '-') {
									$option_weight -= $product_option_value_info['weight'];
								}
							}
						}

						$product_data[] = array(
							'name'     => $product_info['name'],
							'model'    => $product_info['model'],
							'option'   => $option_data,
							'quantity' => $product['quantity'],
							'location' => $product_info['location'],
							'sku'      => $product_info['sku'],
							'upc'      => $product_info['upc'],
							'ean'      => $product_info['ean'],
							'jan'      => $product_info['jan'],
							'isbn'     => $product_info['isbn'],
							'mpn'      => $product_info['mpn'],
							'weight'   => $this->weight->format(($product_info['weight'] + (float)$option_weight) * $product['quantity'], $product_info['weight_class_id'], $this->language->get('decimal_point'), $this->language->get('thousand_point'))
						);
					}
				}

				$data['orders'][] = array(
					'order_id'	       => $order_id,
					'invoice_no'       => $invoice_no,
					'date_added'       => date($this->language->get('date_format_short'), strtotime($order_info['date_added'])),
					'store_name'       => $order_info['store_name'],
					'store_url'        => rtrim($order_info['store_url'], '/'),
					'store_address'    => nl2br($store_address),
					'store_email'      => $store_email,
					'store_telephone'  => $store_telephone,
					'email'            => $order_info['email'],
					'telephone'        => $order_info['telephone'],
					'shipping_address' => $shipping_address,
					'shipping_method'  => $order_info['shipping_method'],
					'product'          => $product_data,
					'comment'          => nl2br($order_info['comment'])
				);
			}
		}

		$this->response->setOutput($this->load->view('sale/order_shipping', $data));
	}
}

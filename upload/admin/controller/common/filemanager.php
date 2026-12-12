<?php
class ControllerCommonFileManager extends Controller {
	private const IMAGE_SCAN_REVISION = 11; // CCP_IMAGE_SCAN_REVISION_11
	public function index() {
		foreach (array('directory', 'filter_name') as $key) {
			if (isset($this->request->get[$key]) && !is_string($this->request->get[$key])) {
				unset($this->request->get[$key]);
			}
		}

		$this->load->language('common/filemanager');

		$sort_options = array(
			'date' => array('icon' => 'fa-calendar', 'order' => 'desc'),
			'name' => array('icon' => 'fa-sort-alpha-asc', 'order' => 'asc'),
			'size' => array('icon' => 'fa-hdd-o', 'order' => 'desc'),
			'format' => array('icon' => 'fa-file-image-o', 'order' => 'asc')
		);
		$sort = $this->request->get['sort'] ?? $this->session->data['filemanager_sort'] ?? 'date';
		if (!is_string($sort) || !isset($sort_options[$sort])) {
			$sort = 'date';
		}
		$saved_order = $sort === ($this->session->data['filemanager_sort'] ?? '') ? ($this->session->data['filemanager_order'] ?? null) : null;
		$order = $this->request->get['order'] ?? $saved_order ?? $sort_options[$sort]['order'];
		if ($order !== 'asc' && $order !== 'desc') {
			$order = $sort_options[$sort]['order'];
		}
		$this->session->data['filemanager_sort'] = $data['sort'] = $sort;
		$this->session->data['filemanager_order'] = $data['order'] = $order;
		$data['page_sizes'] = array(16, 32, 64, 128);
		$requested_size = $this->request->get['limit'] ?? $this->session->data['filemanager_limit'] ?? 16;
		$limit = filter_var($requested_size, FILTER_VALIDATE_INT);
		if (!in_array($limit, $data['page_sizes'], true)) {
			$limit = 16;
		}
		$this->session->data['filemanager_limit'] = $data['limit'] = $limit;
		$target = $this->request->get['target'] ?? '';
		$data['target'] = $target = is_string($target) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $target) : '';
		$thumb = $this->request->get['thumb'] ?? '';
		$data['thumb'] = $thumb = is_string($thumb) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $thumb) : '';
		$data['sort_options'] = $sort_options;
		$thumbnail = filter_var($this->request->get['thumbnail'] ?? $this->session->data['filemanager_thumbnail'] ?? 100, FILTER_VALIDATE_INT);
		if (!in_array($thumbnail, array(72, 100, 144, 192), true)) { $thumbnail = 100; }
		$this->session->data['filemanager_thumbnail'] = $data['thumbnail_size'] = $thumbnail;
		$sort_query = '&sort=' . $sort . '&order=' . $order . '&limit=' . $limit . '&thumbnail=' . $thumbnail;

		if (isset($this->request->get['filter_name'])) {
			$filter_name = html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8');
		} else {
			$filter_name = '';
		}

		$data['search_recursive'] = $recursive = ($this->request->get['scope'] ?? '') === 'tree';
		$data['search_truncated'] = false;
		$requested_directory = html_entity_decode($this->request->get['directory'] ?? '', ENT_QUOTES, 'UTF-8');

		// Make sure we have the correct directory
		if (isset($this->request->get['directory'])) {
			$directory = rtrim(DIR_IMAGE . 'catalog/' . $requested_directory, '/');
		} else {
			$directory = DIR_IMAGE . 'catalog';
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$select_event = '';
		if (isset($this->request->get['select_event']) && preg_match('/^[a-zA-Z0-9_.:-]{1,64}$/', (string)$this->request->get['select_event'])) {
			$select_event = (string)$this->request->get['select_event'];
		}

		$directories = array();
		$files = array();

		$data['images'] = array();

		$this->load->model('tool/image');

		// Compare canonical directory boundaries, not string prefixes:
		// image/catalog-backup must not be treated as image/catalog.
		$catalog_root = realpath(DIR_IMAGE . 'catalog');
		$directory_real = realpath($directory);
		$catalog_root = $catalog_root !== false ? rtrim(str_replace('\\', '/', $catalog_root), '/') : '';
		$directory_real = $directory_real !== false ? rtrim(str_replace('\\', '/', $directory_real), '/') : '';
		if ($catalog_root !== '' && $directory_real !== '' &&
			($directory_real === $catalog_root || strpos($directory_real, $catalog_root . '/') === 0)) {
			list($directories, $files, $data['search_truncated']) = $this->listImageEntries($directory, $filter_name, $recursive);
		}

		$this->sortImages($files, $sort, $order);
		$this->sortImages($directories, 'name', $sort === 'name' ? $order : 'asc');
		$images = array_merge($directories, $files);

		// Get total number of files and directories
		$image_total = count($images);

		$page = max(1, min($page, (int)ceil($image_total / $limit)));
		$images = array_slice($images, ($page - 1) * $limit, $limit);
		$image_base = (!empty($this->request->server['HTTPS']) && strtolower((string)$this->request->server['HTTPS']) !== 'off') ? HTTPS_CATALOG : HTTP_CATALOG;

		foreach ($images as $image) {
			$name = basename($image);
			$relative_parent = $recursive ? substr(dirname($image), strlen(rtrim($directory, '/')) + 1) : '';
			if (is_dir($image)) {
				$url = '';

				if ($target !== '') {
					$url .= '&target=' . $target;
				}

				if ($thumb !== '') {
					$url .= '&thumb=' . $thumb;
				}

				if (!empty($this->request->get['multiple'])) {
					$url .= '&multiple=1';
				}

				if ($select_event !== '') {
					$url .= '&select_event=' . urlencode($select_event);
				}

				$data['images'][] = array(
					'thumb' => '',
					'name'  => $name,
					'parent_path' => $relative_parent,
					'type'  => 'directory',
					'path'  => utf8_substr($image, utf8_strlen(DIR_IMAGE)),
					'href'  => $this->url->link('common/filemanager', 'user_token=' . $this->session->data['user_token'] . '&directory=' . urlencode(utf8_substr($image, utf8_strlen(DIR_IMAGE . 'catalog/'))) . $url . $sort_query, true)
				);
			} elseif (is_file($image)) {
				$relative_image = utf8_substr($image, utf8_strlen(DIR_IMAGE));
				$metadata = $this->imageMetadata($image);
				$preview = $this->model_tool_image->resize($relative_image, $thumbnail, $thumbnail);
				if (!$preview) {
					continue;
				}
				$full_preview = strtolower(pathinfo($image, PATHINFO_EXTENSION)) === 'svg' ? $preview : rtrim($image_base, '/') . '/image/' . implode('/', array_map('rawurlencode', explode('/', $relative_image)));
				$source = $preview;
				if ($select_event === 'codecart:editor-image-selected' && !is_link($image) && strtolower(pathinfo($image, PATHINFO_EXTENSION)) !== 'svg') {
					$source = rtrim($image_base, '/') . '/image/' . implode('/', array_map('rawurlencode', explode('/', $relative_image)));
				}
				$data['images'][] = array(
					'thumb' => $preview,
					'name'  => $name,
					'parent_path' => $relative_parent,
					'type'  => 'image',
					'path'  => $relative_image,
					'href'  => $preview,
					'source' => $source,
					'full_preview' => $full_preview,
					'size_bytes' => $metadata['size_bytes'],
					'format' => $metadata['format'],
					'width' => $metadata['width'],
					'height' => $metadata['height'],
					'modified' => $metadata['modified'],
					'writable' => is_writable($image) && is_writable(dirname($image))
				);
			}
		}

		// Explicit language data for the modal, including multi-image selection.
		$data['button_select'] = $this->language->get('button_select');
		$data['user_token'] = $this->session->data['user_token'];

		if (isset($this->request->get['directory'])) {
			$data['directory'] = urlencode($requested_directory);
			$data['current_directory'] = $requested_directory;
		} else {
			$data['directory'] = '';
			$data['current_directory'] = '';
		}

		if (isset($this->request->get['filter_name'])) {
			$data['filter_name'] = $filter_name;
		} else {
			$data['filter_name'] = '';
		}

		$data['multiple'] = !empty($this->request->get['multiple']);
		$data['select_event'] = $select_event;
		$data['webp_supported'] = extension_loaded('gd') && function_exists('imagewebp');

		// Parent
		$url = '';

		if (isset($this->request->get['directory'])) {
			$pos = strrpos($requested_directory, '/');

			if ($pos !== false) {
				$url .= '&directory=' . urlencode(substr($requested_directory, 0, $pos));
			}
		}

		if ($target !== '') {
			$url .= '&target=' . $target;
		}

		if ($thumb !== '') {
			$url .= '&thumb=' . $thumb;
		}

		if (!empty($this->request->get['multiple'])) {
			$url .= '&multiple=1';
		}

		if ($select_event !== '') {
			$url .= '&select_event=' . urlencode($select_event);
		}

		$data['parent'] = $this->url->link('common/filemanager', 'user_token=' . $this->session->data['user_token'] . $url . $sort_query, true);

		// Refresh
		$url = '';

		if (isset($this->request->get['directory'])) {
			$url .= '&directory=' . urlencode($requested_directory);
		}

		if ($target !== '') {
			$url .= '&target=' . $target;
		}

		if ($thumb !== '') {
			$url .= '&thumb=' . $thumb;
		}

		if (!empty($this->request->get['multiple'])) {
			$url .= '&multiple=1';
		}

		if ($select_event !== '') {
			$url .= '&select_event=' . urlencode($select_event);
		}

		if ($filter_name !== '') { $url .= '&filter_name=' . urlencode($filter_name); }
		if ($recursive) { $url .= '&scope=tree'; }
		$data['refresh'] = $this->url->link('common/filemanager', 'user_token=' . $this->session->data['user_token'] . $url . $sort_query, true);

		$url = '';

		if (isset($this->request->get['directory'])) {
			$url .= '&directory=' . urlencode($requested_directory);
		}

		if ($filter_name !== '') { $url .= '&filter_name=' . urlencode($filter_name); }
		if ($recursive) { $url .= '&scope=tree'; }

		if ($target !== '') {
			$url .= '&target=' . $target;
		}

		if ($thumb !== '') {
			$url .= '&thumb=' . $thumb;
		}

		if (!empty($this->request->get['multiple'])) {
			$url .= '&multiple=1';
		}

		if ($select_event !== '') {
			$url .= '&select_event=' . urlencode($select_event);
		}

		$pagination = new Pagination();
		$pagination->total = $image_total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->url->link('common/filemanager', 'user_token=' . $this->session->data['user_token'] . $url . $sort_query . '&page={page}', true);

		$data['pagination'] = $pagination->render();
		$data['image_total'] = $image_total;
		$data['can_modify'] = $this->user->hasPermission('modify', 'common/filemanager');
		$data['can_manage_settings'] = $data['can_modify'] && $this->user->hasPermission('modify', 'setting/setting');
		$breadcrumbQuery = 'user_token=' . $this->session->data['user_token'] . $sort_query;
		if ($target !== '') { $breadcrumbQuery .= '&target=' . $target; }
		if ($thumb !== '') { $breadcrumbQuery .= '&thumb=' . $thumb; }
		if ($data['multiple']) { $breadcrumbQuery .= '&multiple=1'; }
		if ($select_event !== '') { $breadcrumbQuery .= '&select_event=' . urlencode($select_event); }
		$data['folder_breadcrumbs'] = array(array('name' => 'catalog', 'href' => $this->url->link('common/filemanager', $breadcrumbQuery, true)));
		$relative = '';
		if ($catalog_root !== '' && $directory_real !== '' && strpos($directory_real, $catalog_root . '/') === 0) {
			foreach (explode('/', substr($directory_real, strlen($catalog_root) + 1)) as $segment) {
				$relative .= ($relative === '' ? '' : '/') . $segment;
				$data['folder_breadcrumbs'][] = array('name' => $segment, 'href' => $this->url->link('common/filemanager', $breadcrumbQuery . '&directory=' . urlencode($relative), true));
			}
		}

		$this->response->addHeader('Cache-Control: no-store, private');
		$this->response->addHeader('X-CodeCart-Image-Scan: ' . self::IMAGE_SCAN_REVISION);
		$html = $this->load->view('common/filemanager', $data);
		// An old modified template must not silently run an old scan endpoint.
		if (strpos($html, 'data-ccp-scan-revision="' . self::IMAGE_SCAN_REVISION . '"') === false) {
			$message = htmlspecialchars($this->language->get('error_scan_revision'), ENT_QUOTES, 'UTF-8');
			$html = '<div class="modal-dialog"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body"><div class="alert alert-warning">' . $message . '</div></div></div></div>';
		}
		$this->response->setOutput($html);
	}

	// Literal directory iteration: commas, braces, brackets and dots in existing names
	// are not glob syntax. Do not follow symlinks or expose temporary upload files.
	private function listImageEntries(string $directory, string $filter, bool $recursive = false, int $budget = 20000): array {
		$directories = array();
		$files = array();
		$needle = utf8_strtolower($filter);
		$pending = array($directory);
		$seen = 0;
		$truncated = false;
		while ($pending) {
			$current = array_pop($pending);
			$entries = @scandir($current, SCANDIR_SORT_NONE);
			if ($entries === false) { continue; }
			foreach ($entries as $name) {
				if ($name === '' || $name[0] === '.') { continue; }
				if (++$seen > $budget && $recursive) { $truncated = true; break 2; }
				$path = $current . DIRECTORY_SEPARATOR . $name;
				if (is_link($path)) { continue; }
				$matches = $needle === '' || strpos(utf8_strtolower($name), $needle) !== false;
				if (is_dir($path)) {
					if ($matches && (!$recursive || $needle !== '')) { $directories[] = $path; }
					if ($recursive) { $pending[] = $path; }
				} elseif ($matches && is_file($path) && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), array('jpg','jpeg','png','gif','webp','avif','svg'), true)) {
					$files[] = $path;
				}
			}
		}
		return array($directories, $files, $truncated);
	}

	// Read image headers only, and only for the current page; no GD decoding
	// or EXIF traversal is needed for the metadata tooltip.
	private function imageMetadata(string $path): array {
		$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		$info = $extension === 'svg' ? false : @getimagesize($path);
		return array(
			'size_bytes' => (int)@filesize($path),
			'format' => $extension === 'jpeg' ? 'JPEG' : strtoupper($extension),
			'width' => $info ? (int)$info[0] : 0,
			'height' => $info ? (int)$info[1] : 0,
			'modified' => (int)@filemtime($path)
		);
	}

	private function existingImageNames(string $directory): array {
		$names = array();
		$entries = @scandir($directory, SCANDIR_SORT_NONE);
		if ($entries === false) { throw new RuntimeException('Unable to read image directory'); }
		foreach ($entries as $name) { $names[utf8_strtolower($name)] = true; }
		return $names;
	}

	private function sortImages(array &$paths, string $sort, string $order): void {
		$values = array();
		if ($sort !== 'name') {
			foreach ($paths as $path) {
				switch ($sort) {
					case 'date':
						$values[$path] = is_link($path) ? 0 : (int)@filemtime($path);
						break;
					case 'size':
						$values[$path] = is_link($path) ? 0 : (int)@filesize($path);
						break;
					case 'format':
						$values[$path] = strtolower(pathinfo($path, PATHINFO_EXTENSION));
						break;
				}
			}
		}
		usort($paths, static function (string $a, string $b) use ($values, $sort, $order): int {
			if ($sort !== 'name') {
				$comparison = $values[$a] <=> $values[$b];
				if ($comparison !== 0) {
					return $order === 'asc' ? $comparison : -$comparison;
				}
			}
			$by_name = strnatcasecmp($a, $b) ?: strcmp($a, $b);
			return $order === 'desc' ? -$by_name : $by_name;
		});
	}

	private function imageManagerOptions(array $input): array {
		$int = static function ($value, int $min, int $max, int $default): int {
			$number = filter_var($value, FILTER_VALIDATE_INT);
			return $number !== false && $number >= $min && $number <= $max ? $number : $default;
		};
		$path = $input['watermark'] ?? '';
		$position = $input['position'] ?? 'rb';
		return array(
			'auto_resize' => $int($input['auto_resize'] ?? 0, 0, 1, 0),
			'max_width' => $int($input['max_width'] ?? 1920, 64, 4096, 1920),
			'max_height' => $int($input['max_height'] ?? 1920, 64, 4096, 1920),
			'quality' => $int($input['quality'] ?? 85, 40, 100, 85),
			'auto_watermark' => $int($input['auto_watermark'] ?? 0, 0, 1, 0),
			'watermark' => is_string($path) && strlen($path) <= 255 ? $path : '',
			'position' => in_array($position, array('lt','ct','rt','lc','cc','rc','lb','cb','rb'), true) ? $position : 'rb',
			'watermark_size' => $int($input['watermark_size'] ?? 20, 5, 50, 20)
		);
	}

	private function getImageManagerOptions(): array {
		$this->load->model('setting/setting');
		$values = $this->model_setting_setting->getSetting('codecart_image_manager', 0);
		$options = $values['codecart_image_manager_options'] ?? array();
		return $this->imageManagerOptions(is_array($options) ? $options : array());
	}

	private function watermarkSource(string $path, string $root): string {
		$source = $this->resolveCatalogEntry($path, $root);
		$info = $source ? @getimagesize($source) : false;
		if (!$source || !$info || $info[2] !== IMAGETYPE_PNG || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 1000000 || !$this->isStaticPng($source)) {
			throw new RuntimeException('Watermark must be a catalog PNG of at most one megapixel');
		}
		return $source;
	}

	public function managerSettings() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('modify', 'common/filemanager') || !$this->user->hasPermission('modify', 'setting/setting') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$action = $this->request->post['action'] ?? '';
				if ($action === 'load') {
					$json['options'] = $this->getImageManagerOptions();
				} elseif ($action === 'save') {
					$raw = $this->request->post['options'] ?? null;
					if (!is_array($raw)) { throw new RuntimeException('Invalid settings'); }
					$options = $this->imageManagerOptions($raw);
					if ($options['watermark'] !== '') {
						$root = realpath(DIR_IMAGE . 'catalog');
						if (!$root) { throw new RuntimeException('Invalid catalog root'); }
						$this->watermarkSource($options['watermark'], $root);
					} elseif ($options['auto_watermark']) { throw new RuntimeException('Watermark required'); }
					$this->load->model('setting/setting');
					$this->model_setting_setting->editSetting('codecart_image_manager', array('codecart_image_manager_options' => $options), 0);
					$json['success'] = $this->language->get('text_manager_saved');
					$json['options'] = $options;
				} else { throw new RuntimeException('Invalid settings operation'); }
			} catch (\Throwable $e) {
				$this->log->write('Image manager settings: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_manager_settings');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function isStaticPng(string $source): bool {
		$length = filesize($source);
		if ($length === false || $length < 20 || $length > 33554432) { return false; }
		$in = @fopen($source, 'rb');
		if (!$in) { return false; }
		try {
			if (fread($in, 8) !== "\x89PNG\r\n\x1a\n") { return false; }
			for ($i = 0; $i < 10000; $i++) {
				$header = fread($in, 8);
				if (strlen($header) !== 8) { return false; }
				$chunk = unpack('Nlength/a4type', $header);
				if ($chunk['type'] === 'acTL') { return false; }
				if ($chunk['length'] > $length - ftell($in) - 4) { return false; }
				if ($chunk['type'] === 'IEND') { return $chunk['length'] === 0; }
				if (fseek($in, $chunk['length'] + 4, SEEK_CUR) !== 0) { return false; }
			}
			return false;
		} finally { fclose($in); }
	}

	private function imageMemoryAvailable(int $pixels): bool {
		$raw = trim((string)ini_get('memory_limit'));
		if ($raw === '-1' || $raw === '') { return true; }
		if (!preg_match('/^([0-9]+)\s*([KMG]?)$/iD', $raw, $matches)) { return false; }
		$units = array(''=>1,'K'=>1024,'M'=>1048576,'G'=>1073741824);
		$limit = (float)$matches[1] * $units[strtoupper($matches[2])];
		// Conservatively reserve working space for decoded input, crop/rotation,
		// output, watermark, encoder and the rest of the request.
		return memory_get_usage(true) + $pixels * 16 + 33554432 < $limit;
	}

	// Non-destructive JPEG/PNG processing only. Never flatten animated formats.
	// Limit decoded pixel count and output dimensions before allocating buffers.
	private function createEditedImage(string $source, string $root, array $options, array $edit): string {
		$info = @getimagesize($source);
		if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG), true) || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 8000000 || !function_exists('imagecreatetruecolor')) {
			throw new RuntimeException('Unsupported image or pixel limit');
		}
		if (!$this->imageMemoryAvailable((int)$info[0] * (int)$info[1])) { throw new RuntimeException('Insufficient memory budget for image processing'); }
		if ($info[2] === IMAGETYPE_PNG && !$this->isStaticPng($source)) { throw new RuntimeException('Animated, invalid or oversized PNG'); }
		$extension = $info[2] === IMAGETYPE_JPEG ? 'jpg' : 'png';
		$w = (int)$info[0]; $h = (int)$info[1];
		// Refuse automatic processing of non-normal EXIF orientations rather
		// than stripping orientation and turning an upright photo sideways.
		if ($extension === 'jpg' && function_exists('exif_read_data')) {
			$exif = @exif_read_data($source, 'IFD0');
			if ((int)($exif['Orientation'] ?? 1) !== 1) { throw new RuntimeException('EXIF orientation requires correction first'); }
		}
		$rotation = filter_var($edit['rotate'] ?? 0, FILTER_VALIDATE_INT);
		if (!in_array($rotation, array(0,90,180,270), true)) { throw new RuntimeException('Invalid rotation'); }
		$crop = array();
		foreach (array('x','y','width','height') as $key) {
			$crop[$key] = filter_var($edit['crop_' . $key] ?? 0, FILTER_VALIDATE_INT);
			if ($crop[$key] === false || $crop[$key] < 0) { throw new RuntimeException('Invalid crop'); }
		}
		$hasCrop = $crop['width'] > 0 || $crop['height'] > 0 || $crop['x'] > 0 || $crop['y'] > 0;
		if ($hasCrop && ($crop['width'] < 1 || $crop['height'] < 1 || $crop['width'] > $w || $crop['height'] > $h || $crop['x'] > $w - $crop['width'] || $crop['y'] > $h - $crop['height'])) { throw new RuntimeException('Crop outside image'); }
		$mark = null;
		$markRequested = ($edit['watermark'] ?? '0') === '1' || ($edit['watermark'] ?? 0) === 1;
		if ($markRequested) { $mark = $this->watermarkSource($options['watermark'], $root); }
		$im = $extension === 'jpg' ? @imagecreatefromjpeg($source) : @imagecreatefrompng($source);
		if (!$im) { throw new RuntimeException('Cannot decode image'); }
		$tmp = null;
		try {
			if ($extension === 'png') { imagealphablending($im, false); imagesavealpha($im, true); }
			if ($hasCrop) {
				$cropped = imagecrop($im, $crop);
				if (!$cropped) { throw new RuntimeException('Crop failed'); }
				$im = $cropped;
				if ($extension === 'png') { imagealphablending($im, false); imagesavealpha($im, true); }
			}
			if ($rotation) {
				$bg = $extension === 'png' ? imagecolorallocatealpha($im, 0, 0, 0, 127) : imagecolorallocate($im, 255, 255, 255);
				$rotated = imagerotate($im, 360 - $rotation, $bg);
				if (!$rotated) { throw new RuntimeException('Rotation failed'); }
				$im = $rotated;
				if ($extension === 'png') { imagealphablending($im, false); imagesavealpha($im, true); }
			}
			$w = imagesx($im); $h = imagesy($im);
			$ratio = min(1, $options['max_width'] / $w, $options['max_height'] / $h);
			if ($ratio < 1) {
				$nw = max(1, (int)floor($w * $ratio)); $nh = max(1, (int)floor($h * $ratio));
				$scaled = imagecreatetruecolor($nw, $nh);
				if ($extension === 'png') { imagealphablending($scaled, false); imagesavealpha($scaled, true); }
				if (!imagecopyresampled($scaled, $im, 0, 0, 0, 0, $nw, $nh, $w, $h)) { throw new RuntimeException('Resize failed'); }
				$im = $scaled; $w = $nw; $h = $nh;
			}
			if ($mark !== null) {
				$logo = @imagecreatefrompng($mark);
				if (!$logo) { throw new RuntimeException('Watermark decode failed'); }
				$margin = max(0, (int)floor(min($w, $h) * 0.02));
				$mw = imagesx($logo); $mh = imagesy($logo);
				$scale = min($w * $options['watermark_size'] / 100 / $mw, max(1, $w - 2*$margin) / $mw, max(1, $h - 2*$margin) / $mh, 1);
				$lw = max(1, (int)floor($mw * $scale)); $lh = max(1, (int)floor($mh * $scale));
				$overlay = imagecreatetruecolor($lw, $lh);
				imagealphablending($overlay, false); imagesavealpha($overlay, true);
				if (!imagecopyresampled($overlay, $logo, 0, 0, 0, 0, $lw, $lh, $mw, $mh)) { throw new RuntimeException('Watermark resize failed'); }
				$x = $options['position'][0] === 'l' ? $margin : ($options['position'][0] === 'c' ? (int)(($w-$lw)/2) : $w-$lw-$margin);
				$y = $options['position'][1] === 't' ? $margin : ($options['position'][1] === 'c' ? (int)(($h-$lh)/2) : $h-$lh-$margin);
				imagealphablending($im, true);
				if (!imagecopy($im, $overlay, max(0,$x), max(0,$y), 0, 0, $lw, $lh)) { throw new RuntimeException('Watermark failed'); }
			}
			$tmp = tempnam(sys_get_temp_dir(), 'cc-image-');
			if ($tmp === false) { throw new RuntimeException('Temporary file unavailable'); }
			$written = $extension === 'jpg' ? imagejpeg($im, $tmp, $options['quality']) : imagepng($im, $tmp, 6);
			if (!$written || !filesize($tmp)) { throw new RuntimeException('Image encoding failed'); }
			$folder = dirname($source);
			$filename = $this->uniqueImageFilename($folder, $this->normalizeImageStem(pathinfo($source, PATHINFO_FILENAME)) . '-edited.' . $extension, $this->existingImageNames($folder));
			$target = $folder . DIRECTORY_SEPARATOR . $filename;
			if (!$this->storeImageExclusive($target, array('tmp_name' => $tmp, 'size' => filesize($tmp)))) { throw new RuntimeException('Unable to store edited copy'); }
			return $target;
		} finally {
			if (is_string($tmp) && is_file($tmp)) { @unlink($tmp); }
		}
	}

	public function editImage() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('modify', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$root = realpath(DIR_IMAGE . 'catalog');
				$path = $this->request->post['path'] ?? '';
				$edit = $this->request->post['edit'] ?? null;
				if (!$root || !is_string($path) || !is_array($edit)) { throw new RuntimeException('Invalid image edit'); }
				$source = $this->resolveCatalogEntry(html_entity_decode($path, ENT_QUOTES, 'UTF-8'), $root);
				if (!$source) { throw new RuntimeException('Invalid image source'); }
				$options = $this->getImageManagerOptions();
				foreach (array('max_width','max_height','quality') as $key) {
					if (isset($edit[$key])) { $options[$key] = $edit[$key]; }
				}
				$options = $this->imageManagerOptions($options);
				$target = $this->createEditedImage($source, $root, $options, $edit);
				$json['success'] = $this->language->get('text_edit_copy_saved');
				$json['path'] = 'catalog/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($target, strlen($root) + 1));
			} catch (\Throwable $e) {
				$this->log->write('Image editor: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_edit_image');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	public function upload() {
		$json = $this->processImageUpload();
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	// Assembled files may only be supplied by the private chunk staging path,
	// never by a request parameter. Both upload modes use identical validation.
	private function processImageUpload(?array $assembled = null, ?string $destination = null): array {
		$this->load->language('common/filemanager');
		$json = array();

		if (!$this->user->hasPermission('modify', 'common/filemanager')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		}

		$root = realpath(DIR_IMAGE . 'catalog');
		$relative = $destination ?? $this->request->get['directory'] ?? '';
		if ($assembled === null && is_string($relative)) { $relative = html_entity_decode($relative, ENT_QUOTES, 'UTF-8'); }
		$real_directory = $root && is_string($relative) ? $this->resolveCatalogEntry($relative === '' ? 'catalog' : 'catalog/' . $relative, $root, true) : null;
		if (!$real_directory) { $json['error'] = $this->language->get('error_directory'); }

		$files = array();
		if (!$json && $assembled !== null) {
			$files[] = $assembled;
		} elseif (!$json && isset($this->request->files['file'])) {
			$upload = $this->request->files['file'];
			if (is_array($upload['name'])) {
				foreach (array_keys($upload['name']) as $key) {
					$files[] = array('name' => $upload['name'][$key], 'tmp_name' => $upload['tmp_name'][$key], 'error' => $upload['error'][$key], 'size' => $upload['size'][$key]);
				}
			} else {
				$files[] = array('name' => $upload['name'], 'tmp_name' => $upload['tmp_name'], 'error' => $upload['error'], 'size' => $upload['size']);
			}
		}

		if (!$json && !$files) {
			$json['error'] = $this->language->get('error_upload');
		}

		$allowed_types = array(
			'jpg' => array('mime' => 'image/jpeg', 'type' => IMAGETYPE_JPEG),
			'jpeg' => array('mime' => 'image/jpeg', 'type' => IMAGETYPE_JPEG),
			'png' => array('mime' => 'image/png', 'type' => IMAGETYPE_PNG),
			'gif' => array('mime' => 'image/gif', 'type' => IMAGETYPE_GIF),
			'webp' => array('mime' => 'image/webp', 'type' => defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : 18)
		);
		if (defined('IMAGETYPE_AVIF') && function_exists('imagecreatefromavif')) {
			$allowed_types['avif'] = array('mime' => 'image/avif', 'type' => IMAGETYPE_AVIF);
		}
		$allowed_types['svg'] = array('mime' => 'image/svg+xml', 'type' => 0);
		$finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
		$max_pixels = 50000000;
		$validated = array();
		$reserved_names = array();
		if (!$json) {
			try { $reserved_names = $this->existingImageNames($real_directory); }
			catch (RuntimeException $e) { $json['error'] = $this->language->get('error_directory'); }
		}
		$renamed = 0;

		// Validate the entire batch before moving any file. This prevents a mixed
		// result where the first files are stored but a later invalid image aborts.
		foreach ($files as $file) {
			if ($json) {
				break;
			}

			if ($file['error'] != UPLOAD_ERR_OK || ($assembled === null ? !is_uploaded_file($file['tmp_name']) : (!is_file($file['tmp_name']) || is_link($file['tmp_name']) || filesize($file['tmp_name']) !== $file['size']))) {
				$json['error'] = $file['error'] != UPLOAD_ERR_OK ? $this->language->get('error_upload_' . $file['error']) : $this->language->get('error_upload');
				break;
			}

			$original = basename(html_entity_decode($file['name'], ENT_QUOTES, 'UTF-8'));
			$extension = utf8_strtolower(pathinfo($original, PATHINFO_EXTENSION));

			if ((utf8_strlen($original) < 3) || (utf8_strlen($original) > 255)) {
				$json['error'] = $this->language->get('error_filename');
			} elseif (!isset($allowed_types[$extension])) {
				$json['error'] = $this->language->get('error_filetype');
			} elseif ($file['size'] > (int)$this->config->get('config_file_max_size')) {
				$json['error'] = $this->language->get('error_filesize');
			} else {
				$mime = $finfo ? $finfo->file($file['tmp_name']) : false;

				if ($extension === 'svg') {
					$svg_error = '';
					$sanitized_svg = \CodeCart\Core\SvgSanitizer::sanitizeFile($file['tmp_name'], $svg_error);
					if ($sanitized_svg === false || ($mime && !in_array(strtolower((string)$mime), array('image/svg+xml', 'application/xml', 'text/xml', 'text/plain'), true))) {
						$json['error'] = $this->language->get('error_svg_unsafe');
					} else {
						$file['sanitized_svg'] = $sanitized_svg;
					}
				} else {
					$image_info = @getimagesize($file['tmp_name']);
					if (!$mime || !$image_info || $mime !== $allowed_types[$extension]['mime'] || (int)$image_info[2] !== $allowed_types[$extension]['type']) {
						$json['error'] = $this->language->get('error_filetype');
					} elseif ((int)$image_info[0] <= 0 || (int)$image_info[1] <= 0 || (int)$image_info[0] > 16000 || (int)$image_info[1] > 16000 || ((int)$image_info[0] * (int)$image_info[1]) > $max_pixels) {
						$json['error'] = $this->language->get('error_dimensions');
					}
				}
			}

			if (!$json) {
				$filename = $this->normalizeImageFilename($original, $extension);
				$filename = $this->uniqueImageFilename($real_directory, $filename, $reserved_names);
				$reserved_names[utf8_strtolower($filename)] = true;
				if ($filename !== $original) {
					$renamed++;
				}
				$file['filename'] = $filename;
				$validated[] = $file;
			}
		}

		$moved = array();
		if (!$json) {
			foreach ($validated as $file) {
				$target = $real_directory . DIRECTORY_SEPARATOR . $file['filename'];
				$stored = $this->storeImageExclusive($target, $file);

				if (!$stored) {
					$json['error'] = $this->language->get('error_upload');
					foreach ($moved as $created) {
						if (is_file($created)) { @unlink($created); }
					}
					break;
				}
				$moved[] = $target;
			}
		}

		if (!$json) {
			$json['success'] = $renamed ? sprintf($this->language->get('text_uploaded_renamed'), count($validated), $renamed) : $this->language->get('text_uploaded');
			$json['files'] = array_map(function($file) { return $file['filename']; }, $validated);
			// Automatic processing creates an additional derivative; originals
			// remain intact and uploads are successful even if a derivative fails.
			try {
				$options = $this->getImageManagerOptions();
				$json['processed'] = array();
				$json['processing_skipped'] = 0;
				if ($options['auto_resize'] || $options['auto_watermark']) {
					foreach ($moved as $source) {
						try {
							$info = @getimagesize($source);
							if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG,IMAGETYPE_PNG), true)) { $json['processing_skipped']++; continue; }
							if (!$options['auto_watermark'] && $info[0] <= $options['max_width'] && $info[1] <= $options['max_height']) { continue; }
							$active = $options;
							if (!$active['auto_resize']) { $active['max_width'] = $info[0]; $active['max_height'] = $info[1]; }
							$json['processed'][] = basename($this->createEditedImage($source, $root, $active, array('watermark' => $options['auto_watermark'])));
						} catch (\Throwable $e) {
							$json['processing_skipped']++;
							$this->log->write('Automatic image derivative: ' . $e->getMessage());
						}
					}
				}
				if ($json['processed']) { $json['success'] .= ' ' . sprintf($this->language->get('text_processed_copies'), count($json['processed'])); }
				if ($json['processing_skipped']) { $json['warning'] = sprintf($this->language->get('text_processing_skipped'), $json['processing_skipped']); }
			} catch (\Throwable $e) {
				$this->log->write('Image manager processing settings: ' . $e->getMessage());
				$json['warning'] = $this->language->get('error_manager_settings');
			}
		}

		return $json;
	}

	private function chunkDirectory(): string {
		$storage = realpath(DIR_STORAGE);
		$user = (int)$this->user->getId();
		if (!$storage || $user < 1) { throw new RuntimeException('Invalid upload storage'); }
		$directory = $storage;
		foreach (array('codecart','image_upload_chunks','user-' . $user) as $segment) {
			$directory .= DIRECTORY_SEPARATOR . $segment;
			if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) || is_link($directory)) { throw new RuntimeException('Upload staging unavailable'); }
		}
		return $directory;
	}

	private function appendChunkData(string $payload, string $part, int $offset, int $length): void {
		if ($length < 1 || $length > 524288 || is_link($payload) || !is_file($payload) || filesize($payload) !== $offset || filesize($part) !== $length) { throw new RuntimeException('Chunk offset or length mismatch'); }
		$out = @fopen($payload, 'r+b');
		if (!$out) { throw new RuntimeException('Cannot open staged upload'); }
		$in = @fopen($part, 'rb');
		try {
			if (!$in || fseek($out, $offset) !== 0 || stream_copy_to_stream($in, $out, $length) !== $length || !fflush($out)) {
				ftruncate($out, $offset);
				throw new RuntimeException('Chunk write failed');
			}
		} finally {
			if (is_resource($in)) { fclose($in); }
			fclose($out);
			clearstatcache(true, $payload);
		}
	}

	public function chunkUpload() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('modify', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$lock = null;
			try {
				$token = $this->session->data['user_token'] ?? '';
				if (!is_string($token) || $token === '') { throw new RuntimeException('Missing upload session'); }
				$owner = hash('sha256', $token);
				$directory = $this->chunkDirectory();
				$journal = $directory . DIRECTORY_SEPARATOR . 'record.json';
				$payload = $directory . DIRECTORY_SEPARATOR . 'upload.bin';
				$lockPath = $directory . DIRECTORY_SEPARATOR . 'upload.lock';
				foreach (array($journal,$payload,$lockPath) as $path) {
					if (is_link($path)) { throw new RuntimeException('Upload staging symlink rejected'); }
				}
				$lock = @fopen($lockPath, 'c');
				if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { throw new RuntimeException('Another upload operation is active'); }
				$record = is_file($journal) && filesize($journal) <= 8192 ? json_decode((string)@file_get_contents($journal), true) : null;
				$action = $this->request->post['action'] ?? '';
				$maximum = min(67108864, (int)$this->config->get('config_file_max_size'));
				if ($action === 'start') {
					$size = filter_var($this->request->post['size'] ?? null, FILTER_VALIDATE_INT);
					$name = $this->request->post['name'] ?? '';
					$dest = $this->request->post['directory'] ?? '';
					if (!is_string($name) || !is_string($dest) || $size === false || $size < 1 || $size > $maximum || strlen($name) > 1020 || strpos($name, chr(0)) !== false) { throw new RuntimeException('Invalid staged upload metadata'); }
					$name = html_entity_decode($name, ENT_QUOTES, 'UTF-8');
					$dest = html_entity_decode($dest, ENT_QUOTES, 'UTF-8');
					$root = realpath(DIR_IMAGE . 'catalog');
					if (!$root || !$this->resolveCatalogEntry($dest === '' ? 'catalog' : 'catalog/' . $dest, $root, true)) { throw new RuntimeException('Invalid destination'); }
					if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), array('jpg','jpeg','png','gif','webp','avif','svg'), true)) { throw new RuntimeException('Invalid image extension'); }
					// One upload per administrator. A new start in the same login
					// supersedes its abandoned staging file; another login cannot.
					if (is_array($record) && ($record['owner'] ?? '') !== $owner && is_file($payload) && filemtime($payload) > time() - 900) { throw new RuntimeException('Another login has an active upload'); }
					@unlink($journal); @unlink($payload);
					$id = bin2hex(random_bytes(16));
					$handle = @fopen($payload, 'xb');
					if (!$handle) { throw new RuntimeException('Cannot start staged upload'); }
					fclose($handle);
					$record = array('id'=>$id,'owner'=>$owner,'name'=>$name,'size'=>$size,'directory'=>$dest);
					$encoded = json_encode($record, JSON_THROW_ON_ERROR);
					if (@file_put_contents($journal, $encoded, LOCK_EX) !== strlen($encoded)) {
						@unlink($journal); @unlink($payload); throw new RuntimeException('Cannot write upload journal');
					}
					$json = array('id'=>$id,'offset'=>0,'chunk_size'=>524288);
				} else {
					$id = $this->request->post['id'] ?? '';
					if (!is_string($id) || !is_array($record) || !is_string($record['id'] ?? null) || !hash_equals($record['id'], $id) || ($record['owner'] ?? '') !== $owner || !is_file($payload) || filemtime($payload) <= time() - 900) { throw new RuntimeException('Expired or unknown upload'); }
					if ($action === 'cancel') {
						@unlink($journal); @unlink($payload);
						$json['cancelled'] = true;
					} elseif ($action === 'append') {
						$offset = filter_var($this->request->post['offset'] ?? null, FILTER_VALIDATE_INT);
						$file = $this->request->files['chunk'] ?? null;
						if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $offset === false || $offset < 0 || !is_int($record['size'] ?? null) || $record['size'] > $maximum || $offset >= $record['size']) { throw new RuntimeException('Invalid upload chunk'); }
						$length = (int)$file['size'];
						if ($length !== min(524288, $record['size'] - $offset)) { throw new RuntimeException('Unexpected chunk length'); }
						$this->appendChunkData($payload, $file['tmp_name'], $offset, $length);
						$next = $offset + $length;
						if ($next === $record['size']) {
							try {
								$json = $this->processImageUpload(array('name'=>$record['name'],'tmp_name'=>$payload,'size'=>$record['size'],'error'=>UPLOAD_ERR_OK), $record['directory']);
								$json['complete'] = true;
								$json['offset'] = $next;
							} finally { @unlink($journal); @unlink($payload); }
						} else { $json = array('offset'=>$next,'complete'=>false); }
					} else { throw new RuntimeException('Invalid upload action'); }
				}
			} catch (\Throwable $e) {
				$this->log->write('Image chunk upload: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_chunk_upload');
			} finally {
				if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	// Exclusive creation prevents a concurrent upload or existing symlink from
	// being overwritten, including when both requests selected the same suffix.
	private function storeImageExclusive(string $target, array $file): bool {
		$out = @fopen($target, 'xb');
		if (!$out) { return false; }
		$ok = false;
		try {
			if (isset($file['sanitized_svg'])) {
				$bytes = $file['sanitized_svg'];
				$ok = fwrite($out, $bytes) === strlen($bytes);
			} else {
				$in = @fopen($file['tmp_name'], 'rb');
				if ($in) {
					try { $ok = stream_copy_to_stream($in, $out) === (int)$file['size']; }
					finally { fclose($in); }
				}
			}
			$ok = $ok && fflush($out);
		} finally {
			fclose($out);
			if (!$ok) { @unlink($target); }
		}
		return $ok;
	}

	private function normalizeImageFilename($original, $extension) {
		return $this->normalizeImageStem(pathinfo($original, PATHINFO_FILENAME)) . '.' . strtolower($extension);
	}

	private function normalizeImageStem(string $base, string $fallback = 'image', int $limit = 180): string {
		$base = html_entity_decode($base, ENT_QUOTES, 'UTF-8');

		// Stable Ukrainian/Russian transliteration is used first so filenames do
		// not depend on the host OS locale. Intl/iconv may then normalize accents.
		$map = array(
			'А'=>'A','Б'=>'B','В'=>'V','Г'=>'H','Ґ'=>'G','Д'=>'D','Е'=>'E','Є'=>'Ye','Ж'=>'Zh','З'=>'Z','И'=>'Y','І'=>'I','Ї'=>'Yi','Й'=>'Y','К'=>'K','Л'=>'L','М'=>'M','Н'=>'N','О'=>'O','П'=>'P','Р'=>'R','С'=>'S','Т'=>'T','У'=>'U','Ф'=>'F','Х'=>'Kh','Ц'=>'Ts','Ч'=>'Ch','Ш'=>'Sh','Щ'=>'Shch','Ь'=>'','Ю'=>'Yu','Я'=>'Ya','Ё'=>'Yo','Ъ'=>'','Ы'=>'Y','Э'=>'E',
			'а'=>'a','б'=>'b','в'=>'v','г'=>'h','ґ'=>'g','д'=>'d','е'=>'e','є'=>'ie','ж'=>'zh','з'=>'z','и'=>'y','і'=>'i','ї'=>'i','й'=>'i','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch','ь'=>'','ю'=>'iu','я'=>'ia','ё'=>'yo','ъ'=>'','ы'=>'y','э'=>'e'
		);
		$base = strtr($base, $map);

		if (class_exists('Transliterator')) {
			$transliterator = \Transliterator::create('Any-Latin; Latin-ASCII');
			if ($transliterator) {
				$value = $transliterator->transliterate($base);
				if (is_string($value) && $value !== '') {
					$base = $value;
				}
			}
		} elseif (function_exists('iconv')) {
			$value = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base);
			if (is_string($value) && $value !== '') {
				$base = $value;
			}
		}

		$base = strtolower($base);
		$base = preg_replace('/[^a-z0-9]+/', '-', $base);
		$base = trim((string)$base, '-');
		$base = preg_replace('/-+/', '-', $base);

		if ($base === '') {
			$base = $fallback . '-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
		}

		// Keep uploaded names portable when images are later synced to Windows/SMB.
		if (preg_match('/^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i', $base)) {
			$base = $fallback . '-' . $base;
		}

		// Keep enough headroom for collision suffixes and the extension.
		$base = substr($base, 0, $limit);
		$base = rtrim($base, '-');
		return $base;
	}

	private function uniqueImageFilename($directory, $filename, array $reserved_names) {
		$extension = pathinfo($filename, PATHINFO_EXTENSION);
		$base = pathinfo($filename, PATHINFO_FILENAME);
		$candidate = $filename;
		$counter = 2;

		while (file_exists($directory . DIRECTORY_SEPARATOR . $candidate) || is_link($directory . DIRECTORY_SEPARATOR . $candidate) || isset($reserved_names[utf8_strtolower($candidate)])) {
			$suffix = '-' . $counter++;
			$max = max(1, 180 - strlen($suffix));
			$candidate = rtrim(substr($base, 0, $max), '-') . $suffix . '.' . $extension;
		}

		return $candidate;
	}

	public function folder() {
		$this->load->language('common/filemanager');
		$json = array();

		if (!$this->user->hasPermission('modify', 'common/filemanager')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$directory = isset($this->request->get['directory']) && is_string($this->request->get['directory']) ? rtrim(DIR_IMAGE . 'catalog/' . html_entity_decode($this->request->get['directory'], ENT_QUOTES, 'UTF-8'), '/') : DIR_IMAGE . 'catalog';
		$root = rtrim(str_replace('\\', '/', realpath(DIR_IMAGE . 'catalog')), '/') . '/';
		$real_directory = is_dir($directory) ? realpath($directory) : false;

		if (!$real_directory || strpos(rtrim(str_replace('\\', '/', $real_directory), '/') . '/', $root) !== 0) {
			$json['error'] = $this->language->get('error_directory');
		}

		if ($this->request->server['REQUEST_METHOD'] != 'POST') {
			$json['error'] = $this->language->get('error_permission');
		}

		$folder = isset($this->request->post['folder']) && is_string($this->request->post['folder']) ? html_entity_decode($this->request->post['folder'], ENT_QUOTES, 'UTF-8') : '';
		if (strpos($folder, '/') !== false || strpos($folder, chr(92)) !== false || strpos($folder, chr(0)) !== false || $folder === '.' || $folder === '..') {
			$json['error'] = $this->language->get('error_folder');
		}
		if (!$json && ((utf8_strlen($folder) < 3) || (utf8_strlen($folder) > 128))) {
			$json['error'] = $this->language->get('error_folder');
		}

		if (!$json) {
			$folder = $this->normalizeImageStem($folder, 'folder', 128);
			try {
				if (isset($this->existingImageNames($real_directory)[utf8_strtolower($folder)])) {
					$json['error'] = $this->language->get('error_exists');
				}
			} catch (RuntimeException $e) { $json['error'] = $this->language->get('error_directory'); }
		}
		$target = $real_directory ? $real_directory . DIRECTORY_SEPARATOR . $folder : '';

		if (!$json) {
			if (!mkdir($target, 0755)) {
				$json['error'] = $this->language->get('error_directory');
			} else {
				$this->safeTouch($target . DIRECTORY_SEPARATOR . 'index.html');
				$json['success'] = $this->language->get('text_directory') . ': ' . $folder;
				$json['folder'] = $folder;
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}


	public function convertWebp() {
		$this->load->language('common/filemanager');
		$json = array('converted' => 0, 'skipped' => 0, 'failed' => 0);

		if (!$this->user->hasPermission('modify', 'common/filemanager')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!extension_loaded('gd') || !function_exists('imagewebp')) {
			$json['error'] = $this->language->get('error_webp_support');
		}

		$root = realpath(DIR_IMAGE . 'catalog');
		if (!$root) {
			$json['error'] = $this->language->get('error_directory');
		}

		$mode = isset($this->request->post['mode']) ? (string)$this->request->post['mode'] : 'selected';
		$files = array();

		if (!isset($json['error'])) {
			if ($mode === 'all' || $mode === 'cancel') {
				try {
					$batch = new \CodeCart\Core\WebpBatch(DIR_CACHE, (int)$this->user->getId() . ':' . $this->session->getId());
					$json = $batch->step($root, function ($file) { return $this->convertFileToWebp($file); }, $mode === 'cancel');
					$json['success'] = sprintf($this->language->get('text_webp_result'), $json['converted'], $json['skipped'], $json['failed']);
				} catch (\Throwable $e) {
					$this->log->write('WebP batch: ' . $e->getMessage());
					$json['error'] = $this->language->get('error_webp_batch');
				}
				$this->response->addHeader('Content-Type: application/json');
				$this->response->setOutput(json_encode($json));
				return;
			} else {
				$paths = isset($this->request->post['path']) ? $this->request->post['path'] : array();
				if (!is_array($paths)) {
					$paths = array($paths);
				}
				foreach (array_slice($paths, 0, 100) as $path) {
					$target = DIR_IMAGE . ltrim(str_replace('\\', '/', (string)$path), '/');
					$real = realpath($target);
					if ($real && is_file($real) && $this->isPathInside($real, $root) && in_array(strtolower(pathinfo($real, PATHINFO_EXTENSION)), array('jpg', 'jpeg', 'png'), true)) {
						$files[] = $real;
					}
				}
				$json['total'] = count($files);
				$json['done'] = true;
			}

			foreach ($files as $file) {
				$result = $this->convertFileToWebp($file);
				if ($result === true) {
					$json['converted']++;
				} elseif ($result === null) {
					$json['skipped']++;
				} else {
					$json['failed']++;
				}
			}

			$json['success'] = sprintf($this->language->get('text_webp_result'), (int)$json['converted'], (int)$json['skipped'], (int)$json['failed']);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function convertFileToWebp($file) {
		$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
		if (!in_array($extension, array('jpg', 'jpeg', 'png'), true)) {
			return null;
		}

		$destination = preg_replace('/\.(?:jpe?g|png)$/i', '.webp', $file);
		if (!$destination || $destination === $file) {
			return false;
		}

		if (is_file($destination) && filemtime($destination) >= filemtime($file) && filesize($destination) > 0) {
			return null;
		}

		try {
			$image = new Image($file);
			if (!$image->getImage()) {
				return false;
			}

			$temp = dirname($destination) . DIRECTORY_SEPARATOR . '.codecart-webp-' . bin2hex(random_bytes(8)) . '.webp';
			$image->save($temp, 85);

			if (!is_file($temp) || filesize($temp) < 1) {
				if (is_file($temp)) {
					unlink($temp);
				}
				return false;
			}

			if (!rename($temp, $destination)) {
				unlink($temp);
				return false;
			}

			chmod($destination, 0644);
			return true;
		} catch (Throwable $e) {
			$this->log->write('File Manager WebP conversion failed for ' . basename($file) . ': ' . $e->getMessage());
			return false;
		}
	}

	// Resolve only literal catalog paths. Reject aliases, traversal and symlink
	// components rather than letting an alternate spelling bypass reference checks.
	private function resolveCatalogEntry(string $path, string $root, bool $directory = false): ?string {
		if (strpos($path, chr(92)) !== false) { return null; }
		if ($path === 'catalog' && $directory) { return $root; }
		if (strpos($path, 'catalog/') !== 0 || strpos($path, chr(0)) !== false) { return null; }
		$parts = explode('/', substr($path, 8));
		$current = $root;
		foreach ($parts as $part) {
			if ($part === '' || $part === '.' || $part === '..' || $part[0] === '.') { return null; }
			$current .= DIRECTORY_SEPARATOR . $part;
			if (is_link($current)) { return null; }
		}
		$real = realpath($current);
		if (!$real || !$this->isPathInside($real, $root)) { return null; }
		if ($directory ? !is_dir($real) : !is_file($real)) { return null; }
		return $real;
	}

	private function imageReferenceTables(): array {
		$candidates = array('product', 'product_image', 'category', 'manufacturer', 'banner_image', 'option_value', 'location', 'voucher_theme', 'blog_category', 'article', 'article_image', 'uni_news_category', 'uni_news_story', 'uni_gallery_image', 'uni_banner_in_category_description');
		$names = array_map(static function ($table) { return DB_PREFIX . $table; }, $candidates);
		$rows = $this->db->query("SELECT c.TABLE_NAME, t.ENGINE FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME WHERE c.TABLE_SCHEMA = DATABASE() AND c.COLUMN_NAME = 'image' AND c.TABLE_NAME IN ('" . implode("','", array_map(array($this->db, 'escape'), $names)) . "')")->rows;
		$available = array();
		foreach ($rows as $row) {
			if (in_array($row['TABLE_NAME'], $names, true)) { $available[$row['TABLE_NAME']] = $row['ENGINE']; }
		}
		return $available;
	}

	// Non-destructive relocation: retain the original even after references are
	// changed, because arbitrary HTML and third-party settings may still use it.
	public function copyImages() {
		$this->load->language('common/filemanager');
		$json = array();
		$created = array();
		$transaction = false;
		$keepCopies = false;
		if (!$this->user->hasPermission('modify', 'common/filemanager') || $this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$root = realpath(DIR_IMAGE . 'catalog');
				$raw = $this->request->post['path'] ?? array();
				$destination = $this->request->post['destination'] ?? '';
				$name = $this->request->post['name'] ?? '';
				$mode = $this->request->post['mode'] ?? 'copy';
				if (!$root || !is_array($raw) || !$raw || count($raw) > 50 || !is_string($destination) || !is_string($name) || !in_array($mode, array('copy','relink'), true)) { throw new RuntimeException('Invalid image operation'); }
				$referenceMode = $mode === 'relink';
				$destination = html_entity_decode($destination, ENT_QUOTES, 'UTF-8');
				$name = html_entity_decode($name, ENT_QUOTES, 'UTF-8');
				if ($name !== '' && (count($raw) !== 1 || strlen($name) > 720 || strpos($name, '/') !== false || strpos($name, chr(92)) !== false || strpos($name, chr(0)) !== false || $name === '.' || $name === '..')) { throw new RuntimeException('Invalid new image name'); }
				$folder = $this->resolveCatalogEntry($destination === '' ? 'catalog' : 'catalog/' . $destination, $root, true);
				if (!$folder) { throw new RuntimeException('Invalid destination'); }
				$names = $this->existingImageNames($folder);
				$plan = array();
				$total = 0;
				foreach ($raw as $value) {
					if (!is_string($value)) { throw new RuntimeException('Invalid image path'); }
					$old = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
					if (isset($plan[$old])) { continue; }
					$source = $this->resolveCatalogEntry($old, $root);
					$ext = strtolower(pathinfo($old, PATHINFO_EXTENSION));
					if (!$source || !in_array($ext, array('jpg','jpeg','png','gif','webp','avif','svg'), true)) { throw new RuntimeException('Invalid image source'); }
					$size = filesize($source);
					if ($size === false || $size < 1 || ($total += $size) > 268435456) { throw new RuntimeException('Image operation exceeds size limit'); }
					$stem = $name !== '' ? $this->normalizeImageStem($name) : $this->normalizeImageStem(pathinfo($old, PATHINFO_FILENAME));
					$filename = $this->uniqueImageFilename($folder, $stem . '.' . $ext, $names);
					$names[utf8_strtolower($filename)] = true;
					$new = 'catalog/' . ($destination !== '' ? $destination . '/' : '') . $filename;
					if (strlen($new) > 255) { throw new RuntimeException('Destination path exceeds reference length'); }
					$plan[$old] = array('source' => $source, 'size' => $size, 'target' => $folder . DIRECTORY_SEPARATOR . $filename, 'new' => $new);
				}
				$tables = $referenceMode ? $this->imageReferenceTables() : array();
				if ($referenceMode && (!$tables || array_filter($tables, static function ($engine) { return strcasecmp((string)$engine, 'InnoDB') !== 0; }))) {
					throw new RuntimeException('Image reference updates require InnoDB tables');
				}
				foreach ($plan as $entry) {
					$file = array('tmp_name' => $entry['source'], 'size' => $entry['size']);
					if (strtolower(pathinfo($entry['source'], PATHINFO_EXTENSION)) === 'svg') {
						$reason = '';
						$file['sanitized_svg'] = \CodeCart\Core\SvgSanitizer::sanitizeFile($entry['source'], $reason);
						if ($file['sanitized_svg'] === false) { throw new RuntimeException('Unsafe SVG source'); }
					}
					if (!$this->storeImageExclusive($entry['target'], $file)) { throw new RuntimeException('Unable to create image copy'); }
					$created[] = $entry['target'];
				}
				$updated = 0;
				if ($referenceMode) {
					// Once reference mutation starts, keep both versions even if
					// commit outcome is uncertain; no reference can lose its file.
					$keepCopies = true;
					if ($this->db->beginTransaction() === false) { throw new RuntimeException('Cannot start image reference transaction'); }
					$transaction = true;
					foreach ($plan as $old => $entry) {
						foreach ($tables as $table => $engine) {
							$this->db->query("UPDATE " . chr(96) . $table . chr(96) . " SET image = '" . $this->db->escape($entry['new']) . "' WHERE BINARY image = '" . $this->db->escape($old) . "'");
							$updated += (int)$this->db->countAffected();
						}
					}
					if ($this->db->commit() === false) { throw new RuntimeException('Cannot commit image reference transaction'); }
					$transaction = false;
					foreach (array('product','category','manufacturer','banner','article','blog_category') as $key) {
						try { $this->cache->delete($key); } catch (\Throwable $e) { $this->log->write('Image cache invalidation: ' . $key); }
					}
				}
				$json['success'] = $referenceMode ? sprintf($this->language->get('text_relinked'), count($created), $updated) : sprintf($this->language->get('text_copied'), count($created));
				$json['paths'] = array_column($plan, 'new');
				$json['updated'] = $updated;
			} catch (\Throwable $e) {
				if ($transaction) { try { $this->db->rollback(); } catch (\Throwable $rollback) { $this->log->write('Image reference rollback failed'); } }
				if (!$keepCopies) { foreach ($created as $target) { $this->safeUnlink($target); } }
				$this->log->write('Image manager copy: ' . $e->getMessage());
				$json['error'] = $this->language->get($keepCopies ? 'error_relink_kept' : 'error_copy');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function duplicates() {
		$this->load->language('common/filemanager');
		// Older modal scripts used a one-folder, byte-limited endpoint. Never
		// return a misleading successful result to those scripts.
		$json = array('error'=>$this->language->get('error_scan_revision'));
		if (!$this->user->hasPermission('access', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		}
		$this->scanResponse($json);
	}

	// Read-only usage report. This is intentionally a bounded, on-demand query,
	// not a scan of all HTML descriptions or arbitrary extension configuration.
	private function folderChildren(string $directory, int $limit = 200, int $budget = 10000): array {
		$folders = array();
		$seen = 0;
		$partial = false;
		foreach (new DirectoryIterator($directory) as $entry) {
			if ($entry->isDot()) { continue; }
			if (++$seen > $budget) { $partial = true; break; }
			$name = $entry->getFilename();
			if ($name === '' || $name[0] === '.' || $entry->isLink() || !$entry->isDir()) { continue; }
			if (count($folders) >= $limit) { $partial = true; break; }
			$folders[] = $name;
		}
		natcasesort($folders);
		return array('folders' => array_values($folders), 'partial' => $partial);
	}

	public function folders() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('access', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$path = $this->request->post['directory'] ?? '';
				$root = realpath(DIR_IMAGE . 'catalog');
				if (!is_string($path) || !$root) { throw new RuntimeException('Invalid folder'); }
				$path = html_entity_decode($path, ENT_QUOTES, 'UTF-8');
				$folder = $this->resolveCatalogEntry($path === '' ? 'catalog' : 'catalog/' . $path, $root, true);
				if (!$folder) { throw new RuntimeException('Invalid folder'); }
				$json = $this->folderChildren($folder);
			} catch (\Throwable $e) {
				$this->log->write('Image folder navigation: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_directory');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	// All scan requests are read-only. Re-resolve every client-supplied path and
	// never let a report authorize moving or deleting a file.
	private function scanFolder(string $root): array {
		$dir = $this->request->post['directory'] ?? '';
		if (!is_string($dir)) { throw new RuntimeException('Invalid directory'); }
		$dir = html_entity_decode($dir, ENT_QUOTES, 'UTF-8');
		$prefix = 'catalog' . ($dir !== '' ? '/' . $dir : '');
		$folder = $this->resolveCatalogEntry($prefix, $root, true);
		if (!$folder) { throw new RuntimeException('Invalid directory'); }
		return array($prefix, $folder, $dir === '' || ($this->request->post['scope'] ?? '') === 'tree');
	}

	private function scanInventoryEntries(string $root, string $folder, bool $recursive, int $budget = 20000): array {
		$pending = array($folder); $entries = array(); $seen = 0; $partial = false;
		while ($pending) {
			$current = array_pop($pending);
			if (is_link($current) || !$this->isPathInside($current, $root)) { $partial = true; continue; }
			$names = @scandir($current, SCANDIR_SORT_NONE);
			if ($names === false) { $partial = true; continue; }
			foreach ($names as $name) {
				if ($name === '' || $name[0] === '.') { continue; }
				if (++$seen > $budget) { $partial = true; break 2; }
				$absolute = $current . DIRECTORY_SEPARATOR . $name;
				if (is_link($absolute)) { $partial = true; continue; }
				if (is_dir($absolute)) { if ($recursive) { $pending[] = $absolute; } continue; }
				if (!is_file($absolute) || !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), array('jpg','jpeg','png','gif','webp','avif','svg'), true)) { continue; }
				$size = @filesize($absolute);
				if ($size === false) { $partial = true; continue; }
				$relative = 'catalog/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($absolute, strlen($root) + 1));
				$entries[] = array('path'=>$relative,'size'=>$size);
			}
		}
		usort($entries, static function ($a, $b) { return strcmp($a['path'], $b['path']); });
		return array('entries'=>$entries,'total'=>count($entries),'partial'=>$partial,'recursive'=>$recursive);
	}

	private function scanResponse(array $json): void {
		$json['scan_revision'] = self::IMAGE_SCAN_REVISION;
		$this->response->addHeader('Cache-Control: no-store, private');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	public function scanInventory() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('access', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$root = realpath(DIR_IMAGE . 'catalog');
				if (!$root || is_link(DIR_IMAGE . 'catalog')) { throw new RuntimeException('Invalid image root'); }
				list(, $folder, $recursive) = $this->scanFolder($root);
				$json = $this->scanInventoryEntries($root, $folder, $recursive);
			} catch (\Throwable $e) {
				$this->log->write('Image scan inventory: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_directory');
			}
		}
		$this->scanResponse($json);
	}

	private function scanBatchPaths(string $root, string $prefix, bool $recursive, int $limit = 50): array {
		$raw = $this->request->post['path'] ?? null;
		if (!is_array($raw) || count($raw) > $limit || !$raw) { throw new RuntimeException('Invalid scan batch'); }
		$paths = array(); $skipped = 0;
		foreach ($raw as $value) {
			if (!is_string($value)) { throw new RuntimeException('Invalid scan path'); }
			$path = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
			if (strpos($path, $prefix . '/') !== 0 || (!$recursive && dirname($path) !== $prefix) || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), array('jpg','jpeg','png','gif','webp','avif','svg'), true)) { throw new RuntimeException('Image outside scan scope'); }
			$absolute = $this->resolveCatalogEntry($path, $root);
			if (!$absolute) { $skipped++; continue; }
			$paths[$path] = $absolute;
		}
		return array($paths, $skipped);
	}

	// Equal byte content is independent of extension, filename and folder.
	// The browser groups hashes across every batch, not merely within one page.
	public function duplicateHashes() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('access', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$root = realpath(DIR_IMAGE . 'catalog');
				if (!$root || is_link(DIR_IMAGE . 'catalog')) { throw new RuntimeException('Invalid image root'); }
				list($prefix, , $recursive) = $this->scanFolder($root);
				list($paths, $skipped) = $this->scanBatchPaths($root, $prefix, $recursive, 50);
				$hashes = array(); $bytes = 0;
				foreach ($paths as $path => $absolute) {
					clearstatcache(true, $absolute);
					$size = @filesize($absolute); $modified = @filemtime($absolute);
					if ($size === false || $size <= 0 || $bytes + $size > 134217728 || $modified === false) { $skipped++; continue; }
					$bytes += $size;
					$hash = @hash_file('sha256', $absolute);
					clearstatcache(true, $absolute);
					if ($hash === false || @filesize($absolute) !== $size || @filemtime($absolute) !== $modified || $this->resolveCatalogEntry($path, $root) !== $absolute) { $skipped++; continue; }
					$hashes[] = array('path'=>$path,'size'=>$size,'hash'=>$hash);
				}
				$json = array('hashes'=>$hashes,'skipped'=>$skipped,'partial'=>$skipped > 0);
			} catch (\Throwable $e) {
				$this->log->write('Image duplicate hash scan: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_directory');
			}
		}
		$this->scanResponse($json);
	}

	// Read-only continuation protocol. A report never authorizes a deletion.
	// The cursor is tied to a deterministic plan; a changed plan is reported,
	// never silently skipped. Each request is limited, not the whole scan.
	private function referenceSourcePlan(): array {
		clearstatcache(true);
		$files = array(); $issues = array(); $bases = array(); $seen = 0;
		if (defined('DIR_CATALOG')) {
			$catalog = rtrim(DIR_CATALOG, '/\\');
			foreach (array('view','controller','model','language') as $dir) { $bases[] = $catalog . '/' . $dir; }
		} else { $issues['sources'] = true; }
		if (defined('DIR_APPLICATION')) {
			$admin = rtrim(DIR_APPLICATION, '/\\');
			foreach (array('view','controller','model','language') as $dir) { if (is_dir($admin . '/' . $dir)) $bases[] = $admin . '/' . $dir; }
		}
		if (defined('DIR_MODIFICATION')) {
			foreach (array('catalog','admin') as $side) {
				$base = rtrim(DIR_MODIFICATION, '/\\') . '/' . $side;
				if (is_dir($base) || is_link($base)) $bases[] = $base;
			}
		}
		$extensions = array('twig','tpl','php','html','htm','css','js','json','xml');
		$add = static function ($entry) use (&$files, &$issues, $extensions) {
			if ($entry->isLink()) { $issues['sources'] = true; return; }
			if (!$entry->isFile() || !in_array(strtolower($entry->getExtension()), $extensions, true)) return;
			$path = $entry->getPathname(); $size = @filesize($path); $mtime = @filemtime($path);
			if ($size === false || $mtime === false || !is_readable($path)) { $issues['sources'] = true; return; }
			$files[$path] = array($size, $mtime);
		};
		foreach (array_unique($bases) as $base) {
			if (!is_dir($base) || is_link($base)) { $issues['sources'] = true; continue; }
			try {
				$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), static function ($entry) use (&$issues) {
					if ($entry->isLink()) { $issues['sources'] = true; return false; }
					return !$entry->isDir() || !in_array($entry->getFilename(), array('vendor','node_modules','.git','cache','logs','session'), true);
				}));
				foreach ($it as $entry) {
					if (++$seen > 50000) { $issues['source_budget'] = true; break 2; }
					$add($entry);
				}
			} catch (\Throwable $e) { $issues['sources'] = true; }
		}
		if (isset($catalog)) {
			try { foreach (new DirectoryIterator(dirname($catalog)) as $entry) {
				if ($entry->isDot() || !$entry->isFile() || !in_array(strtolower($entry->getExtension()), array('html','htm','css'), true)) continue;
				$add($entry);
			} } catch (\Throwable $e) { $issues['sources'] = true; }
		}
		ksort($files, SORT_STRING);
		return array($files, array_keys($issues));
	}

	private function referenceColumnPlan(): array {
		$primary = array(); $secondary = array();
		foreach ($this->contentReferenceColumns() as $table=>$fields) foreach ($fields as $column=>$known) {
			if ($known) $primary[] = array($table, $column); else $secondary[] = array($table, $column);
		}
		sort($primary, SORT_REGULAR); sort($secondary, SORT_REGULAR);
		return array_merge($primary, $secondary);
	}

	// Full path matches are definite known links. Bare names and generated
	// thumbnail stems are conservative hints, never proof that this particular
	// file (rather than a copy in another folder) is in use.
	private function referenceReportNeedles(string $path): array {
		$encoded = implode('/',array_map('rawurlencode',explode('/',$path)));
		$variants=array($path,$encoded,rawurlencode($path),str_replace('%20','+',$encoded),htmlspecialchars($path,ENT_QUOTES,'UTF-8'),str_replace('/','\\/',$path),str_replace('/','&#x2f;',$path),str_replace('/','&#47;',$path));
		foreach(array(JSON_UNESCAPED_SLASHES,0,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) as $flags){
			$json=json_encode($path,$flags);if(is_string($json))$variants[]=substr($json,1,-1);
		}
		if(function_exists('mb_encode_numericentity')){
			$variants[]=mb_encode_numericentity($path,array(0x80,0x10ffff,0,0xffffff),'UTF-8');
			$variants[]=mb_encode_numericentity($path,array(0x80,0x10ffff,0,0xffffff),'UTF-8',true);
		}
		$full=array_values(array_unique(array_filter(array_map('utf8_strtolower',$variants))));
		return array('full'=>$full,'hint'=>$this->contentReferenceNeedles($path));
	}

	private function referenceScanResult(array $batch, int $skipped, array $cursor, ?array &$plans = null): array {
		$paths = array_keys($batch); $matched = array(); $ambiguous = array(); $issues = array();
		if ($skipped) $issues['missing_images'] = true;
		$phase = $cursor['phase'] ?? 'direct';
		$offset = filter_var($cursor['offset'] ?? 0, FILTER_VALIDATE_INT, array('options'=>array('min_range'=>0)));
		$position = filter_var($cursor['position'] ?? 0, FILTER_VALIDATE_INT, array('options'=>array('min_range'=>0)));
		$signature = $cursor['signature'] ?? '';
		if (!in_array($phase, array('direct','database','sources'), true) || $offset === false || $position === false || !is_string($signature)) throw new RuntimeException('Invalid reference cursor');
		$next = null; $deadline = microtime(true) + 4;
		$needles = array(); foreach ($paths as $path) $needles[$path] = $this->referenceReportNeedles($path);
		if ($phase === 'direct') {
			$tables = $paths ? $this->imageReferenceTables() : array();
			if ($paths && !$tables) $issues['database_read'] = true;
			if ($paths) {
				$quoted = array_map(function ($path) { return "'" . $this->db->escape($path) . "'"; }, $paths);
				$byLower = array(); foreach ($paths as $path) $byLower[utf8_strtolower($path)][] = $path;
				foreach (array_keys($tables) as $table) {
					try {
						$rows = $this->db->query("SELECT DISTINCT image FROM " . chr(96) . $table . chr(96) . " WHERE image IN (" . implode(',', $quoted) . ")")->rows;
						foreach ($rows as $row) foreach ($byLower[utf8_strtolower((string)$row['image'])] ?? array() as $path) $matched[$path] = true;
					} catch (\Throwable $e) { $issues['database_read'] = true; }
				}
			}
			$next = array('phase'=>'database','offset'=>0,'position'=>0,'signature'=>'');
		} elseif ($phase === 'database') {
			$plan = $plans['columns'] ?? $this->referenceColumnPlan();
			$fingerprint = $plans['column_signature'] ?? hash('sha256', serialize($plan));
			if ($plans !== null) { $plans['columns'] = $plan; $plans['column_signature'] = $fingerprint; }
			if ($signature !== '' && !hash_equals($fingerprint, $signature)) throw new RuntimeException('Reference database plan changed');
			if ($offset > count($plan)) throw new RuntimeException('Invalid database offset');
			$begin = $offset; $end = min(count($plan), $offset + 24);
			for (; $offset < $end; $offset++) {
				if (!$needles) break;
				if ($offset > $begin && microtime(true) > $deadline) break;
				list($table,$column) = $plan[$offset]; $identifier = chr(96) . $column . chr(96);
				$expressions = array(); $names = array_keys($needles);
				foreach (array_values($needles) as $i=>$variants) foreach (array('r'=>'full','a'=>'hint') as $alias=>$kind) {
					$conditions = array(); foreach ($variants[$kind] as $variant) $conditions[] = "LOCATE('" . $this->db->escape($variant) . "', LOWER(" . $identifier . ")) > 0";
					$expressions[] = "COALESCE(SUM(CASE WHEN " . ($conditions ? implode(' OR ', $conditions) : '0') . " THEN 1 ELSE 0 END),0) AS " . $alias . $i;
				}
				try {
					$row = $this->db->query("SELECT " . implode(',', $expressions) . " FROM " . chr(96) . $table . chr(96))->row;
					if (count($row) !== count($names)*2) { $issues['database_read'] = true; continue; }
					foreach ($names as $i=>$path) { if ((int)($row['r'.$i] ?? 0)>0) { $matched[$path]=true; unset($needles[$path]); } elseif ((int)($row['a'.$i] ?? 0)>0) $ambiguous[$path]=true; }
				} catch (\Throwable $e) { $issues['database_read'] = true; }
			}
			$next = $offset < count($plan) ? array('phase'=>'database','offset'=>$offset,'position'=>0,'signature'=>$fingerprint) : array('phase'=>'sources','offset'=>0,'position'=>0,'signature'=>'');
		} else {
			list($plan, $planIssues) = $plans['sources'] ?? $this->referenceSourcePlan();
			foreach ($planIssues as $issue) $issues[$issue]=true;
			$fingerprint = $plans['source_signature'] ?? hash('sha256', serialize($plan));
			if ($plans !== null) { $plans['sources'] = array($plan, $planIssues); $plans['source_signature'] = $fingerprint; }
			if ($signature !== '' && !hash_equals($fingerprint, $signature)) {
				if ($plans !== null) throw new RuntimeException('Reference source plan changed');
				// Read-only scans can restart the source phase, but must never skip files.
				return array('matched'=>array(),'ambiguous'=>array(),'skipped'=>$skipped,'issues'=>array_keys($issues),'next'=>array('phase'=>'sources','offset'=>0,'position'=>0,'signature'=>$fingerprint),'phase'=>'sources','source_restart'=>true);
			}
			$names = array_keys($plan); if ($offset > count($names)) throw new RuntimeException('Invalid source offset');
			$bytes = 0; $steps = 0; $overlap = 1024;
			foreach ($needles as $variants) foreach ($variants as $list) foreach ($list as $variant) $overlap=max($overlap, strlen($variant)*4+8);
			while ($offset < count($names) && $needles && $bytes < 16777216 && $steps < 512 && ($steps === 0 || microtime(true) < $deadline)) {
				$steps++; $file = $names[$offset]; list($size,$mtime) = $plan[$file];
				if ($position > $size) throw new RuntimeException('Invalid source position');
				clearstatcache(true,$file);
				if (is_link($file) || @filesize($file)!==$size || @filemtime($file)!==$mtime) { $issues['sources']=true; $offset++; $position=0; continue; }
				if ($position === $size) { $offset++; $position=0; continue; }
				$from=max(0,$position-$overlap); $amount=min($size-$position,1048576,16777216-$bytes);
				$read=@file_get_contents($file,false,null,$from,$position-$from+$amount);
				if ($read===false || strlen($read)!==$position-$from+$amount) { $issues['sources']=true; $offset++; $position=0; continue; }
				$text=utf8_strtolower($read);
				foreach ($needles as $path=>$variants) {
					foreach ($variants['full'] as $variant) if (strpos($text,$variant)!==false) { $matched[$path]=true; unset($needles[$path]); continue 2; }
					if (!isset($ambiguous[$path])) foreach ($variants['hint'] as $variant) if (strpos($text,$variant)!==false) { $ambiguous[$path]=true; break; }
				}
				$position+=$amount; $bytes+=$amount;
				if ($position >= $size) { $offset++; $position=0; }
			}
			if ($offset < count($names)) $next=array('phase'=>'sources','offset'=>$offset,'position'=>$position,'signature'=>$fingerprint);
			elseif ($needles && $plans === null) {
				// Validate the last page as well: a source may have changed during reading.
				list($finalPlan,$finalIssues)=$this->referenceSourcePlan();
				foreach ($finalIssues as $issue) $issues[$issue]=true;
				$finalSignature=hash('sha256',serialize($finalPlan));
				if (!hash_equals($fingerprint,$finalSignature)) {
					return array('matched'=>array_keys($matched),'ambiguous'=>array_values(array_diff(array_keys($ambiguous),array_keys($matched))),'skipped'=>$skipped,'issues'=>array_keys($issues),'next'=>array('phase'=>'sources','offset'=>0,'position'=>0,'signature'=>$finalSignature),'phase'=>'sources','source_restart'=>true);
				}
			}
		}
		if (count($matched) === count($paths)) $next = null;
		return array('matched'=>array_keys($matched),'ambiguous'=>array_values(array_diff(array_keys($ambiguous),array_keys($matched))),'skipped'=>$skipped,'issues'=>array_keys($issues),'next'=>$next,'phase'=>$phase);
	}

	public function referenceScanPage() {
		$this->load->language('common/filemanager');
		if (!$this->user->hasPermission('access', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$this->scanResponse(array('error'=>$this->language->get('error_permission'))); return;
		}
		try {
			$root = realpath(DIR_IMAGE . 'catalog');
			if (!$root || is_link(DIR_IMAGE . 'catalog')) throw new RuntimeException('Invalid image root');
			list($prefix, , $recursive) = $this->scanFolder($root);
			list($batch, $skipped) = $this->scanBatchPaths($root, $prefix, $recursive, 100);
			$cursor = $this->request->post['cursor'] ?? array();
			if (!is_array($cursor)) throw new RuntimeException('Invalid reference cursor');
			$json = $this->referenceScanResult($batch, $skipped, $cursor);
		} catch (\Throwable $e) {
			$this->log->write('Image reference continuation: ' . $e->getMessage());
			$json=array('error'=>$this->language->get('error_scan_continue'));
		}
		$this->scanResponse($json);
	}

	// Bounded candidate report; never treat an absent core image-column match
	// as proof that a file is unused in HTML or an external module.
	public function unusedImages() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('access', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$root = realpath(DIR_IMAGE . 'catalog');
				if (!$root || is_link(DIR_IMAGE . 'catalog')) { throw new RuntimeException('Invalid image root'); }
				list($prefix, $folder, $recursive) = $this->scanFolder($root);
				$skipped = 0;
				if (isset($this->request->post['path'])) {
					list($batch, $skipped) = $this->scanBatchPaths($root, $prefix, $recursive);
					$paths = array_keys($batch);
					$partial = $skipped > 0;
				} else {
					if ($recursive) { $this->scanResponse(array('error'=>$this->language->get('error_scan_revision'))); return; }
					// Legacy callers get a bounded first batch, explicitly marked partial.
					$inventory = $this->scanInventoryEntries($root, $folder, $recursive);
					$paths = array_column(array_slice($inventory['entries'], 0, 50), 'path');
					$partial = $inventory['partial'] || $inventory['total'] > count($paths);
				}
				$tables = $paths ? $this->imageReferenceTables() : array();
				if ($paths && !$tables) { throw new RuntimeException('No supported image tables'); }
				$used = array();
				foreach (array_chunk($paths, 100) as $batch) {
					$quoted = array_map(function ($path) { return "'" . $this->db->escape($path) . "'"; }, $batch);
					foreach (array_keys($tables) as $table) {
						$rows = $this->db->query("SELECT DISTINCT image FROM " . chr(96) . $table . chr(96) . " WHERE image IN (" . implode(',', $quoted) . ")")->rows;
						foreach ($rows as $row) { $used[utf8_strtolower((string)$row['image'])] = true; }
					}
				}
				$remaining = array_values(array_filter($paths, static function ($path) use ($used) { return !isset($used[utf8_strtolower($path)]); }));
				$audit = $remaining ? $this->contentReferenceAudit($remaining, false, true) : array('complete'=>true,'matched'=>array());
				$unmatched = array_values(array_filter($remaining, static function ($path) use ($audit) { return !isset($audit['matched'][$path]); }));
				$unused = $audit['complete'] ? $unmatched : array();
				$unverified = $audit['complete'] ? array() : $unmatched;
				$partial = $partial || !$audit['complete'];
				natcasesort($unused);
				natcasesort($unverified);
				$json = array('files' => array_values($unused), 'unverified' => array_values($unverified), 'complete' => $audit['complete'], 'scanned' => count($paths), 'skipped' => $skipped, 'partial' => $partial, 'issues' => $audit['issues'] ?? array(), 'notice' => $this->language->get($audit['complete'] ? 'text_usage_scope' : 'error_content_audit_incomplete'));
			} catch (\Throwable $e) {
				$this->log->write('Image unused scan: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_usage_report');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function isImageCacheVariant(string $name, string $stem): bool {
		$prefix = preg_quote($stem, '~');
		return preg_match('~^' . $prefix . '-(?:[0-9]+x[0-9]+-v[0-9a-f]+-[0-9a-f]+(?:-(?:contain|cover))?(?:-q[0-9]+)?\\.(?:jpg|jpeg|png|gif|webp|avif)|svg-[0-9a-f]{16}\\.svg)$~iD', $name) === 1;
	}

	private function imageCacheFolder(string $root, string $relative): ?string {
		$current = $root;
		foreach (explode('/', $relative) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..' || $segment[0] === '.' || strpos($segment, chr(92)) !== false || strpos($segment, chr(0)) !== false) { throw new RuntimeException('Invalid cache path'); }
			$current .= DIRECTORY_SEPARATOR . $segment;
			if (is_link($current)) { throw new RuntimeException('Cache symlink rejected'); }
			if (!is_dir($current)) { return null; }
		}
		$real = realpath($current);
		if (!$real || !$this->isPathInside($real, $root)) { throw new RuntimeException('Cache path outside root'); }
		return $real;
	}

	public function clearImageCache() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('modify', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$root = realpath(DIR_IMAGE . 'catalog');
				$cache = realpath(DIR_IMAGE . 'cache');
				$raw = $this->request->post['path'] ?? array();
				if (!$root || !is_array($raw) || !$raw || count($raw) > 50 || is_link(DIR_IMAGE . 'cache')) { throw new RuntimeException('Invalid cache selection'); }
				$folders = array();
				foreach ($raw as $value) {
					if (!is_string($value)) { throw new RuntimeException('Invalid image path'); }
					$path = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
					if (!$this->resolveCatalogEntry($path, $root)) { throw new RuntimeException('Invalid source'); }
					$folders[dirname($path)][pathinfo($path, PATHINFO_FILENAME)] = true;
				}
				$removed = 0; $failed = 0; $seen = 0; $partial = false;
				if ($cache) {
					foreach ($folders as $relative => $stems) {
						$folder = $this->imageCacheFolder($cache, $relative);
						if (!$folder) { continue; }
						foreach (new DirectoryIterator($folder) as $entry) {
							if ($entry->isDot()) { continue; }
							if (++$seen > 10000) { $partial = true; break 2; }
							if ($entry->isLink() || !$entry->isFile()) { continue; }
							$name = $entry->getFilename();
							foreach (array_keys($stems) as $stem) {
								if (!$this->isImageCacheVariant($name, (string)$stem)) { continue; }
								if ($this->safeUnlink($entry->getPathname())) { $removed++; } else { $failed++; }
								break;
							}
						}
					}
				}
				$json = array('removed' => $removed, 'failed' => $failed, 'partial' => $partial, 'success' => sprintf($this->language->get('text_cache_removed'), $removed));
			} catch (\Throwable $e) {
				$this->log->write('Image cache cleanup: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_cache_cleanup');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	public function usage() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('access', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			try {
				$root = realpath(DIR_IMAGE . 'catalog');
				$raw = $this->request->post['path'] ?? array();
				if (!$root || !is_array($raw) || !$raw || count($raw) > 50) { throw new RuntimeException('Invalid usage selection'); }
				$paths = array();
				foreach ($raw as $value) {
					if (!is_string($value)) { throw new RuntimeException('Invalid usage path'); }
					$path = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
					$resolved = $this->resolveCatalogEntry($path, $root, is_dir(DIR_IMAGE . $path));
					if (!$resolved || $resolved === $root) { throw new RuntimeException('Invalid usage path'); }
					$paths[] = $path;
				}
				$paths = array_values(array_unique($paths));
				$groups = $this->imageUsageGroups($paths, true);
				$audit = $this->contentReferenceAudit($paths, true);
				$groups = array_merge($groups, $audit['groups']);
				$json['total'] = array_sum(array_column($groups, 'total'));
				$json['groups'] = $groups;
				$json['complete'] = $audit['complete'];
				$json['notice'] = $this->language->get('text_usage_scope');
			} catch (\Throwable $e) {
				$this->log->write('Image usage report: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_usage_report');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	// Recoverable removal is separate from the existing permanent-delete action.
	// Keep the journal and payload outside image/catalog; never overwrite a restore.
	private function imageTrashRoot(): string {
		$storage = realpath(DIR_STORAGE);
		if (!$storage) { throw new RuntimeException('Storage unavailable'); }
		$directory = $storage;
		foreach (array('codecart', 'image_trash') as $segment) {
			$directory .= DIRECTORY_SEPARATOR . $segment;
			if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) || is_link($directory)) {
				throw new RuntimeException('Trash storage unavailable');
			}
		}
		return $directory;
	}

	private function trashRecord(string $trash, string $id): ?array {
		if (!preg_match('/^[a-f0-9]{32}$/D', $id)) { return null; }
		$directory = $trash . DIRECTORY_SEPARATOR . $id;
		$payload = $directory . DIRECTORY_SEPARATOR . 'image.bin';
		$journal = $directory . DIRECTORY_SEPARATOR . 'record.json';
		if (is_link($directory) || !is_dir($directory) || is_link($payload) || !is_file($payload) || is_link($journal) || !is_file($journal) || filesize($journal) > 8192) { return null; }
		$data = json_decode((string)@file_get_contents($journal), true);
		if (!is_array($data) || !is_string($data['path'] ?? null) || !is_int($data['created'] ?? null) || !is_int($data['size'] ?? null) || $data['size'] !== filesize($payload)) { return null; }
		return array('id' => $id, 'path' => $data['path'], 'created' => $data['created'], 'size' => $data['size']);
	}

	private function trashPut(string $trash, string $root, string $path): string {
		$source = $this->resolveCatalogEntry($path, $root);
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		if (!$source || !in_array($ext, array('jpg','jpeg','png','gif','webp','avif','svg'), true)) { throw new RuntimeException('Invalid image'); }
		$sourceStat = @stat($source);
		$trashStat = @stat($trash);
		if (!$sourceStat || !$trashStat || $sourceStat['dev'] !== $trashStat['dev']) { throw new RuntimeException('Trash requires the same filesystem'); }
		$id = bin2hex(random_bytes(16));
		$directory = $trash . DIRECTORY_SEPARATOR . $id;
		if (!@mkdir($directory, 0700)) { throw new RuntimeException('Cannot create trash entry'); }
		$journal = $directory . DIRECTORY_SEPARATOR . 'record.json';
		$payload = $directory . DIRECTORY_SEPARATOR . 'image.bin';
		try {
			$record = json_encode(array('path' => $path, 'created' => time(), 'size' => (int)$sourceStat['size']), JSON_THROW_ON_ERROR);
			if (@file_put_contents($journal, $record, LOCK_EX) !== strlen($record)) { throw new RuntimeException('Cannot create trash journal'); }
			// Journal first; same-device rename moves the existing bytes without a
			// partially written destination. No cross-filesystem copy/delete fallback.
			if (!$this->resolveCatalogEntry($path, $root) || !@rename($source, $payload)) { throw new RuntimeException('Cannot move image to trash'); }
			return $id;
		} catch (\Throwable $e) {
			if (!is_file($payload)) { @unlink($journal); @rmdir($directory); }
			throw $e;
		}
	}

	private function trashRestore(string $trash, string $root, string $id): bool {
		$record = $this->trashRecord($trash, $id);
		if (!$record) { throw new RuntimeException('Invalid trash entry'); }
		$path = $record['path'];
		$name = basename($path);
		if (strpos($path, 'catalog/') !== 0 || strpos($path, chr(92)) !== false || strpos($path, chr(0)) !== false || $name === '' || $name[0] === '.' || !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), array('jpg','jpeg','png','gif','webp','avif','svg'), true)) { throw new RuntimeException('Invalid restore path'); }
		$folder = $this->resolveCatalogEntry(dirname($path), $root, true);
		if (!$folder) { throw new RuntimeException('Original folder no longer exists'); }
		$target = $folder . DIRECTORY_SEPARATOR . $name;
		if (isset($this->existingImageNames($folder)[utf8_strtolower($name)])) { throw new RuntimeException('Restore name conflict'); }
		$directory = $trash . DIRECTORY_SEPARATOR . $id;
		$payload = $directory . DIRECTORY_SEPARATOR . 'image.bin';
		// Exclusive hard-link creation is atomic and refuses an occupied target.
		// A failed/unsupported link leaves the archived original untouched.
		if (!@link($payload, $target)) { throw new RuntimeException('Cannot restore image without overwrite'); }
		if (!@unlink($payload)) { return false; }
		@unlink($directory . DIRECTORY_SEPARATOR . 'record.json');
		@rmdir($directory);
		return true;
	}


	private function trashAuditBatch(array $batch): array {
		$remaining=$batch; $blocked=array(); $ambiguous=array(); $cursor=array(); $seen=array(); $incomplete=false;
		$deadline=microtime(true)+18;
		// Reuse plans only within this single server-owned repeat audit.
		// Never trust browser results or a cache from an earlier request.
		$plans=array();
		while ($remaining) {
			if (microtime(true)>$deadline || count($seen)>=4096) { $incomplete=true; break; }
			try { $page=$this->referenceScanResult($remaining,0,$cursor,$plans); }
			catch (\Throwable $e) { $incomplete=true; break; }
			foreach ($page['matched'] as $path) { $blocked[$path]='used'; unset($remaining[$path]); }
			foreach ($page['ambiguous'] as $path) $ambiguous[$path]=true;
			if ($page['issues'] || $page['skipped']) $incomplete=true;
			if (!$remaining || $page['next']===null) break;
			$cursor=$page['next']; $key=serialize($cursor);
			if (isset($seen[$key])) { $incomplete=true; break; }
			$seen[$key]=true;
		}
		if ($remaining && !$incomplete) {
			try {
				clearstatcache(true);
				if (isset($plans['column_signature']) && !hash_equals($plans['column_signature'], hash('sha256', serialize($this->referenceColumnPlan())))) $incomplete=true;
				if (isset($plans['source_signature'])) {
					list($currentSources, $currentIssues)=$this->referenceSourcePlan();
					if ($currentIssues || !hash_equals($plans['source_signature'],hash('sha256',serialize($currentSources)))) $incomplete=true;
				}
			} catch (\Throwable $e) { $incomplete=true; }
		}
		foreach ($remaining as $path=>$absolute) {
			if (isset($ambiguous[$path])) $blocked[$path]='ambiguous';
			elseif ($incomplete) $blocked[$path]='incomplete';
		}
		return $blocked;
	}

	private function trashPutBatch(string $trash, string $root, array $raw): array {
		if (!$raw || count($raw)>20) throw new RuntimeException('Invalid trash batch');
		$batch=array(); $snapshots=array(); $results=array();
		foreach ($raw as $value) {
			if (!is_string($value)) throw new RuntimeException('Invalid image path');
			$path=html_entity_decode($value,ENT_QUOTES,'UTF-8');
			if (isset($batch[$path]) || isset($results[$path])) continue;
			$absolute=$this->resolveCatalogEntry($path,$root);
			clearstatcache(true,$absolute ?: DIR_IMAGE);
			$stat=$absolute ? @stat($absolute) : false;
			if (!$stat || !in_array(strtolower(pathinfo($path,PATHINFO_EXTENSION)),array('jpg','jpeg','png','gif','webp','avif','svg'),true)) {
				$results[$path]=array('path'=>$path,'status'=>'invalid'); continue;
			}
			$batch[$path]=$absolute; $snapshots[$path]=array_intersect_key($stat,array_flip(array('dev','ino','size','mtime','ctime')));
		}
		$blocked=$this->trashAuditBatch($batch);
		foreach ($batch as $path=>$absolute) {
			$result=array('path'=>$path,'status'=>$blocked[$path] ?? 'failed');
			if (!isset($blocked[$path])) {
				clearstatcache(true,$absolute); $stat=@stat($absolute);
				if (!$stat || $this->resolveCatalogEntry($path,$root)!==$absolute || array_intersect_key($stat,$snapshots[$path])!==$snapshots[$path]) $result['status']='changed';
				else {
					try { $result['id']=$this->trashPut($trash,$root,$path); $result['status']='moved'; }
					catch (\Throwable $e) { $this->log->write('Image trash move: ' . $e->getMessage()); }
				}
			}
			$results[$path]=$result;
		}
		return array_values($results);
	}

	// On-demand raster preview; never expose storage paths or serve original SVG.
	// A failed preview is non-destructive and the UI retains a file icon.
	public function scanThumbnail(): void {
		$this->response->addHeader('Cache-Control: no-store, private');
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->addHeader('Referrer-Policy: no-referrer');
		try {
			if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'GET' || !$this->user->hasPermission('access','common/filemanager')) throw new RuntimeException('Preview unavailable');
			$id=$this->request->get['id'] ?? null;
			$path=$this->request->get['path'] ?? null;
			if (is_string($id) && $path===null) {
				if (!$this->user->hasPermission('modify','common/filemanager')) throw new RuntimeException('Preview unavailable');
				$trash=$this->imageTrashRoot();
				if (!$this->trashRecord($trash,$id)) throw new RuntimeException('Preview unavailable');
				$source=$trash . DIRECTORY_SEPARATOR . $id . DIRECTORY_SEPARATOR . 'image.bin';
			} elseif (is_string($path) && $id===null) {
				$root=realpath(DIR_IMAGE . 'catalog');
				if (!$root || is_link(DIR_IMAGE . 'catalog') || !in_array(strtolower(pathinfo($path,PATHINFO_EXTENSION)),array('jpg','jpeg','png','gif','webp','avif'),true)) throw new RuntimeException('Preview unavailable');
				$source=$this->resolveCatalogEntry($path,$root);
				if (!$source) throw new RuntimeException('Preview unavailable');
			} else throw new RuntimeException('Preview unavailable');
			$size=@filesize($source);
			if ($size===false || $size<1 || $size>16777216 || !function_exists('imagecreatefromstring')) throw new RuntimeException('Preview unavailable');
			$info=@getimagesize($source);
			if (!$info || !in_array($info['mime'],array('image/jpeg','image/png','image/gif','image/webp','image/avif'),true) || $info[0]<1 || $info[1]<1 || $info[0]*$info[1]>8000000) throw new RuntimeException('Preview unavailable');
			$bytes=@file_get_contents($source,false,null,0,16777217);
			if ($bytes===false || strlen($bytes)!==$size) throw new RuntimeException('Preview unavailable');
			$image=@imagecreatefromstring($bytes);
			if (!$image) throw new RuntimeException('Preview unavailable');
			$ratio=min(1,64/$info[0],64/$info[1]);
			$width=max(1,(int)round($info[0]*$ratio)); $height=max(1,(int)round($info[1]*$ratio));
			$thumb=imagecreatetruecolor($width,$height);
			if (!$thumb) throw new RuntimeException('Preview unavailable');
			imagefill($thumb,0,0,imagecolorallocate($thumb,255,255,255));
			if (!imagecopyresampled($thumb,$image,0,0,0,0,$width,$height,$info[0],$info[1])) throw new RuntimeException('Preview unavailable');
			ob_start();
			try { $written=imagejpeg($thumb,null,80); } finally { $output=ob_get_clean(); }
			if (!$written || !is_string($output) || $output==='') throw new RuntimeException('Preview unavailable');
			$this->response->addHeader('Content-Type: image/jpeg');
			$this->response->setOutput($output);
		} catch (\Throwable $e) {
			$this->response->addHeader('HTTP/1.1 404 Not Found');
			$this->response->addHeader('Content-Type: text/plain');
			$this->response->setOutput('');
		}
	}

	public function trash() {
		$this->load->language('common/filemanager');
		$json = array();
		if (!$this->user->hasPermission('modify', 'common/filemanager') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$lock = null;
			try {
				$trash = $this->imageTrashRoot();
				$root = realpath(DIR_IMAGE . 'catalog');
				if (!$root) { throw new RuntimeException('Image root unavailable'); }
				$lockPath = $trash . DIRECTORY_SEPARATOR . 'operation.lock';
				if (is_link($lockPath)) { throw new RuntimeException('Invalid trash lock'); }
				$lock = @fopen($lockPath, 'c');
				if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { throw new RuntimeException('Trash busy'); }
				$action = $this->request->post['action'] ?? '';
				if ($action === 'list') {
					$items = array();
					$seen = 0;
					$partial = false;
					foreach (new DirectoryIterator($trash) as $entry) {
						if ($entry->isDot()) { continue; }
						if (++$seen > 20000) { $partial = true; break; }
						$id = $entry->getFilename();
						$record = $this->trashRecord($trash, $id);
						if ($record) { $items[] = $record; }
					}
					usort($items, static function ($a, $b) { return ($b['created'] <=> $a['created']) ?: strcmp($a['id'],$b['id']); });
					$page=max(1,(int)($this->request->post['page'] ?? 1));
					$pages=max(1,(int)ceil(count($items)/100)); $page=min($page,$pages);
					$json['items'] = array_slice($items,($page-1)*100,100); $json['page']=$page; $json['pages']=$pages; $json['total']=count($items);
					$json['partial'] = $partial;
				} elseif ($action === 'put' || $action === 'put_batch') {
					$raw = $this->request->post['path'] ?? null;
					if ($action === 'put') $raw=array($raw);
					if (!is_array($raw)) throw new RuntimeException('Invalid image selection');
					$json['results']=$this->trashPutBatch($trash,$root,$raw);
					if ($action === 'put') {
						$result=$json['results'][0];
						if ($result['status']==='moved') { $json['id']=$result['id']; $json['success']=$this->language->get('text_trash_moved'); }
						else { $json['error']=$this->language->get(in_array($result['status'],array('used','ambiguous'),true)?'error_trash_used':($result['status']==='incomplete'?'error_content_audit_incomplete':'error_trash_operation')); }
					}
				} elseif ($action === 'restore') {
					$id = $this->request->post['id'] ?? '';
					if (!is_string($id)) { throw new RuntimeException('Invalid trash ID'); }
					$json['success'] = $this->trashRestore($trash, $root, $id) ? $this->language->get('text_trash_restored') : $this->language->get('text_trash_restore_kept');
				} else { throw new RuntimeException('Invalid trash operation'); }
			} catch (\Throwable $e) {
				$this->log->write('Image trash: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_trash_operation');
			} finally {
				if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
			}
		}
		$this->scanResponse($json);
	}

	public function delete() {
		$this->load->language('common/filemanager');

		$json = array();

		if (!$this->user->hasPermission('modify', 'common/filemanager')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = $this->language->get('error_permission');
		}

		$paths = array();

		if (isset($this->request->post['path'])) {
			$paths = is_array($this->request->post['path']) ? $this->request->post['path'] : array($this->request->post['path']);
		}

		foreach ($paths as &$path) {
			if (!is_string($path)) { $json['error'] = $this->language->get('error_delete'); break; }
			$path = html_entity_decode($path, ENT_QUOTES, 'UTF-8');
			if (strpos($path, chr(92)) !== false || strpos($path, chr(0)) !== false) { $json['error'] = $this->language->get('error_delete'); break; }
		}
		unset($path);
		if (!$json) { $paths = array_values(array_unique($paths)); }
		$root = realpath(DIR_IMAGE . 'catalog');

		if (!$root) {
			$json['error'] = $this->language->get('error_delete');
		}

		if (!$json) {
			foreach ($paths as $path) {
				$path = str_replace('\\', '/', (string)$path);
				$target = DIR_IMAGE . ltrim($path, '/');
				$real = $this->resolveCatalogEntry($path, $root, is_dir($target));

				if (!$real || $real === $root) {
					$json['error'] = $this->language->get('error_delete');
					break;
				}
			}
		}

		// Content/template references and incomplete audits cannot be bypassed
		// by the legacy force confirmation for direct image-column references.
		if (!$json) {
			try {
				if (!$paths || count($paths) > 50) { throw new RuntimeException('Invalid deletion batch'); }
				$audit = $this->contentReferenceAudit($paths);
				if (!$audit['complete']) { $json['error'] = $this->language->get('error_content_audit_incomplete'); }
				elseif ($audit['matched'] || $this->countImageUsage($paths) > 0) { $json['error'] = $this->language->get('error_content_image_used'); }
			} catch (\Throwable $e) {
				$this->log->write('Image deletion content audit: ' . $e->getMessage());
				$json['error'] = $this->language->get('error_content_audit_incomplete');
			}
		}


		if (!$json) {
			foreach ($paths as $path) {
				$target = DIR_IMAGE . ltrim(str_replace('\\', '/', (string)$path), '/');

				if (!$this->deletePath($target, $root)) {
					$json['error'] = $this->language->get('error_delete');
					break;
				}
			}
		}

		if (!$json) {
			$json['success'] = $this->language->get('text_delete');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Number of supported core image-column records that
	 * point at the given files or folders.
	 */
	private function countImageUsage(array $paths) {
		return array_sum(array_column($this->imageUsageGroups($paths), 'total'));
	}

	// Deliberately conservative: bare filenames also protect files mentioned
	// by templates, JSON, HTML and relative URLs. Equal names in different
	// directories can cause false positives, never automatic deletion.
	private function contentReferenceNeedles(string $path): array {
		$name = basename($path);
		if ($name === '' || $name === '.' || $name === '..') { return array(); }
		$isFolder = is_dir(DIR_IMAGE . $path);
		$base = $isFolder ? rtrim($path, '/') . '/' : $name;
		$encoded = $isFolder ? implode('/', array_map('rawurlencode', explode('/', $base))) : rawurlencode($base);
		$json = json_encode($base, JSON_UNESCAPED_SLASHES);
		$variants = array($base, $encoded, str_replace('%20', '+', $encoded), htmlspecialchars($base, ENT_QUOTES, 'UTF-8'), str_replace('/', '\\/', $base));
		// JSON and HTML may encode a literal ampersand, quote or Unicode name.
		$hexJson = json_encode($base, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
		if (is_string($hexJson)) { $variants[] = substr($hexJson, 1, -1); }
		if (function_exists('mb_encode_numericentity')) {
			$variants[] = mb_encode_numericentity($base, array(0x80, 0x10ffff, 0, 0xffffff), 'UTF-8');
			$variants[] = mb_encode_numericentity($base, array(0x80, 0x10ffff, 0, 0xffffff), 'UTF-8', true);
		}
		if (is_string($json)) { $variants[] = substr($json, 1, -1); }
		if ($isFolder) {
			$variants[] = $name . '/';
			$variants[] = $name . '\\/';
		} else {
			// Generated thumbnails may be hardcoded instead of the original.
			$stem = pathinfo($name, PATHINFO_FILENAME) . '-';
			$variants[] = $stem;
			$variants[] = rawurlencode($stem);
			$variants[] = str_replace('%20', '+', rawurlencode($stem));
		}
		return array_values(array_unique(array_filter(array_map('utf8_strtolower', $variants), static function ($value) { return $value !== ''; })));
	}

	private function contentReferenceColumns(): array {
		$map = array(
			'product_description'=>array('description'), 'category_description'=>array('description'),
			'manufacturer_description'=>array('description','description3'), 'information_description'=>array('description'),
			'article_description'=>array('description'), 'blog_category_description'=>array('description'),
			'module'=>array('setting'), 'setting'=>array('value'), 'theme'=>array('code'), 'translation'=>array('value'), 'modification'=>array('xml'),
			'uni_setting'=>array('data'), 'uni_news_story_description'=>array('description'),
			'uni_news_category_description'=>array('description'), 'uni_gallery_description'=>array('description'),
			'uni_gallery_image_description'=>array('link'), 'uni_banner_in_category_description'=>array('description','link'),
			'product_video_gallery_description'=>array('description'),
			'ccp_article_writer_article'=>array('image','description_html','excerpt'),
			'ccp_article_writer_translation'=>array('description_html','excerpt'),
			'product_attribute'=>array('text'), 'review'=>array('images','text','plus','minus','admin_reply'),
			'user'=>array('image'), 'customer'=>array('image','avatar'), 'customer_group_description'=>array('description'),
			'product_video_gallery'=>array('thumbnail','content_url','source_url','embed_url'),
			'codecart_ai_manufacturer_research'=>array('description','description_html','image')
		);
		$rows = $this->db->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('char','varchar','tinytext','text','mediumtext','longtext','json')")->rows;
		$columns = array();
		foreach ($rows as $row) {
			$table = $row['TABLE_NAME']; $column = $row['COLUMN_NAME'];
			if (strpos($table, DB_PREFIX) !== 0 || !preg_match('/^[a-zA-Z0-9_]+$/D', $table) || !preg_match('/^[a-zA-Z0-9_]+$/D', $column)) { continue; }
			$key = substr($table, strlen(DB_PREFIX));
			$known = isset($map[$key]) && in_array($column, $map[$key], true);
			$extra = !preg_match('/^(?:customer|order|user)(?:_|$)/i', $key) && !preg_match('/^(?:meta_|image_(?:prompt|style|provider|model)$)/i', $column) && !preg_match('/(?:^|_)(?:log|logs|queue|history|audit|backup|snapshot|session|cache|trace|rename|vector)(?:_|$)/i', $key) &&
				preg_match('/(?:^|_)(?:image|images|icon|icons|logo|thumbnail|picture|photo|background|watermark|banner|poster|html|description|setting|settings|content_html)(?:_|$)/i', $column);
			if ($known || $extra) { $columns[$table][$column] = $known; }
		}
		return $columns;
	}

	// Return only counts/source labels, never raw setting values or HTML.
	// A bounded audit is not a guarantee about external or dynamically built URLs.
	private function expandContentReferencePaths(array $paths): ?array {
		$expanded = array_fill_keys($paths, true);
		$seen = 0;
		foreach ($paths as $path) {
			$directory = DIR_IMAGE . $path;
			if (!is_dir($directory)) { continue; }
			$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
			foreach ($iterator as $entry) {
				if (++$seen > 5000 || $entry->isLink()) { return null; }
				if (!$entry->isFile()) { continue; }
				// Unknown files must also be protected before deleting a folder.
				$relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($entry->getPathname(), strlen(DIR_IMAGE)));
				$expanded[$relative] = true;
				if (count($expanded) > 50) { return null; }
			}
		}
		return array_keys($expanded);
	}

	private function contentReferenceAudit(array $paths, bool $withDetails = false, bool $reportOnly = false): array {
		if (count($paths) > 50) { throw new RuntimeException('Content audit selection limit'); }
		$paths = $this->expandContentReferencePaths($paths);
		if ($paths === null) { return array('groups'=>array(),'matched'=>array(),'complete'=>false); }
		$needles = array();
		foreach ($paths as $path) { $needles[$path] = $this->contentReferenceNeedles($path); }
		$groups = array(); $matched = array(); $complete = true; $issues = array();
		$columns = $this->contentReferenceColumns();
		// Prioritize known content columns. A large extension schema must not erase the report.
		$primary = array(); $secondary = array();
		foreach ($columns as $table => $fields) {
			foreach ($fields as $column => $known) {
				if ($known) { $primary[] = array($table, $column); }
				else { $secondary[] = array($table, $column); }
			}
		}
		$plan = array_merge($primary, $secondary);
		$limit = $reportOnly ? 512 : 160;
		if (count($plan) > $limit) { $complete = false; $issues['columns'] = true; }
		$deadline = microtime(true) + 12;
		foreach (array_slice($plan, 0, $limit) as list($table, $column)) {
			if (!$needles) { break; }
			if (microtime(true) > $deadline) { $complete = false; $issues['database_time'] = true; break; }
			$expressions = array(); $recordConditions = array(); $names = array_keys($needles);
			$identifier = chr(96) . $column . chr(96);
			foreach (array_values($needles) as $i => $variants) {
				$conditions = array();
				foreach ($variants as $variant) {
					$conditions[] = "LOCATE('" . $this->db->escape($variant) . "', LOWER(" . $identifier . ")) > 0";
				}
				$condition = $conditions ? implode(' OR ', $conditions) : '0';
				$expressions[] = "COALESCE(SUM(CASE WHEN " . $condition . " THEN 1 ELSE 0 END),0) AS r" . $i;
				$recordConditions[] = '(' . $condition . ')';
			}
			try { $row = $this->db->query("SELECT " . implode(',', $expressions) . " FROM " . chr(96) . $table . chr(96))->row; }
			catch (\Throwable $e) {
				if (!$withDetails && !$reportOnly) { throw $e; }
				$complete = false; $issues['database_read'] = true;
				$this->log->write('Image content reference scan incomplete: ' . $table . '.' . $column);
				continue;
			}
			if (count($row) !== count($names)) { $complete = false; $issues['database_read'] = true; break; }
			if (microtime(true) > $deadline) { $complete = false; $issues['database_time'] = true; }
			$total = 0;
			foreach ($names as $i => $path) {
				$count = (int)($row['r' . $i] ?? 0);
				if ($count) { $matched[$path] = true; $total += $count; if ($reportOnly) { unset($needles[$path]); } }
			}
			if ($total) {
				$key = substr($table, strlen(DB_PREFIX));
				$group = array('type'=>$key . '.' . $column,'total'=>$total);
				if ($withDetails && microtime(true) < $deadline) {
					try { $group['records'] = $this->imageUsageRecords($key, $table, implode(' OR ', $recordConditions)); }
					catch (\Throwable $e) { $group['details_unavailable'] = true; $this->log->write('Image content reference details unavailable: ' . $key); }
				}
				$groups[] = $group;
			}
		}
		if ($reportOnly && !$needles) { return array('groups'=>$groups,'matched'=>$matched,'complete'=>$complete,'issues'=>array_keys($issues)); }
		if ($reportOnly) { $deadline = microtime(true) + 8; }
		// Literal file references in installed storefront templates and code,
		// including third-party themes. Never follow symbolic links.
		if (!defined('DIR_CATALOG')) { $complete = false; $issues['sources'] = true; }
		else {
			$seen = 0; $bytes = 0;
			$catalog = rtrim(DIR_CATALOG, '/\\');
			$sources = array(
				'catalog/view' => $catalog . '/view',
				'catalog/controller' => $catalog . '/controller',
				'catalog/model' => $catalog . '/model',
				'catalog/language' => $catalog . '/language'
			);
			if (defined('DIR_MODIFICATION')) {
				$modified = rtrim(DIR_MODIFICATION, '/\\') . '/catalog';
				if (is_dir($modified) || is_link($modified)) { $sources['modification/catalog'] = $modified; }
			}
			foreach ($sources as $label => $base) {
				if (!is_dir($base) || is_link($base)) { $complete = false; $issues['sources'] = true; continue; }
				$iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), static function ($entry) use (&$complete, &$issues) {
					if ($entry->isLink()) { $complete = false; $issues['sources'] = true; return false; }
					return !$entry->isDir() || !in_array($entry->getFilename(), array('vendor','node_modules','.git'), true);
				}));
				foreach ($iterator as $entry) {
					if (++$seen > 12000 || microtime(true) > $deadline) { $complete = false; $issues['source_budget'] = true; break 2; }
					if (!$entry->isFile() || !in_array(strtolower($entry->getExtension()), array('twig','tpl','php','html','htm','css','js','json','xml'), true)) { continue; }
					$length = $entry->getSize();
					if ($length > 8388608 || $bytes + $length > 67108864) { $complete = false; $issues['source_budget'] = true; continue; }
					$bytes += $length;
					$content = @file_get_contents($entry->getPathname());
					if ($content === false) { $complete = false; $issues['sources'] = true; continue; }
					$content = utf8_strtolower($content);
					$total = 0;
					foreach ($needles as $path => $variants) {
						foreach ($variants as $variant) {
							if (strpos($content, $variant) !== false) { $matched[$path] = true; $total++; if ($reportOnly) { unset($needles[$path]); } break; }
						}
					}
					if ($reportOnly && !$needles) { break 2; }
					if ($total) {
						$groups[] = array('type'=>'template: ' . $label . '/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($entry->getPathname(), strlen($base) + 1)), 'total'=>$total);
						if (!$reportOnly && count($groups) >= 300) { $complete = false; $issues['source_budget'] = true; break 2; }
					}
				}
			}
			// Standalone HTML pages in the web root may bypass the CMS.
			foreach (new DirectoryIterator(dirname($catalog)) as $entry) {
				if ($reportOnly && !$needles) { break; }
				if ($entry->isDot() || $entry->isLink() || !$entry->isFile() || !in_array(strtolower($entry->getExtension()), array('html','htm','css'), true)) { continue; }
				$length = $entry->getSize();
				if (++$seen > 12000 || microtime(true) > $deadline || $length > 8388608 || $bytes + $length > 67108864) { $complete = false; $issues['source_budget'] = true; break; }
				$bytes += $length;
				$content = @file_get_contents($entry->getPathname());
				if ($content === false) { $complete = false; $issues['sources'] = true; continue; }
				$content = utf8_strtolower($content);
				$total = 0;
				foreach ($needles as $path => $variants) {
					foreach ($variants as $variant) {
						if (strpos($content, $variant) !== false) { $matched[$path] = true; $total++; if ($reportOnly) { unset($needles[$path]); } break; }
					}
				}
				if ($total) { $groups[] = array('type'=>'html: ' . $entry->getFilename(),'total'=>$total); }
			}
		}
		return array('groups'=>$groups,'matched'=>$matched,'complete'=>$complete,'issues'=>array_keys($issues));
	}

	private function imageUsageGroups(array $paths, bool $withDetails = false): array {
		$conditions = array();

		foreach ($paths as $path) {
			$path = trim(str_replace('\\', '/', (string)$path), '/');

			if ($path === '') {
				continue;
			}

			$variants = array($path);
			if ($withDetails) {
				$encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
				$variants = array($path, $encoded, 'image/' . $path, '/image/' . $path, 'image/' . $encoded, '/image/' . $encoded);
				foreach (array('HTTP_CATALOG', 'HTTPS_CATALOG') as $constant) {
					if (defined($constant)) {
						$base = rtrim((string)constant($constant), '/') . '/image/';
						$variants[] = $base . $path;
						$variants[] = $base . $encoded;
					}
				}
				$variants = array_unique($variants);
			}
			foreach ($variants as $variant) {
				$like = str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $variant);
				$conditions[] = "`image` = '" . $this->db->escape($variant) . "' OR `image` LIKE '" . $this->db->escape($like . '/%') . "' ESCAPE '!'";
			}
		}

		if (!$conditions) { return array(); }
		$where = implode(' OR ', $conditions);
		$groups = array();
		foreach ($this->imageReferenceTables() as $table => $engine) {
			$query = $this->db->query("SELECT COUNT(*) AS total FROM " . chr(96) . $table . chr(96) . " WHERE " . $where);
			$total = (int)$query->row['total'];
			if ($total < 1) { continue; }
			$key = substr($table, strlen(DB_PREFIX));
			$group = array('type' => $key, 'total' => $total);
			if ($withDetails) {
				try {
					$group['records'] = $this->imageUsageRecords($key, $table, $where);
				} catch (\Throwable $e) {
					$this->log->write('Image usage details unavailable: ' . $key . ': ' . $e->getMessage());
					$group['details_unavailable'] = true;
				}
			}
			$groups[] = $group;
		}
		return $groups;
	}

	// Resolve a small sample of known references to actual admin records.
	// All SQL identifiers/routes originate in this fixed map, never from input.
	private function imageUsageRecords(string $key, string $table, string $where): array {
		$map = array(
			'product' => array('product_id','catalog/product','product_description',true),
			'product_image' => array('product_id','catalog/product','product_description',true),
			'product_description' => array('product_id','catalog/product','product_description',true),
			'category_description' => array('category_id','catalog/category','category_description',true),
			'information_description' => array('information_id','catalog/information','information_description',true,'title'),
			'blog_category_description' => array('blog_category_id','blog/category','blog_category_description',true),
			'article_description' => array('article_id','blog/article','article_description',true),
			'category' => array('category_id','catalog/category','category_description',true),
			'manufacturer' => array('manufacturer_id','catalog/manufacturer','manufacturer',false),
			'banner_image' => array('banner_id','design/banner','banner',false),
			'blog_category' => array('blog_category_id','blog/category','blog_category_description',true),
			'article' => array('article_id','blog/article','article_description',true),
			'article_image' => array('article_id','blog/article','article_description',true),
			'uni_news_story' => array('news_id','extension/module/uni_news','uni_news_story_description',true),
			'uni_news_category' => array('category_id','extension/module/uni_news','uni_news_category_description',true)
		);
		if (!isset($map[$key]) || $table !== DB_PREFIX . $key) { return array(); }
		list($id, $route, $nameTable, $translated) = $map[$key];
		if (!$this->user->hasPermission('access', $route)) { return array(); }
		$quote = static function (string $identifier): string { return chr(96) . $identifier . chr(96); };
		$idColumn = $quote($id);
		$language = $translated ? ' AND n.language_id = ' . (int)$this->config->get('config_language_id') : '';
		$nameColumn = $quote($map[$key][4] ?? 'name');
		$query = $this->db->query("SELECT p.record_id, n." . $nameColumn . " AS name FROM (SELECT DISTINCT " . $idColumn . " AS record_id FROM " . $quote($table) . " WHERE " . $where . " ORDER BY " . $idColumn . " LIMIT 20) p LEFT JOIN " . $quote(DB_PREFIX . $nameTable) . " n ON n." . $idColumn . " = p.record_id" . $language . " ORDER BY p.record_id LIMIT 20");
		$records = array();
		foreach ($query->rows as $row) {
			$recordId = (int)$row['record_id'];
			if ($recordId < 1) { continue; }
			$records[] = array(
				'id' => $recordId,
				'name' => (string)($row['name'] ?? ''),
				'href' => html_entity_decode($this->url->link($route . ($key === 'uni_news_story' ? '/editNews' : ($key === 'uni_news_category' ? '/editCategory' : '/edit')), 'user_token=' . $this->session->data['user_token'] . '&' . $id . '=' . $recordId, true), ENT_QUOTES, 'UTF-8')
			);
		}
		return $records;
	}

	private function isPathInside($path, $root) {
		$path = rtrim(str_replace('\\', '/', $path), '/');
		$root = rtrim(str_replace('\\', '/', $root), '/');

		return strpos($path . '/', $root . '/') === 0;
	}

	private function deletePath($path, $root) {
		if (is_link($path)) {
			return $this->safeUnlink($path);
		}

		$real = realpath($path);

		if (!$real || $real === $root || !$this->isPathInside($real, $root)) {
			return false;
		}

		if (is_file($real)) {
			return $this->safeUnlink($real);
		}

		if (!is_dir($real)) {
			return false;
		}

		$items = scandir($real);

		if ($items === false) {
			return false;
		}

		foreach ($items as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}

			$child = $real . DIRECTORY_SEPARATOR . $item;

			if (is_link($child)) {
				if (!$this->safeUnlink($child)) {
					return false;
				}
			} elseif (!$this->deletePath($child, $root)) {
				return false;
			}
		}

		return $this->safeRmdir($real);
	}

	private function safeTouch($path) {
		if (is_file($path)) {
			return true;
		}

		$error = '';
		set_error_handler(function($severity, $message) use (&$error) {
			$error = $message;
			return true;
		});

		try {
			$result = touch($path);
		} finally {
			restore_error_handler();
		}

		if (!$result && $error) {
			$this->log->write('File Manager touch failed: ' . $error);
		}

		return $result;
	}

	private function safeUnlink($path) {
		$error = '';
		set_error_handler(function($severity, $message) use (&$error) {
			$error = $message;
			return true;
		});

		try {
			$result = unlink($path);
		} finally {
			restore_error_handler();
		}

		if (!$result && $error) {
			$this->log->write('File Manager unlink failed for ' . $path . ': ' . $error);
		}

		return $result;
	}

	private function safeRmdir($path) {
		$error = '';
		set_error_handler(function($severity, $message) use (&$error) {
			$error = $message;
			return true;
		});

		try {
			$result = rmdir($path);
		} finally {
			restore_error_handler();
		}

		if (!$result && $error) {
			$this->log->write('File Manager rmdir failed for ' . $path . ': ' . $error);
		}

		return $result;
	}

}

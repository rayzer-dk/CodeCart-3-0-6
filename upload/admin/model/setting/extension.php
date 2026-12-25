<?php
class ModelSettingExtension extends Model {	
	/**
	 * Read the status used by the extension itself for the admin listing.
	 * An explicit zero must not be overridden by a different namespace.
	 */
	public function getDisplayStatus($type, $code, $store_id = 0): ?bool {
		$key = $type . '_' . $code . '_status';

		// Only verified legacy settings, used by the extension's own runtime.
		// The hub's standard payment key is intentionally OFF because individual
		// checkout payment adapters have separate statuses.
		$legacy_keys = array(
			'feed/codecart_sitemap_pro' => 'module_codecart_sitemap_pro_status',
			'module/abandoned_cart_pro' => 'abandoned_cart_pro_status',
			'module/autoseotitle' => 'autoseotitle_enable',
			'module/extension_cleanup_pro' => 'extension_cleanup_pro_status',
			'module/product_currency_input_pro' => 'product_currency_input_pro_status',
			'module/smsfly' => 'sfconfig_status',
			'payment/payment_pro_hub' => 'payment_pro_hub_status'
		);
		$key = $legacy_keys[$type . '/' . $code] ?? $key;

		if ((int)$store_id === 0) {
			$value = $this->config->get($key);
		} else {
			$this->load->model('setting/setting');
			$value = $this->model_setting_setting->getSettingValue($key, $store_id);
		}

		return $value === null ? null : (bool)$value;
	}

	public function getInstalled($type) {
		$extension_data = array();

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "extension` WHERE `type` = '" . $this->db->escape($type) . "' ORDER BY `code`");

		foreach ($query->rows as $result) {
			$extension_data[] = $result['code'];
		}

		return $extension_data;
	}

	/**
	 * Recorded installation timestamps, keyed by extension code.
	 * No date is backfilled for extensions installed before tracking started.
	 */
	public function getInstallDates($type) {
		$prefix = 'installed_at_' . $type . '_';
		$dates = array();
		$query = $this->db->query("SELECT `key`, `value` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = 0 AND `code` = 'codecart_extension_install'");

		foreach ($query->rows as $row) {
			if (strpos($row['key'], $prefix) !== 0) {
				continue;
			}

			$code = substr($row['key'], strlen($prefix));
			$dates[$code] = $row['value'];
		}

		return $dates;
	}


	/**
	 * Upload date of the last ZIP installer package containing this extension's
	 * actual controller file. Do not infer a date from file mtime or ZIP names.
	 * Returns no date for built-in/FTP modules or packages without a matching
	 * installer path record. Works with the existing OpenCart 3 schema.
	 *
	 * @param string $type Known extension type
	 * @return array Code => upload timestamp
	 */
	public function getUploadDates($type) {
		$allowed = array('advertise', 'analytics', 'captcha', 'currency', 'dashboard', 'feed', 'fraud', 'menu', 'module', 'payment', 'report', 'shipping', 'theme', 'total');
		if (!in_array($type, $allowed, true)) {
			return array();
		}

		$prefixes = array('admin/controller/extension/' . $type . '/');
		if ($type === 'module') {
			$prefixes[] = 'admin/controller/module/';
		}

		$clauses = array();
		foreach ($prefixes as $prefix) {
			$clauses[] = "ep.`path` LIKE '" . $this->db->escape($prefix . '%') . "'";
		}

		$sql = "SELECT ep.`path`, ei.`date_added` FROM `" . DB_PREFIX . "extension_path` ep "
			. "INNER JOIN `" . DB_PREFIX . "extension_install` ei ON ei.`extension_install_id` = ep.`extension_install_id` "
			. "WHERE (" . implode(' OR ', $clauses) . ") "
			. "ORDER BY ei.`date_added` DESC, ei.`extension_install_id` DESC";
		$query = $this->db->query($sql);
		$dates = array();

		foreach ($query->rows as $row) {
			$path = str_replace('\\', '/', $row['path']);
			foreach ($prefixes as $prefix) {
				if (strpos($path, $prefix) !== 0) {
					continue;
				}
				$filename = substr($path, strlen($prefix));
				// Map only direct extension controller files, not helper classes.
				if (strpos($filename, '/') === false && preg_match('/^([a-zA-Z0-9_]+)\.php$/D', $filename, $matches)) {
					$code = $matches[1];
					if (!isset($dates[$code])) {
						$dates[$code] = $row['date_added'];
					}
				}
				break;
			}
		}

		return $dates;
	}

	public function install($type, $code) {
		$extensions = $this->getInstalled($type);

		if (!in_array($code, $extensions)) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "extension` SET `type` = '" . $this->db->escape($type) . "', `code` = '" . $this->db->escape($code) . "'");

			// Installation dates are tracked only for new installations. Existing
			// extensions cannot be assigned a trustworthy historical date.
			$key = 'installed_at_' . $type . '_' . $code;
			$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = 0 AND `code` = 'codecart_extension_install' AND `key` = '" . $this->db->escape($key) . "'");
			$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = 0, `code` = 'codecart_extension_install', `key` = '" . $this->db->escape($key) . "', `value` = NOW(), `serialized` = 0");
		}
	}


	/**
	 * Refresh the existing installation date only for extensions already
	 * registered and successfully updated by the package installer.
	 */
	public function refreshInstalledDatesFromPackage($extension_install_id) {
		// Uploading a replacement package does not change the original install date.
		return;
	}

	public function uninstall($type, $code) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "extension` WHERE `type` = '" . $this->db->escape($type) . "' AND `code` = '" . $this->db->escape($code) . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `code` = '" . $this->db->escape($type . '_' . $code) . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = 0 AND `code` = 'codecart_extension_install' AND `key` = '" . $this->db->escape('installed_at_' . $type . '_' . $code) . "'");
	}	

	public function addExtensionInstall($filename, $extension_download_id = 0) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "extension_install` SET `filename` = '" . $this->db->escape($filename) . "', `extension_download_id` = '" . (int)$extension_download_id . "', `date_added` = NOW()");
	
		return $this->db->getLastId();
	}
	
	public function deleteExtensionInstall($extension_install_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "extension_install` WHERE `extension_install_id` = '" . (int)$extension_install_id . "'");
	}

    /** Literal substring search across the complete installation history. */
    private function installHistoryWhere(string $filename, array $archived, bool $includeArchived): string {
        $parts = array();
        if ($filename !== '') {
            $needle = $this->db->escape($filename);
            $parts[] = "(LOCATE('" . $needle . "', i.filename) > 0 OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . "modification` m WHERE m.extension_install_id = i.extension_install_id AND (LOCATE('" . $needle . "', m.name) > 0 OR LOCATE('" . $needle . "', m.code) > 0 OR LOCATE('" . $needle . "', m.version) > 0)))";
        }
        $archived = array_values(array_unique(array_filter(array_map('intval', $archived), function ($id) { return $id > 0; })));
        if (!$includeArchived && $archived) {
            // A previously archived XML-only version can become the current modification again.
            $parts[] = "(i.extension_install_id NOT IN (" . implode(',', $archived) . ") OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . "modification` a WHERE a.extension_install_id = i.extension_install_id AND a.status = 1))";
        }
        return $parts ? " WHERE " . implode(" AND ", $parts) : "";
    }

    public function getExtensionInstalls($start = 0, $limit = 10, string $filename = '', array $archived = array(), bool $includeArchived = false, string $sort = 'date_added', string $order = 'DESC') {
        $start = max(0, (int)$start);
        $limit = (int)$limit;
        if ($limit < 1) { $limit = 10; }
        $column = $sort === 'filename' ? 'i.filename' : 'i.date_added';
        $direction = $order === 'ASC' ? 'ASC' : 'DESC';
        $query = $this->db->query("SELECT i.* FROM `" . DB_PREFIX . "extension_install` i" . $this->installHistoryWhere($filename, $archived, $includeArchived) . " ORDER BY " . $column . " " . $direction . ", i.extension_install_id " . $direction . " LIMIT " . $start . "," . $limit);
        return $query->rows;
    }

    /** Fetch ownership and OCMOD state only for the visible page, without hashing files. */
    public function getExtensionInstallHistoryInfo(array $ids): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) { return $id > 0; })));
        if (!$ids) { return array(); }
        $result = array_fill_keys($ids, array('paths' => 0, 'modifications' => 0, 'enabled' => 0, 'shared_newer' => false, 'shared_older' => false));
        $in = implode(',', $ids);
        foreach ($this->db->query("SELECT extension_install_id, COUNT(*) AS total FROM `" . DB_PREFIX . "extension_path` WHERE extension_install_id IN (" . $in . ") GROUP BY extension_install_id")->rows as $row) {
            $result[(int)$row['extension_install_id']]['paths'] = (int)$row['total'];
        }
        foreach ($this->db->query("SELECT extension_install_id, COUNT(*) AS total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS enabled FROM `" . DB_PREFIX . "modification` WHERE extension_install_id IN (" . $in . ") GROUP BY extension_install_id")->rows as $row) {
            $result[(int)$row['extension_install_id']]['modifications'] = (int)$row['total'];
            $result[(int)$row['extension_install_id']]['enabled'] = (int)$row['enabled'];
        }
        // A self-join on extension_path.path makes large legacy packages (thousands of
        // paths and no path index) extremely slow. Aggregate owner ranges once per
        // path instead; select only the requested owners from each shared group.
        // Small batches bound GROUP_CONCAT below common server limits. If an
        // unusually low limit truncates a result, fall back to a safe one-owner
        // aggregate instead of trusting an incomplete ownership list.
        foreach (array_chunk($ids, 40) as $batch) {
            $visible = implode(',', $batch);
            $ownerExpr = "CASE WHEN p.extension_install_id IN (" . $visible . ") THEN p.extension_install_id END";
            $groups = $this->db->query("SELECT MIN(p.extension_install_id) AS oldest, MAX(p.extension_install_id) AS newest, GROUP_CONCAT(DISTINCT " . $ownerExpr . ") AS visible_ids, COUNT(DISTINCT " . $ownerExpr . ") AS visible_count, SUM(DISTINCT " . $ownerExpr . ") AS visible_sum FROM `" . DB_PREFIX . "extension_path` p INNER JOIN `" . DB_PREFIX . "extension_install` i ON i.extension_install_id = p.extension_install_id GROUP BY p.path HAVING MIN(p.extension_install_id) <> MAX(p.extension_install_id) AND visible_count > 0")->rows;
            $fallback = false;
            foreach ($groups as $group) {
                $owners = array_values(array_unique(array_filter(explode(',', (string)$group['visible_ids']), static function ($value) {
                    return ctype_digit($value) && (int)$value > 0;
                })));
                if (count($owners) !== (int)$group['visible_count'] || array_sum(array_map('intval', $owners)) !== (int)$group['visible_sum']) { $fallback = true; break; }
                foreach ($owners as $owner) {
                    $id = (int)$owner;
                    if (!in_array($id, $batch, true)) { $fallback = true; break 2; }
                    $result[$id]['shared_newer'] = $result[$id]['shared_newer'] || (int)$group['newest'] > $id;
                    $result[$id]['shared_older'] = $result[$id]['shared_older'] || (int)$group['oldest'] < $id;
                }
            }
            if ($fallback) {
                foreach ($batch as $id) {
                    $state = $this->db->query("SELECT MIN(owners.oldest) AS oldest, MAX(owners.newest) AS newest FROM (SELECT MIN(p.extension_install_id) AS oldest, MAX(p.extension_install_id) AS newest FROM `" . DB_PREFIX . "extension_path` p INNER JOIN `" . DB_PREFIX . "extension_install` i ON i.extension_install_id = p.extension_install_id GROUP BY p.path HAVING MAX(CASE WHEN p.extension_install_id = " . $id . " THEN 1 ELSE 0 END) = 1) owners")->row;
                    $result[$id]['shared_newer'] = isset($state['newest']) && (int)$state['newest'] > $id;
                    $result[$id]['shared_older'] = isset($state['oldest']) && (int)$state['oldest'] < $id;
                }
            }
        }
        return $result;
    }

    public function getExistingExtensionInstallIds(array $ids): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) { return $id > 0; })));
        if (!$ids) { return array(); }
        return array_map('intval', array_column($this->db->query("SELECT extension_install_id FROM `" . DB_PREFIX . "extension_install` WHERE extension_install_id IN (" . implode(',', $ids) . ")")->rows, 'extension_install_id'));
    }

    public function deleteEmptyExtensionInstall(int $id): void {
        $this->db->query("DELETE FROM `" . DB_PREFIX . "extension_install` WHERE extension_install_id = " . $id . " AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "extension_path` p WHERE p.extension_install_id = " . $id . ") AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "modification` m WHERE m.extension_install_id = " . $id . ")");
    }

	public function getExtensionInstallByExtensionDownloadId($extension_download_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "extension_install` WHERE `extension_download_id` = '" . (int)$extension_download_id . "'");

		return $query->row;
	}
		
    public function getTotalExtensionInstalls(string $filename = '', array $archived = array(), bool $includeArchived = false) {
        $query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "extension_install` i" . $this->installHistoryWhere($filename, $archived, $includeArchived));
        return $query->row['total'];
    }

	public function addExtensionPath($extension_install_id, $path) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "extension_path` SET `extension_install_id` = '" . (int)$extension_install_id . "', `path` = '" . $this->db->escape($path) . "', `date_added` = NOW()");
	}
		
	public function deleteExtensionPath($extension_path_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "extension_path` WHERE `extension_path_id` = '" . (int)$extension_path_id . "'");
	}
	
	public function getExtensionPathsByExtensionInstallId($extension_install_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "extension_path` WHERE `extension_install_id` = '" . (int)$extension_install_id . "' ORDER BY `date_added` ASC");

		return $query->rows;
	}
}
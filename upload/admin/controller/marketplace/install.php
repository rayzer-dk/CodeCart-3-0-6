<?php
class ControllerMarketplaceInstall extends Controller {
	public function install() {
		$this->load->language('marketplace/install');

		$json = array();
			
		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = $this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}
			
		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}

		// Make sure the file name is stored in the session.
		if (!isset($this->session->data['install'])) {
			$json['error'] = $this->language->get('error_file');
		} elseif (!is_file(DIR_UPLOAD . $this->session->data['install'] . '.tmp')) {
			$json['error'] = $this->language->get('error_file');
		}

		if (!$json) {
			$json['text'] = $this->language->get('text_unzip');

			$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/unzip', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id, true));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function unzip() {
		$this->load->language('marketplace/install');

		$json = array();

		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = $this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}
		
		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->session->data['install'])) {
			$json['error'] = $this->language->get('error_file');
		} elseif (!is_file(DIR_UPLOAD . $this->session->data['install'] . '.tmp')) {
			$json['error'] = $this->language->get('error_file');
		}
		
		// Sanitize the filename
		if (!$json) {
			$file = DIR_UPLOAD . $this->session->data['install'] . '.tmp';
					
			// Unzip the files
			$zip = new ZipArchive();

			if ($zip->open($file) === true) {
                $target = DIR_UPLOAD . 'tmp-' . $this->session->data['install'];
                try {
                    $this->safeExtractZip($zip, $target);
                    $scan = \CodeCart\Core\UploadGuard::scanExtractedExtension($target);
                    if (!$scan['ok']) {
                        throw new \RuntimeException(isset($scan['message']) ? $scan['message'] : 'Extension security scan failed.');
                    }
                } catch (\Throwable $e) {
                    $json['error'] = $this->language->get('error_unsafe_archive');
                    if ($this->config->get('error_log')) { $this->log->write('Extension installer rejected archive: ' . $e->getMessage()); }
                }
				$zip->close();
			} else {
				$json['error'] = $this->language->get('error_unzip');
			}

			// Remove Zip
			unlink($file);

            if (!$json) {
                $json['text'] = $this->language->get('text_move');
                $json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/preflight', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id, true));
            }
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function preflight() {
		$this->withInstallerLock('preflightLocked');
	}

	private function preflightLocked() {
		$this->load->language('marketplace/install');
		$json = array();
		$extension_install_id = isset($this->request->get['extension_install_id']) ? (int)$this->request->get['extension_install_id'] : 0;

		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}
		if ($extension_install_id < 1 || !isset($this->session->data['install'])) {
			$json['error'] = $this->language->get('error_directory');
		}
		$directory = isset($this->session->data['install']) ? DIR_UPLOAD . 'tmp-' . $this->session->data['install'] . '/' : '';
		if (!$json && !is_dir($directory)) {
			$json['error'] = $this->language->get('error_directory');
		}

		if (!$json) {
			try {
				$operations = $this->collectInstallOperations($directory);
				$conflicts = array();
				foreach ($operations as $operation) {
					if (is_file($operation['destination'])) {
						$conflicts[] = $operation['logical'];
					}
				}

				$confirmed = !empty($this->request->get['confirm_overwrite']);
				if ($conflicts && !$confirmed) {
					$preview = array_slice($conflicts, 0, 20);
					$message = sprintf($this->language->get('text_conflict_preview'), count($conflicts)) . "\n\n" . implode("\n", $preview);
					if (count($conflicts) > count($preview)) {
						$message .= "\n" . sprintf($this->language->get('text_conflict_more'), count($conflicts) - count($preview));
					}
					$json['confirm'] = $message;
					$json['text'] = sprintf($this->language->get('text_preflight_conflicts'), count($operations), count($conflicts));
					$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/preflight', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id . '&confirm_overwrite=1', true));
				} else {
					$journal = new \CodeCart\Core\ExtensionInstallJournal();
					$journal->prepare($extension_install_id, $this->session->data['install'], $operations);
					$json['text'] = $conflicts ? sprintf($this->language->get('text_preflight_backed_up'), count($conflicts)) : $this->language->get('text_preflight_ok');
					$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/move', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id, true));
				}
			} catch (\Throwable $e) {
				$json['error'] = $this->language->get('error_preflight');
				if ($this->config->get('error_log')) { $this->log->write('Extension installer preflight failed: ' . $e->getMessage()); }
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function move() {
		$this->withInstallerLock('moveLocked');
	}

	private function moveLocked() {
		$this->load->language('marketplace/install');
		$json = array();
		$extension_install_id = isset($this->request->get['extension_install_id']) ? (int)$this->request->get['extension_install_id'] : 0;

		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}
		if ($extension_install_id < 1 || !isset($this->session->data['install'])) {
			$json['error'] = $this->language->get('error_directory');
		}
		$directory = isset($this->session->data['install']) ? DIR_UPLOAD . 'tmp-' . $this->session->data['install'] . '/' : '';
		if (!$json && !is_dir($directory)) {
			$json['error'] = $this->language->get('error_directory');
		}

		if (!$json) {
			$journal = new \CodeCart\Core\ExtensionInstallJournal();
			if (!$journal->has($extension_install_id)) {
				$json['error'] = $this->language->get('error_preflight_required');
			} else {
				try {
					$operations = $this->collectInstallOperations($directory);
					$this->load->model('setting/extension');
					foreach ($operations as $operation) {
						$journal->applyFile($extension_install_id, $operation['logical'], $operation['source'], $operation['destination']);
						$this->model_setting_extension->addExtensionPath($extension_install_id, $operation['logical']);
					}
					$json['text'] = $this->language->get('text_xml');
					$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/xml', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id, true));
				} catch (\Throwable $e) {
					$rollback_complete = false;
					try {
						$rollback = $journal->rollback($extension_install_id);
						$rollback_complete = empty($rollback['skipped']);
					} catch (\Throwable $rollbackError) {
						if ($this->config->get('error_log')) { $this->log->write('Extension installer rollback failed: ' . $rollbackError->getMessage()); }
					}
					if ($rollback_complete) { $this->cleanupFailedInstall($extension_install_id); }
					$json['error'] = $rollback_complete ? $this->language->get('error_move') : $this->language->get('error_rollback_incomplete');
					if ($this->config->get('error_log')) { $this->log->write('Extension installer move failed: ' . $e->getMessage()); }
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function xml() {
		$this->withInstallerLock('xmlLocked');
	}

	private function xmlLocked() {
		$this->load->language('marketplace/install');
		$json = array();
		$extension_install_id = isset($this->request->get['extension_install_id']) ? (int)$this->request->get['extension_install_id'] : 0;

		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}
		if (!class_exists('DOMDocument')) {
			$json['error'] = $this->language->get('error_dom_extension');
		}
		if (!isset($this->session->data['install']) || !is_dir(DIR_UPLOAD . 'tmp-' . $this->session->data['install'] . '/')) {
			$json['error'] = $this->language->get('error_directory');
		}

		if (!$json) {
			$file = DIR_UPLOAD . 'tmp-' . $this->session->data['install'] . '/install.xml';
			if (is_file($file)) {
				$this->load->model('setting/modification');
				try {
					$this->model_setting_modification->ensureCompatibilitySchema();
					$xml = file_get_contents($file);
					if ($xml === false || $xml === '') { throw new \RuntimeException('Modification XML cannot be read.'); }
					$dom = new DOMDocument('1.0', 'UTF-8');
					$previous = libxml_use_internal_errors(true);
					$loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
					libxml_clear_errors();
					libxml_use_internal_errors($previous);
					if (!$loaded || strtolower((string)$dom->documentElement->nodeName) !== 'modification') { throw new \RuntimeException('Invalid modification XML.'); }

					$nameNode = $dom->getElementsByTagName('name')->item(0);
					$codeNode = $dom->getElementsByTagName('code')->item(0);
					$authorNode = $dom->getElementsByTagName('author')->item(0);
					$versionNode = $dom->getElementsByTagName('version')->item(0);
					$linkNode = $dom->getElementsByTagName('link')->item(0);
					$code = $codeNode ? trim((string)$codeNode->nodeValue) : '';
					// OpenCart 3 extensions may use legacy OCMOD codes containing spaces or punctuation.
					// The code is a database identifier, not a filesystem path. Reject only empty,
					// oversized or control-character values so existing extensions remain installable.
					if ($code === '' || strlen($code) > 128 || preg_match('/[\x00-\x1F\x7F]/', $code)) {
						throw new \RuntimeException('Invalid modification code.');
					}
					$modification_data = array(
						'extension_install_id' => $extension_install_id,
						'name' => $nameNode ? (string)$nameNode->nodeValue : '',
						'code' => $code,
						'author' => $authorNode ? (string)$authorNode->nodeValue : '',
						'version' => $versionNode ? (string)$versionNode->nodeValue : '',
						'link' => $linkNode ? (string)$linkNode->nodeValue : '',
						'xml' => $xml,
						'status' => 1
					);
					$existing = $this->model_setting_modification->getModificationByCode($code);
					$journal = new \CodeCart\Core\ExtensionInstallJournal();
					if ($existing && (int)(isset($existing['extension_install_id']) ? $existing['extension_install_id'] : 0) !== $extension_install_id) {
						$journal->backupModification($extension_install_id, $existing);
					}
					$this->db->beginTransaction();
					try {
						if ($existing) { $this->model_setting_modification->deleteModification((int)$existing['modification_id']); }
						$this->model_setting_modification->addModification($modification_data);
						$this->db->commit();
					} catch (\Throwable $transactionError) {
						$this->db->rollback();
						throw $transactionError;
					}
				} catch (\Throwable $e) {
					$json['error'] = $this->language->get('error_xml_install');
					// The administrator needs the actual reason; keep it short and HTML-safe in the UI.
					$detail = trim(preg_replace('/[\r\n\t]+/', ' ', (string)$e->getMessage()));
					if ($detail !== '') { $json['detail'] = mb_substr($detail, 0, 1000, 'UTF-8'); }
					if ($this->config->get('error_log')) { $this->log->write('Extension OCMOD install failed: ' . $e->getMessage()); }
				}
			}
		}

		if (!$json) {
			try { (new \CodeCart\Core\ExtensionInstallJournal())->complete($extension_install_id); }
			catch (\Throwable $e) {
				$json['error'] = $this->language->get('error_journal');
				if ($this->config->get('error_log')) { $this->log->write('Extension installer journal completion failed: ' . $e->getMessage()); }
			}
		}

		if ($json && $extension_install_id > 0 && $this->user->hasPermission('modify', 'marketplace/install')) {
			$rollback_complete = false;
			try {
				$rollback = (new \CodeCart\Core\ExtensionInstallJournal())->rollback($extension_install_id);
				$rollback_complete = empty($rollback['skipped']);
			} catch (\Throwable $e) {
				if ($this->config->get('error_log')) { $this->log->write('Extension installer XML rollback failed: ' . $e->getMessage()); }
			}
			if ($rollback_complete) {
				$this->cleanupFailedInstall($extension_install_id);
			} else {
				$json['error'] = $this->language->get('error_rollback_incomplete');
			}
		}

		if (!$json) {
			$json['text'] = $this->language->get('text_remove');
			$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/remove', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id, true));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function remove() {
		$this->load->language('marketplace/install');

		$json = array();
        $extension_install_id = isset($this->request->get['extension_install_id']) ? (int)$this->request->get['extension_install_id'] : 0;

		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->session->data['install'])) {
			$json['error'] = $this->language->get('error_directory');
		}

		if (!$json) {
			// Upload/update is not a new installation: preserve the original date.
			$directory = DIR_UPLOAD . 'tmp-' . $this->session->data['install'] . '/';
			
			if (is_dir($directory)) {
				// Get a list of files ready to upload
				$files = array();
	
				$path = array($directory);
	
				while (count($path) != 0) {
					$next = array_shift($path);
	
					// We have to use scandir function because glob will not pick up dot files.
					foreach (array_diff(scandir($next), array('.', '..')) as $file) {
						$file = $next . '/' . $file;
	
						if (is_dir($file)) {
							$path[] = $file;
						}
	
						$files[] = $file;
					}
				}
	
				rsort($files);
	
				foreach ($files as $file) {
					if (is_file($file)) {
						unlink($file);
					} elseif (is_dir($file)) {
						rmdir($file);
					}
				}
	
				if (is_dir($directory)) {
					rmdir($directory);
				}
			}
			
			$file = DIR_UPLOAD . $this->session->data['install'] . '.tmp';
			
			if (is_file($file)) {
				unlink($file);
			}

            try {
                \CodeCart\Core\OcmodState::markDirty('extension_installed', array('extension_install_id' => $extension_install_id));
            } catch (\Throwable $e) {
                // Advisory state only; a successful extension installation must remain successful.
            }
							
			$json['success'] = $this->language->get('text_success');
		}
		
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

    /** Hide or restore history without changing installed files; remove only empty, independent records. */
    public function historyRecord() {
        $this->load->language('marketplace/install');
        $json = array();
        $id = (int)($this->request->post['extension_install_id'] ?? 0);
        $operation = $this->request->post['operation'] ?? '';
        if (!$this->user->hasPermission('modify', 'marketplace/install') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
            $json['error'] = $this->language->get('error_permission');
        } elseif ($id < 1 || !in_array($operation, array('archive', 'restore', 'remove'), true)) {
            $json['error'] = $this->language->get('error_history_record');
        } else {
            $journal = new \CodeCart\Core\ExtensionInstallJournal();
            $lock = null;
            try {
                $lock = $journal->acquireMutationLock();
                $this->load->model('setting/extension');
                $this->load->model('setting/setting');
                $install = $this->findInstall($id);
                if (!$install) { throw new \RuntimeException($this->language->get('error_history_record')); }
                $settings = $this->model_setting_setting->getSetting(\CodeCart\Core\InstallerHistory::SETTING_CODE, 0);
                $archived = \CodeCart\Core\InstallerHistory::ids($settings[\CodeCart\Core\InstallerHistory::SETTING_KEY] ?? array());
                // Restoring visibility is always safe. All other operations re-check live ownership under the mutation lock.
                if ($operation === 'restore') {
                    $archived = array_values(array_diff($archived, array($id)));
                } else {
                    $info = $this->model_setting_extension->getExtensionInstallHistoryInfo(array($id))[$id];
                    $summary = $journal->has($id) ? $journal->summary($id) : null;
                    $oldRecord = \CodeCart\Core\InstallerHistory::oldRecord($install['date_added']);
                    $pendingUpload = (bool)(glob(DIR_UPLOAD . '*.tmp') || glob(DIR_UPLOAD . 'tmp-*'));
                    $successors = ($operation === 'remove' || empty($info['shared_newer'])) ? $journal->getSuccessorInstallIds($id) : array();
                    $liveSuccessor = (bool)$this->model_setting_extension->getExistingExtensionInstallIds($successors);
                    if ($operation === 'archive') {
                        if (!\CodeCart\Core\InstallerHistory::canArchive($info, $liveSuccessor, $summary, $oldRecord) || ($pendingUpload && !\CodeCart\Core\InstallerHistory::isSuperseded($info, $liveSuccessor))) {
                            throw new \RuntimeException($this->language->get('error_history_archive'));
                        }
                        $archived = \CodeCart\Core\InstallerHistory::ids(array_merge($archived, array($id)));
                    } else {
                        $hasPrevious = $journal->has($id) && (bool)$journal->getPreviousModification($id);
                        if (!\CodeCart\Core\InstallerHistory::canRemoveRecord($info, $summary, (bool)$successors, $hasPrevious, $oldRecord, $pendingUpload)) {
                            throw new \RuntimeException($this->language->get('error_history_remove'));
                        }
                        // Delete a single empty history row only. A conditional SQL guard rechecks absence of live ownership.
                        $this->model_setting_extension->deleteEmptyExtensionInstall($id);
                        if ($this->findInstall($id)) { throw new \RuntimeException($this->language->get('error_history_remove')); }
                        $json['success'] = $this->language->get('text_history_removed');
                        // Do not touch the persistent journal or other settings; stale archived IDs are harmless and filtered on next archive change.
                    }
                }
                if ($operation !== 'remove') {
                    $archived = $this->model_setting_extension->getExistingExtensionInstallIds($archived);
                    $this->model_setting_setting->editSetting(\CodeCart\Core\InstallerHistory::SETTING_CODE, array(\CodeCart\Core\InstallerHistory::SETTING_KEY => $archived), 0);
                    $json['success'] = $this->language->get($operation === 'archive' ? 'text_history_archived' : 'text_history_restored');
                }
                $json['history_only'] = true;
            } catch (\Throwable $e) {
                $json['error'] = $this->language->get('error_history_change');
                $json['detail'] = function_exists('mb_substr') ? mb_substr($e->getMessage(), 0, 1000, 'UTF-8') : substr($e->getMessage(), 0, 1000);
                if ($this->config->get('error_log')) { $this->log->write('Extension history operation failed: #' . $id . ' ' . $operation . ': ' . $e->getMessage()); }
            } finally { if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); } }
        }
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

	public function uninstall() {
		$this->load->language('marketplace/install');
		$json = array();
		$id = (int)($this->request->get['extension_install_id'] ?? 0);
		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$journal = new \CodeCart\Core\ExtensionInstallJournal();
			$lock = null; $snapshot = null; $transaction = false; $committing = false;
			$context = array('extension_install_id' => $id);
			try {
				$lock = $journal->acquireMutationLock();
				$this->load->model('setting/extension');
				$this->load->model('setting/modification');
				$install = $this->findInstall($id);
				if ($id < 1 || !$install) { throw new \RuntimeException('Extension installation not found.'); }
				$context['filename'] = $install['filename'];
				$owned = $this->db->query("SELECT name, version, code FROM `" . DB_PREFIX . "modification` WHERE extension_install_id = " . $id)->rows;
				$previous = $journal->has($id) ? $journal->getPreviousModification($id) : array();
				$context['modifications'] = $owned;
				$context['previous'] = array_intersect_key($previous, array_flip(array('name','version','code','extension_install_id')));
				$paths = $this->model_setting_extension->getExtensionPathsByExtensionInstallId($id);
				$successors = array_filter($journal->getSuccessorInstallIds($id), function ($owner) { return (bool)$this->findInstall($owner); });
				$current = $previous ? $this->model_setting_modification->getModificationByCode((string)$previous['code']) : array();
				if ($current) { $context['current'] = array_intersect_key($current, array_flip(array('name','version','code','extension_install_id'))); }
				$foreign = $current && (int)$current['extension_install_id'] !== $id && (int)$current['extension_install_id'] !== (int)($previous['extension_install_id'] ?? 0);
				$retireInto = 0;
				if (($foreign || $successors) && ($owned || $paths || ($journal->has($id) && $journal->summary($id)['count']))) {
					// The usual A -> B upgrade may safely retire A by rebasing B's backups.
					// Multiple successors, untracked legacy files and incomplete chains fail closed.
					if ($owned || count($successors) !== 1 || !$journal->has($id)) { throw new \RuntimeException('A different installation depends on this file backup. No files were changed.'); }
					$retireInto = (int)reset($successors);
					$successorPrevious = $journal->getPreviousModification($retireInto);
					$active = $this->model_setting_modification->getModificationByCode((string)($successorPrevious['code'] ?? ''));
					$context['previous'] = array_intersect_key($successorPrevious, array_flip(array('name','version','code','extension_install_id')));
					$context['current'] = array_intersect_key($active, array_flip(array('name','version','code','extension_install_id')));
					if (!$active || (int)$active['extension_install_id'] !== $retireInto) { throw new \RuntimeException('Successor is not the active modification. No files were changed.'); }
				}
				// Transactions are meaningful only on transactional tables; never delete files on a legacy MyISAM database.
				$tables = array(DB_PREFIX . 'extension_install', DB_PREFIX . 'extension_path', DB_PREFIX . 'modification');
				$engines = $this->db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('" . implode("','", array_map(array($this->db, 'escape'), $tables)) . "')")->rows;
				if (count($engines) !== count($tables) || array_filter($engines, function ($row) { return strcasecmp((string)$row['ENGINE'], 'InnoDB') !== 0; })) {
					throw new \RuntimeException('Extension uninstall requires InnoDB installation tables.');
				}
				$otherOwners = array();
				$shared = $this->db->query("SELECT DISTINCT t.path, p.extension_install_id FROM `" . DB_PREFIX . "extension_path` t INNER JOIN `" . DB_PREFIX . "extension_path` p ON t.path = p.path INNER JOIN `" . DB_PREFIX . "extension_install` i ON i.extension_install_id = p.extension_install_id WHERE t.extension_install_id = " . $id . " AND p.extension_install_id <> " . $id)->rows;
				foreach ($shared as $row) { $otherOwners[$row['path']][] = (int)$row['extension_install_id']; }
				if ($this->db->beginTransaction() === false) { throw new \RuntimeException('Unable to begin uninstall database transaction.'); }
				$transaction = true;
				foreach ($paths as $path) { if (!$this->isAllowedLogicalPath($path['path'])) { throw new \RuntimeException('Unsafe or unsupported recorded extension path.'); } }
				$snapshot = $retireInto ? $journal->prepareRetirement($id, $retireInto, array_column($paths, 'path'), $otherOwners) : $journal->prepareUninstall($id, array_column($paths, 'path'), $otherOwners);
				$this->model_setting_modification->deleteModificationsByExtensionInstallId($id);
				// An obsolete XML-only install may be removed without touching a successor's active XML.
				if (!$foreign && !$successors) { $this->restorePreviousModification($id); }
				foreach ($paths as $path) { $this->model_setting_extension->deleteExtensionPath((int)$path['extension_path_id']); }
				$this->model_setting_extension->deleteExtensionInstall($id);
				$journal->applyUninstall($snapshot);
				$committing = true;
				if ($this->db->commit() === false) { throw new \RuntimeException('Unable to commit uninstall database transaction.'); }
				$transaction = false; $committing = false;
				$journal->finishUninstall($snapshot); $snapshot = null;
				try { \CodeCart\Core\OcmodState::markDirty('extension_uninstalled', array('extension_install_id' => $id)); } catch (\Throwable $stateError) { /* Advisory only. */ }
				$json['success'] = $this->language->get('text_success');
			} catch (\Throwable $e) {
				$recovery = '';
				if ($transaction) {
					try { if ($this->db->rollback() === false) { throw new \RuntimeException('Database rollback returned false.'); } } catch (\Throwable $rollbackError) { $recovery = $rollbackError->getMessage(); }
				}
				if ($committing && $recovery === '') {
					try { if ($this->findInstall($id)) { $committing = false; } } catch (\Throwable $checkError) { $recovery = $checkError->getMessage(); }
				}
				if ($snapshot && !$committing && $recovery === '') {
					try { $journal->recoverUninstall($snapshot); $journal->finishUninstall($snapshot); $snapshot = null; }
					catch (\Throwable $restoreError) { $recovery = $restoreError->getMessage(); }
				}
				$json['error'] = $this->language->get('error_uninstall_restore');
				$detail = preg_replace('/[\r\n\t]+/', ' ', $e->getMessage());
				$json['detail'] = function_exists('mb_substr') ? mb_substr($detail, 0, 1000, 'UTF-8') : substr($detail, 0, 1000);
				if ($this->config->get('error_log')) {
					$this->log->write('Extension uninstall failed: ' . json_encode($context, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE) . ' reason=' . $e->getMessage() . ($snapshot ? ' recovery=' . $snapshot['directory'] . ' ' . $recovery : ''));
				}
			} finally { if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); } }
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function withInstallerLock($method) {
		$this->load->language('marketplace/install');
		$lock = null;
		try {
			if (!$this->user->hasPermission('modify', 'marketplace/install')) {
				$this->response->addHeader('Content-Type: application/json');
				$this->response->setOutput(json_encode(array('error' => $this->language->get('error_permission'))));
				return;
			}
			$lock = (new \CodeCart\Core\ExtensionInstallJournal())->acquireMutationLock();
			$this->{$method}();
		} catch (\Throwable $e) {
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode(array('error' => $this->language->get('error_journal'))));
			if ($this->config->get('error_log')) { $this->log->write('Extension installer operation failed: ' . $method . ': ' . $e->getMessage()); }
		} finally { if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); } }
	}

	private function findInstall($id) {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "extension_install` WHERE extension_install_id = " . (int)$id)->row;
	}

	private function cleanupFailedInstall($extension_install_id) {
		$extension_install_id = (int)$extension_install_id;
		if ($extension_install_id < 1) { return; }
		$this->load->model('setting/extension');
		$this->load->model('setting/modification');
		$this->db->beginTransaction();
		try {
			foreach ($this->model_setting_extension->getExtensionPathsByExtensionInstallId($extension_install_id) as $path) {
				$this->model_setting_extension->deleteExtensionPath((int)$path['extension_path_id']);
			}
			$this->model_setting_modification->deleteModificationsByExtensionInstallId($extension_install_id);
			$this->restorePreviousModification($extension_install_id);
			$this->model_setting_extension->deleteExtensionInstall($extension_install_id);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollback();
			throw $e;
		}
	}

	private function restorePreviousModification($extension_install_id) {
		$journal = new \CodeCart\Core\ExtensionInstallJournal();
		if (!$journal->has($extension_install_id)) { return; }
		$previous = $journal->getPreviousModification($extension_install_id);
		if (!$previous || empty($previous['code'])) { return; }
		// Skip deleted XML-only installations, retaining the original backup chain.
		$seen = array((int)$extension_install_id => true);
		while (!empty($previous['extension_install_id']) && !$this->findInstall((int)$previous['extension_install_id'])) {
			$owner = (int)$previous['extension_install_id'];
			if (isset($seen[$owner])) { throw new \RuntimeException('Circular modification backup chain.'); }
			$seen[$owner] = true;
			if (!$journal->has($owner) || $journal->summary($owner)['status'] !== 'uninstalled' || $journal->summary($owner)['count']) { throw new \RuntimeException('Previous modification owner is missing; manual recovery required.'); }
			$next = $journal->getPreviousModification($owner);
			if (!$next) { return; }
			if ($next['code'] !== $previous['code']) { throw new \RuntimeException('Modification backup chain code mismatch.'); }
			$previous = $next;
		}
		$this->load->model('setting/modification');
		$current = $this->model_setting_modification->getModificationByCode((string)$previous['code']);
		if ($current) {
			if ((int)$current['extension_install_id'] === (int)(isset($previous['extension_install_id']) ? $previous['extension_install_id'] : 0)) { return; }
			if ((int)$current['extension_install_id'] !== $extension_install_id) {
				throw new \RuntimeException('A different modification now uses the backed-up code.');
			}
			$this->model_setting_modification->deleteModification((int)$current['modification_id']);
		}
		$previous['extension_install_id'] = isset($previous['extension_install_id']) ? (int)$previous['extension_install_id'] : 0;
		$previous['status'] = isset($previous['status']) ? (int)$previous['status'] : 1;
		$this->model_setting_modification->addModification($previous);
	}

	private function collectInstallOperations($directory) {
		$root = rtrim((string)$directory, '/\\') . '/upload/';
		if (!is_dir($root)) { return array(); }
		$operations = array();
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $item) {
			if (!$item->isFile()) { continue; }
			$logical = str_replace('\\', '/', substr($item->getPathname(), strlen($root)));
			if (!$this->isAllowedLogicalPath($logical)) {
				throw new \RuntimeException(sprintf($this->language->get('error_allowed'), $logical));
			}
			$destination = $this->logicalToDestination($logical);
			if ($destination === '') { throw new \RuntimeException('Unable to resolve extension target.'); }
			$operations[] = array('logical' => $logical, 'source' => $item->getPathname(), 'destination' => $destination);
		}
		usort($operations, function($a, $b) { return strcmp($a['logical'], $b['logical']); });
		return $operations;
	}

	private function isAllowedLogicalPath($path) {
		$path = ltrim(str_replace('\\', '/', (string)$path), '/');
		if ($path === '' || strpos($path, "\0") !== false || preg_match('#(?:^|/)\\.\\.(?:/|$)#', $path)) { return false; }
		$allowed = array(
			// Preserve the OpenCart 3 extension contract: extensions may legitimately add
			// controllers/models outside extension/* (common, product, checkout, setting, etc.).
			// Path traversal is rejected above and overwritten files are journalled before activation.
			'admin/controller/', 'admin/language/', 'admin/model/',
			'admin/view/image/', 'admin/view/javascript/', 'admin/view/stylesheet/', 'admin/view/template/',
			'catalog/controller/', 'catalog/language/', 'catalog/model/',
			'catalog/view/javascript/', 'catalog/view/theme/',
			// Native CodeCart Modern Extensions live in system/extension/<code>/.
			// The path still passes traversal checks and the installer journals overwritten files.
			'system/config/', 'system/library/', 'system/extension/', 'image/catalog/'
		);
		foreach ($allowed as $prefix) { if (strpos($path, $prefix) === 0) { return true; } }
		return false;
	}

	private function logicalToDestination($path) {
		$path = ltrim(str_replace('\\', '/', (string)$path), '/');
		if (strpos($path, 'admin/') === 0) { return DIR_APPLICATION . substr($path, 6); }
		if (strpos($path, 'catalog/') === 0) { return DIR_CATALOG . substr($path, 8); }
		if (strpos($path, 'image/') === 0) { return DIR_IMAGE . substr($path, 6); }
		if (strpos($path, 'system/') === 0) { return DIR_SYSTEM . substr($path, 7); }
		return '';
	}

    private function safeExtractZip(\ZipArchive $zip, $target) {
        $target = rtrim((string)$target, '/\\');
        if ($target === '') { throw new \RuntimeException('Empty extraction target.'); }
        if (!is_dir($target) && !mkdir($target, 0750, true) && !is_dir($target)) { throw new \RuntimeException('Unable to create extraction directory.'); }
        $targetReal = realpath($target);
        if ($targetReal === false) { throw new \RuntimeException('Unable to resolve extraction directory.'); }
        $targetPrefix = rtrim(str_replace('\\', '/', $targetReal), '/') . '/';
        // Prevent archive bombs while keeping limits high enough for real themes/extensions.
        $maxEntries = 20000;
        $maxUncompressed = 512 * 1024 * 1024;
        if ($zip->numFiles > $maxEntries) { throw new \RuntimeException('Archive contains too many entries.'); }
        $totalUncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $totalUncompressed += isset($stat['size']) ? max(0, (int)$stat['size']) : 0;
            if ($totalUncompressed > $maxUncompressed) { throw new \RuntimeException('Archive uncompressed size exceeds the safe limit.'); }
            $name = isset($stat['name']) ? str_replace('\\', '/', (string)$stat['name']) : '';
            if ($name === '' || strpos($name, "\0") !== false || $name[0] === '/' || preg_match('/^[A-Za-z]:\//', $name)) { throw new \RuntimeException('Unsafe ZIP entry.'); }
            $parts = array();
            foreach (explode('/', $name) as $part) {
                if ($part === '' || $part === '.') { continue; }
                if ($part === '..') { throw new \RuntimeException('Path traversal entry rejected.'); }
                $parts[] = $part;
            }
            if (!$parts) { continue; }
            $destination = $targetPrefix . implode('/', $parts);
            $parent = dirname($destination);
            if (!is_dir($parent) && !mkdir($parent, 0750, true) && !is_dir($parent)) { throw new \RuntimeException('Unable to create archive directory.'); }
            $parentReal = realpath($parent);
            if ($parentReal === false || strpos(rtrim(str_replace('\\', '/', $parentReal), '/') . '/', $targetPrefix) !== 0) { throw new \RuntimeException('Archive entry escapes extraction directory.'); }
            if (substr($name, -1) === '/') { continue; }
            $stream = $zip->getStream($stat['name']);
            if (!is_resource($stream)) { throw new \RuntimeException('Unable to read ZIP entry.'); }
            $out = @fopen($destination, 'xb');
            if (!is_resource($out)) { fclose($stream); throw new \RuntimeException('Unable to create extracted file.'); }
            stream_copy_to_stream($stream, $out); fclose($out); fclose($stream);
        }
    }

}

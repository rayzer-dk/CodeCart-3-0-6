<?php
class ControllerMarketplaceInstaller extends Controller {
	public function index() {
		$this->load->language('marketplace/installer');
        if (($this->request->get['history_fragment'] ?? '') === '1') {
            $this->history();
            return;
        }

        $this->document->setTitle($this->language->get('heading_title'));
		
		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('marketplace/installer', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['user_token'] = $this->session->data['user_token'];
		$data['button_continue'] = $this->language->get('button_continue');
		$data['button_cancel'] = $this->language->get('button_cancel');
		$data['text_refresh_modifications'] = $this->language->get('text_refresh_modifications');
        $data['text_auto_refresh_modifications'] = $this->language->get('text_auto_refresh_modifications');
        $data['help_auto_refresh_modifications'] = $this->language->get('help_auto_refresh_modifications');
        $data['text_refreshing_modifications'] = $this->language->get('text_refreshing_modifications');
        $data['text_auto_refresh_saved'] = $this->language->get('text_auto_refresh_saved');
        $data['text_auto_refresh_failed'] = $this->language->get('text_auto_refresh_failed');
        $data['auto_refresh_modifications'] = (bool)$this->config->get('codecart_installer_auto_refresh_modifications');
		
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
        $history = $this->buildHistory();
        $data['history_html'] = $this->load->view('marketplace/installer_history', $history);
        $data['history_filter'] = $history['filter_filename'];
        $data['history_include_archived'] = $history['include_archived'];
        $data['history_archived_count'] = $history['archived_count'];
        $data['history_sort'] = $history['sort'];
        $data['history_order'] = $history['order'];
        $data['history_page'] = $history['page'];
		
		$this->response->setOutput($this->load->view('marketplace/installer', $data));
	}


    public function autoRefresh() {
        $this->load->language('marketplace/installer');
        $json = array();

        if (!$this->user->hasPermission('modify', 'marketplace/installer')) {
            $json['error'] = $this->language->get('error_permission');
        } elseif ($this->request->server['REQUEST_METHOD'] !== 'POST') {
            $json['error'] = $this->language->get('error_permission');
        }

        if (!$json) {
            $enabled = !empty($this->request->post['enabled']) ? 1 : 0;
            $this->load->model('setting/setting');
            $this->model_setting_setting->editSetting('codecart_installer', array(
                'codecart_installer_auto_refresh_modifications' => $enabled
            ));
            $this->config->set('codecart_installer_auto_refresh_modifications', $enabled);
            $json['success'] = $this->language->get('text_auto_refresh_saved');
            $json['enabled'] = $enabled;
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    public function history() {
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput($this->load->view('marketplace/installer_history', $this->buildHistory()));
    }

    private function buildHistory(): array {
        $this->load->language('marketplace/installer');
        $this->load->model('setting/extension');
        $this->load->model('setting/setting');
        $filter = \CodeCart\Core\InstallerHistory::filter($this->request->get['filter_filename'] ?? '');
        $includeArchived = ($this->request->get['include_archived'] ?? '0') === '1';
        $sort = $this->request->get['sort'] ?? 'date_added';
        if (!in_array($sort, array('filename', 'date_added', 'status'), true)) { $sort = 'date_added'; }
        $order = ($this->request->get['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
        $settings = $this->model_setting_setting->getSetting(\CodeCart\Core\InstallerHistory::SETTING_CODE, 0);
        $archived = \CodeCart\Core\InstallerHistory::ids($settings[\CodeCart\Core\InstallerHistory::SETTING_KEY] ?? array());
        $limit = 10;
        $total = (int)$this->model_setting_extension->getTotalExtensionInstalls($filter, $archived, $includeArchived);
        $archivedCount = 0;
        if ($archived) {
            $otherTotal = (int)$this->model_setting_extension->getTotalExtensionInstalls($filter, $archived, !$includeArchived);
            $archivedCount = max(0, $includeArchived ? $total - $otherTotal : $otherTotal - $total);
        }
        $page = max(1, min((int)ceil($total / $limit) ?: 1, (int)($this->request->get['page'] ?? 1)));
        // Status is derived from ownership and the rollback journal, not a stored column.
        // Only status sorting needs the complete filtered set; normal search reads one page.
        $results = $this->model_setting_extension->getExtensionInstalls(
            $sort === 'status' ? 0 : ($page - 1) * $limit,
            $sort === 'status' ? max(1, $total) : $limit,
            $filter, $archived, $includeArchived, $sort, $order
        );
        $info = $this->model_setting_extension->getExtensionInstallHistoryInfo(array_column($results, 'extension_install_id'));
        $journal = new \CodeCart\Core\ExtensionInstallJournal();
        $links = null;
        $journalReadable = true;
        $data['histories'] = array();
        foreach ($results as $result) {
            $id = (int)$result['extension_install_id'];
            $state = $info[$id];
            $summary = null;
            $hasPrevious = false;
            $successors = array();
            $liveSuccessor = false;
            $readable = true;
            $oldRecord = \CodeCart\Core\InstallerHistory::oldRecord($result['date_added']);
            try {
                if ($journal->has($id)) {
                    $summary = $journal->summary($id);
                    $hasPrevious = (bool)$journal->getPreviousModification($id);
                }
                // Shared, newer recorded paths already justify hiding, never deleting.
                // Inspect journals only for records without a current OCMOD or direct path evidence.
                if (!\CodeCart\Core\InstallerHistory::hasCurrentModification($state) && empty($state['shared_newer'])) {
                    if ($links === null && $journalReadable) {
                        try { $links = $journal->getSuccessorLinks(); }
                        catch (\Throwable $e) { $journalReadable = false; }
                    }
                    if ($journalReadable) {
                        $successors = $journal->getSuccessorInstallIds($id, $links);
                        $liveSuccessor = (bool)$this->model_setting_extension->getExistingExtensionInstallIds($successors);
                    } else { $readable = false; }
                }
            } catch (\Throwable $e) { $readable = false; }
            $isArchived = in_array($id, $archived, true) && !$state['enabled'];
            $superseded = \CodeCart\Core\InstallerHistory::isSuperseded($state, $liveSuccessor);
            $canArchive = !$isArchived && $readable && \CodeCart\Core\InstallerHistory::canArchive($state, $liveSuccessor, $summary, $oldRecord);
            $canRemove = $readable && \CodeCart\Core\InstallerHistory::canRemoveRecord($state, $summary, (bool)$successors, $hasPrevious, $oldRecord, false);
            if ($state['enabled'] && $state['shared_newer']) { $label = 'text_history_active_shared'; $kind = 'warning'; }
            elseif ($state['enabled']) { $label = 'text_history_ocmod_enabled'; $kind = 'success'; }
            elseif ($isArchived) { $label = 'text_history_archived'; $kind = 'default'; }
            elseif ($state['modifications']) { $label = 'text_history_ocmod_disabled'; $kind = 'warning'; }
            elseif (!$readable || ($summary !== null && !in_array($summary['status'], array('complete', 'uninstalled'), true))) { $label = 'text_history_recovery'; $kind = 'warning'; }
            elseif ($superseded) { $label = 'text_history_superseded'; $kind = 'info'; }
            elseif ($state['shared_older'] && $summary === null) { $label = 'text_history_shared_current'; $kind = 'info'; }
            elseif ($state['paths']) { $label = 'text_history_files'; $kind = 'default'; }
            else { $label = 'text_history_empty'; $kind = 'default'; }
            $data['histories'][] = array(
                'extension_install_id' => $id,
                'filename' => $result['filename'],
                'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
                'status' => $this->language->get($label),
                'status_kind' => $kind,
                'archived' => $isArchived,
                'can_archive' => $canArchive,
                'can_remove_record' => $canRemove,
                // Untracked shared legacy paths cannot be restored safely. Leave ownership intact.
                'can_uninstall' => !$canRemove && $readable && ($state['modifications'] || $state['paths'] || $summary !== null)
                    && ($summary === null || in_array($summary['status'], array('complete', 'uninstalled'), true))
                    && !$superseded && !($state['shared_newer'] && $state['enabled'])
                    && !($summary === null && ($state['shared_newer'] || $state['shared_older'])),
                'modifications_href' => ($state['enabled'] && $state['shared_newer']) ? html_entity_decode($this->url->link('marketplace/modification', 'user_token=' . $this->session->data['user_token'], true), ENT_QUOTES, 'UTF-8') : '',
                'reason' => !$readable ? $this->language->get('text_history_recovery')
                    : ($state['enabled'] && $state['shared_newer'] ? $this->language->get('help_history_active_shared')
                    : ($isArchived ? $this->language->get('help_history_archive')
                    : ($superseded ? $this->language->get($summary === null ? 'help_history_legacy_shared' : 'help_history_superseded')
                    : ($state['shared_older'] && $summary === null ? $this->language->get('help_history_shared_current') : ''))))
            );
        }
        if ($sort === 'status') {
            usort($data['histories'], static function (array $a, array $b) use ($order): int {
                $cmp = strnatcasecmp($a['status'], $b['status']);
                if ($cmp === 0) { $cmp = $a['extension_install_id'] <=> $b['extension_install_id']; }
                return $order === 'ASC' ? $cmp : -$cmp;
            });
            $data['histories'] = array_slice($data['histories'], ($page - 1) * $limit, $limit);
        }
        $data['filter_filename'] = $filter;
        $data['include_archived'] = $includeArchived;
        $data['archived_count'] = $archivedCount;
        $data['sort'] = $sort;
        $data['order'] = $order;
        $data['sort_links'] = array();
        foreach (array('filename', 'date_added', 'status') as $key) {
            $nextOrder = $sort === $key && $order === 'ASC' ? 'DESC' : 'ASC';
            $data['sort_links'][$key] = array(
                'order' => $nextOrder,
                'href' => html_entity_decode($this->url->link('marketplace/installer', 'user_token=' . $this->session->data['user_token'] . '&filter_filename=' . rawurlencode($filter) . '&include_archived=' . ($includeArchived ? '1' : '0') . '&sort=' . $key . '&order=' . $nextOrder . '&page=1', true), ENT_QUOTES, 'UTF-8') . '#installer-history-toolbar'
            );
        }
        $pagination = new Pagination();
        $pagination->total = $total;
        $pagination->page = $page;
        $pagination->limit = $limit;
        $pagination->url = $this->url->link('marketplace/installer', 'user_token=' . $this->session->data['user_token'] . '&filter_filename=' . rawurlencode($filter) . '&include_archived=' . ($includeArchived ? '1' : '0') . '&sort=' . $sort . '&order=' . $order . '&page={page}', true) . '#installer-history-toolbar';
        $data['pagination'] = $pagination->render();
        $data['page'] = $page;
        $data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($page * $limit, $total), $total, ceil($total / $limit));
        return $data;
    }

	public function upload() {
		$this->load->language('marketplace/installer');

		$json = array();

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'marketplace/installer')) {
			$json['error'] = $this->language->get('error_permission');
		}

		// Check if there is a install zip already there
		$files = $json ? array() : glob(DIR_UPLOAD . '*.tmp');

		foreach ($files as $file) {
			if (is_file($file) && (filectime($file) < (time() - 5))) {
				unlink($file);
			}
			
			if (is_file($file)) {
				$json['error'] = $this->language->get('error_install');
				
				break;
			}
		}

		// Check for any install directories
		$directories = $json ? array() : glob(DIR_UPLOAD . 'tmp-*');
		
		foreach ($directories as $directory) {
			if (is_dir($directory) && (filectime($directory) < (time() - 5))) {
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
	
				rmdir($directory);
			}
			
			if (is_dir($directory)) {
				$json['error'] = $this->language->get('error_install');
				
				break;
			}		
		}
		
		if (!$json) {
			$file_upload = isset($this->request->files['file']) && is_array($this->request->files['file']) ? $this->request->files['file'] : array();
			$check = \CodeCart\Core\UploadGuard::validateInstallerZip($file_upload);
			if (!$check['ok']) {
				$code = isset($check['code']) ? (string)$check['code'] : 'upload';
				if (strpos($code, 'upload_') === 0) { $json['error'] = $this->language->get('error_' . $code); }
				elseif ($code === 'filesize') { $json['error'] = $this->language->get('error_filesize'); }
				elseif ($code === 'filetype') { $json['error'] = $this->language->get('error_filetype'); }
				elseif ($code === 'unsafe_archive') { $json['error'] = $this->language->get('error_unsafe_archive'); }
				else { $json['error'] = $this->language->get('error_upload'); }
			}
		}

		if (!$json) {
			$this->session->data['install'] = token(10);
			
			$file = DIR_UPLOAD . $this->session->data['install'] . '.tmp';
			
			if (!move_uploaded_file($this->request->files['file']['tmp_name'], $file)) {
				$json['error'] = $this->language->get('error_upload');
			}

			if (!$json && is_file($file)) {
				$this->load->model('setting/extension');
				
				$extension_install_id = $this->model_setting_extension->addExtensionInstall($this->request->files['file']['name']);
				
				$json['text'] = $this->language->get('text_install');

				$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/install', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id, true));		
			} else {
				$json['error'] = $this->language->get('error_file');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
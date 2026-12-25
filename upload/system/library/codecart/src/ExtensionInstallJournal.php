<?php
namespace CodeCart\Core;

final class ExtensionInstallJournal {
    private $root;

    public function __construct() {
        if (!defined('DIR_STORAGE')) {
            throw new \RuntimeException('DIR_STORAGE is not defined.');
        }
        $this->root = rtrim(str_replace('\\', '/', DIR_STORAGE), '/') . '/codecart/extension_installer/';
    }

    public function prepare($installId, $filename, array $operations) {
        $installId = (int)$installId;
        if ($installId < 1) { throw new \InvalidArgumentException('Invalid extension install id.'); }

        $directory = $this->directory($installId);
        if ($this->has($installId) && $this->read($installId)['status'] !== 'prepared') { throw new \RuntimeException('Existing installation journal must not be overwritten.'); }
        if (is_dir($directory)) { $this->removeTree($directory); }
        if (!mkdir($directory . '/backup', 0750, true) && !is_dir($directory . '/backup')) {
            throw new \RuntimeException('Unable to create extension installer journal directory.');
        }

        $entries = array();
        $conflicts = array();
        $seen = array();
        foreach ($operations as $operation) {
            $logical = $this->normalizeLogical(isset($operation['logical']) ? $operation['logical'] : '');
            $source = isset($operation['source']) ? (string)$operation['source'] : '';
            $destination = isset($operation['destination']) ? (string)$operation['destination'] : '';
            if ($logical === '' || !is_file($source) || $destination === '' || isset($seen[$logical])) {
                throw new \RuntimeException('Invalid or duplicate extension installer operation.');
            }
            $seen[$logical] = true;
            $this->assertDestinationSafe($logical, $destination);
            if (is_dir($destination)) { throw new \RuntimeException('Extension target is a directory: ' . $logical); }

            $entry = array(
                'path' => $logical,
                'state' => is_file($destination) ? 'overwritten' : 'created',
                'before_sha256' => '',
                'installed_sha256' => '',
                'applied' => false
            );

            if ($entry['state'] === 'overwritten') {
                $entry['before_sha256'] = (string)hash_file('sha256', $destination);
                $backup = $directory . '/backup/' . $logical;
                $this->ensureParent($backup);
                if (!copy($destination, $backup)) {
                    throw new \RuntimeException('Unable to back up existing extension target: ' . $logical);
                }
                $conflicts[] = $logical;
            }
            $entries[] = $entry;
        }

        $journal = array(
            'version' => 2,
            'extension_install_id' => $installId,
            'filename' => basename((string)$filename),
            'created_at' => gmdate('c'),
            'status' => 'prepared',
            'previous_modification' => null,
            'entries' => $entries
        );
        $this->write($installId, $journal);
        return array('conflicts' => $conflicts, 'count' => count($entries));
    }

    public function has($installId) {
        return is_file($this->directory((int)$installId) . '/journal.json');
    }

    public function applyFile($installId, $logical, $source, $destination) {
        $installId = (int)$installId;
        $logical = $this->normalizeLogical($logical);
        $journal = $this->read($installId);
        $index = $this->findEntry($journal, $logical);
        if ($index < 0) { throw new \RuntimeException('Extension file is missing from prepared journal: ' . $logical); }
        if (!is_file($source)) { throw new \RuntimeException('Extension source file disappeared: ' . $logical); }
        $this->assertDestinationSafe($logical, $destination);
        $entry = $journal['entries'][$index];
        $currentHash = is_file($destination) ? hash_file('sha256', $destination) : '';
        if (!empty($entry['applied'])) {
            if ($currentHash === $entry['installed_sha256'] && hash_file('sha256', $source) === $currentHash) { return; }
            throw new \RuntimeException('Previously applied extension file has changed: ' . $logical);
        }
        if ($currentHash !== $entry['before_sha256'] || is_dir($destination)) { throw new \RuntimeException('Extension target changed after preflight: ' . $logical); }

        $this->ensureParent($destination);
        $temp = $destination . '.codecart-' . bin2hex(random_bytes(6)) . '.tmp';
        if (!copy($source, $temp)) { throw new \RuntimeException('Unable to stage extension file: ' . $logical); }
        @chmod($temp, 0644);
        if (!$this->activateStagedFile($temp, $destination)) {
            @unlink($temp);
            throw new \RuntimeException('Unable to activate extension file: ' . $logical);
        }

        $journal['entries'][$index]['installed_sha256'] = (string)hash_file('sha256', $destination);
        $journal['entries'][$index]['applied'] = true;
        $journal['status'] = 'applying';
        $this->write($installId, $journal);
    }

    public function backupModification($installId, array $modification) {
        $journal = $this->read((int)$installId);
        if (!empty($journal['previous_modification'])) { return; }
        $allowed = array('extension_install_id','name','code','author','version','link','xml','status');
        $backup = array();
        foreach ($allowed as $key) {
            if (array_key_exists($key, $modification)) { $backup[$key] = $modification[$key]; }
        }
        if (!empty($backup['code'])) {
            $journal['previous_modification'] = $backup;
            $this->write((int)$installId, $journal);
        }
    }

    public function getPreviousModification($installId) {
        $journal = $this->read((int)$installId);
        return !empty($journal['previous_modification']) && is_array($journal['previous_modification']) ? $journal['previous_modification'] : array();
    }

    public function complete($installId) {
        $journal = $this->read((int)$installId);
        $journal['status'] = 'complete';
        $journal['completed_at'] = gmdate('c');
        $this->write((int)$installId, $journal);
    }

    public function detectChangedFiles($installId) {
        if (!$this->has($installId)) { return array(); }
        $journal = $this->read((int)$installId);
        $changed = array();
        foreach ($journal['entries'] as $entry) {
            if (empty($entry['applied'])) { continue; }
            $destination = $this->destinationFromLogical($entry['path']);
            if ($destination === '' || !is_file($destination)) { continue; }
            $currentHash = (string)hash_file('sha256', $destination);
            $installedHash = isset($entry['installed_sha256']) ? (string)$entry['installed_sha256'] : '';
            if ($installedHash !== '' && !hash_equals($installedHash, $currentHash)) { $changed[] = $entry['path']; }
        }
        return $changed;
    }

    public function rollback($installId) { return $this->restore((int)$installId, true); }
    public function uninstall($installId) { return $this->restore((int)$installId, false); }

    public function summary($installId) {
        $journal = $this->read((int)$installId);
        $conflicts = array();
        foreach ($journal['entries'] as $entry) {
            if ($entry['state'] === 'overwritten') { $conflicts[] = $entry['path']; }
        }
        return array('status' => $journal['status'], 'conflicts' => $conflicts, 'count' => count($journal['entries']));
    }

    // Snapshot live files before any uninstall mutation. Keep the snapshot on disk
    // if recovery fails, so a failed removal never destroys the only usable copy.
    public function prepareUninstall($installId, array $paths, array $otherOwners) {
        $installId = (int)$installId;
        if (glob($this->root . 'uninstall-*-*')) {
            throw new \RuntimeException('An earlier uninstall recovery is pending for this installation.');
        }
        $journal = $this->has($installId) ? $this->read($installId) : null;
        if ($journal && $journal['status'] !== 'complete' && !($journal['status'] === 'uninstalled' && !$journal['entries'] && !$paths)) {
            throw new \RuntimeException('Installation journal is not complete; recovery is required before removal.');
        }
        $plan = array();
        $recorded = array();
        $paths = array_values(array_unique($paths));
        foreach ($journal ? $journal['entries'] : array() as $entry) {
            if (empty($entry['applied'])) { continue; }
            $logical = $entry['path'];
            if (!in_array($logical, $paths, true)) { throw new \RuntimeException('Journal file has no database owner record: ' . $logical); }
            $recorded[$logical] = true;
            $destination = $this->destinationFromLogical($logical);
            $this->assertDestinationSafe($logical, $destination);
            if (!is_file($destination) || empty($entry['installed_sha256']) || hash_file('sha256', $destination) !== $entry['installed_sha256']) {
                throw new \RuntimeException('Installed file has changed or is missing: ' . $logical);
            }
            $after = '';
            if ($entry['state'] === 'overwritten') {
                $backup = $this->directory($installId) . '/backup/' . $logical;
                if (!is_file($backup) || is_link($backup) || empty($entry['before_sha256']) || hash_file('sha256', $backup) !== $entry['before_sha256']) {
                    throw new \RuntimeException('Missing or invalid original backup: ' . $logical);
                }
                $after = $entry['before_sha256'];
            }
            foreach ($otherOwners[$logical] ?? array() as $owner) {
                // A newer package may contain identical bytes: hashes alone do not prove ownership.
                if ($owner >= $installId || $after === '' || !$this->has($owner)) {
                    throw new \RuntimeException('File is also owned by another installation: ' . $logical . ' (#' . $owner . ')');
                }
                $older = $this->read($owner);
                $index = $this->findEntry($older, $logical);
                if ($older['status'] !== 'complete' || $index < 0 || empty($older['entries'][$index]['applied']) || $older['entries'][$index]['installed_sha256'] !== $after) {
                    // Multiple prior owners can have different bytes. Validate the latest below instead.
                    if ($owner === max($otherOwners[$logical])) {
                        throw new \RuntimeException('Backup does not match the previous file owner: ' . $logical);
                    }
                }
            }
            $plan[$logical] = array('before' => $entry['installed_sha256'], 'after' => $after);
        }
        foreach ($paths as $logical) {
            if (isset($recorded[$logical])) { continue; }
            $destination = $this->destinationFromLogical($logical);
            $this->assertDestinationSafe($logical, $destination);
            if ($journal) { throw new \RuntimeException('Unjournalled path in installation: ' . $logical); }
            if (!empty($otherOwners[$logical])) { throw new \RuntimeException('Legacy file is shared by another installation: ' . $logical); }
            if (is_file($destination)) { $plan[$logical] = array('before' => hash_file('sha256', $destination), 'after' => ''); }
        }
        $directory = $this->root . 'uninstall-' . $installId . '-' . bin2hex(random_bytes(6));
        try {
            if (!mkdir($directory, 0700, true)) { throw new \RuntimeException('Unable to create uninstall recovery directory.'); }
            foreach ($plan as $logical => $entry) {
                $source = $this->destinationFromLogical($logical);
                $backup = $directory . '/live/' . $logical;
                $this->ensureParent($backup);
                if (!copy($source, $backup) || hash_file('sha256', $backup) !== $entry['before']) {
                    throw new \RuntimeException('Unable to snapshot live file: ' . $logical);
                }
                $plan[$logical]['mode'] = fileperms($source) & 0777;
            }
            if ($journal && !copy($this->directory($installId) . '/journal.json', $directory . '/journal.json')) {
                throw new \RuntimeException('Unable to snapshot installation journal.');
            }
            $snapshot = array('directory' => $directory, 'id' => $installId, 'plan' => $plan);
            if (file_put_contents($directory . '/recovery.json', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), LOCK_EX) === false) {
                throw new \RuntimeException('Unable to save uninstall recovery plan.');
            }
            return $snapshot;
        } catch (\Throwable $e) {
            $this->removeTree($directory);
            throw $e;
        }
    }

    public function applyUninstall(array $snapshot) {
        if (isset($snapshot['successor'])) { $this->applyRetirement($snapshot); return; }
        // Recheck all live files immediately before mutation.
        foreach ($snapshot['plan'] as $logical => $entry) {
            $destination = $this->destinationFromLogical($logical);
            $this->assertDestinationSafe($logical, $destination);
            if (!is_file($destination) || hash_file('sha256', $destination) !== $entry['before']) {
                throw new \RuntimeException('File changed during uninstall: ' . $logical);
            }
        }
        if ($this->has($snapshot['id'])) {
            $result = $this->uninstall($snapshot['id']);
            if (!empty($result['skipped'])) { throw new \RuntimeException('Unable to restore all extension files.'); }
        } else {
            foreach ($snapshot['plan'] as $logical => $entry) {
                if (!unlink($this->destinationFromLogical($logical))) { throw new \RuntimeException('Unable to remove legacy extension file: ' . $logical); }
            }
        }
    }

    public function recoverUninstall(array $snapshot) {
        if (isset($snapshot['successor'])) { $this->recoverRetirement($snapshot); return; }
        foreach ($snapshot['plan'] as $logical => $entry) {
            $destination = $this->destinationFromLogical($logical);
            $this->assertDestinationSafe($logical, $destination);
            $current = is_file($destination) ? hash_file('sha256', $destination) : '';
            if ($current === $entry['before']) { continue; }
            if ($current !== $entry['after']) { throw new \RuntimeException('Live file changed during recovery: ' . $logical); }
            $backup = $snapshot['directory'] . '/live/' . $logical;
            $this->ensureParent($destination);
            $temp = $destination . '.codecart-recover-' . bin2hex(random_bytes(6));
            if (!is_file($backup) || hash_file('sha256', $backup) !== $entry['before'] || !copy($backup, $temp)) {
                throw new \RuntimeException('Unable to stage recovery file: ' . $logical);
            }
            chmod($temp, $entry['mode']);
            if (!$this->activateStagedFile($temp, $destination)) { @unlink($temp); throw new \RuntimeException('Unable to recover file: ' . $logical); }
        }
        $backup = $snapshot['directory'] . '/journal.json';
        if (is_file($backup)) {
            $this->write($snapshot['id'], json_decode(file_get_contents($backup), true, 512, JSON_THROW_ON_ERROR));
        }
    }

    // Retire an older version without touching active files. Only a proven direct
    // successor with every predecessor path and matching backup may take ownership.
    public function prepareRetirement($installId, $successorId, array $paths, array $otherOwners) {
        $installId = (int)$installId; $successorId = (int)$successorId;
        if (!$this->has($installId) || !$this->has($successorId) || $successorId <= $installId || glob($this->root . 'uninstall-*-*')) {
            throw new \RuntimeException('Cannot prove a safe replacement chain.');
        }
        $older = $this->read($installId); $newer = $this->read($successorId);
        if ($older['status'] !== 'complete' || $newer['status'] !== 'complete' || (int)($newer['previous_modification']['extension_install_id'] ?? 0) !== $installId) {
            throw new \RuntimeException('Successor journal does not directly reference this installation.');
        }
        $recorded = array(); $rebased = $newer;
        foreach ($older['entries'] as $entry) {
            if (empty($entry['applied'])) { throw new \RuntimeException('Incomplete predecessor file journal.'); }
            $logical = $entry['path']; $recorded[] = $logical;
            $index = $this->findEntry($newer, $logical);
            $owners = array_values(array_unique($otherOwners[$logical] ?? array()));
            // A third, older file owner is allowed; an unrelated later owner is not.
            if ($index < 0 || !in_array($successorId, $owners, true) || array_filter($owners, function ($owner) use ($installId, $successorId) { return $owner > $installId && $owner !== $successorId; })) {
                throw new \RuntimeException('Successor does not exclusively supersede file: ' . $logical);
            }
            $next = $newer['entries'][$index];
            $destination = $this->destinationFromLogical($logical);
            $this->assertDestinationSafe($logical, $destination);
            if (empty($next['applied']) || $next['state'] !== 'overwritten' || empty($entry['installed_sha256']) || $next['before_sha256'] !== $entry['installed_sha256'] || !is_file($destination) || hash_file('sha256', $destination) !== $next['installed_sha256']) {
                throw new \RuntimeException('Successor file lineage cannot be verified: ' . $logical);
            }
            $backup = $this->directory($successorId) . '/backup/' . $logical;
            if (!is_file($backup) || is_link($backup) || hash_file('sha256', $backup) !== $next['before_sha256']) { throw new \RuntimeException('Successor backup is invalid: ' . $logical); }
            if ($entry['state'] === 'overwritten') {
                $original = $this->directory($installId) . '/backup/' . $logical;
                if (!is_file($original) || is_link($original) || empty($entry['before_sha256']) || hash_file('sha256', $original) !== $entry['before_sha256']) { throw new \RuntimeException('Predecessor backup is invalid: ' . $logical); }
            } elseif ($entry['state'] !== 'created') { throw new \RuntimeException('Unknown predecessor file state.'); }
            $rebased['entries'][$index]['state'] = $entry['state'];
            $rebased['entries'][$index]['before_sha256'] = $entry['before_sha256'];
        }
        if (array_diff($paths, $recorded) || array_diff($recorded, $paths)) { throw new \RuntimeException('Predecessor database paths do not match its journal.'); }
        $previous = $older['previous_modification'];
        if ($previous && $previous['code'] !== $newer['previous_modification']['code']) { throw new \RuntimeException('Predecessor modification code mismatch.'); }
        $rebased['previous_modification'] = $previous;
        $directory = $this->root . 'uninstall-' . $installId . '-' . bin2hex(random_bytes(6));
        try {
            if (!mkdir($directory, 0700, true)) { throw new \RuntimeException('Unable to stage retirement.'); }
            foreach (array($installId, $successorId) as $id) {
                if (!copy($this->directory($id) . '/journal.json', $directory . '/journal-' . $id . '.json')) { throw new \RuntimeException('Unable to snapshot retirement journal.'); }
            }
            foreach ($recorded as $logical) {
                $backup = $directory . '/successor/' . $logical;
                $this->ensureParent($backup);
                if (!copy($this->directory($successorId) . '/backup/' . $logical, $backup)) { throw new \RuntimeException('Unable to snapshot successor backup.'); }
            }
            $snapshot = array('directory' => $directory, 'id' => $installId, 'successor' => $successorId, 'paths' => $recorded, 'rebased' => $rebased, 'plan' => array());
            if (file_put_contents($directory . '/recovery.json', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), LOCK_EX) === false) { throw new \RuntimeException('Unable to record retirement recovery plan.'); }
            return $snapshot;
        } catch (\Throwable $e) { $this->removeTree($directory); throw $e; }
    }

    private function applyRetirement(array $snapshot) {
        $id = $snapshot['id']; $successor = $snapshot['successor'];
        $older = $this->read($id); $newer = $this->read($successor);
        foreach ($snapshot['paths'] as $logical) {
            $entry = $older['entries'][$this->findEntry($older, $logical)];
            $next = $newer['entries'][$this->findEntry($newer, $logical)];
            $destination = $this->destinationFromLogical($logical);
            $this->assertDestinationSafe($logical, $destination);
            if (!is_file($destination) || hash_file('sha256', $destination) !== $next['installed_sha256']) { throw new \RuntimeException('Active file changed during retirement: ' . $logical); }
            $target = $this->directory($successor) . '/backup/' . $logical;
            if (!is_file($target) || hash_file('sha256', $target) !== $next['before_sha256']) { throw new \RuntimeException('Successor backup changed during retirement: ' . $logical); }
            // A created path needs no backup on final removal. Retain the old bytes
            // on disk for recovery, but the rebased journal will no longer use them.
            if ($entry['state'] === 'overwritten') { $this->copyRecoveryFile($this->directory($id) . '/backup/' . $logical, $target, $entry['before_sha256']); }
        }
        $this->write($successor, $snapshot['rebased']);
        $older['status'] = 'uninstalled';
        $older['retired_into'] = $successor;
        foreach ($older['entries'] as &$entry) { $entry['applied'] = false; }
        unset($entry);
        $this->write($id, $older);
    }

    private function recoverRetirement(array $snapshot) {
        $id = $snapshot['id']; $successor = $snapshot['successor'];
        $old = json_decode(file_get_contents($snapshot['directory'] . '/journal-' . $successor . '.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($snapshot['paths'] as $logical) {
            $entry = $old['entries'][$this->findEntry($old, $logical)];
            $this->copyRecoveryFile($snapshot['directory'] . '/successor/' . $logical, $this->directory($successor) . '/backup/' . $logical, $entry['before_sha256']);
        }
        $this->write($successor, $old);
        $this->write($id, json_decode(file_get_contents($snapshot['directory'] . '/journal-' . $id . '.json'), true, 512, JSON_THROW_ON_ERROR));
    }

    private function copyRecoveryFile($source, $destination, $hash) {
        if (!is_file($source) || is_link($source) || hash_file('sha256', $source) !== $hash) { throw new \RuntimeException('Invalid recovery source.'); }
        $temp = $destination . '.codecart-recover-' . bin2hex(random_bytes(6));
        if (!copy($source, $temp) || !$this->activateStagedFile($temp, $destination)) { @unlink($temp); throw new \RuntimeException('Unable to activate recovery backup.'); }
    }

    public function finishUninstall(array $snapshot) { $this->removeTree($snapshot['directory']); }

    public function acquireMutationLock() {
        if (!is_dir($this->root) && !mkdir($this->root, 0750, true) && !is_dir($this->root)) { throw new \RuntimeException('Unable to create installer lock directory.'); }
        $lock = fopen($this->root . 'mutation.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) { fclose($lock); }
            throw new \RuntimeException('Another extension operation is in progress.');
        }
        if (glob($this->root . 'uninstall-*-*')) {
            flock($lock, LOCK_UN); fclose($lock);
            throw new \RuntimeException('An unfinished extension uninstall recovery requires attention.');
        }
        return $lock;
    }

    public function getSuccessorLinks() {
        $links = array();
        foreach (glob($this->root . '*/journal.json') ?: array() as $file) {
            $id = (int)basename(dirname($file));
            if ($id < 1) { continue; }
            $previous = $this->getPreviousModification($id);
            $owner = (int)($previous['extension_install_id'] ?? 0);
            if ($owner > 0) { $links[$owner][] = $id; }
        }
        return $links;
    }

    public function getSuccessorInstallIds($installId, ?array $links = null) {
        if ($links === null) { $links = $this->getSuccessorLinks(); }
        $seen = array((int)$installId => true);
        $queue = array((int)$installId);
        $ids = array();
        while ($queue) {
            $owner = array_pop($queue);
            foreach ($links[$owner] ?? array() as $id) {
                if (isset($seen[$id])) { throw new \RuntimeException('Circular modification backup chain.'); }
                $seen[$id] = true; $ids[] = $id; $queue[] = $id;
            }
        }
        return $ids;
    }

    private function restore($installId, $rollback) {
        if (!$this->has($installId)) { return array('restored' => 0, 'removed' => 0, 'skipped' => array()); }
        $journal = $this->read($installId);
        $restored = 0;
        $removed = 0;
        $skipped = array();

        for ($i = count($journal['entries']) - 1; $i >= 0; $i--) {
            $entry = $journal['entries'][$i];
            if (empty($entry['applied'])) { continue; }
            $destination = $this->destinationFromLogical($entry['path']);
            if ($destination === '') { $skipped[] = $entry['path']; continue; }
            $this->assertDestinationSafe($entry['path'], $destination);

            $currentHash = is_file($destination) ? (string)hash_file('sha256', $destination) : '';
            $installedHash = isset($entry['installed_sha256']) ? (string)$entry['installed_sha256'] : '';
            if ($currentHash !== '' && $installedHash !== '' && !hash_equals($installedHash, $currentHash)) {
                $skipped[] = $entry['path'];
                continue;
            }

            if ($entry['state'] === 'overwritten') {
                $backup = $this->directory($installId) . '/backup/' . $entry['path'];
                if (!is_file($backup) || is_link($backup) || empty($entry['before_sha256']) || hash_file('sha256', $backup) !== $entry['before_sha256']) { $skipped[] = $entry['path']; continue; }
                $this->ensureParent($destination);
                $temp = $destination . '.codecart-restore-' . bin2hex(random_bytes(6)) . '.tmp';
                if (!copy($backup, $temp) || !$this->activateStagedFile($temp, $destination)) {
                    @unlink($temp);
                    $skipped[] = $entry['path'];
                    continue;
                }
                $restored++;
                $journal['entries'][$i]['applied'] = false;
                $journal['entries'][$i]['restored'] = true;
            } else {
                if (is_file($destination) && !@unlink($destination)) {
                    $skipped[] = $entry['path'];
                    continue;
                }
                if (!is_file($destination)) {
                    $removed++;
                    $this->removeEmptyParents(dirname($destination));
                    $journal['entries'][$i]['applied'] = false;
                    $journal['entries'][$i]['removed'] = true;
                }
            }
        }

        $journal['status'] = $skipped ? ($rollback ? 'partial_rollback' : 'partial_uninstall') : ($rollback ? 'rolled_back' : 'uninstalled');
        $journal['restored_at'] = gmdate('c');
        $journal['skipped'] = array_values(array_unique($skipped));
        $this->write($installId, $journal);
        return array('restored' => $restored, 'removed' => $removed, 'skipped' => $journal['skipped']);
    }

    private function activateStagedFile($staged, $destination) {
        if (!is_file($staged)) { return false; }
        if (!file_exists($destination)) { return @rename($staged, $destination); }

        // POSIX rename replaces atomically. On Windows it may fail if target exists,
        // so fall back to a reversible two-step swap instead of unlinking the target.
        if (@rename($staged, $destination)) { return true; }
        $old = $destination . '.codecart-old-' . bin2hex(random_bytes(6));
        if (!@rename($destination, $old)) { return false; }
        if (@rename($staged, $destination)) {
            @unlink($old);
            return true;
        }
        @rename($old, $destination);
        return false;
    }

    private function destinationFromLogical($logical) {
        $logical = $this->normalizeLogical($logical);
        if (strpos($logical, 'admin/') === 0) { return DIR_APPLICATION . substr($logical, 6); }
        if (strpos($logical, 'catalog/') === 0) { return DIR_CATALOG . substr($logical, 8); }
        if (strpos($logical, 'image/') === 0) { return DIR_IMAGE . substr($logical, 6); }
        if (strpos($logical, 'system/') === 0) { return DIR_SYSTEM . substr($logical, 7); }
        return '';
    }

    private function assertDestinationSafe($logical, $destination) {
        $expected = $this->destinationFromLogical($logical);
        if ($expected === '' || str_replace('\\', '/', $expected) !== str_replace('\\', '/', (string)$destination)) {
            throw new \RuntimeException('Extension destination mismatch: ' . $logical);
        }
        if (is_link($destination)) { throw new \RuntimeException('Symlink extension target is not allowed: ' . $logical); }
        $root = '';
        if (strpos($logical, 'admin/') === 0) { $root = DIR_APPLICATION; }
        elseif (strpos($logical, 'catalog/') === 0) { $root = DIR_CATALOG; }
        elseif (strpos($logical, 'image/') === 0) { $root = DIR_IMAGE; }
        elseif (strpos($logical, 'system/') === 0) { $root = DIR_SYSTEM; }
        $rootReal = realpath($root);
        if ($rootReal === false) { throw new \RuntimeException('Extension target root is unavailable.'); }
        $parent = dirname($destination);
        while (!is_dir($parent) && dirname($parent) !== $parent) { $parent = dirname($parent); }
        $parentReal = realpath($parent);
        $rootPrefix = rtrim(str_replace('\\', '/', $rootReal), '/') . '/';
        $parentNormalized = $parentReal ? rtrim(str_replace('\\', '/', $parentReal), '/') . '/' : '';
        if ($parentNormalized === '' || strpos($parentNormalized, $rootPrefix) !== 0) {
            throw new \RuntimeException('Extension target escapes its allowed root: ' . $logical);
        }
    }

    private function findEntry(array $journal, $logical) {
        foreach ($journal['entries'] as $index => $entry) {
            if (isset($entry['path']) && $entry['path'] === $logical) { return $index; }
        }
        return -1;
    }

    private function normalizeLogical($path) {
        $path = ltrim(str_replace('\\', '/', (string)$path), '/');
        if ($path === '' || strpos($path, "\0") !== false || preg_match('#(?:^|/)\.\.(?:/|$)#', $path)) { return ''; }
        return $path;
    }

    private function directory($installId) { return $this->root . (int)$installId; }

    private function read($installId) {
        $file = $this->directory($installId) . '/journal.json';
        $json = is_file($file) ? file_get_contents($file) : false;
        $data = $json !== false ? json_decode($json, true) : null;
        if (!is_array($data) || !isset($data['entries']) || !is_array($data['entries'])) {
            throw new \RuntimeException('Extension installer journal is missing or invalid.');
        }
        if (!array_key_exists('previous_modification', $data)) { $data['previous_modification'] = null; }
        return $data;
    }

    private function write($installId, array $journal) {
        $directory = $this->directory($installId);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create extension installer journal directory.');
        }
        $file = $directory . '/journal.json';
        $temp = $file . '.tmp-' . bin2hex(random_bytes(6));
        $json = json_encode($journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false || file_put_contents($temp, $json, LOCK_EX) === false) {
            @unlink($temp);
            throw new \RuntimeException('Unable to write extension installer journal.');
        }
        @chmod($temp, 0640);
        if (!$this->activateStagedFile($temp, $file)) {
            @unlink($temp);
            throw new \RuntimeException('Unable to activate extension installer journal.');
        }
    }

    private function ensureParent($file) {
        $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create extension target directory.');
        }
    }

    private function removeEmptyParents($directory) {
        $roots = array(
            rtrim(str_replace('\\', '/', DIR_APPLICATION), '/'), rtrim(str_replace('\\', '/', DIR_CATALOG), '/'),
            rtrim(str_replace('\\', '/', DIR_IMAGE), '/'), rtrim(str_replace('\\', '/', DIR_SYSTEM), '/')
        );
        $directory = rtrim(str_replace('\\', '/', $directory), '/');
        while ($directory !== '' && !in_array($directory, $roots, true) && is_dir($directory)) {
            $items = array_diff(scandir($directory), array('.', '..'));
            if ($items) { break; }
            @rmdir($directory);
            $directory = dirname($directory);
        }
    }

    private function removeTree($directory) {
        if (!is_dir($directory)) { return; }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            if ($item->isDir() && !$item->isLink()) { @rmdir($item->getPathname()); }
            else { @unlink($item->getPathname()); }
        }
        @rmdir($directory);
    }
}

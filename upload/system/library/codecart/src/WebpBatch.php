<?php
namespace CodeCart\Core;

/** Private, resumable, bounded image-conversion manifest; no database or recurring polling. */
final class WebpBatch {
    private const HEADER = 1024;
    private const TTL = 86400;
    private string $path;

    public function __construct(string $directory, string $owner) {
        $this->path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . 'cc-webp-' . hash('sha256', $owner) . '.queue';
    }

    private function write($handle, string $data): void {
        for ($offset = 0, $length = strlen($data); $offset < $length; $offset += $count) {
            $count = fwrite($handle, substr($data, $offset));
            if (!$count) { throw new \RuntimeException('Unable to write WebP queue.'); }
        }
    }

    private function save($handle, array $state): void {
        $json = json_encode($state, JSON_THROW_ON_ERROR);
        if (strlen($json) >= self::HEADER || fseek($handle, 0) !== 0) { throw new \RuntimeException('Invalid WebP queue state.'); }
        $this->write($handle, str_pad($json, self::HEADER, ' '));
        if (!fflush($handle)) { throw new \RuntimeException('Unable to flush WebP queue.'); }
    }

    public function step(string $root, callable $convert, bool $cancel = false, int $limit = 25): array {
        if (is_link($this->path)) { throw new \RuntimeException('Invalid WebP queue path.'); }
        $handle = fopen($this->path, 'c+b');
        if (!$handle) { throw new \RuntimeException('Unable to open WebP queue.'); }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) { throw new \RuntimeException('WebP conversion already running.'); }
            if ($cancel) {
                if (!ftruncate($handle, 0)) { throw new \RuntimeException('Unable to cancel WebP queue.'); }
                return array('done'=>true, 'cancelled'=>true, 'converted'=>0, 'skipped'=>0, 'failed'=>0, 'total'=>0, 'next_offset'=>0);
            }
            $stat = fstat($handle);
            $state = null;
            if ($stat['size'] >= self::HEADER && $stat['mtime'] >= time() - self::TTL) {
                $state = json_decode(trim((string)fread($handle, self::HEADER)), true);
            }
            if (!is_array($state) || !isset($state['cursor'], $state['total'], $state['next_offset'], $state['converted'], $state['skipped'], $state['failed'])) {
                if (!ftruncate($handle, 0) || fseek($handle, self::HEADER) !== 0) { throw new \RuntimeException('Unable to initialize WebP queue.'); }
                $state = array('cursor'=>self::HEADER, 'total'=>0, 'next_offset'=>0, 'converted'=>0, 'skipped'=>0, 'failed'=>0);
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
                    if ($file->isFile() && !$file->isLink() && in_array(strtolower($file->getExtension()), array('jpg','jpeg','png'), true)) {
                        $this->write($handle, base64_encode($file->getPathname()) . "\n");
                        $state['total']++;
                    }
                }
                $this->save($handle, $state);
            }
            $limit = max(1, min(25, $limit));
            $deadline = microtime(true) + 5.0;
            for ($i = 0; $i < $limit && $state['next_offset'] < $state['total']; $i++) {
                if (fseek($handle, $state['cursor']) !== 0 || ($line = fgets($handle)) === false) { throw new \RuntimeException('Incomplete WebP queue.'); }
                $state['cursor'] = ftell($handle);
                $file = base64_decode(trim($line), true);
                $real = is_string($file) && !is_link($file) ? realpath($file) : false;
                $inside = $real && is_file($real) && str_starts_with(str_replace('\\','/',$real), rtrim(str_replace('\\','/',$root), '/') . '/');
                $result = $inside ? $convert($real) : null;
                $state[$result === true ? 'converted' : ($result === null ? 'skipped' : 'failed')]++;
                $state['next_offset']++;
                // Persist progress after each item; a lost browser response never restarts the scan.
                $this->save($handle, $state);
                if (microtime(true) >= $deadline) { break; }
            }
            $state['done'] = $state['next_offset'] >= $state['total'];
            if ($state['done'] && !ftruncate($handle, 0)) { throw new \RuntimeException('Unable to finish WebP queue.'); }
            unset($state['cursor']);
            return $state;
        } finally {
            fclose($handle);
        }
    }

    public static function expired(string $path): bool {
        if (!preg_match('/^cc-webp-[a-f0-9]{64}\.queue$/D', basename($path)) || is_link($path)) { return false; }
        $handle = @fopen($path, 'r+b');
        if (!$handle) { return false; }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) { return false; }
            $stat = fstat($handle);
            return $stat['mtime'] < time() - self::TTL && @unlink($path);
        } finally {
            fclose($handle);
        }
    }
}

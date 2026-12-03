<?php
namespace CodeCart\Extension\MonobankPayment;

final class PaymentService {
    private const INVOICE_VALIDITY = 86400;
    private const PUBLIC_KEY_REFRESH_INTERVAL = 300;

    private $registry;
    private $db;
    private $config;
    private $log;
    private ?InvoiceGateway $gateway;

    public function __construct($registry, ?InvoiceGateway $gateway = null) {
        $this->gateway = $gateway;
        $this->registry = $registry;
        $this->db = $registry->get('db');
        $this->config = $registry->get('config');
        $this->log = $registry->get('log');
    }

    public function ensureRegistered(): void {
        if (!class_exists(__NAMESPACE__ . '\\ApiClient', false)) {
            try { (new \CodeCart\Core\ModernExtensionRegistry($this->registry))->refresh(); } catch (\Throwable $e) {}
        }
    }

    public function api(): InvoiceGateway {
        return $this->gateway ?? new ApiClient((string)$this->config->get('payment_monobank_modern_token'));
    }

    public function createInvoice(array $order, $redirectUrl, $webhookUrl): array {
        $orderId = (int)$order['order_id'];
        $currency = isset($order['currency_code']) ? strtoupper((string)$order['currency_code']) : '';
        if ($currency !== 'UAH') { throw new \RuntimeException('Monobank module supports UAH orders only.'); }
        $currencyValue = isset($order['currency_value']) ? (float)$order['currency_value'] : 1.0;
        if ($currencyValue <= 0) { $currencyValue = 1.0; }
        $amount = (int)round(((float)$order['total'] * $currencyValue) * 100, 0, PHP_ROUND_HALF_UP);
        if ($amount < 1) { throw new \RuntimeException('Order total must be greater than zero.'); }

        $lockName = 'cc_mono_' . substr(hash('sha256', DB_DATABASE . '|' . DB_PREFIX . '|' . $orderId), 0, 48);
        $lock = $this->db->query("SELECT GET_LOCK('" . $this->db->escape($lockName) . "', 10) AS acquired");
        if (!$lock->num_rows || (int)$lock->row['acquired'] !== 1) { throw new \RuntimeException('Payment request is already being processed.'); }
        try {
            $table = DB_PREFIX . 'monobank_modern_invoice';
            // Require migration before any external write.
            $this->db->query("SELECT event_hash FROM " . DB_PREFIX . "monobank_modern_webhook_pending LIMIT 0");
            $paid = $this->db->query("SELECT * FROM {$table} WHERE order_id={$orderId} AND status IN ('success','reversed') ORDER BY monobank_invoice_id DESC LIMIT 1");
            if ($paid->num_rows) { return array('reconciliation'=>$this->result($paid->row)); }
            $existing = $this->db->query("SELECT *, UNIX_TIMESTAMP(date_added) AS added, UNIX_TIMESTAMP(date_modified) AS updated FROM {$table} WHERE order_id={$orderId} ORDER BY monobank_invoice_id DESC LIMIT 1");
            if ($existing->num_rows) {
                $row = $existing->row;
                $status = (string)$row['status'];
                if (in_array($status, array('creating','unknown'), true)) {
                    $reconciled = $this->reconcileUnknown($row);
                    if ($reconciled) { return array('reconciliation'=>$reconciled); }
                    throw new \RuntimeException('Previous payment creation is unresolved.', 409);
                }
                if (in_array($status, array('created','processing','hold'), true) && (int)$row['amount'] === $amount
                    && !empty($row['page_url']) && time() - (int)$row['added'] < self::INVOICE_VALIDITY - 600) {
                    return array('invoiceId'=>(string)$row['invoice_id'],'pageUrl'=>(string)$row['page_url'],'reused'=>true);
                }
                if ($status !== 'rejected') {
                    $verified = $this->verifyStatus($row, (string)$row['invoice_id']);
                    if (empty($verified['handled']) || !empty($verified['stale']) || !in_array($verified['status'] ?? '', array('failure','expired'), true)) {
                        return array('reconciliation'=>$verified);
                    }
                }
            }

            $reference = 'CC-' . $orderId . '-' . bin2hex(random_bytes(16));
            $placeholder = 'pending:' . bin2hex(random_bytes(16));
            // Durable intent must exist before the bank receives a request.
            $this->db->query("INSERT INTO {$table} SET order_id={$orderId}, invoice_id='" . $placeholder . "', reference='" . $reference . "', amount=" . $amount . ", currency='UAH', status='creating', date_added=NOW(), date_modified=NOW()");
            $email = isset($order['email']) ? trim((string)$order['email']) : '';
            $payload = array(
                'amount' => $amount,
                'ccy' => 980,
                'merchantPaymInfo' => array(
                    'reference' => $reference,
                    'destination' => 'CodeCart order #' . $orderId,
                    'comment' => 'Order #' . $orderId,
                    'customerEmails' => $email !== '' ? array($email) : array()
                ),
                'redirectUrl' => (string)$redirectUrl,
                'webHookUrl' => (string)$webhookUrl,
                'validity' => self::INVOICE_VALIDITY,
                'paymentType' => 'debit'
            );
            try {
                $result = $this->api()->createInvoice($payload);
            } catch (\Throwable $e) {
                // Only documented definitive client rejections allow a fresh attempt.
                $status = in_array($e->getCode(), array(400,403,405), true) ? 'rejected' : 'unknown';
                $this->db->query("UPDATE {$table} SET status='" . $status . "', date_modified=NOW() WHERE invoice_id='" . $placeholder . "' AND status='creating'");
                if ($status === 'unknown') { throw new \RuntimeException('Previous payment creation is unresolved.', 409, $e); }
                throw $e;
            }
            if (empty($result['invoiceId']) || empty($result['pageUrl'])) {
                $this->db->query("UPDATE {$table} SET status='unknown',date_modified=NOW() WHERE invoice_id='" . $placeholder . "' AND status='creating'");
                throw new \RuntimeException('Previous payment creation is unresolved.', 409);
            }
            $invoice = $this->db->escape((string)$result['invoiceId']);
            $page = $this->db->escape((string)$result['pageUrl']);
            $this->db->query("UPDATE {$table} SET invoice_id='" . $invoice . "', page_url='" . $page . "', status=IF(status IN ('creating','unknown'),'created',status), date_modified=NOW() WHERE order_id={$orderId} AND reference='" . $reference . "' AND invoice_id IN ('" . $placeholder . "','" . $invoice . "')");
            $saved = $this->db->query("SELECT * FROM {$table} WHERE order_id={$orderId} AND invoice_id='" . $invoice . "' AND reference='" . $reference . "' LIMIT 1");
            if (!$saved->num_rows) { throw new \RuntimeException('Payment mapping requires reconciliation.', 409); }
            if (!in_array($saved->row['status'], array('created','processing','hold'), true)) { return array('reconciliation'=>$this->result($saved->row)); }
            return $result;
        } finally {
            try { $this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($lockName) . "')"); } catch (\Throwable $ignored) {}
        }
    }

    public function verifyWebhook($body, $signature): bool {
        $signature = trim((string)$signature);
        if ($signature === '' || base64_decode($signature, true) === false) { return false; }
        $verifier = new WebhookVerifier();
        $key = $this->loadPublicKey(false);
        if ($key !== '' && $verifier->verify($body, $signature, $key)) { return true; }
        $key = $this->loadPublicKey(true);
        return $key !== '' && $verifier->verify($body, $signature, $key);
    }

    public function processWebhook(array $payload): array {
        $invoiceId = trim((string)($payload['invoiceId'] ?? ''));
        $status = trim((string)($payload['status'] ?? ''));
        $modified = trim((string)($payload['modifiedDate'] ?? ''));
        $reference = trim((string)($payload['reference'] ?? ''));
        if ($invoiceId === '' || strlen($invoiceId)>128 || str_starts_with($invoiceId,'pending:') || strlen($reference)>128 ||
            !in_array($status,array('created','processing','hold','success','failure','reversed','expired'),true) ||
            strlen($modified)>40 || strtotime($modified)===false) { throw new \RuntimeException('Invalid Monobank webhook payload.'); }
        $table = DB_PREFIX . 'monobank_modern_invoice';
        $id = $this->db->escape($invoiceId);
        $ref = $this->db->escape($reference);
        $date = $this->db->escape($modified);
        $this->db->beginTransaction();
        try {
            $q = $this->db->query("SELECT * FROM {$table} WHERE invoice_id='" . $id . "' FOR UPDATE");
            if (!$q->num_rows && $reference !== '' && isset($payload['amount'],$payload['ccy']) && (int)$payload['ccy']===980) {
                $pending = $this->db->query("SELECT * FROM {$table} WHERE reference='" . $ref . "' AND amount=" . (int)$payload['amount'] . " AND status IN ('creating','unknown') AND invoice_id LIKE 'pending:%' FOR UPDATE");
                if ($pending->num_rows===1) {
                    $this->db->query("UPDATE {$table} SET invoice_id='" . $id . "' WHERE monobank_invoice_id=" . (int)$pending->row['monobank_invoice_id']);
                    $q = $pending;
                    $q->row['invoice_id'] = $invoiceId;
                }
            }
            if (!$q->num_rows) {
                $this->rememberUnmatched($payload,$invoiceId,$reference,$status,$modified);
                $this->db->commit();
                return array('handled'=>false,'reason'=>'invoice_not_found','retained'=>true);
            }
            $row = $q->row;
            if (($reference !== '' && $reference !== (string)$row['reference']) ||
                ($status==='success' && (!isset($payload['amount'],$payload['ccy']) || (int)$payload['amount']!==(int)$row['amount'] || (int)$payload['ccy']!==980))) {
                $this->rememberUnmatched($payload,$invoiceId,$reference,$status,$modified);
                $this->db->commit();
                return array('handled'=>false,'reason'=>'amount_or_reference_mismatch','retained'=>true);
            }
            if (!empty($row['modified_date'])) {
                $incomingTs = strtotime($modified);
                $storedTs = strtotime((string)$row['modified_date']);
                $replay = $incomingTs===$storedTs && (string)$row['status']===$status;
                if ($storedTs!==false && $incomingTs<=$storedTs && !$replay) {
                    $this->db->commit(); return array('handled'=>true,'stale'=>true,'order_id'=>(int)$row['order_id']);
                }
            }
            if (($row['status']==='success' && !in_array($status,array('success','reversed'),true)) || ($row['status']==='reversed' && $status!=='reversed')) {
                $this->db->commit(); return array('handled'=>true,'stale'=>true,'order_id'=>(int)$row['order_id']);
            }
            $this->db->query("UPDATE {$table} SET status='" . $status . "', modified_date='" . $date . "', date_modified=NOW() WHERE invoice_id='" . $id . "'");
            $other = $this->db->query("SELECT monobank_invoice_id FROM {$table} WHERE order_id=" . (int)$row['order_id'] . " AND invoice_id<>'" . $id . "' AND (status IN ('success','reversed') OR monobank_invoice_id>" . (int)$row['monobank_invoice_id'] . ") LIMIT 1");
            $stale = $other->num_rows && $status!=='success';
            $this->db->query("UPDATE " . DB_PREFIX . "monobank_modern_webhook_pending SET resolved=1 WHERE invoice_id='" . $id . "' AND modified_date='" . $date . "' AND status='" . $status . "' AND reference='" . $ref . "' AND amount=" . (int)($payload['amount'] ?? 0) . " AND ccy=" . (int)($payload['ccy'] ?? 0));
            $this->db->commit();
            return array('handled'=>true,'stale'=>(bool)$stale,'order_id'=>(int)$row['order_id'],'status'=>$status,'invoice_id'=>$invoiceId,'modified_date'=>$modified);
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    private function result(array $row): array {
        return array('handled'=>true,'stale'=>false,'order_id'=>(int)$row['order_id'],'status'=>(string)$row['status'],'invoice_id'=>(string)$row['invoice_id'],'modified_date'=>(string)$row['modified_date']);
    }

    private function rememberUnmatched(array $payload, string $invoiceId, string $reference, string $status, string $modified): void {
        $amount = max(0,(int)($payload['amount'] ?? 0));
        $ccy = max(0,(int)($payload['ccy'] ?? 0));
        $hash = hash('sha256',json_encode(array($invoiceId,$reference,$status,$modified,$amount,$ccy),JSON_THROW_ON_ERROR));
        // Retain only reconciliation fields, not card/wallet details.
        $this->db->query("INSERT INTO " . DB_PREFIX . "monobank_modern_webhook_pending SET event_hash='" . $hash . "', invoice_id='" . $this->db->escape($invoiceId) . "', reference='" . $this->db->escape($reference) . "', status='" . $status . "', amount=" . $amount . ", ccy=" . $ccy . ", modified_date='" . $this->db->escape($modified) . "', date_added=NOW() ON DUPLICATE KEY UPDATE event_hash=VALUES(event_hash)");
    }

    private function verifyStatus(array $row, string $invoiceId): array {
        $status = $this->api()->invoiceStatus($invoiceId);
        if (($status['invoiceId'] ?? '')!==$invoiceId || ($status['reference'] ?? '')!==$row['reference'] ||
            (int)($status['amount'] ?? -1)!==(int)$row['amount'] || (int)($status['ccy'] ?? 0)!==980) {
            throw new \RuntimeException('Bank status could not be matched to the local payment.',409);
        }
        return $this->processWebhook($status);
    }

    private function reconcileUnknown(array $row): ?array {
        if (time()-(int)$row['updated']<60) { return null; }
        $this->db->query("UPDATE " . DB_PREFIX . "monobank_modern_invoice SET date_modified=NOW() WHERE monobank_invoice_id=" . (int)$row['monobank_invoice_id']);
        $from = max(0,(int)$row['added']-60);
        $to = min(time(),$from+self::INVOICE_VALIDITY+600);
        $matches = array();
        foreach (($this->api()->statement($from,$to)['list'] ?? array()) as $entry) {
            if (($entry['reference'] ?? '')===$row['reference'] && (int)($entry['amount'] ?? -1)===(int)$row['amount'] && (int)($entry['ccy'] ?? 0)===980 && !empty($entry['invoiceId'])) {
                $matches[(string)$entry['invoiceId']]=true;
            }
        }
        // An empty statement cannot prove that no unpaid invoice was created.
        if (count($matches)!==1) { return null; }
        return $this->verifyStatus($row,(string)array_key_first($matches));
    }

    private function loadPublicKey($refresh): string {
        $dir = rtrim(DIR_STORAGE, '/\\') . '/codecart/monobank_payment';
        $file = $dir . '/pubkey.txt';
        if (!$refresh && is_file($file)) {
            $value = trim((string)file_get_contents($file));
            if ($value !== '') { return $value; }
        }
        if ($refresh && is_file($file) && time() - (int)filemtime($file) < self::PUBLIC_KEY_REFRESH_INTERVAL) { return ''; }
        try { $value = trim($this->api()->publicKey()); } catch (\Throwable $e) { $this->safeLog('pubkey_error', $e->getMessage()); return ''; }
        if ($value !== '') {
            if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
            $tmp = $file . '.tmp.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $value, LOCK_EX) !== false) { @rename($tmp, $file); }
        }
        return $value;
    }

    public function safeLog($operation, $message): void {
        if (!$this->config->get('payment_monobank_modern_debug') || !$this->log) { return; }
        $message = preg_replace('/[A-Za-z0-9_\-]{30,}/', '[masked]', (string)$message);
        $this->log->write('MonobankModern ' . preg_replace('/[^a-z0-9_.-]/i', '', (string)$operation) . ': ' . $message);
    }
}

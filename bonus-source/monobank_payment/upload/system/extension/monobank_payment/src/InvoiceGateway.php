<?php
namespace CodeCart\Extension\MonobankPayment;
interface InvoiceGateway {
    public function createInvoice(array $payload): array;
    public function invoiceStatus(string $invoiceId): array;
    public function statement(int $from, int $to): array;
    public function publicKey(): string;
}

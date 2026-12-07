<?php
declare(strict_types=1);
namespace Nexora\Services;

use Nexora\Domain\Input;
use Nexora\Domain\Money;
use Nexora\Http\Problem;
use Nexora\Repositories\Tenant;

final class Billing
{
    public const METHODS = ['cash','upi','bank_transfer','cheque','card'];

    public function __construct(private readonly Tenant $t) {}

    private function table(bool $quote): string { return $quote ? 'quotations' : 'invoices'; }
    private function itemTable(bool $quote): string { return $quote ? 'quotation_items' : 'invoice_items'; }
    private function fk(bool $quote): string { return $quote ? 'quotation_id' : 'invoice_id'; }

    public static function lineAmounts(int $quantity, int $price, int $discount, int $tax): array
    {
        $subtotal = Money::ratio([$quantity, $price, 10000 - $discount], 10000000);
        $taxAmount = Money::ratio([$subtotal, $tax], 10000);
        return ['subtotal_minor' => $subtotal, 'tax_minor' => $taxAmount, 'total_minor' => $subtotal + $taxAmount];
    }

    public function save(bool $quote, int $id, array $data): int
    {
        $customer = $this->t->find('customers', Input::id($data['customer_id'] ?? null));
        $from = Input::date($data['document_date'] ?? null, 'Issue date');
        $due = Input::date($data['due_date'] ?? null, $quote ? 'Valid through date' : 'Due date');
        if ($due < $from || $customer['archived_at']) {
            throw new Problem('Choose an active customer and a due date on or after the document date.');
        }
        $raw = $data['items'] ?? [];
        if (!is_array($raw) || !$raw || count($raw) > 100) {
            throw new Problem('Enter between 1 and 100 line items.');
        }
        $items = [];
        $subtotal = $taxTotal = 0;
        foreach (array_values($raw) as $index => $item) {
            if (!is_array($item)) {
                throw new Problem('A line item is invalid.');
            }
            $quantity = Money::parse($item['quantity'] ?? '', 3, 'Quantity', 100000000);
            if (!$quantity) {
                throw new Problem('Every line item must have a positive quantity.');
            }
            $scale = $this->t->scale();
            $price = Money::parse($item['price'] ?? '', $scale, 'Unit price');
            $discount = Money::parse($item['discount'] ?? '0', 2, 'Discount percentage', 10000);
            $tax = Money::parse($item['tax'] ?? '0', 2, 'Tax percentage', 10000);
            $amounts = self::lineAmounts($quantity, $price, $discount, $tax);
            $subtotal += $amounts['subtotal_minor'];
            $taxTotal += $amounts['tax_minor'];
            if ($subtotal + $taxTotal > 99999999999999) {
                throw new Problem('Document total exceeds the allowed limit.');
            }
            $items[] = [
                'position_no' => $index + 1, 'description' => Input::text($item, 'description', 500),
                'unit' => Input::text($item, 'unit', 25), 'quantity_milli' => $quantity, 'price_minor' => $price,
                'discount_bps' => $discount, 'tax_bps' => $tax
            ] + $amounts;
        }

        $values = [
            'customer_id' => $customer['id'], 'document_date' => $from, 'due_date' => $due,
            'subtotal_minor' => $subtotal, 'tax_minor' => $taxTotal, 'total_minor' => $subtotal + $taxTotal,
            'notes' => Input::text($data, 'notes', 2000, false), 'terms' => Input::text($data, 'terms', 2000, false),
        ];
        return $this->t->db->transaction(function () use ($quote, $id, $values, $items) {
            $table = $this->table($quote);
            $itemTable = $this->itemTable($quote);
            $fk = $this->fk($quote);
            if ($id) {
                $row = $this->t->find($table, $id, true);
                if ($row['status'] !== 'draft') {
                    throw new Problem('Only a draft document can be edited.', 409);
                }
                $this->t->update($table, $id, $values);
                $this->t->db->query("DELETE FROM $itemTable WHERE organization_id=? AND $fk=?", [$this->t->id, $id]);
            } else {
                $id = $this->t->insert($table, $values + ['currency' => $this->t->currency()]);
            }
            foreach ($items as $item) {
                $this->t->insert($itemTable, [$fk => $id] + $item);
            }
            $this->t->audit('document.draft_saved', $table, $id);
            return $id;
        });
    }

    public function items(bool $quote, int $id): array
    {
        $table = $this->itemTable($quote);
        $fk = $this->fk($quote);
        return $this->t->db->all("SELECT * FROM $table WHERE organization_id=? AND $fk=? ORDER BY position_no", [$this->t->id, $id]);
    }

    public function duplicate(bool $quote, int $id, bool $conversion = false): int
    {
        return $this->t->db->transaction(function () use ($quote, $id, $conversion) {
            $previous = $this->t->find($this->table($quote), $id, true);
            if ($conversion && $previous['status'] === 'converted') {
                return (int) $this->t->db->scalar('SELECT id FROM invoices WHERE organization_id=? AND quotation_id=?', [$this->t->id, $id]);
            }
            if ($conversion && (!$quote || $previous['status'] !== 'accepted')) {
                throw new Problem('Only an accepted quotation can be converted.', 409);
            }
            $customer = $this->t->find('customers', (int) $previous['customer_id']);
            if ($customer['archived_at']) {
                throw new Problem('Restore the customer before creating a new document.');
            }
            if ($previous['currency'] !== $this->t->currency()) {
                throw new Problem('This document uses a different currency.');
            }
            $table = $this->table($quote && !$conversion);
            $days = (int) $customer['payment_days'];
            $new = $this->t->insert($table, array_intersect_key($previous, array_flip([
                'customer_id','currency','notes','terms','subtotal_minor','tax_minor','total_minor',
            ])) + [
                'document_date' => $this->t->today(),
                'due_date' => (new \DateTimeImmutable($this->t->today()))->modify("+$days days")->format('Y-m-d'),
            ] + ($conversion ? ['quotation_id' => $id] : []));
            foreach ($this->items($quote, $id) as $item) {
                unset($item['id'], $item['organization_id'], $item[$this->fk($quote)]);
                $this->t->insert($this->itemTable($quote && !$conversion), [$this->fk($quote && !$conversion) => $new] + $item);
            }
            if ($conversion) {
                $this->t->update('quotations', $id, ['status' => 'converted']);
            }
            $this->t->audit($conversion ? 'quotation.converted' : 'document.duplicated', $table, $new, ['source' => $id]);
            return $new;
        });
    }

    public function transition(bool $quote, int $id, string $action, ?string $reason): void
    {
        $table = $this->table($quote);
        $this->t->db->transaction(function () use ($quote, $id, $table, $action, $reason) {
            $doc = $this->t->find($table, $id, true);
            $status = match (($quote ? 'q' : 'i') . ':' . $doc['status'] . ':' . $action) {
                'q:draft:send' => 'sent',
                'q:sent:accept' => 'accepted',
                'q:sent:reject' => 'rejected',
                'q:sent:expire' => 'expired',
                'i:draft:issue' => (int) $doc['total_minor'] === 0 ? 'paid' : 'issued',
                'i:draft:cancel', 'i:issued:cancel' => 'cancelled',
                default => throw new Problem('This action is unavailable in the current status.', 409),
            };
            if ($action === 'accept' && $doc['due_date'] < $this->t->today()) {
                throw new Problem('The quotation has passed its validity date.');
            }
            if ($action === 'expire' && $doc['due_date'] >= $this->t->today()) {
                throw new Problem('The quotation has not passed its validity date.');
            }
            $values = ['status' => $status];
            if ($status === 'cancelled') {
                if (!$reason || $doc['paid_minor'] > 0) {
                    throw new Problem('Give a cancellation reason and reverse any active payments first.');
                }
                $values['cancel_reason'] = $reason;
            }
            if (in_array($action, ['issue','send'], true)) {
                $sequence = $quote ? 'quote_sequence' : 'invoice_sequence';
                $prefix = $quote ? 'quote_prefix' : 'invoice_prefix';
                $settings = $this->t->db->one('SELECT * FROM organization_settings WHERE organization_id=? FOR UPDATE', [$this->t->id]);
                $organization = $this->t->db->one('SELECT * FROM organizations WHERE id=?', [$this->t->id]);
                $next = (int) $settings[$sequence] + 1;
                $customer = $this->t->find('customers', (int) $doc['customer_id']);
                if ($customer['archived_at']) {
                    throw new Problem('Choose an active customer before issuing the document.');
                }
                $values += [
                    'number' => $settings[$prefix] . '-' . substr($doc['document_date'], 0, 4) . '-' . str_pad((string) $next, 5, '0', STR_PAD_LEFT),
                    'customer_snapshot' => json_encode(array_intersect_key($customer, array_flip(['name','contact','email','phone','billing_address','shipping_address','gstin'])), JSON_THROW_ON_ERROR),
                    'organization_snapshot' => json_encode($this->brand($organization, $settings), JSON_THROW_ON_ERROR),
                ];
                $this->t->db->update('organization_settings', [$sequence => $next], 'organization_id=?', [$this->t->id]);
            }
            $this->t->update($table, $id, $values);
            $this->t->audit('document.' . $status, $table, $id, $reason ? ['reason' => $reason] : []);
        });
    }

    public function brand(?array $organization = null, ?array $settings = null): array
    {
        return array_intersect_key($organization ?? $this->t->org, array_flip(['name','address','phone','email','gstin','logo_id']))
            + array_intersect_key($settings ?? $this->t->settings, array_flip(['accent','template','payment_instructions','invoice_terms','invoice_footer','signature_id']));
    }

    public function payment(int $invoice, array $data): int
    {
        $amount = Money::parse($data['amount'] ?? null, $this->t->scale());
        $date = Input::date($data['paid_on'] ?? null, 'Payment date');
        $method = Input::choice($data['method'] ?? null, self::METHODS, 'payment method');
        $reference = Input::text($data, 'reference', 100, false);
        $token = Input::text($data, 'request_key', 32);
        if ($amount === 0 || !preg_match('/^[a-f0-9]{32}$/', $token) || $date > $this->t->today()) {
            throw new Problem('Enter a positive amount and a valid payment date.');
        }
        if ($method !== 'cash' && $reference === null) {
            throw new Problem('Enter a payment reference for non-cash payments.');
        }
        return $this->t->db->transaction(function () use ($invoice, $amount, $date, $method, $reference, $token) {
            $doc = $this->t->find('invoices', $invoice, true);
            $duplicate = $this->t->db->one('SELECT * FROM payments WHERE organization_id=? AND request_key=?', [$this->t->id, $token]);
            if ($duplicate) {
                if ((int) $duplicate['invoice_id'] === $invoice && (int) $duplicate['amount_minor'] === $amount &&
                    $duplicate['paid_on'] === $date && $duplicate['method'] === $method && $duplicate['reference'] === $reference) {
                    return (int) $duplicate['id'];
                }
                throw new Problem('This payment request was already used.', 409);
            }
            if (!in_array($doc['status'], ['issued','partially_paid'], true) || $amount > (int) $doc['total_minor'] - (int) $doc['paid_minor']) {
                throw new Problem('The payment exceeds the invoice balance or the invoice is closed.', 409);
            }
            $payment = $this->t->insert('payments', [
                'invoice_id' => $invoice, 'request_key' => $token, 'amount_minor' => $amount, 'paid_on' => $date,
                'method' => $method, 'reference' => $reference, 'created_by' => $this->t->userId,
            ]);
            $this->updateBalance($doc, (int) $doc['paid_minor'] + $amount);
            $this->t->audit('payment.recorded', 'payment', $payment, ['invoice' => $invoice]);
            return $payment;
        });
    }

    public function reverse(int $id, string $reason): void
    {
        $payment = $this->t->find('payments', $id);
        $this->t->db->transaction(function () use ($payment, $id, $reason) {
            $doc = $this->t->find('invoices', (int) $payment['invoice_id'], true);
            $payment = $this->t->find('payments', $id, true);
            if ($payment['reversed_at']) {
                throw new Problem('This payment was already reversed.', 409);
            }
            $this->t->update('payments', $id, ['reversed_at' => gmdate('Y-m-d H:i:s'), 'reverse_reason' => $reason]);
            $this->updateBalance($doc, (int) $doc['paid_minor'] - (int) $payment['amount_minor']);
            $this->t->audit('payment.reversed', 'payment', $id, ['invoice' => $doc['id'], 'reason' => $reason]);
        });
    }

    private function updateBalance(array $doc, int $paid): void
    {
        $status = $paid === (int) $doc['total_minor'] ? 'paid' : ($paid > 0 ? 'partially_paid' : 'issued');
        $this->t->update('invoices', (int) $doc['id'], ['paid_minor' => $paid, 'status' => $status]);
    }

    public static function status(array $doc, string $today, bool $quote = false): string
    {
        if ($doc['due_date'] < $today) {
            if ($quote && $doc['status'] === 'sent') {
                return 'expired';
            }
            if (!$quote && in_array($doc['status'], ['issued','partially_paid'], true)) {
                return 'overdue';
            }
        }
        return $doc['status'];
    }
}

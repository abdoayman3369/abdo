<?php

namespace App\Services\Reports;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Manufacturer;
use App\Services\Tenancy\CurrentStore;
use App\Support\Money;
use Carbon\Carbon;

class AgingCache
{
    public function __construct(private CurrentStore $currentStore) {}

    public function refreshCustomer(int $customerId): void
    {
        $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first();
        if (! $customer) {
            return;
        }
        $customer->fill($this->buckets('customer', $customerId, InvoiceType::Sale))->save();
    }

    public function refreshManufacturer(int $manufacturerId): void
    {
        $manufacturer = Manufacturer::query()->whereKey($manufacturerId)->lockForUpdate()->first();
        if (! $manufacturer) {
            return;
        }
        $manufacturer->fill($this->buckets('manufacturer', $manufacturerId, InvoiceType::Purchase))->save();
    }

    public function refreshInvoiceParty(Invoice $invoice): void
    {
        if ($invoice->counterparty_type === 'customer') {
            $this->refreshCustomer((int) $invoice->counterparty_id);
        } elseif ($invoice->counterparty_type === 'manufacturer') {
            $this->refreshManufacturer((int) $invoice->counterparty_id);
        }
    }

    /**
     * @return array<string, string>
     */
    private function buckets(string $type, int $id, InvoiceType $invoiceType): array
    {
        $asOf = Carbon::parse(now($this->currentStore->require()->timezone)->toDateString());
        $buckets = [
            'aging_0_30' => '0.00',
            'aging_31_60' => '0.00',
            'aging_61_90' => '0.00',
            'aging_90_plus' => '0.00',
        ];

        $invoices = Invoice::query()
            ->where('counterparty_type', $type)
            ->where('counterparty_id', $id)
            ->where('type', $invoiceType->value)
            ->whereIn('status', [InvoiceStatus::Posted->value, InvoiceStatus::PartiallyPaid->value])
            ->get(['business_date', 'remaining_amount']);

        foreach ($invoices as $invoice) {
            $days = $invoice->business_date->diffInDays($asOf);
            $key = $days <= 30 ? 'aging_0_30' : ($days <= 60 ? 'aging_31_60' : ($days <= 90 ? 'aging_61_90' : 'aging_90_plus'));
            $buckets[$key] = Money::add($buckets[$key], $invoice->remaining_amount);
        }

        return $buckets;
    }
}

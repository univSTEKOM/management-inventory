<?php

namespace App\Filament\Support\Concerns;

trait FillsPurchaseData
{
    /**
     * Isi state `purchase_data` (unit, sumber dana, data pembelian, dan dokumen invoice)
     * agar tampil konsisten di halaman View maupun Edit Asset.
     */
    protected function fillPurchaseData(array $data, bool $includeFinancial = true): array
    {
        $data['purchase_data'] = $data['purchase_data'] ?? [];

        if (array_key_exists('ownership', $data)) {
            $data['purchase_data']['ownership'] = $data['ownership'];
        }
        if (array_key_exists('unit', $data)) {
            $data['purchase_data']['unit'] = $data['unit'];
        }

        if ($includeFinancial) {
            if ($this->record->purchaseItem) {
                $purchaseItemData = $this->record->purchaseItem->toArray();

                if ($this->record->purchaseItem->purchase) {
                    $purchaseItemData['ownership'] = $this->record->purchaseItem->purchase->ownership;
                    $purchaseItemData['purchase_date'] = $this->record->purchaseItem->purchase->purchase_date;
                }

                $data['purchase_data'] = array_merge($data['purchase_data'], $purchaseItemData);
            } elseif ($this->record->purchase) {
                $data['purchase_data'] = array_merge($data['purchase_data'], $this->record->purchase->toArray());
            }
        }

        $invoiceDocs = $this->record->documents()
            ->where('type', 'invoice')
            ->pluck('document_path')
            ->filter()
            ->values()
            ->all();
        if (! empty($invoiceDocs)) {
            $data['purchase_data']['invoice_document'] = $invoiceDocs;
        }

        return $data;
    }
}

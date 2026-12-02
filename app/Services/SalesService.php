<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Sale;
use App\Models\StockReceivingItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesService
{
    /**
     * Expected line shape: batch_id, quantity, unit_price.
     * The cashier explicitly chooses each batch. Never auto-allocate stock.
     */
    public function checkout(array $data, int $userId): Sale
    {
        return DB::transaction(function () use ($data, $userId) {
            $prepared = [];
            $subtotal = 0.0;

            foreach ($data['items'] as $line) {
                $batch = StockReceivingItem::query()->lockForUpdate()->findOrFail($line['batch_id']);
                $qty = (float) $line['quantity'];
                $remaining = (float) $batch->remaining_quantity;

                if ($qty <= 0 || $qty > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => "Selected batch #{$batch->id} ({$batch->product->name} - {$batch->farmer->name}) does not have enough stock. Requested: {$qty}, Available: {$remaining}.",
                    ]);
                }

                $price = (float) ($line['unit_price'] ?? $batch->selling_price);
                if ($price <= 0) {
                    throw ValidationException::withMessages(['items' => 'Selling price must be greater than zero.']);
                }

                $total = round($qty * $price, 2);
                $subtotal += $total;
                $prepared[] = [$batch, $qty, $price, $total];
            }

            $discount = (float) ($data['discount'] ?? 0);
            $total = round(max(0, $subtotal - $discount), 2);
            $paid = (float) ($data['paid_amount'] ?? 0);

            if ($discount < 0 || $discount > $subtotal || $paid < 0) {
                throw ValidationException::withMessages(['payment' => 'Check discount and payment amounts.']);
            }

            $sale = Sale::create([
                'invoice_no' => 'INV-' . now()->format('ymd-His') . '-' . random_int(100, 999),
                'sold_at' => now(),
                'status' => 'completed',
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'paid_amount' => $paid,
                'balance_amount' => round(max(0, $total - $paid), 2),
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            foreach ($prepared as [$batch, $qty, $price, $lineTotal]) {
                $cost = (float) $batch->buying_price;
                $sale->items()->create([
                    'stock_receiving_item_id' => $batch->id,
                    'product_id' => $batch->product_id,
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'unit_cost' => $cost,
                    'line_total' => $lineTotal,
                    'line_cost' => round($qty * $cost, 2),
                ]);
                $batch->quantity_sold = round((float) $batch->quantity_sold + $qty, 3);
                $batch->save();
            }

            if ($paid > 0) {
                $sale->payments()->create([
                    'method' => $data['payment_method'] ?? 'cash',
                    'amount' => $paid,
                    'reference' => $data['reference'] ?? null,
                    'paid_at' => now(),
                    'received_by' => $userId,
                ]);
            }

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'sale.created',
                'subject_type' => Sale::class,
                'subject_id' => $sale->id,
                'description' => "Invoice {$sale->invoice_no} created with total Rs " . number_format($total, 2),
                'created_at' => now(),
            ]);

            return $sale->load(['items.batch.farmer', 'items.batch.product.unit', 'items.product', 'payments', 'creator']);
        }, 3);
    }

    /**
     * Voids a completed sale, restores stock to the original batches, and writes an audit log.
     */
    public function void(int $saleId, int $userId, string $reason): Sale
    {
        return DB::transaction(function () use ($saleId, $userId, $reason) {
            $sale = Sale::query()->lockForUpdate()->with('items')->findOrFail($saleId);

            if ($sale->status === 'voided') {
                throw ValidationException::withMessages(['sale' => 'This sale is already voided.']);
            }

            foreach ($sale->items as $item) {
                $batch = StockReceivingItem::query()->lockForUpdate()->findOrFail($item->stock_receiving_item_id);
                $batch->quantity_sold = max(0, round((float) $batch->quantity_sold - (float) $item->quantity, 3));
                $batch->save();
            }

            $sale->update([
                'status' => 'voided',
                'voided_at' => now(),
                'void_reason' => $reason,
                'voided_by' => $userId,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'sale.voided',
                'subject_type' => Sale::class,
                'subject_id' => $sale->id,
                'description' => "Sale {$sale->invoice_no} voided. Reason: {$reason}",
                'created_at' => now(),
            ]);

            return $sale->fresh(['items.batch.farmer', 'items.product', 'payments']);
        }, 3);
    }
}

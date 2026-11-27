<?php

namespace Tests\Unit;

use App\Models\StockReceivingItem;
use App\Services\StockService;
use PHPUnit\Framework\TestCase;

class StockCalculationTest extends TestCase
{
    public function test_remaining_stock_formula(): void
    {
        $stockService = new StockService();

        $batch = new StockReceivingItem([
            'quantity_received' => 100.000,
            'quantity_sold' => 35.500,
            'quantity_damaged' => 4.500,
            'quantity_returned' => 10.000,
        ]);

        // 100 - 35.5 - 4.5 - 10 = 50.000
        $remaining = $stockService->remaining($batch);
        $this->assertEquals(50.000, $remaining);

        // Also test model accessor
        $this->assertEquals('50', (string)(float)$batch->remaining_quantity);
    }

    public function test_remaining_stock_cannot_be_negative(): void
    {
        $stockService = new StockService();

        $batch = new StockReceivingItem([
            'quantity_received' => 10.000,
            'quantity_sold' => 8.000,
            'quantity_damaged' => 3.000,
            'quantity_returned' => 2.000,
        ]);

        // 10 - 8 - 3 - 2 = -3 => max(0, -3) = 0
        $remaining = $stockService->remaining($batch);
        $this->assertEquals(0, $remaining);
    }
}

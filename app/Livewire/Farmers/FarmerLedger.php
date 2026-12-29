<?php

namespace App\Livewire\Farmers;

use App\Models\DailyCashClosing;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\Product;
use App\Models\SaleItem;
use App\Services\FarmerPaymentService;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class FarmerLedger extends Component
{
    public Farmer $farmer;

    public bool $showPaymentModal = false;
    public string $paymentAmount = '0.00';
    public string $paymentMethod = 'cash';
    public bool $isAdvance = false;
    public string $paymentReference = '';
    public string $paymentNotes = '';

    public bool $showSlipModal = false;
    public ?int $slipProductId = null;
    public ?string $slipSettledAt = null;

    public function mount(Farmer $farmer): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $this->farmer = $farmer->load(['suppliedProducts.unit', 'payments', 'ledgerEntries']);
    }

    public function openPaymentModal(): void
    {
        abort_unless(Auth::user()?->can('manage farmer payments'), 403);
        $this->paymentAmount = Decimal::max('0.00', $this->farmer->balance, 2);
        $this->paymentMethod = 'cash';
        $this->isAdvance = false;
        $this->paymentReference = '';
        $this->paymentNotes = '';
        $this->showPaymentModal = true;
    }

    public function closePaymentModal(): void
    {
        $this->showPaymentModal = false;
    }

    public function submitPayment(FarmerPaymentService $paymentService): void
    {
        abort_unless(Auth::user()?->can('manage farmer payments'), 403);

        $this->validate([
            'paymentAmount' => 'required|numeric|min:0.01',
            'paymentMethod' => 'required|in:cash,bank,cheque',
            'isAdvance' => 'boolean',
            'paymentReference' => 'nullable|string|max:100',
            'paymentNotes' => 'nullable|string|max:500',
        ]);

        try {
            $paymentService->recordPayment([
                'farmer_id' => $this->farmer->id,
                'amount' => $this->paymentAmount,
                'method' => $this->paymentMethod,
                'is_advance' => $this->isAdvance,
                'reference' => $this->paymentReference,
                'notes' => $this->paymentNotes,
                'paid_at' => now(),
            ], Auth::id());

            session()->flash('success', 'සැපයුම්කරුට ගෙවීම සාර්ථකව සටහන් කරන ලදි.');
            $this->closePaymentModal();
            $this->farmer->refresh();
        } catch (ValidationException $e) {
            if (array_key_exists('closing_date', $e->errors())) {
                $todayStr = now()->toDateString();
                $this->addError('paymentMethod', "අද දින ({$todayStr}) දෛනික මුදල් පියවීම අවසන් කර ඇති බැවින් Cash මගින් ගෙවිය නොහැක. බැංකු (Bank) හෝ චෙක්පත් (Cheque) තෝරන්න.");
            } else {
                $this->addError('paymentAmount', $e->getMessage());
            }
        } catch (\Exception $e) {
            $this->addError('paymentAmount', $e->getMessage());
        }
    }

    public function openSlipModal(int $productId, string $settledAtIso): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        Product::findOrFail($productId);
        $this->slipProductId = $productId;
        $this->slipSettledAt = $settledAtIso;
        $this->showSlipModal = true;
    }

    public function closeSlipModal(): void
    {
        $this->showSlipModal = false;
        $this->slipProductId = null;
        $this->slipSettledAt = null;
    }

    public function getSlipSummaryProperty(): ?array
    {
        if (!$this->slipProductId || !$this->slipSettledAt) {
            return null;
        }

        $product = Product::with('unit')->find($this->slipProductId);
        if (!$product) {
            return null;
        }

        $settledAt = Carbon::parse($this->slipSettledAt);
        $items = SaleItem::query()
            ->with(['sale', 'settledBy'])
            ->where('farmer_id', $this->farmer->id)
            ->where('product_id', $product->id)
            ->where('settlement_status', 'settled')
            ->whereBetween('settled_at', [$settledAt->copy()->subSecond(), $settledAt->copy()->addSecond()])
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->orderBy('id')
            ->get();

        $soldQty = Decimal::sum($items->pluck('quantity'), 3);
        $gross = Decimal::sum($items->pluck('line_total'), 2);
        $payable = Decimal::sum($items->pluck('payable_amount'), 2);
        $commAmt = Decimal::sum($items->pluck('commission_amount'), 2);
        $first = $items->first();

        return [
            'farmer' => $this->farmer,
            'product' => $product,
            'sold_qty' => $soldQty,
            'gross_sales' => $gross,
            'commission_rate' => $first?->commission_rate ?? '0.00',
            'commission_amount' => $commAmt,
            'payable_amount' => $payable,
            'unit_buying_price' => Decimal::gt($soldQty, '0.000', 3) ? Decimal::div($payable, $soldQty, 2) : '0.00',
            'settlement_mode' => $first?->settlement_mode ?? 'commission',
            'settled_at' => $first?->settled_at ?? $settledAt,
            'settled_by' => $first?->settledBy,
            'notes' => $first?->settlement_notes,
            'items' => $items,
        ];
    }

    public function render()
    {
        $ledger = FarmerAccountEntry::where('farmer_id', $this->farmer->id)
            ->latest('entry_date')
            ->latest('id')
            ->take(50)
            ->get();

        $saleItems = SaleItem::query()
            ->with(['sale', 'product.unit'])
            ->where('farmer_id', $this->farmer->id)
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->latest('id')
            ->take(50)
            ->get();

        $todayCashClosed = DailyCashClosing::whereDate('closing_date', now()->toDateString())->exists();

        return view('livewire.farmers.farmer-ledger', compact('ledger', 'saleItems', 'todayCashClosed'))
            ->layout('layouts.app');
    }
}

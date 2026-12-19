<?php

namespace App\Livewire\Expenses;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Services\TreasuryService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class ExpenseList extends Component
{
    use WithPagination;

    public string $search = '';
    public string $selectedCategory = '';
    public string $fromDate = '';
    public string $toDate = '';

    public bool $showModal = false;
    public string $expense_date = '';
    public string $category = 'Transport';
    public string $description = '';
    public string $amount = '0.00';
    public string $payment_method = 'cash';
    public string $reference = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage expenses'), 403);
        $this->expense_date = now()->toDateString();
        $this->fromDate = now()->startOfMonth()->toDateString();
        $this->toDate = now()->toDateString();
    }

    public function openModal(): void
    {
        abort_unless(Auth::user()?->can('manage expenses'), 403);
        $this->expense_date = now()->toDateString();
        $this->category = 'Transport';
        $this->description = '';
        $this->amount = '0.00';
        $this->payment_method = 'cash';
        $this->reference = '';
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function saveExpense(TreasuryService $treasury): void
    {
        abort_unless(Auth::user()?->can('manage expenses'), 403);

        $this->validate([
            'expense_date' => 'required|date',
            'category' => 'required|string|max:50',
            'description' => 'nullable|string|max:300',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,bank,card,cheque',
            'reference' => 'nullable|string|max:100',
        ]);

        $amountDec = Decimal::money($this->amount);

        try {
            $expenseDateStr = \Carbon\Carbon::parse($this->expense_date)->toDateString();
            $runner = function () use ($amountDec, $treasury) {
                DB::transaction(function () use ($amountDec, $treasury) {
                    $exp = Expense::create([
                        'expense_date' => $this->expense_date,
                        'category' => $this->category,
                        'description' => $this->description,
                        'amount' => $amountDec,
                        'payment_method' => $this->payment_method,
                        'reference' => $this->reference,
                        'created_by' => Auth::id(),
                    ]);

                    $treasury->postPaymentMovement(
                        $this->payment_method,
                        'out',
                        'expense',
                        $amountDec,
                        $this->expense_date,
                        "Expense ({$this->category})" . ($this->description ? ": {$this->description}" : ''),
                        Expense::class,
                        $exp->id,
                        $this->reference ?: null,
                        Auth::id()
                    );

                    AuditLog::create([
                        'user_id' => Auth::id(),
                        'action' => 'expense.created',
                        'subject_type' => Expense::class,
                        'subject_id' => $exp->id,
                        'description' => "Recorded expense of Rs " . Decimal::format($amountDec, 2) . " for {$this->category}",
                        'created_at' => now(),
                    ]);
                }, 3);
            };

            if ($this->payment_method === 'cash') {
                $treasury->withCashDateLock($expenseDateStr, $runner);
            } else {
                $runner();
            }

            session()->flash('success', 'Expense recorded successfully.');
            $this->closeModal();
        } catch (\Throwable $e) {
            $this->addError('amount', $e->getMessage());
        }
    }

    public function render()
    {
        $query = Expense::latest('expense_date');

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('description', 'like', '%' . trim($this->search) . '%')
                  ->orWhere('reference', 'like', '%' . trim($this->search) . '%');
            });
        }

        if ($this->selectedCategory) {
            $query->where('category', $this->selectedCategory);
        }

        if ($this->fromDate) {
            $query->whereDate('expense_date', '>=', $this->fromDate);
        }

        if ($this->toDate) {
            $query->whereDate('expense_date', '<=', $this->toDate);
        }

        $expenses = $query->paginate(15);

        $todayTotal = Decimal::money(Expense::whereDate('expense_date', today())->sum('amount'));
        $monthTotal = Decimal::money(Expense::whereYear('expense_date', now()->year)->whereMonth('expense_date', now()->month)->sum('amount'));

        $categories = ['Transport', 'Electricity & Water', 'Labor & Wages', 'Packaging', 'Rent', 'Maintenance', 'Fuel', 'Other'];

        return view('livewire.expenses.expense-list', compact('expenses', 'todayTotal', 'monthTotal', 'categories'))->layout('layouts.app');
    }
}

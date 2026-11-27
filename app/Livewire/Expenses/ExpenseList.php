<?php

namespace App\Livewire\Expenses;

use App\Models\AuditLog;
use App\Models\Expense;
use Illuminate\Support\Facades\Auth;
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
    public float $amount = 0.0;
    public string $payment_method = 'cash';
    public string $reference = '';

    public function mount(): void
    {
        $this->expense_date = now()->toDateString();
        $this->fromDate = now()->startOfMonth()->toDateString();
        $this->toDate = now()->toDateString();
    }

    public function openModal(): void
    {
        $this->expense_date = now()->toDateString();
        $this->category = 'Transport';
        $this->description = '';
        $this->amount = 0.0;
        $this->payment_method = 'cash';
        $this->reference = '';
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function saveExpense(): void
    {
        $this->validate([
            'expense_date' => 'required|date',
            'category' => 'required|string|max:50',
            'description' => 'nullable|string|max:300',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|string|max:30',
            'reference' => 'nullable|string|max:100',
        ]);

        $exp = Expense::create([
            'expense_date' => $this->expense_date,
            'category' => $this->category,
            'description' => $this->description,
            'amount' => $this->amount,
            'payment_method' => $this->payment_method,
            'reference' => $this->reference,
            'created_by' => Auth::id(),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'expense.created',
            'subject_type' => Expense::class,
            'subject_id' => $exp->id,
            'description' => "Recorded expense of Rs {$this->amount} for {$this->category}",
            'created_at' => now(),
        ]);

        session()->flash('success', 'Expense recorded successfully.');
        $this->closeModal();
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

        $todayTotal = Expense::whereDate('expense_date', today())->sum('amount');
        $monthTotal = Expense::whereYear('expense_date', now()->year)->whereMonth('expense_date', now()->month)->sum('amount');

        $categories = ['Transport', 'Electricity & Water', 'Labor & Wages', 'Packaging', 'Rent', 'Maintenance', 'Fuel', 'Other'];

        return view('livewire.expenses.expense-list', compact('expenses', 'todayTotal', 'monthTotal', 'categories'))->layout('layouts.app');
    }
}

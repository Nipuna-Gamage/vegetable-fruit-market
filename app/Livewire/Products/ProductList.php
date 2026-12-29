<?php

namespace App\Livewire\Products;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class ProductList extends Component
{
    use WithPagination;

    public string $search = '';
    public ?int $category_id = null;
    public string $status = 'all';

    public bool $showModal = false;
    public ?int $editingProductId = null;
    public string $name = '';
    public string $sku = '';
    public ?int $prod_category_id = null;
    public ?int $prod_unit_id = null;
    public string $description = '';
    public bool $is_active = true;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage products'), 403);
    }

    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:2|max:150',
            'sku' => 'nullable|string|max:50|unique:products,sku,' . ($this->editingProductId ?? 'NULL'),
            'prod_category_id' => 'nullable|exists:categories,id',
            'prod_unit_id' => 'required|exists:units,id',
            'description' => 'nullable|string|max:500',
            'is_active' => 'boolean',
        ];
    }

    public function openCreateModal(): void
    {
        abort_unless(Auth::user()?->can('manage products'), 403);
        $this->reset(['editingProductId', 'name', 'sku', 'prod_category_id', 'description']);
        $this->prod_unit_id = Unit::first()?->id;
        $this->is_active = true;
        $this->showModal = true;
    }

    public function openEditModal(int $productId): void
    {
        abort_unless(Auth::user()?->can('manage products'), 403);
        $product = Product::findOrFail($productId);
        $this->editingProductId = $product->id;
        $this->name = $product->name;
        $this->sku = $product->sku ?? '';
        $this->prod_category_id = $product->category_id;
        $this->prod_unit_id = $product->unit_id;
        $this->description = $product->description ?? '';
        $this->is_active = (bool) $product->is_active;
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->reset(['editingProductId', 'name', 'sku', 'prod_category_id', 'description']);
    }

    public function save(): void
    {
        abort_unless(Auth::user()?->can('manage products'), 403);
        $this->validate();

        $data = [
            'name' => $this->name,
            'sku' => $this->sku ?: null,
            'category_id' => $this->prod_category_id ?: null,
            'unit_id' => $this->prod_unit_id,
            'description' => $this->description ?: null,
            'is_active' => $this->is_active,
        ];

        $msg = DB::transaction(function () use ($data) {
            if ($this->editingProductId) {
                $product = Product::query()->lockForUpdate()->findOrFail($this->editingProductId);
                $product->update($data);
                $action = 'product.updated';
                $msg = 'Product updated successfully.';
            } else {
                $product = Product::create($data);
                $action = 'product.created';
                $msg = 'Product created successfully.';
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => $action,
                'subject_type' => Product::class,
                'subject_id' => $product->id,
                'description' => "Product {$product->name} saved",
                'created_at' => now(),
            ]);

            return $msg;
        });

        session()->flash('success', $msg);
        $this->closeModal();
    }

    public function render()
    {
        $query = Product::with(['category', 'unit'])
            ->withCount([
                'suppliers as active_suppliers_count' => fn ($q) => $q->where('farmers.is_active', true),
            ])
            ->latest();

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('name', 'like', '%' . trim($this->search) . '%')
                  ->orWhere('sku', 'like', '%' . trim($this->search) . '%');
            });
        }

        if ($this->category_id) {
            $query->where('category_id', $this->category_id);
        }

        if ($this->status === 'active') {
            $query->where('is_active', true);
        } elseif ($this->status === 'inactive') {
            $query->where('is_active', false);
        }

        $products = $query->paginate(12);
        $categories = Category::where('is_active', true)->orderBy('name')->get();
        $units = Unit::where('is_active', true)->orderBy('name')->get();

        return view('livewire.products.product-list', compact('products', 'categories', 'units'))->layout('layouts.app');
    }
}

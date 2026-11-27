<?php

namespace App\Livewire\Products;

use App\Models\Category;
use App\Models\Unit;
use Livewire\Component;

class CategoriesUnits extends Component
{
    // Category form
    public string $categoryName = '';
    public string $categoryDescription = '';
    public ?int $editingCategoryId = null;

    // Unit form
    public string $unitName = '';
    public string $unitSymbol = '';
    public int $unitPrecision = 3;
    public ?int $editingUnitId = null;

    public function saveCategory(): void
    {
        $this->validate([
            'categoryName' => 'required|string|min:2|max:100|unique:categories,name,' . ($this->editingCategoryId ?? 'NULL'),
            'categoryDescription' => 'nullable|string|max:300',
        ]);

        if ($this->editingCategoryId) {
            Category::findOrFail($this->editingCategoryId)->update([
                'name' => $this->categoryName,
                'description' => $this->categoryDescription,
            ]);
            session()->flash('success', 'Category updated.');
        } else {
            Category::create([
                'name' => $this->categoryName,
                'description' => $this->categoryDescription,
                'is_active' => true,
            ]);
            session()->flash('success', 'Category created.');
        }

        $this->reset(['categoryName', 'categoryDescription', 'editingCategoryId']);
    }

    public function editCategory(int $id): void
    {
        $cat = Category::findOrFail($id);
        $this->editingCategoryId = $cat->id;
        $this->categoryName = $cat->name;
        $this->categoryDescription = $cat->description ?? '';
    }

    public function cancelCategory(): void
    {
        $this->reset(['categoryName', 'categoryDescription', 'editingCategoryId']);
    }

    public function saveUnit(): void
    {
        $this->validate([
            'unitName' => 'required|string|min:2|max:50',
            'unitSymbol' => 'required|string|max:10|unique:units,symbol,' . ($this->editingUnitId ?? 'NULL'),
            'unitPrecision' => 'required|integer|min:0|max:4',
        ]);

        if ($this->editingUnitId) {
            Unit::findOrFail($this->editingUnitId)->update([
                'name' => $this->unitName,
                'symbol' => $this->unitSymbol,
                'precision' => $this->unitPrecision,
            ]);
            session()->flash('success', 'Unit updated.');
        } else {
            Unit::create([
                'name' => $this->unitName,
                'symbol' => $this->unitSymbol,
                'precision' => $this->unitPrecision,
                'is_active' => true,
            ]);
            session()->flash('success', 'Unit created.');
        }

        $this->reset(['unitName', 'unitSymbol', 'unitPrecision', 'editingUnitId']);
    }

    public function editUnit(int $id): void
    {
        $u = Unit::findOrFail($id);
        $this->editingUnitId = $u->id;
        $this->unitName = $u->name;
        $this->unitSymbol = $u->symbol;
        $this->unitPrecision = $u->precision;
    }

    public function cancelUnit(): void
    {
        $this->reset(['unitName', 'unitSymbol', 'unitPrecision', 'editingUnitId']);
    }

    public function render()
    {
        $categories = Category::withCount('products')->get();
        $units = Unit::withCount('products')->get();

        return view('livewire.products.categories-units', compact('categories', 'units'))->layout('layouts.app');
    }
}

<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\Product;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Roles & Permissions
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);

        $permissions = [
            'view dashboard',
            'manage pos',
            'override pos price',
            'void sales',
            'manage farmers',
            'manage products',
            'manage stock',
            'manage farmer payments',
            'allow farmer advance',
            'manage expenses',
            'view reports',
            'export reports',
            'view customers',
            'manage customers',
            'manage cash book',
            'close daily cash',
            'manage bank register',
            'manage backups',
            'manage users',
            'manage settings',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        $adminRole->syncPermissions(Permission::all());
        $managerRole->syncPermissions([
            'view dashboard',
            'manage pos',
            'override pos price',
            'void sales',
            'manage farmers',
            'manage products',
            'manage stock',
            'manage farmer payments',
            'allow farmer advance',
            'manage expenses',
            'view reports',
            'export reports',
            'view customers',
            'manage customers',
            'manage cash book',
            'close daily cash',
            'manage bank register',
        ]);
        $cashierRole->syncPermissions([
            'view dashboard',
            'manage pos',
            'view customers',
            'manage customers',
        ]);

        // 2. Users
        $admin = User::firstOrCreate(
            ['email' => 'admin@market.com'],
            ['name' => 'System Admin', 'password' => Hash::make('password')]
        );
        $admin->syncRoles(['admin']);

        $manager = User::firstOrCreate(
            ['email' => 'manager@market.com'],
            ['name' => 'Market Manager', 'password' => Hash::make('password')]
        );
        $manager->syncRoles(['manager']);

        $cashier = User::firstOrCreate(
            ['email' => 'cashier@market.com'],
            ['name' => 'Front Cashier', 'password' => Hash::make('password')]
        );
        $cashier->syncRoles(['cashier']);

        // 3. Units
        $kg = Unit::firstOrCreate(['symbol' => 'kg'], ['name' => 'Kilogram', 'precision' => 3, 'is_active' => true]);
        $g = Unit::firstOrCreate(['symbol' => 'g'], ['name' => 'Gram', 'precision' => 1, 'is_active' => true]);
        $pcs = Unit::firstOrCreate(['symbol' => 'pcs'], ['name' => 'Pieces', 'precision' => 0, 'is_active' => true]);
        $bunch = Unit::firstOrCreate(['symbol' => 'bunch'], ['name' => 'Bunch', 'precision' => 0, 'is_active' => true]);

        // 4. Categories
        $catVeg = Category::firstOrCreate(['name' => 'Vegetables'], ['description' => 'Fresh seasonal vegetables', 'is_active' => true]);
        $catFruit = Category::firstOrCreate(['name' => 'Fruits'], ['description' => 'Local and imported fruits', 'is_active' => true]);
        $catGreens = Category::firstOrCreate(['name' => 'Leafy Greens'], ['description' => 'Fresh green vegetables and herbs', 'is_active' => true]);
        $catRoots = Category::firstOrCreate(['name' => 'Roots & Tubers'], ['description' => 'Potatoes, onions and root crops', 'is_active' => true]);

        // 5. Products
        $pCarrot = Product::firstOrCreate(['sku' => 'VEG-CARROT'], ['name' => 'Carrots (Nuwara Eliya)', 'category_id' => $catVeg->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pTomato = Product::firstOrCreate(['sku' => 'VEG-TOMATO'], ['name' => 'Tomatoes (Country)', 'category_id' => $catVeg->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pPotato = Product::firstOrCreate(['sku' => 'VEG-POTATO'], ['name' => 'Welimada Potatoes', 'category_id' => $catRoots->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pOnion = Product::firstOrCreate(['sku' => 'VEG-ONION'], ['name' => 'Red Onions', 'category_id' => $catRoots->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pChilli = Product::firstOrCreate(['sku' => 'VEG-CHILLI'], ['name' => 'Green Chillies', 'category_id' => $catVeg->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pBanana = Product::firstOrCreate(['sku' => 'FRU-BANANA'], ['name' => 'Ambul Banana', 'category_id' => $catFruit->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pPapaya = Product::firstOrCreate(['sku' => 'FRU-PAPAYA'], ['name' => 'Red Lady Papaya', 'category_id' => $catFruit->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pSpinach = Product::firstOrCreate(['sku' => 'GRN-SPINACH'], ['name' => 'Fresh Spinach (Gotukola)', 'category_id' => $catGreens->id, 'unit_id' => $bunch->id, 'is_active' => true]);

        // 6. Farmers
        $f1 = Farmer::firstOrCreate(['nic' => '198212345678'], ['name' => 'Bandara Senanayake', 'phone' => '0771234567', 'address' => 'Keppetipola, Nuwara Eliya', 'is_active' => true]);
        $f2 = Farmer::firstOrCreate(['nic' => '197598765432'], ['name' => 'K. G. Sunil Wijeratne', 'phone' => '0719876543', 'address' => 'Welimada, Badulla', 'is_active' => true]);
        $f3 = Farmer::firstOrCreate(['nic' => '199045612378'], ['name' => 'Mahinda Rathnayake', 'phone' => '0764561234', 'address' => 'Dambulla Agro Zone', 'is_active' => true]);
        $f4 = Farmer::firstOrCreate(['nic' => '198834567890'], ['name' => 'Sumanadasa Perera', 'phone' => '0753456789', 'address' => 'Kappetipola', 'is_active' => true]);

        // 7. Initial Goods Receiving (Batches)
        if (StockReceiving::count() === 0) {
            $grn = StockReceiving::create([
                'reference_no' => 'GRN-' . now()->format('ymd') . '-001',
                'received_at' => now()->subHours(6),
                'notes' => 'Morning fresh vegetable harvest arrival',
                'created_by' => $admin->id,
            ]);

            $batches = [
                ['farmer' => $f1, 'product' => $pCarrot, 'qty' => 120.000, 'cost' => 180.00, 'sell' => 240.00],
                ['farmer' => $f3, 'product' => $pCarrot, 'qty' => 85.000, 'cost' => 175.00, 'sell' => 230.00],
                ['farmer' => $f3, 'product' => $pTomato, 'qty' => 200.000, 'cost' => 140.00, 'sell' => 190.00],
                ['farmer' => $f2, 'product' => $pPotato, 'qty' => 300.000, 'cost' => 220.00, 'sell' => 290.00],
                ['farmer' => $f4, 'product' => $pOnion, 'qty' => 150.000, 'cost' => 310.00, 'sell' => 390.00],
                ['farmer' => $f1, 'product' => $pChilli, 'qty' => 45.000, 'cost' => 450.00, 'sell' => 600.00],
                ['farmer' => $f4, 'product' => $pBanana, 'qty' => 100.000, 'cost' => 130.00, 'sell' => 180.00],
                ['farmer' => $f2, 'product' => $pPapaya, 'qty' => 75.000, 'cost' => 110.00, 'sell' => 160.00],
                ['farmer' => $f3, 'product' => $pSpinach, 'qty' => 60.000, 'cost' => 40.00, 'sell' => 60.00],
            ];

            foreach ($batches as $b) {
                $item = $grn->items()->create([
                    'farmer_id' => $b['farmer']->id,
                    'product_id' => $b['product']->id,
                    'quantity_received' => $b['qty'],
                    'quantity_sold' => 0,
                    'quantity_damaged' => 0,
                    'quantity_returned' => 0,
                    'buying_price' => $b['cost'],
                    'selling_price' => $b['sell'],
                ]);

                // Record credit in farmer account entry
                $totalVal = round($b['qty'] * $b['cost'], 2);
                FarmerAccountEntry::create([
                    'farmer_id' => $b['farmer']->id,
                    'entry_type' => 'receiving',
                    'source_type' => StockReceivingItem::class,
                    'source_id' => $item->id,
                    'debit' => 0,
                    'credit' => $totalVal,
                    'entry_date' => now()->toDateString(),
                    'description' => "Received {$b['qty']} {$b['product']->unit->symbol} of {$b['product']->name} (Batch #{$item->id})",
                    'created_by' => $admin->id,
                ]);
            }
        }
    }
}

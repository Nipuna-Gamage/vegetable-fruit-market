<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\ReceiptSetting;
use App\Models\Unit;
use App\Models\User;
use App\Services\FarmerPaymentService;
use App\Services\SalesService;
use App\Services\TreasuryService;
use App\Support\Decimal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed core system roles, permissions, reference units/categories,
     * an initial administrator (never using hardcoded default passwords),
     * and optional demo data when SEED_DEMO_DATA=true.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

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

        // 2. Initial Administrator (no hardcoded weak passwords in source)
        $admin = User::role('admin')->first();
        if (!$admin) {
            $adminEmail = Str::lower(trim((string) config('app.initial_admin_email', '')));
            if ($adminEmail === '') {
                $adminEmail = 'admin@example.com';
            }
            $adminName = trim((string) config('app.initial_admin_name', 'System Admin')) ?: 'System Admin';
            $configuredPass = (string) config('app.initial_admin_password', '');
            $generatedPass = null;

            if ($configuredPass === '') {
                $generatedPass = Str::password(16);
                $rawPass = $generatedPass;
            } else {
                $rawPass = $configuredPass;
            }

            $admin = User::firstOrCreate(
                ['email' => $adminEmail],
                ['name' => $adminName, 'password' => Hash::make($rawPass)]
            );
            $admin->syncRoles(['admin']);

            if ($generatedPass !== null && $this->command) {
                $this->command->info("Initial Admin created: {$admin->email}");
                $this->command->warn("One-time generated Admin password (change immediately): {$generatedPass}");
            }
        }

        // 3. Receipt Settings (editable from Admin UI)
        if (ReceiptSetting::count() === 0) {
            ReceiptSetting::create([
                'store_name' => (string) config('receipt.store_name', 'THARINDU SUPER MART'),
                'phone' => (string) config('receipt.phone', '041 228 6666'),
                'email' => (string) config('receipt.email', 'tharindusupermart@gmail.com'),
                'address_line_1' => (string) config('receipt.address_line_1', '11 කණුව, මාතර පාර, කිරින්ද,'),
                'address_line_2' => (string) config('receipt.address_line_2', 'පුහුල්වැල්ල'),
                'thank_you' => (string) config('receipt.thank_you', 'ස්තුතියි නැවත එන්න'),
                'software_by' => (string) config('receipt.software_by', 'SOFTWARE BY  077 1642702'),
                'updated_by' => $admin->id,
            ]);
        }

        // 4. Units
        $kg = Unit::firstOrCreate(['symbol' => 'kg'], ['name' => 'Kilogram', 'precision' => 3, 'is_active' => true]);
        Unit::firstOrCreate(['symbol' => 'g'], ['name' => 'Gram', 'precision' => 1, 'is_active' => true]);
        Unit::firstOrCreate(['symbol' => 'pcs'], ['name' => 'Pieces', 'precision' => 0, 'is_active' => true]);
        $bunch = Unit::firstOrCreate(['symbol' => 'bunch'], ['name' => 'Bunch', 'precision' => 0, 'is_active' => true]);

        // 5. Categories
        $catVeg = Category::firstOrCreate(['name' => 'Vegetables'], ['description' => 'Fresh seasonal vegetables', 'is_active' => true]);
        $catFruit = Category::firstOrCreate(['name' => 'Fruits'], ['description' => 'Local and imported fruits', 'is_active' => true]);
        $catGreens = Category::firstOrCreate(['name' => 'Leafy Greens'], ['description' => 'Fresh green vegetables and herbs', 'is_active' => true]);
        $catRoots = Category::firstOrCreate(['name' => 'Roots & Tubers'], ['description' => 'Potatoes, onions and root crops', 'is_active' => true]);

        if (!config('app.seed_demo_data', false)) {
            return;
        }

        $operator = User::role('cashier')->first() ?? $admin;

        // 6. Demo Products
        $pCarrot = Product::firstOrCreate(['sku' => 'VEG-CARROT'], ['name' => 'Carrots (Nuwara Eliya)', 'category_id' => $catVeg->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pTomato = Product::firstOrCreate(['sku' => 'VEG-TOMATO'], ['name' => 'Tomatoes (Country)', 'category_id' => $catVeg->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pPotato = Product::firstOrCreate(['sku' => 'VEG-POTATO'], ['name' => 'Welimada Potatoes', 'category_id' => $catRoots->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pOnion = Product::firstOrCreate(['sku' => 'VEG-ONION'], ['name' => 'Red Onions', 'category_id' => $catRoots->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pChilli = Product::firstOrCreate(['sku' => 'VEG-CHILLI'], ['name' => 'Green Chillies', 'category_id' => $catVeg->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pBanana = Product::firstOrCreate(['sku' => 'FRU-BANANA'], ['name' => 'Ambul Banana', 'category_id' => $catFruit->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pPapaya = Product::firstOrCreate(['sku' => 'FRU-PAPAYA'], ['name' => 'Red Lady Papaya', 'category_id' => $catFruit->id, 'unit_id' => $kg->id, 'is_active' => true]);
        $pSpinach = Product::firstOrCreate(['sku' => 'GRN-SPINACH'], ['name' => 'Fresh Spinach (Gotukola)', 'category_id' => $catGreens->id, 'unit_id' => $bunch->id, 'is_active' => true]);

        // 7. Demo Farmers / Vendors
        $f1 = Farmer::firstOrCreate(['nic' => '198212345678'], ['name' => 'Bandara Senanayake', 'phone' => '0771234567', 'address' => 'Keppetipola, Nuwara Eliya', 'is_active' => true]);
        $f2 = Farmer::firstOrCreate(['nic' => '197598765432'], ['name' => 'K. G. Sunil Wijeratne', 'phone' => '0719876543', 'address' => 'Welimada, Badulla', 'is_active' => true]);
        $f3 = Farmer::firstOrCreate(['nic' => '199045612378'], ['name' => 'Mahinda Rathnayake', 'phone' => '0764561234', 'address' => 'Dambulla Agro Zone', 'is_active' => true]);
        $f4 = Farmer::firstOrCreate(['nic' => '198834567890'], ['name' => 'Sumanadasa Perera', 'phone' => '0753456789', 'address' => 'Keppetipola', 'is_active' => true]);

        // 8. Demo Customers (Wholesale & Retail Buyers)
        Customer::firstOrCreate(
            ['phone' => '0778899001'],
            ['name' => 'කමල් තොග වෙළඳසැල (Kamal Wholesale)', 'customer_type' => 'wholesale', 'address' => 'Matara Main Market', 'credit_limit' => '100000.00', 'is_active' => true]
        );
        Customer::firstOrCreate(
            ['phone' => '0715544332'],
            ['name' => 'රුහුණු හෝටල් සැපයුම් (Ruhunu Hotels)', 'customer_type' => 'wholesale', 'address' => 'Kamburupitiya', 'credit_limit' => '50000.00', 'is_active' => true]
        );
        Customer::firstOrCreate(
            ['phone' => '0762233445'],
            ['name' => 'නිමලි පෙරේරා (Retail)', 'customer_type' => 'retail', 'address' => 'Kirinda, Puhulwella', 'credit_limit' => '10000.00', 'is_active' => true]
        );

        $f1->suppliedProducts()->syncWithoutDetaching([$pCarrot->id, $pChilli->id]);
        $f2->suppliedProducts()->syncWithoutDetaching([$pPotato->id, $pPapaya->id, $pTomato->id]);
        $f3->suppliedProducts()->syncWithoutDetaching([$pTomato->id, $pCarrot->id, $pSpinach->id]);
        $f4->suppliedProducts()->syncWithoutDetaching([$pOnion->id, $pBanana->id]);
    }
}

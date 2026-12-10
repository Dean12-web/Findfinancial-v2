<?php

namespace Tests\Feature;

use App\Models\Organization\User;
use App\Services\BalanceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class TransactionSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestingSchema();

        $balanceMock = Mockery::mock(BalanceService::class);
        $balanceMock->shouldReceive('syncBankBalance')->byDefault();
        $balanceMock->shouldReceive('syncCustomerDeposit')->byDefault();
        $balanceMock->shouldReceive('syncCustomerPoints')->byDefault();
        $this->app->instance(BalanceService::class, $balanceMock);
    }

    private function createTestingSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tb_user', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            $table->string('name')->nullable();
            $table->string('password');
            $table->string('role_user')->default('superadmin');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->boolean('can_bypass_date')->default(false);
        });

        Schema::create('tb_limitation_access', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_user');
            $table->string('invoice')->nullable();
            $table->string('purchase')->nullable();
            $table->string('expenses')->nullable();
            $table->string('bypass_date')->nullable();
            $table->string('delete_approve_payment')->nullable();
        });

        Schema::create('tb_store', function (Blueprint $table) {
            $table->id();
            $table->string('store_name')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
        });

        Schema::create('tb_bank', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category')->default('Kas & Bank');
            $table->integer('balance')->default(0);
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
        });

        Schema::create('tb_contact', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role_user')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
        });

        Schema::create('tb_format_transaction', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('param_1')->nullable();
            $table->string('param_2')->nullable();
            $table->integer('start')->default(0);
            $table->integer('status')->default(1);
        });

        Schema::create('tb_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('id_bank');
            $table->string('order_id', 50);
            $table->integer('total_amount')->default(0);
            $table->string('tags')->nullable();
            $table->string('memo')->nullable();
            $table->date('transaction_date');
            $table->string('status')->default('PAID');
            $table->string('updated_by', 50)->nullable();
            $table->timestamp('created_date')->useCurrent();
        });

        Schema::create('tb_expenses_detail', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cost_account');
            $table->string('order_id', 50);
            $table->integer('amount')->default(0);
            $table->text('description')->nullable();
            $table->string('updated_by', 50)->nullable();
        });

        Schema::create('tb_cash_transaction', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_bank');
            $table->string('order_id', 50);
            $table->string('code', 50);
            $table->string('title', 100)->nullable();
            $table->integer('credit')->default(0);
            $table->integer('debit')->default(0);
            $table->integer('balance')->default(0);
            $table->string('memo', 50)->nullable();
            $table->date('date')->nullable();
            $table->string('updated_by', 10)->nullable();
            $table->timestamp('createdate')->useCurrent();
            $table->timestamp('updatedate')->nullable();
        });

        Schema::create('view_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('store_id');
            $table->string('order_id', 50);
            $table->string('contact_name')->nullable();
            $table->string('role_user')->nullable();
            $table->string('bank_name')->nullable();
            $table->integer('total_amount')->default(0);
            $table->string('tags')->nullable();
            $table->string('memo')->nullable();
            $table->date('transaction_date');
            $table->timestamp('created_date')->useCurrent();
        });

        Schema::create('view_expenses_detail', function (Blueprint $table) {
            $table->id();
            $table->string('order_id', 50);
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->integer('amount')->default(0);
        });

        Schema::create('tb_store_order', function (Blueprint $table) {
            $table->id();
            $table->string('order_id')->unique();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->unsignedBigInteger('customer_id')->default(0);
            $table->string('role_project')->default('seller');
            $table->string('role_store')->default('seller');
            $table->integer('total_amount')->default(0);
            $table->string('status')->default('OPEN');
        });

        Schema::create('tb_store_order_payment', function (Blueprint $table) {
            $table->id();
            $table->string('store_order_id');
            $table->string('order_id');
            $table->integer('amount')->default(0);
            $table->integer('sisa')->default(0);
            $table->unsignedBigInteger('id_bank')->default(0);
            $table->unsignedBigInteger('id_bank_destination')->default(0);
            $table->string('status')->default('approved');
        });
    }

    private function createUser(
        int $projectId,
        string $role = 'admin',
        ?int $storeId = null,
        bool $canBypassDate = false,
        array $permissions = []
    ): User {
        $userId = DB::table('tb_user')->insertGetId([
            'username' => 'sec_' . uniqid(),
            'name' => 'Security Tester',
            'password' => Hash::make('secret'),
            'role_user' => $role,
            'project_id' => $projectId,
            'store_id' => $storeId,
            'can_bypass_date' => $canBypassDate ? 1 : 0,
        ]);

        if (!empty($permissions)) {
            DB::table('tb_limitation_access')->insert(array_merge([
                'id_user' => $userId,
            ], $permissions));
        }

        /** @var User $user */
        return User::query()->findOrFail($userId);
    }

    public function test_guest_is_redirected_to_login_on_all_transaction_routes(): void
    {
        foreach (['/invoice', '/pos', '/purchase', '/expenses'] as $route) {
            $this->get($route)->assertRedirect(route('login'));
        }
    }

    public function test_unauthorized_user_cannot_access_transaction_modules(): void
    {
        $user = $this->createUser(1, 'cashier', 1, false, [
            'invoice' => '0',
            'purchase' => '0',
            'expenses' => '0',
        ]);

        $this->actingAs($user)->get('/invoice')->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get('/pos')->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get('/purchase')->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get('/expenses')->assertRedirect(route('dashboard'));

        $this->actingAs($user)
            ->post('/expenses', [])
            ->assertRedirect(route('dashboard'));
    }

    public function test_superadmin_can_store_expense_without_explicit_limitation_access_row(): void
    {
        $superadmin = $this->createUser(1, 'superadmin', null, true);

        DB::table('tb_bank')->insert([
            ['id' => 1, 'name' => 'Kas Utama', 'category' => 'Kas & Bank', 'balance' => 500000, 'project_id' => 1, 'store_id' => 0],
            ['id' => 2, 'name' => 'Biaya Listrik', 'category' => 'Biaya', 'balance' => 0, 'project_id' => 1, 'store_id' => 0],
        ]);
        DB::table('tb_contact')->insert([
            'id' => 1,
            'name' => 'PLN',
            'role_user' => 'vendor',
            'project_id' => 1,
            'store_id' => 0,
        ]);

        $response = $this->actingAs($superadmin)->post('/expenses', [
            'bank_id' => 1,
            'contact_id' => 1,
            'billing_date' => now('Asia/Jakarta')->toDateString(),
            'items' => [
                ['cost_account_id' => 2, 'amount' => 100000, 'description' => 'Listrik'],
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tb_expenses', 1);
    }

    public function test_user_cannot_view_or_delete_expense_belonging_to_another_project(): void
    {
        $userProject1 = $this->createUser(1, 'admin', null, true, ['expenses' => 'ya']);

        DB::table('tb_expenses')->insert([
            'id' => 10,
            'contact_id' => 1,
            'project_id' => 2,
            'store_id' => 0,
            'id_bank' => 9,
            'order_id' => 'EXP-P2-001',
            'total_amount' => 150000,
            'transaction_date' => '2026-12-10',
            'status' => 'PAID',
        ]);

        DB::table('view_expenses')->insert([
            'id' => 10,
            'project_id' => 2,
            'store_id' => 0,
            'order_id' => 'EXP-P2-001',
            'contact_name' => 'Vendor P2',
            'bank_name' => 'Kas P2',
            'total_amount' => 150000,
            'transaction_date' => '2026-12-10',
        ]);

        $this->actingAs($userProject1)
            ->get('/expenses/EXP-P2-001')
            ->assertNotFound();

        $this->actingAs($userProject1)
            ->delete('/expenses/EXP-P2-001')
            ->assertSessionHasErrors('order_id');

        $this->assertDatabaseHas('tb_expenses', ['order_id' => 'EXP-P2-001']);
    }

    public function test_user_cannot_create_expense_using_bank_or_contact_from_another_project(): void
    {
        $userProject1 = $this->createUser(1, 'admin', null, true, ['expenses' => 'ya']);

        DB::table('tb_bank')->insert([
            ['id' => 1, 'name' => 'Kas P2', 'category' => 'Kas & Bank', 'balance' => 900000, 'project_id' => 2, 'store_id' => 0],
            ['id' => 2, 'name' => 'Biaya P1', 'category' => 'Biaya', 'balance' => 0, 'project_id' => 1, 'store_id' => 0],
        ]);
        DB::table('tb_contact')->insert([
            'id' => 1,
            'name' => 'Vendor P2',
            'role_user' => 'vendor',
            'project_id' => 2,
            'store_id' => 0,
        ]);

        $response = $this->actingAs($userProject1)->post('/expenses', [
            'bank_id' => 1,
            'contact_id' => 1,
            'billing_date' => now('Asia/Jakarta')->toDateString(),
            'items' => [
                ['cost_account_id' => 2, 'amount' => 50000, 'description' => 'Test IDOR'],
            ],
        ]);

        $response->assertSessionHasErrors(['bank_id', 'contact_id']);
        $this->assertDatabaseCount('tb_expenses', 0);
    }

    public function test_user_cannot_delete_invoice_payment_belonging_to_another_project(): void
    {
        $userProject1 = $this->createUser(1, 'admin', null, true, [
            'invoice' => 'ya',
            'delete_approve_payment' => 'ya',
        ]);

        DB::table('tb_store_order')->insert([
            'order_id' => 'INV-P2-001',
            'project_id' => 2,
            'store_id' => 0,
            'total_amount' => 200000,
            'status' => 'PAID',
        ]);

        $paymentId = DB::table('tb_store_order_payment')->insertGetId([
            'store_order_id' => 'INV-P2-001',
            'order_id' => 'PAY-P2-001',
            'amount' => 200000,
            'sisa' => 0,
            'id_bank' => 0,
            'id_bank_destination' => 1,
            'status' => 'approved',
        ]);

        $this->actingAs($userProject1)
            ->delete("/invoice-payments/{$paymentId}")
            ->assertForbidden();

        $this->assertDatabaseHas('tb_store_order_payment', ['id' => $paymentId]);
    }

    public function test_expense_rejects_past_date_without_bypass_permission(): void
    {
        $user = $this->createUser(1, 'admin', null, false, [
            'expenses' => 'ya',
            'bypass_date' => '0',
        ]);

        DB::table('tb_bank')->insert([
            ['id' => 1, 'name' => 'Kas Utama', 'category' => 'Kas & Bank', 'balance' => 500000, 'project_id' => 1, 'store_id' => 0],
            ['id' => 2, 'name' => 'Biaya Listrik', 'category' => 'Biaya', 'balance' => 0, 'project_id' => 1, 'store_id' => 0],
        ]);
        DB::table('tb_contact')->insert([
            'id' => 1,
            'name' => 'PLN',
            'role_user' => 'vendor',
            'project_id' => 1,
            'store_id' => 0,
        ]);

        $yesterday = now('Asia/Jakarta')->subDay()->toDateString();

        $response = $this->actingAs($user)->post('/expenses', [
            'bank_id' => 1,
            'contact_id' => 1,
            'billing_date' => $yesterday,
            'items' => [
                ['cost_account_id' => 2, 'amount' => 50000, 'description' => 'Backdate'],
            ],
        ]);

        $response->assertSessionHasErrors('billing_date');
        $this->assertDatabaseCount('tb_expenses', 0);
    }

    public function test_expense_rejects_amount_exceeding_bank_balance(): void
    {
        $user = $this->createUser(1, 'admin', null, true, ['expenses' => 'ya']);

        DB::table('tb_bank')->insert([
            ['id' => 1, 'name' => 'Kas Tipis', 'category' => 'Kas & Bank', 'balance' => 50000, 'project_id' => 1, 'store_id' => 0],
            ['id' => 2, 'name' => 'Biaya Listrik', 'category' => 'Biaya', 'balance' => 0, 'project_id' => 1, 'store_id' => 0],
        ]);
        DB::table('tb_contact')->insert([
            'id' => 1,
            'name' => 'PLN',
            'role_user' => 'vendor',
            'project_id' => 1,
            'store_id' => 0,
        ]);

        $response = $this->actingAs($user)->post('/expenses', [
            'bank_id' => 1,
            'contact_id' => 1,
            'billing_date' => now('Asia/Jakarta')->toDateString(),
            'items' => [
                ['cost_account_id' => 2, 'amount' => 100000, 'description' => 'Melebihi saldo'],
            ],
        ]);

        $response->assertSessionHasErrors('bank_id');
        $this->assertDatabaseCount('tb_expenses', 0);
    }
}

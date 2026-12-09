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

class ExpenseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestingSchema();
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
            $table->string('expenses')->nullable();
            $table->string('bypass_date')->nullable();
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

        Schema::create('tb_tags', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('category')->nullable();
            $table->string('tag')->nullable();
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
    }

    private function seedUserWithProject(int $projectId = 1, string $role = 'superadmin', ?int $storeId = null): User
    {
        $userId = DB::table('tb_user')->insertGetId([
            'username' => 'tester_' . uniqid(),
            'name' => 'Tester',
            'password' => Hash::make('secret'),
            'role_user' => $role,
            'project_id' => $projectId,
            'store_id' => $storeId,
            'can_bypass_date' => 1,
        ]);

        DB::table('tb_limitation_access')->insert([
            'id_user' => $userId,
            'expenses' => 'active',
            'bypass_date' => 'active',
        ]);

        /** @var User $user */
        $user = User::query()->findOrFail($userId);

        return $user;
    }

    public function test_dapat_mencatat_pengeluaran_menghitung_ulang_total_di_server_dan_memanggil_balance_service(): void
    {
        $balanceMock = Mockery::mock(BalanceService::class);
        $balanceMock->shouldReceive('syncBankBalance')->once()->with(1);
        $this->app->instance(BalanceService::class, $balanceMock);

        $user = $this->seedUserWithProject(1);

        DB::table('tb_bank')->insert([
            ['id' => 1, 'name' => 'Kas Utama', 'category' => 'Kas & Bank', 'balance' => 500000, 'project_id' => 1, 'store_id' => 0],
            ['id' => 2, 'name' => 'Biaya Listrik', 'category' => 'Biaya', 'balance' => 0, 'project_id' => 1, 'store_id' => 0],
            ['id' => 3, 'name' => 'Biaya Air', 'category' => 'Biaya', 'balance' => 0, 'project_id' => 1, 'store_id' => 0],
        ]);

        DB::table('tb_contact')->insert([
            'id' => 1,
            'name' => 'PLN & PDAM',
            'role_user' => 'vendor',
            'project_id' => 1,
            'store_id' => 0,
        ]);

        $response = $this->actingAs($user)->post(route('expenses.store'), [
            'bank_id' => 1,
            'contact_id' => 1,
            'billing_date' => now('Asia/Jakarta')->toDateString(),
            'memo' => 'Tagihan bulanan',
            'items' => [
                ['cost_account_id' => 2, 'amount' => 75000, 'description' => 'Listrik'],
                ['cost_account_id' => 3, 'amount' => 25000, 'description' => 'Air'],
            ],
        ]);

        $response->assertRedirect();

        $expense = DB::table('tb_expenses')->latest('id')->first();
        $this->assertNotNull($expense);
        $this->assertSame(100000, (int) $expense->total_amount);

        $cashTrx = DB::table('tb_cash_transaction')->where('order_id', $expense->order_id)->first();
        $this->assertNotNull($cashTrx);
        $this->assertSame(1, (int) $cashTrx->id_bank);
        $this->assertSame(100000, (int) $cashTrx->debit);
        $this->assertSame('Tagihan bulanan', $cashTrx->memo);
    }

    public function test_menolak_bank_id_yang_bukan_kategori_kas_dan_bank(): void
    {
        $user = $this->seedUserWithProject(1);

        DB::table('tb_bank')->insert([
            ['id' => 2, 'name' => 'Biaya Listrik', 'category' => 'Biaya', 'balance' => 500000, 'project_id' => 1, 'store_id' => 0],
        ]);
        DB::table('tb_contact')->insert([
            'id' => 1,
            'name' => 'Vendor',
            'role_user' => 'vendor',
            'project_id' => 1,
            'store_id' => 0,
        ]);

        $response = $this->actingAs($user)->post(route('expenses.store'), [
            'bank_id' => 2,
            'contact_id' => 1,
            'billing_date' => now('Asia/Jakarta')->toDateString(),
            'items' => [
                ['cost_account_id' => 2, 'amount' => 50000, 'description' => 'Listrik'],
            ],
        ]);

        $response->assertSessionHasErrors('bank_id');
    }

    public function test_menghapus_pengeluaran_hanya_untuk_tenant_pemilik_dan_membersihkan_kas_keluar(): void
    {
        $balanceMock = Mockery::mock(BalanceService::class);
        $balanceMock->shouldReceive('syncBankBalance')->once()->with(1);
        $this->app->instance(BalanceService::class, $balanceMock);

        $owner = $this->seedUserWithProject(1);
        $otherTenant = $this->seedUserWithProject(2);

        DB::table('tb_expenses')->insert([
            'contact_id' => 1,
            'project_id' => 1,
            'store_id' => 0,
            'id_bank' => 1,
            'order_id' => 'EXP-001',
            'total_amount' => 50000,
            'transaction_date' => now('Asia/Jakarta')->toDateString(),
            'status' => 'PAID',
        ]);
        DB::table('tb_expenses_detail')->insert([
            'cost_account' => 2,
            'order_id' => 'EXP-001',
            'amount' => 50000,
        ]);
        DB::table('tb_cash_transaction')->insert([
            'id_bank' => 1,
            'order_id' => 'EXP-001',
            'code' => 'Expenses',
            'debit' => 50000,
            'credit' => 0,
            'balance' => 450000,
        ]);

        // Tenant lain tidak boleh menghapus
        $forbiddenResponse = $this->actingAs($otherTenant)
            ->delete(route('expenses.destroy', ['order_id' => 'EXP-001']));
        $forbiddenResponse->assertSessionHasErrors('order_id');
        $this->assertDatabaseHas('tb_expenses', ['order_id' => 'EXP-001']);

        // Pemilik sah dapat menghapus
        $response = $this->actingAs($owner)
            ->delete(route('expenses.destroy', ['order_id' => 'EXP-001']));
        $response->assertRedirect(route('expenses'));
        $this->assertDatabaseMissing('tb_expenses', ['order_id' => 'EXP-001']);
        $this->assertDatabaseMissing('tb_expenses_detail', ['order_id' => 'EXP-001']);
        $this->assertDatabaseMissing('tb_cash_transaction', ['order_id' => 'EXP-001']);
    }

    public function test_halaman_daftar_dan_detail_pengeluaran_dapat_diakses(): void
    {
        $user = $this->seedUserWithProject(1);

        DB::table('view_expenses')->insert([
            'project_id' => 1,
            'store_id' => 0,
            'order_id' => 'EXP-002',
            'contact_name' => 'Toko ATK',
            'role_user' => 'vendor',
            'bank_name' => 'Kas Utama',
            'total_amount' => 120000,
            'tags' => 'atk',
            'memo' => 'Kertas A4',
            'transaction_date' => now('Asia/Jakarta')->toDateString(),
        ]);
        DB::table('view_expenses_detail')->insert([
            'order_id' => 'EXP-002',
            'name' => 'Biaya Perlengkapan',
            'description' => 'Kertas A4 2 rim',
            'amount' => 120000,
        ]);

        $this->actingAs($user)->get(route('expenses'))->assertOk();
        $this->actingAs($user)->get(route('expenses.new'))->assertOk();
        $this->actingAs($user)->get(route('expenses.show', ['order_id' => 'EXP-002']))->assertOk();
    }
}

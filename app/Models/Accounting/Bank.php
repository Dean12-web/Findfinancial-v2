<?php

namespace App\Models\Accounting;

use App\Models\Organization\Project;
use App\Models\Organization\Store;
use App\Models\Organization\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bank extends Model
{
    protected $table = 'tb_bank';
    protected $primaryKey = 'id';
    public $timestamps = false;
    protected $fillable = [
        'name',
        'category',
        'sub',
        'balance',
        'project_id',
        'store_id',
        'image',
        'image_path',
        'created_at',
        'updated_at',
        'updated_by',
    ];
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'balance' => 'integer',
            'project_id' => 'integer',
            'store_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public const COA_CATEGORIES = [
        'Akun Piutang',
        'Kas & Bank',
        'Kartu Kredit',
        'Aktivas Lancar Lainnya',
        'Persediaan',
        'Aktiva Tetap',
        'Aktiva Lainnya',
        'Depresiasi & Amortisasi',
        'Akun Hutang',
        'Kewajiban Lancar Lainnya',
        'Kewajiban Jangka Panjang',
        'Ekuitas',
        'Pendapatan',
        'Pendapatan Lainnya',
        'Harga Pokok Penjualan',
        'Beban',
        'Beban Lainnya',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id', 'id');
    }
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id');
    }
    public function cashTransactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class, 'id_bank', 'id');
    }
    public function scopeActiveAccounts(Builder $query): Builder
    {
        return $query->where('category', 'Kas & Bank');
    }
    public function scopeCostAccount(Builder $query): Builder
    {
        return $query->where('category', 'Biaya');
    }
    public function scopeForStore(Builder $query, int $storeId): Builder
    {
        return $query->where('store_id', $storeId);
    }

    public function scopeCashAndBank(Builder $query): Builder
    {
        return $query->whereIn('category', ['Kas & Bank', 'Kartu Kredit', 'kartu Kredit']);
    }

    public function scopeNonCashAccounts(Builder $query): Builder
    {
        return $query->whereNotIn('category', ['Kas & Bank', 'Kartu Kredit', 'kartu Kredit']);
    }

    public function scopeForUserTenant(Builder $query, User $user, bool $strictCenterStoreZero = false): Builder
    {
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));

        if ($user->store_id !== null && (int) $user->store_id > 0) {
            return $query->where('store_id', (int) $user->store_id);
        }

        $query->where('project_id', $userProjectId);
        if ($strictCenterStoreZero) {
            $query->where('store_id', 0);
        }

        return $query;
    }
}

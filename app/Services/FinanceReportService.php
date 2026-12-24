<?php

namespace App\Services;

use App\Models\Accounting\Bank;
use App\Models\Organization\User;
use Illuminate\Support\Facades\DB;

class FinanceReportService
{
    public function getRelatedBankIds(User $user, bool $strictCenterStoreZero = false): array
    {
        return Bank::query()
            ->forUserTenant($user, $strictCenterStoreZero)
            ->pluck('id')
            ->all();
    }

    public function getAdminCashReport(User $user, string $startDate, string $endDate): array
    {
        $relatedBank = $this->getRelatedBankIds($user);
        if (empty($relatedBank)) {
            return ['report' => [], 'related_bank' => [], 'start' => $startDate, 'end' => $endDate];
        }

        $rows = DB::table('tb_cash_transaction as ct')
            ->leftJoin('tb_user as u', 'u.username', '=', 'ct.updated_by')
            ->leftJoin('tb_bank as b', 'b.id', '=', 'ct.id_bank')
            ->selectRaw('
                ct.updated_by,
                u.username,
                u.role_user,
                ct.id_bank,
                b.name as bank_name,
                SUM(ct.credit) as total_credit,
                SUM(ct.debit) as total_debit
            ')
            ->whereDate('ct.date', '>=', $startDate)
            ->whereDate('ct.date', '<=', $endDate)
            ->whereIn('ct.id_bank', $relatedBank)
            ->groupBy('ct.updated_by', 'u.username', 'u.role_user', 'ct.id_bank', 'b.name')
            ->get();

        $report = $rows->groupBy('updated_by')->map(function ($items, $updatedBy) {
            $first = $items->first();
            $totalCredit = (float) $items->sum('total_credit');
            $totalDebit = (float) $items->sum('total_debit');

            return [
                'updated_by' => $updatedBy,
                'username' => $first->username,
                'role_user' => $first->role_user,
                'total_credit' => $totalCredit,
                'total_debit' => $totalDebit,
                'balance' => $totalCredit - $totalDebit,
                'transaction' => $items->map(fn($row) => [
                    'id_bank' => $row->id_bank,
                    'bank_name' => $row->bank_name,
                    'total_credit' => (float) $row->total_credit,
                    'total_debit' => (float) $row->total_debit,
                    'balance' => (float) $row->total_credit - (float) $row->total_debit,
                ])->values(),
            ];
        })->values();

        return [
            'report' => $report,
            'related_bank' => $relatedBank,
            'start' => $startDate,
            'end' => $endDate,
        ];
    }

    public function getIncomeStatement(User $user, string $startDate, string $endDate, string $typeReport = 'payment', array $tags = []): array
    {
        $relatedBank = $this->getRelatedBankIds($user, true);

        if ($typeReport === 'payment') {
            $revQuery = DB::table('tb_cash_transaction as ct')
                ->leftJoin('tb_store_order as so', 'so.order_id', '=', 'ct.order_id')
                ->selectRaw('COUNT(ct.id) as total_transaction, IFNULL(SUM(ct.credit),0) as total_credit, IFNULL(SUM(so.discount),0) as total_discount')
                ->whereDate('ct.date', '>=', $startDate)
                ->whereDate('ct.date', '<=', $endDate)
                ->where('ct.code', 'Sale')
                ->when(!empty($relatedBank), fn($q) => $q->whereIn('ct.id_bank', $relatedBank), fn($q) => $q->whereRaw('1=0'));

            $this->applySellerRoleScope($revQuery, 'so', $user);
            $this->applyTagFilter($revQuery, 'so.tags', $tags);
            $revenues = $revQuery->first();

            $orderIds = DB::table('tb_cash_transaction')
                ->whereDate('date', '>=', $startDate)
                ->whereDate('date', '<=', $endDate)
                ->where('code', 'Sale')
                ->when(!empty($relatedBank), fn($q) => $q->whereIn('id_bank', $relatedBank), fn($q) => $q->whereRaw('1=0'))
                ->pluck('order_id')
                ->all();
        } else {
            $revQuery = DB::table('view_store_order as vso')
                ->selectRaw('COUNT(vso.id) as total_transaction, IFNULL(SUM(vso.total_amount),0) as total_credit, IFNULL(SUM(vso.discount),0) as total_discount')
                ->whereDate('vso.transaction_date', '>=', $startDate)
                ->whereDate('vso.transaction_date', '<=', $endDate);

            $this->applySellerRoleScope($revQuery, 'vso', $user);
            $this->applyTagFilter($revQuery, 'vso.tags', $tags);
            $revenues = $revQuery->first();

            $orderQuery = DB::table('view_store_order as vso')
                ->whereDate('vso.transaction_date', '>=', $startDate)
                ->whereDate('vso.transaction_date', '<=', $endDate);
            $this->applySellerRoleScope($orderQuery, 'vso', $user);
            $orderIds = $orderQuery->pluck('vso.order_id')->all();
        }

        $cosSummary = (object) ['total_transaction' => 0, 'amount' => 0];
        if (!empty($orderIds)) {
            $cosQuery = DB::table('tb_store_order_detail as sod')
                ->leftJoin('tb_product as p', 'p.id', '=', 'sod.product_id')
                ->leftJoin('tb_store_order as so', 'so.order_id', '=', 'sod.store_order_id')
                ->selectRaw('COUNT(sod.id) as total_transaction, IFNULL(SUM(p.price_buy * sod.quantity), 0) as amount')
                ->whereIn('sod.store_order_id', $orderIds);
            $this->applyTagFilter($cosQuery, 'so.tags', $tags);
            $cosSummary = $cosQuery->first();
        }
        $expQuery = DB::table('tb_expenses_detail as ed')
            ->leftJoin('tb_bank as b', 'b.id', '=', 'ed.cost_account')
            ->leftJoin('tb_expenses as e', 'e.order_id', '=', 'ed.order_id')
            ->selectRaw('SUM(ed.amount) as total_amount, b.name')
            ->whereDate('e.transaction_date', '>=', $startDate)
            ->whereDate('e.transaction_date', '<=', $endDate)
            ->when(!empty($relatedBank), fn($q) => $q->whereIn('ed.cost_account', $relatedBank), fn($q) => $q->whereRaw('1=0'))
            ->groupBy('ed.cost_account', 'b.name');
        $this->applyTagFilter($expQuery, 'e.tags', $tags);
        $expenses = $expQuery->get();

        $fkios = $this->summarizeCustomerOrders($startDate, $endDate, true, $user->store_id);
        $marketplace = $this->summarizeCustomerOrders($startDate, $endDate, false, null);

        return [
            'start' => $startDate,
            'end' => $endDate,
            'tags_report' => $tags,
            'expenses' => $expenses,
            'revenues' => $revenues,
            'cost_of_sales' => [
                'total_transaction' => (int) ($cosSummary->total_transaction ?? 0),
                'amount' => (float) ($cosSummary->amount ?? 0),
            ],
            'cos_florean_kios' => $fkios,
            'cos_florean_marketplace' => $marketplace,
            'type_report' => $typeReport,
        ];
    }

    private function summarizeCustomerOrders(string $startDate, string $endDate, bool $isFkios, ?int $storeId): array
    {
        $likeOp = $isFkios ? 'LIKE' : 'NOT LIKE';

        $orderQuery = DB::table('view_customer_order')
            ->where('trans_id', $likeOp, '%FKIOS%')
            ->whereDate('transaction_date', '>=', $startDate)
            ->whereDate('transaction_date', '<=', $endDate);

        if ($isFkios && $storeId !== null) {
            $orderQuery->where('store_id', $storeId);
        }

        $transIds = $orderQuery->pluck('trans_id')->all();
        if (empty($transIds)) {
            return ['total_amount' => 0, 'total_cos_amount' => 0, 'total_transaction' => 0];
        }

        $rev = DB::table('view_customer_order_detail')
            ->selectRaw('COUNT(*) as total_transaction, IFNULL(SUM(total),0) as total_amount')
            ->whereIn('trans_id', $transIds)
            ->when($isFkios && $storeId !== null, fn($q) => $q->where('store_id', $storeId))
            ->first();

        $cos = DB::table('tb_customer_order_detail as cod')
            ->join('tb_product as p', 'p.id', '=', 'cod.product_id')
            ->selectRaw('IFNULL(SUM(p.price_buy * cod.quantity), 0) as total_cos_amount')
            ->whereIn('cod.trans_id', $transIds)
            ->when($isFkios && $storeId !== null, fn($q) => $q->where('cod.store_id', $storeId))
            ->first();

        return [
            'total_amount' => (float) ($rev->total_amount ?? 0),
            'total_cos_amount' => (float) ($cos->total_cos_amount ?? 0),
            'total_transaction' => (int) ($rev->total_transaction ?? 0),
        ];
    }
    private function applySellerRoleScope($query, string $alias, User $user): void
    {
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));

        if ($user->isAdminBranch()) {
            $query->where("{$alias}.store_id", $user->store_id)->where("{$alias}.role_store", 'seller');
        } else {
            $query->where("{$alias}.project_id", $userProjectId)->where("{$alias}.role_project", 'seller');
        }
    }

    private function applyTagFilter($query, string $column, array $tags): void
    {
        if (empty($tags)) {
            return;
        }
        $query->where(function ($q) use ($column, $tags) {
            foreach ($tags as $idx => $tag) {
                $method = $idx === 0 ? 'where' : 'orWhere';
                $q->{$method}($column, 'LIKE', '%' . trim($tag) . '%');
            }
        });
    }
}
<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('FinancialStatement/FinancialStatement');
    }

    public function incomeStatement(): Response
    {
        return Inertia::render('IncomeStatement/IncomeStatement');
    }
}

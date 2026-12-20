<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounting\Http\Controllers\AccountLedgerOutputController;
use Modules\Accounting\Http\Controllers\CollectionController;
use Modules\Accounting\Http\Controllers\ExpenseProofController;
use Modules\Accounting\Http\Controllers\JournalEvidenceController;
use Modules\Accounting\Http\Controllers\JournalOutputController;
use Modules\Accounting\Http\Controllers\PartyLedgerOutputController;
use Modules\Accounting\Http\Controllers\PurchaseController;
use Modules\Accounting\Http\Controllers\ReturnController;
use Modules\Accounting\Http\Controllers\StatementController;
use Modules\Accounting\Http\Controllers\TreasuryControlController;
use Modules\Accounting\Http\Controllers\TreasuryOutputController;
use Modules\Accounting\Http\Controllers\TrialBalanceOutputController;
use Modules\Accounting\Http\Controllers\ValuationController;
use Modules\Accounting\Livewire\AccountingPage;
use Modules\Accounting\Livewire\ChequesPage;
use Modules\Accounting\Livewire\ExpensesPage;
use Modules\Accounting\Livewire\JournalEditor;
use Modules\Accounting\Livewire\PartyLedgerPage;
use Modules\Accounting\Livewire\PostingRulesPage;
use Modules\Accounting\Livewire\TreasuryPage;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Accounting', 'can:accounting.view'])
    ->prefix('/panel/accounting')->name('panel.accounting')->group(function (): void {
        Route::get('/', AccountingPage::class);
        Route::prefix('statements')->name('.statements')->group(function (): void {
            Route::get('/', [StatementController::class, 'index']);
            Route::get('trace', [StatementController::class, 'trace'])->name('.trace');
            Route::get('{format}', [StatementController::class, 'index'])->whereIn('format', ['print', 'xlsx'])->name('.output');
            Route::post('classify', [StatementController::class, 'classify'])->name('.classify');
            Route::post('review', [StatementController::class, 'review'])->name('.review');
        });
        Route::middleware(['module.active:Inventory', 'can:inventory.view', 'can:accounting-purchases.view'])->prefix('purchases')->name('.purchases')->group(function (): void {
            Route::get('/', [PurchaseController::class, 'index']);
            Route::post('/', [PurchaseController::class, 'save'])->name('.save');
            Route::get('print', [PurchaseController::class, 'print'])->name('.print');
            Route::get('{id}/print', [PurchaseController::class, 'print'])->whereNumber('id')->name('.document');
            Route::get('{id}/proof', [PurchaseController::class, 'proof'])->whereNumber('id')->name('.proof');
        });
        Route::middleware(['module.active:Inventory', 'module.active:Sales', 'can:inventory.view', 'can:sales.view', 'can:accounting-valuation.view'])->group(function (): void {
            Route::get('/valuation', [ValuationController::class, 'index'])->name('.valuation');
            Route::post('/valuation', [ValuationController::class, 'save'])->name('.valuation.save');
        });
        Route::middleware(['module.active:Sales', 'can:sales.view', 'can:accounting-collections.view'])->prefix('collections')->name('.collections')->group(function (): void {
            Route::get('/', [CollectionController::class, 'index']);
            Route::get('/sources/{party}', [CollectionController::class, 'sources'])->whereNumber('party')->name('.sources');
            Route::get('/output/{format}', [CollectionController::class, 'output'])->whereIn('format', ['print', 'xlsx'])->name('.output');
            Route::post('/', [CollectionController::class, 'save'])->name('.save');
        });
        Route::get('/returns/{side}', [ReturnController::class, 'index'])->whereIn('side', ['sale', 'purchase'])->name('.returns');
        Route::post('/returns/{side}', [ReturnController::class, 'save'])->whereIn('side', ['sale', 'purchase'])->name('.returns.save');
        Route::get('/rules', PostingRulesPage::class)->middleware('can:accounting-settings.manage')->name('.rules');
        Route::get('/cheques', ChequesPage::class)->middleware('can:accounting-cheques.view')->name('.cheques');
        Route::middleware('can:accounting-expenses.view')->group(function (): void {
            Route::get('/expenses', ExpensesPage::class)->name('.expenses');
            Route::get('/expenses/{id}/proof', ExpenseProofController::class)->whereNumber('id')->name('.expenses.proof');
        });
        Route::middleware('can:accounting-treasury.view')->group(function (): void {
            Route::get('/treasury', TreasuryPage::class)->name('.treasury');
            foreach (['reconcile', 'liquidity'] as $desk) {
                Route::get('/treasury/'.$desk, [TreasuryControlController::class, 'index'])->name('.treasury.'.$desk);
                Route::get('/treasury/'.$desk.'/{format}', [TreasuryControlController::class, 'index'])->whereIn('format', ['print', 'xlsx'])->name('.treasury.'.$desk.'.output');
                Route::post('/treasury/'.$desk, [TreasuryControlController::class, $desk])->name('.treasury.'.$desk.'.save');
            }
            Route::get('/treasury/output/{format}', [TreasuryOutputController::class, 'archive'])->whereIn('format', ['print', 'xlsx'])->name('.treasury.output');
            Route::get('/treasury/{id}/print', [TreasuryOutputController::class, 'document'])->whereNumber('id')->name('.treasury.print');
        });
        Route::get('/chart/preview', fn () => redirect()->route('panel.accounting', ['tab' => 'chart']))->name('.chart.preview');
        Route::get('/journals', AccountingPage::class)->name('.journals');
        Route::get('/journals/output/{format}', [JournalOutputController::class, 'archive'])
            ->whereIn('format', ['print', 'xlsx'])->name('.journals.output');
        Route::get('/journals/create', JournalEditor::class)->name('.create');
        Route::get('/journals/{journalId}', JournalEditor::class)->whereNumber('journalId')->name('.journal');
        Route::get('/journals/{journalId}/print', [JournalOutputController::class, 'document'])
            ->whereNumber('journalId')->name('.journal.print');
        Route::get('/journals/{journalId}/evidence', JournalEvidenceController::class)->whereNumber('journalId')->name('.evidence');
        Route::get('/trial/output/{format}', TrialBalanceOutputController::class)->whereIn('format', ['print', 'xlsx'])->name('.trial.output');
        Route::get('/ledger/output/{format}', AccountLedgerOutputController::class)->whereIn('format', ['print', 'xlsx'])->name('.ledger.output');
        Route::get('/parties', PartyLedgerPage::class)->name('.parties');
        Route::get('/parties/output/{format}', PartyLedgerOutputController::class)->whereIn('format', ['print', 'xlsx'])->name('.parties.output');
        Route::get('/parties/{partyId}/{side}', PartyLedgerPage::class)->whereNumber('partyId')->whereIn('side', ['customer', 'supplier'])->name('.parties.show');
        Route::get('/parties/{partyId}/{side}/output/{format}', PartyLedgerOutputController::class)->whereNumber('partyId')
            ->whereIn('side', ['customer', 'supplier'])->whereIn('format', ['print', 'xlsx'])->name('.parties.show.output');
    });

<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounting\Http\Controllers\JournalEvidenceController;
use Modules\Accounting\Http\Controllers\JournalOutputController;
use Modules\Accounting\Http\Controllers\PartyLedgerOutputController;
use Modules\Accounting\Livewire\AccountingPage;
use Modules\Accounting\Livewire\JournalEditor;
use Modules\Accounting\Livewire\PartyLedgerPage;

Route::middleware(['web', 'auth', 'can:panel.access', 'module.active:Accounting', 'can:accounting.view'])
    ->prefix('/panel/accounting')->name('panel.accounting')->group(function (): void {
        Route::get('/', AccountingPage::class);
        Route::get('/journals', AccountingPage::class)->name('.journals');
        Route::get('/journals/output/{format}', [JournalOutputController::class, 'archive'])
            ->whereIn('format', ['print', 'xlsx'])->name('.journals.output');
        Route::get('/journals/create', JournalEditor::class)->name('.create');
        Route::get('/journals/{journalId}', JournalEditor::class)->whereNumber('journalId')->name('.journal');
        Route::get('/journals/{journalId}/print', [JournalOutputController::class, 'document'])
            ->whereNumber('journalId')->name('.journal.print');
        Route::get('/journals/{journalId}/evidence', JournalEvidenceController::class)->whereNumber('journalId')->name('.evidence');
        Route::get('/parties', PartyLedgerPage::class)->name('.parties');
        Route::get('/parties/output/{format}', PartyLedgerOutputController::class)->whereIn('format', ['print', 'xlsx'])->name('.parties.output');
        Route::get('/parties/{partyId}/{side}', PartyLedgerPage::class)->whereNumber('partyId')->whereIn('side', ['customer', 'supplier'])->name('.parties.show');
        Route::get('/parties/{partyId}/{side}/output/{format}', PartyLedgerOutputController::class)->whereNumber('partyId')
            ->whereIn('side', ['customer', 'supplier'])->whereIn('format', ['print', 'xlsx'])->name('.parties.show.output');
    });

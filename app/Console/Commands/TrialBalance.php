<?php

namespace App\Console\Commands;

use App\Models\Account;
use Illuminate\Console\Command;

class TrialBalance extends Command
{
    protected $signature = 'erp:mizan';

    protected $description = 'Hesapların borç, alacak ve bakiyelerini listeler';

    public function handle(): int
    {
        $accounts = Account::withSum('lines', 'debit')->withSum('lines', 'credit')->orderBy('code')->get();
        $format = fn ($amount) => number_format((float) $amount, 2, ',', '.');

        $rows = $accounts->map(fn ($account) => [
            $account->code,
            $account->name,
            $format($account->lines_sum_debit),
            $format($account->lines_sum_credit),
            $format($account->lines_sum_debit - $account->lines_sum_credit),
        ])->all();

        $debit = $accounts->sum('lines_sum_debit');
        $credit = $accounts->sum('lines_sum_credit');
        $rows[] = ['', 'TOPLAM', $format($debit), $format($credit), $format($debit - $credit)];

        $this->table(['Hesap', 'Ad', 'Borç', 'Alacak', 'Bakiye'], $rows);

        return self::SUCCESS;
    }
}

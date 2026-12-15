<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AccountingService
{
    public function __construct(private NumberRangeService $numbers)
    {
    }

    /**
     * @param  array  $lines  [['account' => '153', 'debit' => 100], ['account' => '329.01', 'credit' => 100]]
     */
    public function post(string $description, Model $source, array $lines, ?JournalEntry $reversed = null): JournalEntry
    {
        // Kuruşa çevirip tam sayı olarak karşılaştır: ondalık hatası olmasın.
        $debit = 0;
        $credit = 0;

        foreach ($lines as $line) {
            $debit += (int) round(($line['debit'] ?? 0) * 100);
            $credit += (int) round(($line['credit'] ?? 0) * 100);
        }

        if ($debit !== $credit || $debit === 0) {
            throw new DomainException('Borç ve alacak eşit olmalı, sıfır olamaz.');
        }

        return DB::transaction(function () use ($description, $source, $lines, $reversed) {
            $entry = JournalEntry::create([
                'number' => $this->numbers->next('FI'),
                'posting_date' => today(),
                'description' => $description,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'reversed_entry_id' => $reversed?->id,
            ]);

            foreach ($lines as $line) {
                $entry->lines()->create([
                    'account_id' => Account::where('code', $line['account'])->firstOrFail()->id,
                    'debit' => round($line['debit'] ?? 0, 2),
                    'credit' => round($line['credit'] ?? 0, 2),
                ]);
            }

            return $entry;
        });
    }

    /** Ters kayıt: borç ve alacak yer değiştirir. */
    public function reverse(JournalEntry $original, Model $source): JournalEntry
    {
        $lines = $original->lines()->with('account')->get()->map(fn ($line) => [
            'account' => $line->account->code,
            'debit' => (float) $line->credit,
            'credit' => (float) $line->debit,
        ])->all();

        return $this->post("Ters kayıt {$original->number}", $source, $lines, $original);
    }
}

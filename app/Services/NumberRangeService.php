<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class NumberRangeService
{
    public function next(string $key): string
    {
        return DB::transaction(function () use ($key) {
            // Satırı kilitle: iki kullanıcı aynı numarayı alamasın.
            $range = DB::table('number_ranges')->where('key', $key)->lockForUpdate()->first();

            DB::table('number_ranges')->where('key', $key)->increment('next_number');

            return (string) $range->next_number;
        });
    }
}

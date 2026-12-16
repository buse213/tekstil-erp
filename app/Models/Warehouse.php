<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    protected $fillable = ['code', 'name', 'type'];

    public static function main(): self
    {
        return self::where('type', 'main')->firstOrFail();
    }

    // Yoldaki mal: gönderen depodan çıkmış, alıcıya henüz girmemiş.
    public static function transit(): self
    {
        return self::where('type', 'transit')->firstOrFail();
    }

    // Kullanıcının seçebileceği gerçek depolar ("yolda" hariç).
    public function scopePhysical(Builder $query): void
    {
        $query->where('type', '!=', 'transit')->orderBy('id');
    }
}

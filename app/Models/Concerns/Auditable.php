<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

/**
 * Bu trait'i kullanan model, oluşturulduğunda ve durumu değiştiğinde işlem geçmişine kendiliğinden yazılır.
 * Kayıt aynı transaction içindedir: işlem geri alınırsa geçmiş kaydı da silinir.
 */
trait Auditable
{
    abstract public function auditName(): string;

    protected static function bootAuditable(): void
    {
        static::created(function (self $model) {
            AuditLog::record('created', "{$model->auditName()} {$model->number} oluşturuldu", $model);
        });

        static::updated(function (self $model) {
            if ($model->wasChanged('status') && $model->auditsStatus()) {
                AuditLog::record('status', "{$model->auditName()} {$model->number}: {$model->auditStatusLabel()}", $model);
            }
        });
    }

    // Sipariş durumu elle değil hesapla değişir, onu kimse "yapmadığı" için kaydetmeyiz.
    protected function auditsStatus(): bool
    {
        return true;
    }

    protected function auditStatusLabel(): string
    {
        return match ($this->status) {
            'received' => 'teslim alındı',
            'cancelled' => 'iptal edildi',
            'counted' => 'miktarlar girildi',
            'posted' => 'farklar işlendi',
            'closed' => 'kapatıldı',
            'approved' => 'onaylandı',
            'rejected' => 'reddedildi',
            default => $this->status,
        };
    }
}

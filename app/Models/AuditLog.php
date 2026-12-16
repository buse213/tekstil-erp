<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kim, ne zaman, neyi yaptı? Kayıt eklenir, asla değiştirilmez veya silinmez. */
class AuditLog extends Model
{
    public const UPDATED_AT = null; // değişmeyen kaydın güncelleme tarihi olmaz

    protected $fillable = ['user_id', 'action', 'description', 'subject_type', 'subject_id', 'ip_address'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('İşlem geçmişi değiştirilemez.'));
        static::deleting(fn () => throw new DomainException('İşlem geçmişi silinemez.'));
    }

    public static function record(string $action, string $description, ?Model $subject = null, ?int $userId = null): self
    {
        return self::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'description' => mb_substr($description, 0, 255),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'ip_address' => request()->route() ? request()->ip() : null, // komut satırında adres yok
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Belgenin kendi sayfası varsa adresi.
    public function url(): ?string
    {
        $route = match ($this->subject_type) {
            PurchaseOrder::class => 'orders.show',
            SalesOrder::class => 'sales.show',
            StockTransfer::class => 'transfers.show',
            StockCount::class => 'counts.show',
            CashSession::class => 'registers.show',
            default => null,
        };

        return $route ? route($route, $this->subject_id) : null;
    }
}

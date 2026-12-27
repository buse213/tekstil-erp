<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Purchasing = 'purchasing';
    case Warehouse = 'warehouse';
    case Sales = 'sales';
    case Accounting = 'accounting';
    case Treasury = 'treasury';
    case Cashier = 'cashier';
    case Manager = 'manager';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Yönetici',
            self::Purchasing => 'Satınalmacı',
            self::Warehouse => 'Depocu',
            self::Sales => 'Satışçı',
            self::Accounting => 'Muhasebeci',
            self::Treasury => 'Finansçı',
            self::Cashier => 'Kasiyer',
            self::Manager => 'Mağaza müdürü',
        };
    }

    /**
     * Görevler ayrılığı: siparişi açan, malı alan, faturayı giren ve parayı ödeyen farklı kişilerdir.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => self::allPermissions(),
            self::Purchasing => ['create-purchase-order', 'create-production-order'],
            self::Warehouse => ['receive-goods', 'deliver-goods', 'transfer-stock', 'count-stock'],
            self::Sales => ['create-sales-order'],
            self::Accounting => ['enter-supplier-invoice', 'issue-customer-invoice', 'view-accounting', 'post-stock-count', 'view-registers'],
            self::Treasury => ['record-payment'],
            self::Cashier => ['operate-register', 'view-registers'],
            self::Manager => ['approve-refund', 'view-registers'],
        };
    }

    /** @return list<string> */
    public static function allPermissions(): array
    {
        return [
            'create-purchase-order',
            'create-production-order',
            'receive-goods',
            'enter-supplier-invoice',
            'create-sales-order',
            'deliver-goods',
            'issue-customer-invoice',
            'view-accounting',
            'record-payment',
            'transfer-stock',
            'count-stock',
            'post-stock-count',
            'operate-register',
            'view-registers',
            'view-audit-log',
            'approve-refund',
        ];
    }
}

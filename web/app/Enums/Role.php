<?php

namespace App\Enums;

enum Role: string
{
    case Buyer = 'buyer';
    case Supplier = 'supplier';
    case SupplierReviewer = 'supplier_reviewer';
    case ProcurementSpecialist = 'procurement_specialist';
    case LogisticsCoordinator = 'logistics_coordinator';
    case FinanceInitiator = 'finance_initiator';
    case FinanceApprover = 'finance_approver';
    case AccessAdministrator = 'access_administrator';

    public static function staffOptions(): array
    {
        return ['supplier_reviewer' => 'Supplier and listing reviewer', 'procurement_specialist' => 'Procurement specialist', 'logistics_coordinator' => 'Logistics coordinator', 'finance_initiator' => 'Finance initiator', 'finance_approver' => 'Finance approver', 'access_administrator' => 'Access administrator and operations'];
    }

    public function workspace(): string
    {
        return match ($this) {
            self::Buyer => 'buyer', self::Supplier => 'supplier', default => 'admin',
        };
    }
}

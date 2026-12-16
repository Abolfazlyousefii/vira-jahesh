<?php

return [
    'brand' => 'ویرا',
    'tagline' => 'یکپارچه با جهش',
    'fulfillment' => ['enabled' => env('VIRA_FULFILLMENT_ENABLED', true)],
    'proformas' => ['enabled' => env('VIRA_PROFORMAS_ENABLED', true), 'hours' => env('VIRA_PROFORMA_RESERVATION_HOURS', 24)],
    'stocktake' => ['enabled' => env('VIRA_STOCKTAKE_ENABLED', true)],
    'reservation_overview' => ['enabled' => env('VIRA_RESERVATION_OVERVIEW_ENABLED', true)],
    'catalog_features' => [
        'library' => env('VIRA_CATALOG_LIBRARY', true),
        'templates' => env('VIRA_CATALOG_TEMPLATES', true),
        'matrix' => env('VIRA_CATALOG_MATRIX', true),
        'compatibility' => env('VIRA_CATALOG_COMPATIBILITY', true),
    ],
    'modules' => [
        'Core' => ['label' => 'هسته و کاربران', 'icon' => 'shield-check', 'enabled' => env('MODULE_CORE_ENABLED', true), 'requires' => []],
        'Accounting' => ['label' => 'حسابداری', 'icon' => 'calculator', 'enabled' => env('MODULE_ACCOUNTING_ENABLED', true), 'requires' => ['Core']],
        'Catalog' => ['label' => 'کالاهای انبار', 'icon' => 'package', 'enabled' => env('MODULE_CATALOG_ENABLED', true), 'requires' => ['Core']],
        'Inventory' => ['label' => 'انبار و موجودی', 'icon' => 'boxes', 'enabled' => env('MODULE_INVENTORY_ENABLED', true), 'requires' => ['Catalog']],
        'Customers' => ['label' => 'مشتریان', 'icon' => 'users', 'enabled' => env('MODULE_CUSTOMERS_ENABLED', true), 'requires' => ['Core']],
        'Sales' => ['label' => 'فروش و فاکتورها', 'icon' => 'receipt-text', 'enabled' => env('MODULE_SALES_ENABLED', true), 'requires' => ['Inventory', 'Customers']],
        'Crm' => ['label' => 'ارتباطات و پیگیری‌ها', 'icon' => 'contact-round', 'enabled' => env('MODULE_CRM_ENABLED', true), 'requires' => ['Customers']],
        'Pos' => ['label' => 'صندوق فروشگاهی', 'icon' => 'scan-line', 'enabled' => env('MODULE_POS_ENABLED', true), 'requires' => ['Sales']],
    ],
];

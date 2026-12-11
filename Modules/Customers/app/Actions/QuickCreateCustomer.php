<?php

namespace Modules\Customers\Actions;

use Modules\Customers\Models\Customer;

final class QuickCreateCustomer
{
    public function handle(string $name, string $mobile): Customer
    {
        return app(SaveCustomer::class)->handle(['name' => $name, 'mobile' => $mobile], selectExisting: true);
    }
}

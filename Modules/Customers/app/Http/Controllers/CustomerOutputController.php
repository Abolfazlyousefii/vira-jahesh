<?php

namespace Modules\Customers\Http\Controllers;

use App\Support\DirectoryOutput;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Customers\Actions\MyCustomersDirectory;
use Modules\Customers\Models\Customer;
use Morilog\Jalali\Jalalian;

final class CustomerOutputController
{
    public function __invoke(Request $request, string $format, MyCustomersDirectory $directory, DirectoryOutput $output)
    {
        abort_unless(in_array($format, ['print', 'export'], true), 404);
        $filters = $request->validate([
            'search' => 'nullable|string|max:120', 'province' => 'nullable|string|max:190',
            'purchase' => 'nullable|in:all,with_sales,without_sales', 'followup' => 'nullable|in:all,overdue,today,upcoming,none',
            'from' => 'nullable|string|max:10', 'to' => 'nullable|string|max:10',
        ]);
        $sales = $directory->canSee('Sales');
        $crm = $directory->canSee('Crm');
        $max = $format === 'print' ? 500 : 10000;
        $records = $directory->query($filters)->limit($max + 1)->get();
        abort_if($records->count() > $max, 422, 'تعداد ردیف‌ها بیشتر از ظرفیت این خروجی است. بازه فیلترها را محدودتر کنید.');
        $date = fn ($value) => $value ? Jalalian::fromCarbon(Carbon::parse($value, 'UTC')->timezone('Asia/Tehran'))->format('Y/m/d') : '';
        $headers = ['نام مشتری', 'استان', 'شهر', 'مسئول فروش', ...($sales ? ['آخرین خرید', 'تعداد فاکتور'] : []), ...($crm ? ['پیگیری بعدی'] : [])];
        $rows = $records->map(fn (Customer $customer) => [
            $customer->name, $customer->province, $customer->city, $customer->assignedEmployee?->name,
            ...($sales ? [$date($customer->last_sale_at), (int) $customer->visible_sale_count] : []),
            ...($crm ? [$date($customer->next_follow_up_at)] : []),
        ]);

        return $output->send($format, 'مشتریان من', 'vira-my-customers.csv', $headers, $rows, route('panel.customers'), (bool) array_filter($filters, fn ($value) => filled($value) && $value !== 'all'));
    }
}

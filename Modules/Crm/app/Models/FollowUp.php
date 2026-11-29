<?php

namespace Modules\Crm\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Models\Customer;

class FollowUp extends Model
{
    protected $fillable = ['customer_id', 'user_id', 'title', 'note', 'due_at', 'status', 'completed_at'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereIn('customer_id', app(CustomerDirectory::class)->visible()->select('id'));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

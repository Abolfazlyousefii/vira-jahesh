<?php

namespace Modules\Crm\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Models\Customer;

class FollowUp extends Model
{
    protected $fillable = ['customer_id', 'user_id', 'assigned_user_id', 'title', 'note', 'due_at', 'status', 'completed_at', 'kind', 'request_token', 'request_hash', 'outcome', 'result_note', 'completion_hash', 'parent_follow_up_id', 'retained_access'];

    protected static function booted(): void
    {
        static::creating(function (FollowUp $task): void {
            $task->assigned_user_id ??= $task->user_id;
        });
    }

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime', 'assigned_user_id' => 'integer', 'retained_access' => 'boolean', 'version' => 'integer'];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return app(SalesResponsibilityAccess::class)->scopeUsers($query, 'assigned_user_id')
            ->where(fn ($q) => $q->whereIn('customer_id', app(CustomerDirectory::class)->visible()->select('id'))
                ->orWhere('retained_access', true));
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(FollowUpActivity::class);
    }

    public function nextFollowUp(): HasOne
    {
        return $this->hasOne(self::class, 'parent_follow_up_id');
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

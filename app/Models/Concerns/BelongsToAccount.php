<?php

namespace App\Models\Concerns;

use App\Models\Account;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToAccount
{
    public static function bootBelongsToAccount(): void
    {
        static::addGlobalScope('account', function (Builder $builder) {
            if ($id = Tenant::id()) {
                $builder->where($builder->getModel()->getTable().'.account_id', $id);
            }
        });

        static::creating(function ($model) {
            if (empty($model->account_id) && Tenant::id()) {
                $model->account_id = Tenant::id();
            }
        });
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}

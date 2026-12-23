<?php

namespace App\Actions\Services;

use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Catalog\DuplicateCheck;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final readonly class SaveServiceCategory
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function changeStatus(User $actor, ServiceCategory $record, bool $active): ServiceCategory
    {
        return $this->transaction->run(function () use ($actor, $record, $active) {
            $category = ServiceCategory::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $category);

            return $this->execute($actor, $category, array_replace($category->only(['name', 'description', 'active']), ['active' => $active]));
        });
    }

    public function execute(User $actor, ?ServiceCategory $record, array $data): ServiceCategory
    {
        return $this->transaction->run(function () use ($actor, $record, $data) {
            $category = $record === null ? new ServiceCategory : ServiceCategory::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize($record === null ? 'create' : 'update', $record === null ? ServiceCategory::class : $category);
            $validated = Validator::make($data, [
                'name' => ['required', 'string', 'max:160', 'not_regex:/[<>]/'],
                'description' => ['nullable', 'string', 'max:10000', 'not_regex:/[<>]/'],
                'active' => ['required', 'boolean'],
            ])->validate();
            $fields = ['name', 'description', 'active', 'code'];
            $before = $record === null ? [] : $category->only($fields);
            $review = DuplicateCheck::verify($category, $validated + ['confirm_duplicates' => $data['confirm_duplicates'] ?? false]);
            $category->fill($validated);
            if ($record === null) {
                $category->code = 'CAT-'.Str::uuid();
            }
            $category->save();
            $after = $category->only($fields);
            if ($before !== $after) {
                $this->audit->current($actor, $record === null ? 'service_category.created' : 'service_category.updated', 'service_category', $category->id, $before, $after, $review);
            }

            return $category;
        });
    }
}

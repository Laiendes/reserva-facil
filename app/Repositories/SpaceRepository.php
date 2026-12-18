<?php

namespace App\Repositories;

use App\Exceptions\Domain\SpaceNotFoundException;
use App\Models\Space;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SpaceRepository
{
    /**
     * A new space always starts active: is_active is forced to true, whatever the attributes carry.
     *
     * @param  array{name: string, description?: ?string, capacity: int, opening_time: string, closing_time: string}  $attributes
     */
    public function create(array $attributes): Space
    {
        return Space::query()->create(array_merge($attributes, ['is_active' => true]))->refresh();
    }

    public function findById(int $id): ?Space
    {
        return Space::query()->find($id);
    }

    /**
     * Neutral query: every space, active or not, ordered by name. Who may see what is the Service's decision.
     *
     * @return Collection<int, Space>
     */
    public function listAll(): Collection
    {
        return Space::query()->orderBy('name')->orderBy('id')->get();
    }

    /**
     * Neutral query: only active spaces, ordered by name.
     *
     * @return Collection<int, Space>
     */
    public function listActive(): Collection
    {
        return Space::query()->where('is_active', true)->orderBy('name')->orderBy('id')->get();
    }

    /**
     * Updates a space atomically: transaction, `SELECT ... FOR UPDATE` on the space row, the Service's
     * business guard (re-validated under the lock, so it sees the committed state) and then the write.
     * The same pattern is reused to create reservations (research R2).
     *
     * @param  array<string, mixed>  $changes
     * @param  Closure(Space): void  $guard  business rules; throws a domain exception to abort
     */
    public function updateUnderLock(int $spaceId, array $changes, Closure $guard): Space
    {
        return DB::transaction(function () use ($spaceId, $changes, $guard): Space {
            $locked = Space::query()->whereKey($spaceId)->lockForUpdate()->first();

            if ($locked === null) {
                throw new SpaceNotFoundException;
            }

            $guard($locked);

            $locked->update($changes);

            return $locked;
        });
    }
}

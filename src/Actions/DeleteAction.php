<?php

namespace LaraAdmin\Actions;

use Illuminate\Database\Eloquent\Collection;
use LaraAdmin\Action;
use LaraAdmin\Panel;

class DeleteAction extends Action
{
    public string $ability = 'delete';

    public bool $destructive = true;

    public function name(): string
    {
        return 'Delete';
    }

    public function handle(Collection $models): ?string
    {
        $models->each(fn ($model) => Panel::delete($this->resource, $model));

        return trans_choice('{1} 1 record deleted.|[2,*] :count records deleted.', $models->count());
    }
}

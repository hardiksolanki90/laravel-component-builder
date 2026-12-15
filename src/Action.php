<?php

namespace LaraAdmin;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Something to run on the records ticked in a list. Return a message to show, or null for the default.
 * List yours in a resource's actions(): [new DeleteAction, new MarkAsPaid].
 */
abstract class Action
{
    /** Policy ability checked on every ticked record before the action runs. */
    public string $ability = 'update';

    /** Ask "Are you sure?" before running. */
    public bool $destructive = false;

    /** The resource the action runs for; set by the panel before handle(). */
    public ?Resource $resource = null;

    abstract public function handle(Collection $models): ?string;

    public function name(): string
    {
        return Str::headline(class_basename(static::class));
    }

    public function uriKey(): string
    {
        return Str::kebab(class_basename(static::class));
    }
}

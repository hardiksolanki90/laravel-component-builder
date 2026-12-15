<?php

namespace LaraAdmin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LaraAdmin\Actions\DeleteAction;

abstract class Resource
{
    /** @var class-string<Model> */
    public static string $model;

    /** Tabler icon name, without the "ti-" prefix: https://tabler.io/icons */
    public static string $icon = 'database';

    /** @return Field[] */
    abstract public function fields(): array;

    /** @return Field[] the fields the signed-in user may see (see Field::canSee) */
    public function visibleFields(): array
    {
        return array_values(array_filter($this->fields(), fn (Field $f) => $f->isVisible()));
    }

    /**
     * Actions offered for the ticked rows of the list. Override to add your own.
     *
     * @return Action[]
     */
    public function actions(): array
    {
        return [new DeleteAction];
    }

    public static function uriKey(): string
    {
        return Str::kebab(Str::plural(class_basename(static::$model)));
    }

    public static function label(): string
    {
        return Str::headline(Str::plural(class_basename(static::$model)));
    }

    public static function singular(): string
    {
        return Str::headline(class_basename(static::$model));
    }

    /** How a record is named in lists and messages: the first non-password field. */
    public function title(Model $model): string
    {
        $field = collect($this->fields())->first(fn (Field $f) => $f->type !== 'password');
        $value = $field ? (string) $model->{$field->name} : '';

        return $value !== '' ? $value : '#'.$model->getKey();
    }
}

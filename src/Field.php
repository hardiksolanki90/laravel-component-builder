<?php

namespace LaraAdmin;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Field
{
    public array|Closure $rules = [];

    public bool $showOnIndex = true;

    public ?string $placeholder = null;

    /** @var array<string|int, string> value => label, for select fields */
    public array $options = [];

    /** @var class-string<\LaraAdmin\Resource>|null the related resource, for belongsTo and belongsToMany fields */
    public ?string $resource = null;

    /** @var list<string> allowed file extensions, for file fields */
    public array $types = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip', 'jpg', 'jpeg', 'png', 'webp', 'gif'];

    /** Closure(Authenticatable $user): bool, or null for everyone */
    public ?Closure $canSee = null;

    private function __construct(public string $name, public string $type, public string $label) {}

    public static function make(string $name, string $type = 'text', ?string $label = null): static
    {
        return new static($name, $type, $label ?? Str::headline($name));
    }

    public static function text(string $name, ?string $label = null): static
    {
        return static::make($name, 'text', $label);
    }

    public static function email(string $name, ?string $label = null): static
    {
        return static::make($name, 'email', $label);
    }

    public static function number(string $name, ?string $label = null): static
    {
        return static::make($name, 'number', $label);
    }

    public static function boolean(string $name, ?string $label = null): static
    {
        return static::make($name, 'boolean', $label);
    }

    public static function textarea(string $name, ?string $label = null): static
    {
        return static::make($name, 'textarea', $label)->hideFromIndex();
    }

    public static function password(string $name = 'password', ?string $label = null): static
    {
        return static::make($name, 'password', $label)->hideFromIndex();
    }

    /** Dropdown of fixed choices. Pair with ->options(['draft' => 'Draft', ...]). */
    public static function select(string $name, ?string $label = null): static
    {
        return static::make($name, 'select', $label);
    }

    public static function date(string $name, ?string $label = null): static
    {
        return static::make($name, 'date', $label);
    }

    /** An uploaded image, stored on the panel's disk. Its first image is the row's avatar in the list. */
    public static function image(string $name, ?string $label = null): static
    {
        return static::make($name, 'image', $label)->hideFromIndex();
    }

    /** An uploaded file, stored on the panel's disk. Limit the extensions with ->types(['pdf']). */
    public static function file(string $name, ?string $label = null): static
    {
        return static::make($name, 'file', $label)->hideFromIndex();
    }

    /** @param  list<string>  $extensions */
    public function types(array $extensions): static
    {
        $this->types = $extensions;

        return $this;
    }

    /**
     * Who sees and edits this field. Hidden fields are left out of lists, forms, details,
     * filters and exports, and anything sent for them is ignored.
     * Field::select('role')->canSee(fn ($user) => $user->role === 'admin')
     */
    public function canSee(Closure $callback): static
    {
        $this->canSee = $callback;

        return $this;
    }

    public function isVisible(): bool
    {
        return $this->canSee === null || (bool) ($this->canSee)(auth()->user());
    }

    /**
     * Dropdown of another resource's records, saved to a foreign key column.
     * Field::belongsTo('author_id', UserResource::class) shows each user's title and stores their id.
     *
     * @param  class-string<\LaraAdmin\Resource>  $resource
     */
    public static function belongsTo(string $foreignKey, string $resource, ?string $label = null): static
    {
        $field = static::make($foreignKey, 'belongsTo', $label ?? Str::headline(Str::beforeLast($foreignKey, '_id')));
        $field->resource = $resource;

        return $field;
    }

    /**
     * Multi-select of another resource's records, saved to a many-to-many pivot table with sync().
     * Field::belongsToMany('tags', TagResource::class) needs a tags() BelongsToMany method on the model.
     *
     * @param  class-string<\LaraAdmin\Resource>  $resource
     */
    public static function belongsToMany(string $relation, string $resource, ?string $label = null): static
    {
        $field = static::make($relation, 'belongsToMany', $label)->hideFromIndex();
        $field->resource = $resource;

        return $field;
    }

    /** @param  array<string|int, string>  $options  value => label */
    public function options(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * The choices as value => label: the fixed options, or the related records for belongsTo and belongsToMany.
     *
     * @return array<string|int, string>
     */
    public function choices(): array
    {
        if (! in_array($this->type, ['belongsTo', 'belongsToMany'], true)) {
            return $this->options;
        }

        $resource = new $this->resource;

        // ponytail: loads every related record into the dropdown; switch to a searchable lookup past a few hundred rows.
        return $resource::$model::query()->get()
            ->mapWithKeys(fn (Model $m) => [$m->getKey() => $resource->title($m)])
            ->all();
    }

    /** Array, or Closure(?Model $editing): array, so unique rules can ignore the current row. */
    public function rules(array|Closure $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    /** Example text shown inside the empty input while it has focus. */
    public function placeholder(string $text): static
    {
        $this->placeholder = $text;

        return $this;
    }

    public function hideFromIndex(): static
    {
        $this->showOnIndex = false;

        return $this;
    }

    public function resolveRules(?Model $editing): array
    {
        $rules = $this->rules instanceof Closure ? ($this->rules)($editing) : $this->rules;

        return match ($this->type) {
            'boolean' => ['boolean', ...$rules],
            'date' => ['nullable', 'date', ...$rules],
            'select' => ['nullable', Rule::in(array_map('strval', array_keys($this->options))), ...$rules],
            'image' => ['nullable', 'image', 'max:5120', ...$rules],
            'file' => ['nullable', 'file', 'mimes:'.implode(',', $this->types), 'max:10240', ...$rules],
            'belongsTo' => ['nullable', Rule::exists((new ($this->resource::$model))->getTable(), (new ($this->resource::$model))->getKeyName()), ...$rules],
            // On the whole list, exists is one query for every id.
            'belongsToMany' => ['array', Rule::exists((new ($this->resource::$model))->getTable(), (new ($this->resource::$model))->getKeyName()), ...$rules],
            default => $rules,
        };
    }
}

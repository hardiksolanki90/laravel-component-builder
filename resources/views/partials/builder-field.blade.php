{{-- One column row of the Resource builder. $i is the row's index ("__i__" in the template), $f its values. --}}
@php
    $name = fn (string $key) => "fields[{$i}][{$key}]";
    $id = fn (string $key) => "b-{$i}-{$key}";
    $error = fn (string $key) => $errors->first("fields.{$i}.{$key}");
    $value = fn (string $key, $default = '') => $f[$key] ?? $default;
    $typeLabels = ['text' => 'Text', 'email' => 'Email', 'number' => 'Number', 'boolean' => 'Yes / no', 'textarea' => 'Long text', 'password' => 'Password', 'select' => 'Choice list', 'date' => 'Date', 'image' => 'Image', 'file' => 'File', 'belongsTo' => 'Belongs to', 'hasMany' => 'Has many', 'belongsToMany' => 'Belongs to many'];
    $type = (string) $value('type', 'text');
    // Settings start open when one of them has an error, or the type needs one filled in.
    $open = in_array($type, ['select', 'belongsTo', 'hasMany', 'belongsToMany'], true) || $errors->hasAny(array_map(fn ($k) => "fields.{$i}.{$k}", ['length', 'default', 'min', 'max', 'options', 'resource']));
@endphp
<div class="la-schema-row" data-la-row>
    <input type="hidden" name="{{ $name('id') }}" value="{{ $value('id') }}">
    <span class="la-schema-icon" aria-hidden="true"><i class="ti ti-{{ $typeIcons[$type] ?? 'letter-t' }}" data-la-type-icon></i></span>
    <div class="la-schema-name">
        <input class="la-input" id="{{ $id('name') }}" name="{{ $name('name') }}" value="{{ $value('name') }}" placeholder="column_name" autocomplete="off" aria-label="Column name" data-show="text email number boolean textarea password select date image file belongsTo" @if ($error('name')) aria-invalid="true" @endif>
        {{-- Has many and belongs to many add a method to the model, not a column to this table. --}}
        <span class="la-schema-note" data-show="hasMany belongsToMany">No column: links records</span>
        @if ($error('name'))<p class="la-error">{{ $error('name') }}</p>@endif
    </div>
    <div class="la-schema-type">
        <select class="la-input" id="{{ $id('type') }}" name="{{ $name('type') }}" aria-label="Type" data-la-type>
            @foreach ($types as $option)
                <option value="{{ $option }}" @selected($type === $option)>{{ $typeLabels[$option] }}</option>
            @endforeach
        </select>
        @if ($error('type'))<p class="la-error">{{ $error('type') }}</p>@endif
    </div>
    <div class="la-schema-required">
        <div data-show="text email number boolean textarea password select date belongsTo">
            {{-- Saved as "nullable", its opposite: the hidden input sends 1 (can be empty) unless Required is ticked. --}}
            <input type="hidden" name="{{ $name('nullable') }}" value="1">
            <label class="la-check"><input type="checkbox" name="{{ $name('nullable') }}" value="0" @checked(! $value('nullable', false))> Required</label>
        </div>
        <span class="la-schema-note" data-show="image file">Optional</span>
    </div>
    <button class="la-icon-btn" type="button" aria-label="Settings for this column" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="{{ $id('settings') }}" data-la-settings><i class="ti ti-adjustments-horizontal" aria-hidden="true"></i></button>
    <button class="la-icon-btn la-icon-btn--danger" type="button" data-la-remove aria-label="Remove this column"><i class="ti ti-trash" aria-hidden="true"></i></button>

    <div class="la-schema-settings" id="{{ $id('settings') }}" @unless ($open) hidden @endunless>
        <div class="la-builder-grid">
            <div data-show="text email select">
                <div class="la-float">
                    <input class="la-input" type="number" min="1" max="255" id="{{ $id('length') }}" name="{{ $name('length') }}" value="{{ $value('length') }}" placeholder="255">
                    <label for="{{ $id('length') }}">Length</label>
                </div>
                @if ($error('length'))<p class="la-error">{{ $error('length') }}</p>@endif
            </div>
            <div data-show="number">
                <div class="la-float">
                    <select class="la-input" id="{{ $id('kind') }}" name="{{ $name('kind') }}">
                        <option value="integer" @selected($value('kind', 'integer') === 'integer')>Int</option>
                        <option value="bigInteger" @selected($value('kind') === 'bigInteger')>Big int</option>
                        <option value="decimal" @selected($value('kind') === 'decimal')>Decimal, 2 places</option>
                    </select>
                    <label for="{{ $id('kind') }}">Number kind</label>
                </div>
            </div>
            <div data-show="text email number boolean select">
                <div class="la-float">
                    <input class="la-input" id="{{ $id('default') }}" name="{{ $name('default') }}" value="{{ $value('default') }}" placeholder="None" @if ($error('default')) aria-invalid="true" @endif>
                    <label for="{{ $id('default') }}">Default</label>
                </div>
                <p class="la-hint" data-show="boolean">1 for yes, 0 for no.</p>
                @if ($error('default'))<p class="la-error">{{ $error('default') }}</p>@endif
            </div>
            <div data-show="text textarea number">
                <div class="la-float">
                    <input class="la-input" type="number" min="0" id="{{ $id('min') }}" name="{{ $name('min') }}" value="{{ $value('min') }}" placeholder="None">
                    <label for="{{ $id('min') }}">Minimum</label>
                </div>
                @if ($error('min'))<p class="la-error">{{ $error('min') }}</p>@endif
            </div>
            <div data-show="text textarea number">
                <div class="la-float">
                    <input class="la-input" type="number" min="0" id="{{ $id('max') }}" name="{{ $name('max') }}" value="{{ $value('max') }}" placeholder="None">
                    <label for="{{ $id('max') }}">Maximum</label>
                </div>
                @if ($error('max'))<p class="la-error">{{ $error('max') }}</p>@endif
            </div>
            <div data-show="text">
                <div class="la-float">
                    <select class="la-input" id="{{ $id('format') }}" name="{{ $name('format') }}">
                        <option value="">Any text</option>
                        @foreach ($formats as $format)
                            <option value="{{ $format }}" @selected($value('format') === $format)>{{ \Illuminate\Support\Str::headline($format) }}</option>
                        @endforeach
                    </select>
                    <label for="{{ $id('format') }}">Format</label>
                </div>
            </div>
            <div data-show="belongsTo hasMany belongsToMany">
                <div class="la-float">
                    <select class="la-input" id="{{ $id('resource') }}" name="{{ $name('resource') }}" @if ($error('resource')) aria-invalid="true" @endif>
                        <option value="">Choose a resource</option>
                        @foreach ($resources as $resource)
                            <option value="{{ $resource['value'] }}" @selected($value('resource') === $resource['value'])>{{ $resource['label'] }}</option>
                        @endforeach
                    </select>
                    <label for="{{ $id('resource') }}">Related resource</label>
                </div>
                @if ($error('resource'))<p class="la-error">{{ $error('resource') }}</p>@endif
            </div>
            <div data-show="belongsTo">
                <div class="la-float">
                    <select class="la-input" id="{{ $id('on_delete') }}" name="{{ $name('on_delete') }}">
                        <option value="null" @selected($value('on_delete', 'null') === 'null')>Clear the link</option>
                        <option value="cascade" @selected($value('on_delete') === 'cascade')>Delete this record too</option>
                        <option value="restrict" @selected($value('on_delete') === 'restrict')>Block the delete</option>
                    </select>
                    <label for="{{ $id('on_delete') }}">On delete</label>
                </div>
            </div>
            <div class="la-builder-wide" data-show="select">
                <div class="la-float">
                    <textarea class="la-input" id="{{ $id('options') }}" name="{{ $name('options') }}" placeholder="draft=Draft" @if ($error('options')) aria-invalid="true" @endif>{{ $value('options') }}</textarea>
                    <label for="{{ $id('options') }}">Options</label>
                </div>
                <p class="la-hint">One per line, as value=Label: draft=Draft.</p>
                @if ($error('options'))<p class="la-error">{{ $error('options') }}</p>@endif
            </div>
        </div>
        <div class="la-builder-checks">
            <label class="la-check" data-show="text email number"><input type="checkbox" name="{{ $name('unique') }}" value="1" @checked($value('unique', false))> Unique</label>
            <label class="la-check" data-show="text email number select date boolean"><input type="checkbox" name="{{ $name('index') }}" value="1" @checked($value('index', false))> Indexed</label>
            <label class="la-check" data-show="text email number boolean textarea password select date image file belongsTo"><input type="checkbox" name="{{ $name('on_index') }}" value="1" @checked($value('on_index', false))> Show in list</label>
            <label class="la-check" data-show="text email number boolean textarea password select date image file belongsTo"><input type="checkbox" name="{{ $name('on_form') }}" value="1" @checked($value('on_form', false))> Show on form</label>
        </div>
    </div>
</div>

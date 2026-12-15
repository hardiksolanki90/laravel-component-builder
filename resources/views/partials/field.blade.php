@php
    $id = 'f-'.$field['name'];
    $bind = $live ? 'wire:model="data.'.e($field['name']).'"' : '';
    $error = $errors->first($field['name']);
    $describedBy = trim(($field['hint'] ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
    $inputType = in_array($field['type'], ['text', 'email', 'number', 'password', 'date'], true) ? $field['type'] : 'text';
    $full = in_array($field['type'], ['textarea', 'boolean', 'file', 'image'], true);
@endphp
<div @class(['la-field', 'la-form-full' => $full])>
    @if (in_array($field['type'], ['file', 'image'], true))
        <div class="la-upload">
            @if ($field['file'] && $field['type'] === 'image')
                <img class="la-upload-preview" src="{{ $field['file']['url'] }}" alt="Current {{ Str::lower($field['label']) }}">
            @elseif ($field['file'])
                <a class="la-upload-preview la-upload-preview--file" href="{{ $field['file']['url'] }}" target="_blank" rel="noopener"><i class="ti ti-file" aria-hidden="true"></i></a>
            @endif
            <div class="la-upload-body">
                <label class="la-upload-label" for="{{ $id }}">{{ $field['label'] }}</label>
                @if ($field['file'] && $field['type'] === 'file')<a class="la-upload-current" href="{{ $field['file']['url'] }}" target="_blank" rel="noopener">{{ $field['file']['name'] }}</a>@endif
                <input class="la-upload-input" type="file" id="{{ $id }}" name="{{ $field['name'] }}" {!! $bind !!}
                       @if ($field['type'] === 'image') accept="image/jpeg,image/png,image/gif,image/webp" @endif
                       @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
            </div>
        </div>
    @elseif ($field['type'] === 'boolean')
        <label class="la-check" for="{{ $id }}">
            <input type="checkbox" id="{{ $id }}" name="{{ $field['name'] }}" value="1" {!! $bind !!}
                   @unless ($live) @checked(old($field['name'], $field['value'])) @endunless>
            {{ $field['label'] }}
        </label>
    @else
        <div class="la-float">
            @if ($field['type'] === 'belongsToMany')
                @php($chosen = array_map('strval', (array) old($field['name'], $field['value'])))
                <select class="la-input" id="{{ $id }}" name="{{ $field['name'] }}[]" multiple {!! $bind !!}
                        @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                    @foreach ($field['options'] as $option)
                        <option value="{{ $option['value'] }}" @if (! $live) @selected(in_array($option['value'], $chosen, true)) @endif>{{ $option['label'] }}</option>
                    @endforeach
                </select>
            @elseif (in_array($field['type'], ['select', 'belongsTo'], true))
                @php($current = (string) old($field['name'], $field['value']))
                <select class="la-input" id="{{ $id }}" name="{{ $field['name'] }}" {!! $bind !!}
                        @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                    <option value="">Choose {{ Str::lower($field['label']) }}</option>
                    @foreach ($field['options'] as $option)
                        <option value="{{ $option['value'] }}" @if (! $live) @selected($current === $option['value']) @endif>{{ $option['label'] }}</option>
                    @endforeach
                </select>
            @elseif ($field['type'] === 'textarea')
                <textarea class="la-input" id="{{ $id }}" name="{{ $field['name'] }}" placeholder="{{ $field['placeholder'] }}" {!! $bind !!}
                          @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>@unless ($live){{ old($field['name'], $field['value']) }}@endunless</textarea>
            @else
                <input class="la-input" type="{{ $inputType }}" id="{{ $id }}" name="{{ $field['name'] }}" placeholder="{{ $field['placeholder'] }}" {!! $bind !!}
                       @unless ($live || $inputType === 'password') value="{{ old($field['name'], $field['value']) }}" @endunless
                       @if ($inputType === 'password') autocomplete="new-password" @endif
                       @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
            @endif
            <label for="{{ $id }}">{{ $field['label'] }}</label>
        </div>
    @endif
    @if ($field['hint'])<p class="la-hint" id="{{ $id }}-hint">{{ $field['hint'] }}</p>@endif
    @if ($error)<p class="la-error" id="{{ $id }}-error">{{ $error }}</p>@endif
</div>

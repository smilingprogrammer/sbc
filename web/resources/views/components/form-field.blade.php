@props(['name', 'label', 'type' => 'text', 'value' => '', 'hint' => null])
<label class="field-label" for="{{ $name }}">{{ $label }}</label>
@if($type === 'password')<div class="password-field" x-data="{ visible: false }">@endif
<input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if($type === 'password') :type="visible ? 'text' : 'password'" @else value="{{ is_scalar(old($name, $value)) ? old($name, $value) : $value }}" @endif {{ $attributes }} @error($name) aria-invalid="true" @enderror @if($errors->has($name) || $hint) aria-describedby="{{ $errors->has($name) ? $name.'-error' : $name.'-hint' }}" @endif>
@if($type === 'password')<button class="password-toggle" type="button" x-cloak @click="visible = !visible" :aria-label="(visible ? 'Hide ' : 'Show ') + @js(strtolower($label))" :aria-pressed="visible.toString()" x-text="visible ? 'Hide' : 'Show'">Show</button></div>@endif
@if($hint)<p class="field-hint" id="{{ $name }}-hint">{{ $hint }}</p>@endif
@error($name)<p class="field-error" id="{{ $name }}-error">{{ $message }}</p>@enderror

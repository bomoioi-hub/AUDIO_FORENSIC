@php([$g, $label, $type, $def, $rule, $help] = $f)
<x-input :name="$k" :label="$label" :type="$type === 'bool' ? 'checkbox' : ($type === 'select' ? 'text' : $type)" :options="$f[6] ?? null" :value="$setting($k)" :help="$help" rows="10" :step="$type === 'number' ? 'any' : null" />

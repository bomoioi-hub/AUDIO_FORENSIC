@props(['k', 'list' => null, 'label' => null])
<span {{ $attributes->class(['tag', 't-'.\App\Support\Labels::tone($k)]) }}>{{ $label ?? ($list ? \App\Support\Labels::get($list, $k) : $k) }}</span>

@props(['value' => 0])
@php($up = $value >= 0)
<span {{ $attributes->class(['inline-flex items-center gap-0.5 text-xs font-medium', 'text-green-700' => $up, 'text-red-700' => ! $up]) }}>
    {{ $up ? '▲' : '▼' }} {{ abs($value) }}%
</span>

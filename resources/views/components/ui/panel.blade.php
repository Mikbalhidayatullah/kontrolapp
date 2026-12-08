@props(['tag' => 'section'])
@php($tag = in_array($tag, ['section', 'article', 'div', 'aside'], true) ? $tag : 'section')
<{{ $tag }} {{ $attributes->class(['ui-panel']) }}>
    {{ $slot }}
</{{ $tag }}>
